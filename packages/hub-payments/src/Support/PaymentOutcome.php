<?php

namespace M35\HubPayments\Support;

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use M35\HubPayments\Models\PayableOrder;
use M35\HubPayments\Models\PayableService;
use M35\HubPayments\Notifications\PaymentProblemNotification;
use Throwable;

/**
 * Pagamenti NON andati a buon fine, dai webhook di Stripe del tenant:
 * - payment_intent.payment_failed / checkout.session.async_payment_failed: tentativo rifiutato (resta riprovabile);
 * - checkout.session.expired: la cassa è scaduta senza pagamento.
 * Ogni esito resta sull'ordine (storico del cliente) e arriva per email al titolare e a M 3.5.
 * Idempotente: Stripe può consegnare lo stesso evento più volte.
 */
class PaymentOutcome
{
    /** Più tentativi rifiutati sulla stessa cassa a breve distanza: una sola email. */
    private const FAILURE_EMAIL_GAP_MINUTES = 30;

    /** @param  array<string, mixed>  $object  PaymentIntent o Checkout Session */
    public static function record(Tenant $tenant, string $type, array $object): ?PayableOrder
    {
        [$order, $notify] = match ($type) {
            'payment_intent.payment_failed' => self::failedIntent($tenant, $object),
            'checkout.session.async_payment_failed' => self::failedSession($tenant, $object),
            'checkout.session.expired' => self::expiredSession($tenant, $object),
            default => [null, null],
        };

        if ($order && $notify) {
            self::notify($tenant, $order, $notify);
        }

        return $order;
    }

    /** @return array{0: ?PayableOrder, 1: ?string} */
    private static function failedIntent(Tenant $tenant, array $intent): array
    {
        $orderId = $intent['metadata']['hub_order_id'] ?? null;

        if (! is_string($orderId) || ! ctype_digit($orderId)) {
            return [null, null]; // link di pagamento: lo registra la cassa scaduta, con i dati del cliente
        }

        $error = is_array($intent['last_payment_error'] ?? null) ? $intent['last_payment_error'] : [];
        $method = $error['payment_method'] ?? [];
        $billing = is_array($method) ? ($method['billing_details'] ?? []) : [];

        return self::markFailed($tenant, (int) $orderId, $intent['id'] ?? null, [
            'payment_method_type' => is_array($method) ? ($method['type'] ?? null) : null,
            'failure_reason' => self::reason($error),
            'customer_email' => $billing['email'] ?? $intent['receipt_email'] ?? null,
            'customer_name' => $billing['name'] ?? null,
            'customer_phone' => $billing['phone'] ?? null,
        ]);
    }

    /** @return array{0: ?PayableOrder, 1: ?string} */
    private static function failedSession(Tenant $tenant, array $session): array
    {
        $orderId = $session['metadata']['hub_order_id'] ?? $session['client_reference_id'] ?? null;

        if (! is_string($orderId) || ! ctype_digit($orderId)) {
            return [null, null];
        }

        return self::markFailed($tenant, (int) $orderId, $session['payment_intent'] ?? null,
            PaymentRecorder::customerFields($session) + ['failure_reason' => 'La banca o la finanziaria non ha confermato il pagamento.']);
    }

    /** @return array{0: ?PayableOrder, 1: ?string} */
    private static function markFailed(Tenant $tenant, int $orderId, mixed $intentId, array $fields): array
    {
        return DB::transaction(function () use ($tenant, $orderId, $intentId, $fields) {
            $order = PayableOrder::query()->where('tenant_id', $tenant->id)->whereKey($orderId)->lockForUpdate()->first();

            if (! $order || $order->isProtected() || in_array($order->status, ['paid', 'expired'], true)) {
                return [$order, null];
            }

            $previous = $order->failed_at;

            $order->fill(array_filter($fields, fn ($v) => is_string($v) && $v !== '') + [
                'status' => 'failed',
                'failed_at' => now(),
                'stripe_payment_intent_id' => is_string($intentId) ? $intentId : $order->stripe_payment_intent_id,
            ]);
            $order->failed_attempts = (int) $order->failed_attempts + 1;
            $order->save();

            $quiet = $previous && $previous->gt(now()->subMinutes(self::FAILURE_EMAIL_GAP_MINUTES));

            return [$order, $quiet ? null : 'failed'];
        });
    }

