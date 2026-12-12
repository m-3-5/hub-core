<?php

namespace M35\HubPayments\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use M35\HubPayments\Models\PayableOrder;
use M35\HubPayments\Models\StripePayout;
use M35\HubPayments\Services\StripePaymentLinkService;
use M35\HubPayments\Support\PaymentRetry;
use M35\HubPayments\Support\PaymentsAccess;
use M35\HubPayments\Support\PaymentsBrowser;
use M35\HubPayments\Support\StripeHistory;
use M35\HubPayments\Support\TenantReturnHosts;
use M35\HubPayments\Support\TenantStripeConfig;
use Throwable;

/**
 * Pagamenti, clienti e bonifici per l'area titolari del sito dell'attività (chiamate firmate dal server del sito,
 * che controlla da sé che chi guarda sia un titolare). Include i comandi per sistemare: controllo su Stripe,
 * nuovo link di pagamento, nota e «risolto», aggiornamento da Stripe.
 */
class StaffPaymentsApiController extends Controller
{
    public function summary(string $tenantSlug): JsonResponse
    {
        $tenant = $this->tenant($tenantSlug);
        $balance = null;

        if (! PaymentsAccess::allows($tenant, 'riepilogo')) {
            return response()->json(['sections' => PaymentsAccess::sections($tenant), 'counts' => PaymentsAccess::allows($tenant, 'pagamenti') ? PaymentsBrowser::counts($tenant) : null]);
        }

        if ($key = TenantStripeConfig::secretKey($tenant)) {
            try {
                $raw = (new StripePaymentLinkService($key))->retrieve('/v1/balance');
                $sum = fn (string $kind) => array_sum(array_map(fn ($b) => ($b['currency'] ?? 'eur') === 'eur' ? (int) $b['amount'] : 0, $raw[$kind] ?? []));
                $balance = ['available_cents' => $sum('available'), 'pending_cents' => $sum('pending')];
            } catch (Throwable $e) {
                Log::info('Saldo Stripe non disponibile', ['tenant' => $tenant->slug, 'message' => $e->getMessage()]);
            }
        }

        return response()->json(PaymentsBrowser::summary($tenant, PaymentsAccess::allows($tenant, 'commissioni'))
            + ['counts' => PaymentsBrowser::counts($tenant), 'balance' => $balance, 'sections' => PaymentsAccess::sections($tenant)]);
    }

    public function orders(Request $request, string $tenantSlug): JsonResponse
    {
        $tenant = $this->tenant($tenantSlug);
        $this->allow($tenant, 'pagamenti');
        $page = PaymentsBrowser::orders($tenant, $request->query('esito'), $request->query('q'))->paginate(30);

        return response()->json([
            'orders' => collect($page->items())->map(fn (PayableOrder $o) => $this->show($tenant, $o))->values(),
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
        ]);
    }

    public function order(string $tenantSlug, int $orderId): JsonResponse
    {
        $tenant = $this->tenant($tenantSlug);
        $this->allow($tenant, 'pagamenti');

        return response()->json(['order' => $this->show($tenant, $this->find($tenant, $orderId))]);
    }

    /** «Controlla su Stripe»: rilegge l'ordine dal conto Stripe (esito, cliente, ricevuta, commissione, rimborso). */
    public function sync(string $tenantSlug, int $orderId): JsonResponse
    {
        $tenant = $this->tenant($tenantSlug);
        $this->allow($tenant, 'azioni');
        $order = $this->find($tenant, $orderId);
        $history = StripeHistory::for($tenant) ?? abort(409, 'Stripe non collegato.');

        try {
            $order = $history->order($order);
        } catch (Throwable $e) {
            return response()->json(['message' => 'Stripe non risponde: '.$e->getMessage()], 502);
        }

        return response()->json(['order' => $this->show($tenant, $order)]);
    }

    /** Nuovo link di pagamento (24 ore) da mandare al cliente. */
    public function link(Request $request, string $tenantSlug, int $orderId): JsonResponse
    {
        $tenant = $this->tenant($tenantSlug);
        $this->allow($tenant, 'azioni');
        $order = $this->find($tenant, $orderId);
        $data = $request->validate(['success_url' => ['required', 'url', 'max:2000'], 'cancel_url' => ['required', 'url', 'max:2000']]);

        foreach (['success_url', 'cancel_url'] as $field) {
            if (! TenantReturnHosts::allows($tenant, $data[$field])) {
                return response()->json(['message' => 'Indirizzo di ritorno non consentito per questa attività.'], 422);
            }
        }

        if (! PaymentsBrowser::present($order)['can_send_link']) {
            return response()->json(['message' => 'Questo ordine è già pagato o non si può ripagare.'], 409);
        }

        try {
            $new = PaymentRetry::freshCheckout($tenant, $order, $data['success_url'], $data['cancel_url']);
        } catch (Throwable $e) {
            Log::warning('Nuovo link di pagamento non creato', ['tenant' => $tenant->slug, 'order' => $order->id, 'message' => $e->getMessage()]);

            return response()->json(['message' => 'Stripe non ha creato il link: '.$e->getMessage()], 502);
        }

        return response()->json(['url' => $new->checkout_url, 'order_id' => $new->id], 201);
    }

