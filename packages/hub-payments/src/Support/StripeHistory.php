<?php

namespace M35\HubPayments\Support;

use App\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use M35\HubPayments\Models\PayableOrder;
use M35\HubPayments\Models\PayableService;
use M35\HubPayments\Models\StripeCustomer;
use M35\HubPayments\Models\StripePayout;
use M35\HubPayments\Services\StripePaymentLinkService;
use RuntimeException;
use Throwable;

/**
 * Allinea l'hub al conto Stripe dell'attività: casse (pagate, scadute), pagamenti (riusciti, rifiutati, rimborsati,
 * con commissioni e ricevute), clienti e bonifici in banca. Serve per lo storico (prima che l'hub registrasse tutto)
 * e ogni notte per recuperare un avviso di Stripe andato perso. Non crea mai doppioni.
 *
 * Con $notify (solo per gli ultimi giorni) un pagamento o un problema recuperato manda le stesse email dei webhook;
 * l'import dello storico è silenzioso.
 */
class StripeHistory
{
    /** @var array<string, int> */
    public array $stats = ['casse' => 0, 'pagamenti' => 0, 'nuovi' => 0, 'aggiornati' => 0, 'clienti' => 0, 'bonifici' => 0];

    public function __construct(
        private readonly Tenant $tenant,
        private readonly StripePaymentLinkService $stripe,
        private readonly bool $notify = false,
    ) {}

    public static function for(Tenant $tenant, bool $notify = false): ?self
    {
        $key = TenantStripeConfig::secretKey($tenant);

        return $key ? new self($tenant, new StripePaymentLinkService($key), $notify) : null;
    }

    /** @return array<string, int> */
    public function run(?Carbon $since = null): array
    {
        $range = $since ? ['created' => ['gte' => $since->getTimestamp()]] : [];

        foreach ($this->stripe->each('/v1/checkout/sessions', $range) as $session) {
            $this->guard(fn () => $this->session($session), $session['id'] ?? '?');
        }

        $expand = ['expand' => ['data.latest_charge.balance_transaction', 'data.customer']];

        foreach ($this->stripe->each('/v1/payment_intents', $range + $expand) as $intent) {
            $this->guard(fn () => $this->intent($intent), $intent['id'] ?? '?');
        }

        foreach ($this->stripe->each('/v1/customers', $range) as $customer) {
            $this->customer($customer);
        }

        foreach ($this->stripe->each('/v1/payouts', $range) as $payout) {
            $this->payout($payout);
        }

        $settings = $this->tenant->settings ?? [];
        $settings['stripe']['synced_at'] = now()->toIso8601String();
        $this->tenant->forceFill(['settings' => $settings])->save();

        return $this->stats;
    }

    /** Riallinea un solo ordine (pulsante «Controlla su Stripe»). */
    public function order(PayableOrder $order): PayableOrder
    {
        if ($order->stripe_session_id) {
            $this->session($this->stripe->retrieve('/v1/checkout/sessions/'.$order->stripe_session_id));
        }

        $order->refresh();

        if ($order->stripe_payment_intent_id) {
            $this->intent($this->stripe->retrieve('/v1/payment_intents/'.$order->stripe_payment_intent_id, [
                'expand' => ['latest_charge.balance_transaction', 'customer'],
            ]));
        }

        return $order->refresh();
    }

    /** @param  array<string, mixed>  $session */
    private function session(array $session): void
    {
        $this->stats['casse']++;

        if (($session['mode'] ?? 'payment') !== 'payment' || empty($session['id'])) {
            return;
        }

        $paid = in_array($session['payment_status'] ?? null, ['paid', 'no_payment_required'], true) && ($session['status'] ?? null) === 'complete';
        $expired = ($session['status'] ?? null) === 'expired';

        // Avviso perso negli ultimi giorni: stesse email e stessi passaggi del webhook.
        if ($this->notify && $paid) {
            PaymentRecorder::record($this->tenant, $session);
        } elseif ($this->notify && $expired) {
            PaymentOutcome::record($this->tenant, 'checkout.session.expired', $session);
        }

        $intentId = self::id($session['payment_intent'] ?? null);
        $customer = PaymentRecorder::customerFields($session);
        $order = $this->findBySession($session);

        if ($order?->isProtected()) {
            return;
        }

        if (! $order) {
            // Stripe apre una cassa a ogni visita di un link: si tengono solo pagamenti e tentativi con dati del cliente.
            if (! $paid && ! $customer && ! $intentId) {
                return;
            }

            $order = new PayableOrder([
                'tenant_id' => $this->tenant->id,
                'channel' => ($session['client_reference_id'] ?? null) === TenantCommission::CHANNEL ? TenantCommission::CHANNEL : 'site',
                'source' => 'stripe',
                'status' => 'pending',
                'stripe_session_id' => $session['id'],
                'items' => $this->sessionItems($session),
                'currency' => $session['currency'] ?? 'eur',
                'amount_cents' => (int) ($session['amount_total'] ?? 0),
                'commission_cents' => 0,
            ]);
            $order->created_at = self::time($session['created'] ?? null) ?? now();
        }

        $this->fillMissing($order, $customer + [
            'stripe_session_id' => $session['id'],
            'stripe_payment_intent_id' => $intentId,
            'stripe_customer_id' => self::id($session['customer'] ?? null),
        ]);

        if ($paid && $order->status !== 'paid') {
            $order->status = 'paid';
            $order->paid_at ??= self::time($session['created'] ?? null) ?? now();

            if (is_int($session['amount_total'] ?? null)) {
                $order->amount_cents = $session['amount_total'];
            }
        } elseif ($expired && $order->status === 'pending') {
            $order->status = 'expired';
            $order->expired_at ??= self::time($session['expires_at'] ?? null) ?? now();
        }

        $this->save($order);
    }

