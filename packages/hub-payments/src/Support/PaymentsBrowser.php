<?php

namespace M35\HubPayments\Support;

use App\Models\Tenant;
use Illuminate\Support\Collection;
use M35\HubPayments\Models\PayableOrder;
use M35\HubPayments\Models\StripeCustomer;
use M35\HubPayments\Models\StripePayout;

/** Pagamenti, clienti e bonifici di un'attività: stesse regole per la pagina dell'hub e per l'area titolari del sito. */
class PaymentsBrowser
{
    public const FILTERS = ['problems', 'paid', 'failed', 'expired', 'pending', 'refunded'];

    public static function orders(Tenant $tenant, ?string $outcome = null, ?string $search = null)
    {
        $query = PayableOrder::query()->where('tenant_id', $tenant->id)
            ->outcome(in_array($outcome, self::FILTERS, true) ? $outcome : null);

        if ($search = trim((string) $search)) {
            $like = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($search, $like) {
                $q->whereRaw('lower(customer_email) like ?', [$like])
                    ->orWhereRaw('lower(customer_name) like ?', [$like])
                    ->orWhere('customer_phone', 'like', '%'.$search.'%')
                    ->orWhereRaw('lower(items) like ?', [$like]);

                if (ctype_digit($search)) {
                    $q->orWhere('id', (int) $search);
                }
            });
        }

        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    /** @return array<string, int> */
    public static function counts(Tenant $tenant): array
    {
        $counts = [];

        foreach (self::FILTERS as $filter) {
            $counts[$filter] = PayableOrder::query()->where('tenant_id', $tenant->id)->outcome($filter)->count();
        }

        $counts['all'] = PayableOrder::query()->where('tenant_id', $tenant->id)->count();

        return $counts;
    }

    /** @return array<string, mixed> incassi, commissioni Stripe, rimborsi e problemi aperti */
    public static function summary(Tenant $tenant, bool $withFees = true): array
    {
        $paid = fn () => PayableOrder::query()->where('tenant_id', $tenant->id)->where('status', 'paid');
        $period = fn ($query, $from, $to = null) => $query->where('paid_at', '>=', $from)->when($to, fn ($q) => $q->where('paid_at', '<', $to));
        $block = fn ($query) => [
            'count' => (clone $query)->count(),
            'paid_cents' => (int) (clone $query)->sum('amount_cents'),
            'fee_cents' => $withFees ? (int) (clone $query)->sum('stripe_fee_cents') : null,
            'refunded_cents' => $withFees ? (int) (clone $query)->sum('refunded_cents') : null,
        ];

        $payout = StripePayout::query()->where('tenant_id', $tenant->id)->latest('stripe_created_at')->first();

        return [
            'this_month' => $block($period($paid(), now()->startOfMonth())),
            'last_month' => $block($period($paid(), now()->subMonthNoOverflow()->startOfMonth(), now()->startOfMonth())),
            'this_year' => $block($period($paid(), now()->startOfYear())),
            'all_time' => $block($paid()),
            'problems_open' => PayableOrder::query()->where('tenant_id', $tenant->id)->outcome('problems')->count(),
            'problems_open_cents' => (int) PayableOrder::query()->where('tenant_id', $tenant->id)->outcome('problems')->sum('amount_cents'),
            'last_payout' => $payout ? self::payout($payout) : null,
            'synced_at' => $tenant->settings['stripe']['synced_at'] ?? null,
        ];
    }