    public function note(Request $request, string $tenantSlug, int $orderId): JsonResponse
    {
        $tenant = $this->tenant($tenantSlug);
        $this->allow($tenant, 'azioni');
        $order = $this->find($tenant, $orderId);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000'], 'resolved' => ['nullable', 'boolean']]);

        if (array_key_exists('note', $data)) {
            $order->staff_note = $data['note'] ?: null;
        }

        if (array_key_exists('resolved', $data) && $data['resolved'] !== null) {
            $order->resolved_at = $data['resolved'] ? ($order->resolved_at ?? now()) : null;
        }

        $order->save();

        return response()->json(['order' => $this->show($tenant, $order)]);
    }

    public function customers(Request $request, string $tenantSlug): JsonResponse
    {
        $tenant = $this->tenant($tenantSlug);
        $this->allow($tenant, 'clienti');
        $list = PaymentsBrowser::customers($tenant, $request->query('q'));
        $page = max(1, (int) $request->query('page', 1));

        return response()->json([
            'customers' => $list->forPage($page, 50)->values(),
            'page' => $page,
            'last_page' => max(1, (int) ceil($list->count() / 50)),
            'total' => $list->count(),
        ]);
    }

    public function customer(Request $request, string $tenantSlug): JsonResponse
    {
        $tenant = $this->tenant($tenantSlug);
        $this->allow($tenant, 'clienti');
        $email = mb_strtolower(trim($request->validate(['email' => ['required', 'email', 'max:190']])['email']));

        $person = PaymentsBrowser::customers($tenant)->firstWhere('email', $email) ?? abort(404);
        $orders = PayableOrder::query()->where('tenant_id', $tenant->id)->whereRaw('lower(customer_email) = ?', [$email])
            ->orderByDesc('created_at')->limit(200)->get()->map(fn ($o) => $this->show($tenant, $o))->values();

        return response()->json(['customer' => $person, 'orders' => $orders]);
    }

    public function payouts(string $tenantSlug): JsonResponse
    {
        $tenant = $this->tenant($tenantSlug);
        $this->allow($tenant, 'bonifici');

        return response()->json(['payouts' => StripePayout::query()->where('tenant_id', $tenant->id)
            ->orderByDesc('stripe_created_at')->limit(200)->get()->map(fn ($p) => PaymentsBrowser::payout($p))->values()]);
    }

    /** «Aggiorna da Stripe»: rilegge gli ultimi giorni (email solo per i problemi dei 3 giorni più recenti). */
    public function refresh(Request $request, string $tenantSlug): JsonResponse
    {
        $tenant = $this->tenant($tenantSlug);
        $this->allow($tenant, 'azioni');
        $days = (int) ($request->validate(['days' => ['nullable', 'integer', 'min:1', 'max:90']])['days'] ?? 7);
        $history = StripeHistory::for($tenant, notify: $days <= 3) ?? abort(409, 'Stripe non collegato.');

        try {
            $stats = $history->run(now()->subDays($days));
        } catch (Throwable $e) {
            return response()->json(['message' => 'Stripe non risponde: '.$e->getMessage()], 502);
        }

        return response()->json(['stats' => $stats]);
    }

    /** Le sezioni spente dal super admin per questa attività rispondono 403. */
    private function allow(Tenant $tenant, string $section): void
    {
        abort_unless(PaymentsAccess::allows($tenant, $section), 403, 'Sezione non attiva per questa attività.');
    }

    private function tenant(string $slug): Tenant
    {
        return Tenant::where('slug', $slug)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function show(Tenant $tenant, PayableOrder $order): array
    {
        $data = PaymentsBrowser::present($order);

        if (! PaymentsAccess::allows($tenant, 'commissioni')) {
            $data['fee_cents'] = null;
        }

        if (! PaymentsAccess::allows($tenant, 'azioni')) {
            $data['can_send_link'] = false;
        }

        return $data;
    }

    private function find(Tenant $tenant, int $orderId): PayableOrder
    {
        return PayableOrder::query()->where('tenant_id', $tenant->id)->whereKey($orderId)->firstOrFail();
    }
}