    /** @param  array<string, mixed>  $intent */
    private function intent(array $intent): void
    {
        $this->stats['pagamenti']++;

        if (empty($intent['id'])) {
            return;
        }

        $charge = is_array($intent['latest_charge'] ?? null) ? $intent['latest_charge'] : [];
        $error = is_array($intent['last_payment_error'] ?? null) ? $intent['last_payment_error'] : [];
        $errorMethod = is_array($error['payment_method'] ?? null) ? $error['payment_method'] : [];
        $hubId = $intent['metadata']['hub_order_id'] ?? null;
        $status = $intent['status'] ?? null;

        $order = PayableOrder::query()->where('tenant_id', $this->tenant->id)->where('stripe_payment_intent_id', $intent['id'])->first()
            ?? (is_string($hubId) && ctype_digit($hubId) ? PayableOrder::query()->where('tenant_id', $this->tenant->id)->whereKey((int) $hubId)->first() : null);

        if ($order?->isProtected()) {
            return;
        }

        if (! $order) {
            // Pagamenti fatti fuori dalle casse dell'hub (vecchio sito, terminale, fatture): solo riusciti o tentati.
            if ($status !== 'succeeded' && ! $error) {
                return;
            }

            $amount = (int) ($intent['amount'] ?? 0);
            $order = new PayableOrder([
                'tenant_id' => $this->tenant->id,
                'channel' => 'site',
                'source' => 'stripe',
                'status' => 'pending',
                'items' => [['title' => trim((string) ($intent['description'] ?? '')) ?: 'Pagamento con Stripe', 'quantity' => 1, 'unit_amount_cents' => $amount]],
                'currency' => $intent['currency'] ?? 'eur',
                'amount_cents' => $amount,
                'commission_cents' => 0,
            ]);
            $order->created_at = self::time($intent['created'] ?? null) ?? now();
        }

        $billing = $charge['billing_details'] ?? ($errorMethod['billing_details'] ?? []);
        $stripeCustomer = is_array($intent['customer'] ?? null) ? $intent['customer'] : [];

        $this->fillMissing($order, [
            'stripe_payment_intent_id' => $intent['id'],
            'stripe_customer_id' => self::id($intent['customer'] ?? null),
            'customer_email' => $billing['email'] ?? $intent['receipt_email'] ?? $stripeCustomer['email'] ?? null,
            'customer_name' => $billing['name'] ?? $stripeCustomer['name'] ?? ($intent['shipping']['name'] ?? null),
            'customer_phone' => $billing['phone'] ?? $stripeCustomer['phone'] ?? null,
            'payment_method_type' => $charge['payment_method_details']['type'] ?? $errorMethod['type'] ?? null,
            'stripe_charge_id' => $charge['id'] ?? null,
            'receipt_url' => $charge['receipt_url'] ?? null,
        ]);

        if (is_array($charge['balance_transaction'] ?? null) && isset($charge['balance_transaction']['fee'])) {
            $order->stripe_fee_cents = (int) $charge['balance_transaction']['fee'];
        }

        if (($refunded = (int) ($charge['amount_refunded'] ?? 0)) > 0) {
            $order->refunded_cents = $refunded;

            if (! empty($charge['refunded'])) {
                $order->refunded_at ??= now();
            }
        }

        if ($status === 'succeeded' && $order->status !== 'paid') {
            $order->status = 'paid';
            $order->paid_at ??= self::time($charge['created'] ?? $intent['created'] ?? null) ?? now();
        } elseif ($error && $order->status === 'pending') {
            if ($this->notify && $order->exists && $order->source === 'hub') {
                PaymentOutcome::record($this->tenant, 'payment_intent.payment_failed', $intent);
                $order->refresh();
            } else {
                $order->status = 'failed';
                $order->failed_at ??= self::time($intent['created'] ?? null) ?? now();
                $order->failed_attempts = max(1, (int) $order->failed_attempts);
            }
        } elseif ($status === 'canceled' && $order->status === 'pending') {
            $order->status = 'expired';
            $order->expired_at ??= self::time($intent['canceled_at'] ?? null) ?? now();
        }

        if ($error && ! $order->failure_reason && $order->status !== 'paid') {
            $order->failure_reason = self::reason($error);
        }

        $this->save($order);
    }