    /** @return array{0: ?PayableOrder, 1: ?string} */
    private static function expiredSession(Tenant $tenant, array $session): array
    {
        if (($session['payment_status'] ?? null) === 'paid') {
            return [null, null];
        }

        $orderId = $session['metadata']['hub_order_id'] ?? $session['client_reference_id'] ?? null;

        if (is_string($orderId) && ctype_digit($orderId)) {
            return DB::transaction(function () use ($tenant, $orderId, $session) {
                $order = PayableOrder::query()->where('tenant_id', $tenant->id)->whereKey((int) $orderId)->lockForUpdate()->first();

                if (! $order || $order->isProtected() || in_array($order->status, ['paid', 'expired'], true)) {
                    return [$order, null];
                }

                $order->fill(PaymentRecorder::customerFields($session) + ['status' => 'expired', 'expired_at' => now()]);
                $order->save();

                return [$order, 'expired'];
            });
        }

        if (! is_string($session['payment_link'] ?? null)) {
            return [null, null];
        }

        // Link di pagamento (preventivo, servizio, prodotto): Stripe apre una cassa a ogni visita, quindi si registra
        // solo chi ha lasciato i suoi dati o ha provato a pagare.
        $customer = PaymentRecorder::customerFields($session);

        if (! $customer && empty($session['payment_intent'])) {
            return [null, null];
        }

        return DB::transaction(function () use ($tenant, $session, $customer) {
            $service = PayableService::query()
                ->where('tenant_id', $tenant->id)
                ->whereIn('type', ['quote', 'service', 'product'])
                ->where('stripe_payment_link_id', $session['payment_link'])
                ->first();

            if (! $service || PayableOrder::query()->where('stripe_session_id', $session['id'] ?? '')->exists()) {
                return [null, null];
            }

            $order = PayableOrder::create($customer + [
                'tenant_id' => $tenant->id,
                'channel' => ($session['client_reference_id'] ?? null) === TenantCommission::CHANNEL ? TenantCommission::CHANNEL : 'site',
                'status' => 'expired',
                'expired_at' => now(),
                'stripe_session_id' => $session['id'] ?? null,
                'stripe_payment_intent_id' => is_string($session['payment_intent'] ?? null) ? $session['payment_intent'] : null,
                'items' => [[
                    'id' => $service->id,
                    'type' => $service->type,
                    'title' => $service->title,
                    'quantity' => 1,
                    'unit_amount_cents' => $service->amount_cents,
                ]],
                'currency' => $service->currency,
                'amount_cents' => is_int($session['amount_total'] ?? null) ? $session['amount_total'] : $service->amount_cents,
            ]);

            return [$order, 'expired'];
        });
    }

    private static function reason(array $error): ?string
    {
        $message = $error['message'] ?? null;
        $code = $error['decline_code'] ?? $error['code'] ?? null;

        $text = trim(implode(' · ', array_filter([is_string($message) ? $message : null, is_string($code) ? '('.$code.')' : null])));

        return $text !== '' ? mb_substr($text, 0, 500) : null;
    }

    private static function notify(Tenant $tenant, PayableOrder $order, string $kind): void
    {
        $order->forceFill(['problem_notified_at' => now()])->save();

        $notification = new PaymentProblemNotification($tenant, $order, $kind);

        try {
            if ($tenant->users->isNotEmpty()) {
                Notification::send($tenant->users, $notification);
            } elseif ($monitor = config('mail.leads_monitor_email')) {
                Notification::route('mail', $monitor)->notify($notification);
            }
        } catch (Throwable $e) {
            Log::warning('Email pagamento non riuscito non inviata', ['tenant' => $tenant->slug, 'order' => $order->id, 'message' => $e->getMessage()]);
        }
    }
}