    /** @return Collection<int, array<string, mixed>> un cliente per email (ordini dell'hub + clienti del conto Stripe) */
    public static function customers(Tenant $tenant, ?string $search = null): Collection
    {
        $people = [];

        $orders = PayableOrder::query()->where('tenant_id', $tenant->id)->whereNotNull('customer_email')
            ->orderBy('created_at')->get(['id', 'status', 'refunded_at', 'created_at', 'paid_at', 'amount_cents', 'refunded_cents', 'customer_email', 'customer_name', 'customer_phone', 'resolved_at', 'stripe_customer_id']);

        foreach ($orders as $order) {
            $key = mb_strtolower(trim($order->customer_email));
            $person = $people[$key] ?? ['email' => $key, 'name' => null, 'phone' => null, 'orders' => 0, 'paid_count' => 0, 'paid_cents' => 0,
                'refunded_cents' => 0, 'problems' => 0, 'first_at' => $order->created_at?->toIso8601String(), 'last_at' => null, 'stripe_customer_id' => null];

            $person['name'] = $order->customer_name ?: $person['name'];
            $person['phone'] = $order->customer_phone ?: $person['phone'];
            $person['stripe_customer_id'] = $order->stripe_customer_id ?: $person['stripe_customer_id'];
            $person['orders']++;
            $person['last_at'] = $order->created_at?->toIso8601String();
            $person['refunded_cents'] += (int) $order->refunded_cents;

            if ($order->status === 'paid') {
                $person['paid_count']++;
                $person['paid_cents'] += $order->amount_cents;
            } elseif ($order->needsAttention()) {
                $person['problems']++;
            }

            $people[$key] = $person;
        }

        foreach (StripeCustomer::query()->where('tenant_id', $tenant->id)->get() as $customer) {
            $key = $customer->email ? mb_strtolower($customer->email) : 'stripe:'.$customer->stripe_customer_id;
            $person = $people[$key] ?? ['email' => $customer->email, 'name' => null, 'phone' => null, 'orders' => 0, 'paid_count' => 0, 'paid_cents' => 0,
                'refunded_cents' => 0, 'problems' => 0, 'first_at' => $customer->stripe_created_at?->toIso8601String(), 'last_at' => $customer->stripe_created_at?->toIso8601String(), 'stripe_customer_id' => null];

            $person['name'] = $person['name'] ?: $customer->name;
            $person['phone'] = $person['phone'] ?: $customer->phone;
            $person['stripe_customer_id'] = $person['stripe_customer_id'] ?: $customer->stripe_customer_id;
            $people[$key] = $person;
        }

        $list = collect($people)->values();

        if ($search = mb_strtolower(trim((string) $search))) {
            $list = $list->filter(fn ($p) => str_contains(mb_strtolower(implode(' ', [$p['email'], $p['name'], $p['phone']])), $search))->values();
        }

        return $list->sortByDesc('last_at')->values();
    }

    /** @return array<string, mixed> */
    public static function present(PayableOrder $order): array
    {
        $outcome = $order->outcome();

        return [
            'id' => $order->id,
            'status' => $outcome,
            'status_label' => PayableOrder::OUTCOMES[$outcome],
            'source' => $order->source ?: 'hub',
            'channel' => $order->channel,
            'items' => array_map(fn ($item) => [
                'title' => $item['title'] ?? 'Voce',
                'quantity' => (int) ($item['quantity'] ?? 1),
                'unit_amount_cents' => (int) ($item['unit_amount_cents'] ?? 0),
            ], (array) $order->items),
            'amount_cents' => $order->amount_cents,
            'currency' => $order->currency,
            'fee_cents' => $order->stripe_fee_cents !== null ? (int) $order->stripe_fee_cents : null,
            'refunded_cents' => (int) $order->refunded_cents,
            'customer' => ['name' => $order->customer_name, 'email' => $order->customer_email, 'phone' => $order->customer_phone],
            'payment_method_type' => $order->payment_method_type,
            'payment_method_label' => $order->methodLabel(),
            'failure_reason' => $order->failure_reason,
            'failed_attempts' => (int) $order->failed_attempts,
            'receipt_url' => $order->receipt_url,
            'stripe_url' => $order->stripe_payment_intent_id ? 'https://dashboard.stripe.com/payments/'.$order->stripe_payment_intent_id
                : ($order->stripe_session_id ? 'https://dashboard.stripe.com/search?query='.$order->stripe_session_id : null),
            'created_at' => $order->created_at?->toIso8601String(),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'failed_at' => $order->failed_at?->toIso8601String(),
            'expired_at' => $order->expired_at?->toIso8601String(),
            'refunded_at' => $order->refunded_at?->toIso8601String(),
            'resolved_at' => $order->resolved_at?->toIso8601String(),
            'staff_note' => $order->staff_note,
            'needs_attention' => $order->needsAttention(),
            'can_send_link' => in_array($outcome, ['pending', 'failed', 'expired'], true) && $order->amount_cents > 0 && ! $order->isProtected(),
        ];
    }

    /** @return array<string, mixed> */
    public static function payout(StripePayout $payout): array
    {
        return [
            'id' => $payout->stripe_payout_id,
            'amount_cents' => $payout->amount_cents,
            'currency' => $payout->currency,
            'status' => $payout->status,
            'status_label' => StripePayout::STATUSES[$payout->status] ?? $payout->status,
            'arrival_date' => $payout->arrival_date?->toDateString(),
            'created_at' => $payout->stripe_created_at?->toIso8601String(),
            'failure_message' => $payout->failure_message,
        ];
    }
}