    /** @param  array<string, mixed>  $customer */
    private function customer(array $customer): void
    {
        if (empty($customer['id']) || ! empty($customer['deleted'])) {
            return;
        }

        StripeCustomer::updateOrCreate(
            ['tenant_id' => $this->tenant->id, 'stripe_customer_id' => $customer['id']],
            [
                'email' => is_string($customer['email'] ?? null) ? mb_strtolower($customer['email']) : null,
                'name' => $customer['name'] ?? null,
                'phone' => $customer['phone'] ?? null,
                'stripe_created_at' => self::time($customer['created'] ?? null),
            ],
        );
        $this->stats['clienti']++;
    }

    /** @param  array<string, mixed>  $payout */
    private function payout(array $payout): void
    {
        if (empty($payout['id'])) {
            return;
        }

        StripePayout::updateOrCreate(
            ['tenant_id' => $this->tenant->id, 'stripe_payout_id' => $payout['id']],
            [
                'amount_cents' => (int) ($payout['amount'] ?? 0),
                'currency' => $payout['currency'] ?? 'eur',
                'status' => (string) ($payout['status'] ?? 'pending'),
                'arrival_date' => self::time($payout['arrival_date'] ?? null)?->toDateString(),
                'description' => $payout['statement_descriptor'] ?? $payout['description'] ?? null,
                'failure_message' => $payout['failure_message'] ?? null,
                'stripe_created_at' => self::time($payout['created'] ?? null),
            ],
        );
        $this->stats['bonifici']++;
    }

    /** @param  array<string, mixed>  $session */
    private function findBySession(array $session): ?PayableOrder
    {
        $hubId = $session['metadata']['hub_order_id'] ?? $session['client_reference_id'] ?? null;
        $query = PayableOrder::query()->where('tenant_id', $this->tenant->id);

        if (is_string($hubId) && ctype_digit($hubId) && ($order = (clone $query)->whereKey((int) $hubId)->first())) {
            return $order;
        }

        return $query->where('stripe_session_id', $session['id'])->first();
    }

    /** @param  array<string, mixed>  $session */
    private function sessionItems(array $session): array
    {
        if (is_string($session['payment_link'] ?? null)) {
            $service = PayableService::query()->where('tenant_id', $this->tenant->id)->where('stripe_payment_link_id', $session['payment_link'])->first();

            if ($service) {
                return [['id' => $service->id, 'type' => $service->type, 'title' => $service->title, 'quantity' => 1, 'unit_amount_cents' => $service->amount_cents]];
            }
        }

        try {
            if ($items = $this->stripe->checkoutLineItems($session['id'])) {
                return $items;
            }
        } catch (RuntimeException) {
            // senza dettaglio degli articoli si registra l'importo
        }

        return [['title' => 'Pagamento con Stripe', 'quantity' => 1, 'unit_amount_cents' => (int) ($session['amount_total'] ?? 0)]];
    }

    /** @param  array<string, mixed>  $values */
    private function fillMissing(PayableOrder $order, array $values): void
    {
        foreach ($values as $field => $value) {
            if (is_string($value) && $value !== '' && blank($order->{$field})) {
                $order->{$field} = $field === 'customer_email' ? mb_strtolower($value) : $value;
            }
        }
    }

    private function save(PayableOrder $order): void
    {
        $new = ! $order->exists;

        if ($new || $order->isDirty()) {
            $order->save();
            $this->stats[$new ? 'nuovi' : 'aggiornati']++;
        }
    }

    private function guard(callable $step, string $id): void
    {
        try {
            $step();
        } catch (Throwable $e) {
            Log::warning('Allineamento Stripe: voce saltata', ['tenant' => $this->tenant->slug, 'id' => $id, 'message' => $e->getMessage()]);
        }
    }

    private static function id(mixed $value): ?string
    {
        return is_string($value) ? $value : (is_array($value) && is_string($value['id'] ?? null) ? $value['id'] : null);
    }

    private static function time(mixed $timestamp): ?Carbon
    {
        return is_int($timestamp) && $timestamp > 0 ? Carbon::createFromTimestamp($timestamp) : null;
    }

    private static function reason(array $error): ?string
    {
        $text = trim(implode(' · ', array_filter([
            is_string($error['message'] ?? null) ? $error['message'] : null,
            is_string($error['decline_code'] ?? $error['code'] ?? null) ? '('.($error['decline_code'] ?? $error['code']).')' : null,
        ])));

        return $text !== '' ? mb_substr($text, 0, 500) : null;
    }
}
