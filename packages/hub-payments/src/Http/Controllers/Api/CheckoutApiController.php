<?php

namespace M35\HubPayments\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use M35\HubPayments\Models\PayableOrder;
use M35\HubPayments\Models\PayableService;
use M35\HubPayments\Services\StripePaymentLinkService;
use M35\HubPayments\Support\PaymentRecorder;
use M35\HubPayments\Support\TenantReturnHosts;
use M35\HubPayments\Support\TenantStripeConfig;
use RuntimeException;

/** Cassa del carrello: il sito del cliente manda solo id e quantità, i prezzi li decide l'hub. */
class CheckoutApiController extends Controller
{
    public function store(Request $request, string $tenantSlug): JsonResponse
    {
        $tenant = Tenant::where('slug', $tenantSlug)->firstOrFail();

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'success_url' => ['required', 'url', 'max:2000'],
            'cancel_url' => ['required', 'url', 'max:2000'],
            'customer_email' => ['nullable', 'email', 'max:190'],
        ]);

        foreach (['success_url', 'cancel_url'] as $field) {
            if (! TenantReturnHosts::allows($tenant, $data[$field])) {
                return response()->json([
                    'message' => 'Indirizzo di ritorno non consentito per questa attività.',
                    'errors' => [$field => ['Dominio non consentito.']],
                ], 422);
            }
        }

        // Stessa voce ripetuta: somma le quantità.
        $quantities = [];
        foreach ($data['items'] as $row) {
            $quantities[(int) $row['id']] = ($quantities[(int) $row['id']] ?? 0) + (int) $row['quantity'];
        }

        return self::open($tenant, $quantities, $data['success_url'], $data['cancel_url'], $data['customer_email'] ?? null);
    }

    /**
     * Apre la cassa di Stripe per un carrello del tenant (prezzi decisi dall'hub) e registra l'ordine in attesa.
     *
     * @param  array<int, int>  $quantities  id voce => quantità
     */
    public static function open(Tenant $tenant, array $quantities, string $successUrl, string $cancelUrl, ?string $email): JsonResponse
    {
        $data = ['success_url' => $successUrl, 'cancel_url' => $cancelUrl, 'customer_email' => $email];

        $services = PayableService::query()
            ->where('tenant_id', $tenant->id)
            ->whereIn('id', array_keys($quantities))
            ->whereIn('type', ['service', 'product'])
            ->where('status', 'active')
            ->where('published_to_site', true)
            ->whereNotNull('stripe_price_id')
            ->get()
            ->keyBy('id');

        $missing = array_values(array_diff(array_keys($quantities), $services->keys()->all()));

        if ($missing) {
            return response()->json([
                'message' => 'Alcune voci non sono disponibili.',
                'errors' => ['items' => ['Voci non valide o non pubblicate: '.implode(', ', $missing)]],
            ], 422);
        }

        if ($services->pluck('currency')->unique()->count() > 1) {
            return response()->json(['message' => 'Il carrello contiene valute diverse.'], 422);
        }

        $secretKey = TenantStripeConfig::secretKey($tenant);

        if (! $secretKey) {
            return response()->json(['message' => 'Pagamenti non attivi per questa attività.'], 409);
        }

        $snapshot = [];
        $total = 0;
        $fields = [];
        $i = 0;

        foreach ($quantities as $id => $quantity) {
            $service = $services[$id];
            $snapshot[] = [
                'id' => $service->id,
                'type' => $service->type,
                'title' => $service->title,
                'quantity' => $quantity,
                'unit_amount_cents' => $service->amount_cents,
            ];
            $total += $service->amount_cents * $quantity;
            $fields["line_items[$i][price]"] = $service->stripe_price_id;
            $fields["line_items[$i][quantity]"] = $quantity;
            $i++;
        }

        $order = PayableOrder::create([
            'tenant_id' => $tenant->id,
            'channel' => 'site',
            'status' => 'pending',
            'items' => $snapshot,
            'currency' => $services->first()->currency,
            'amount_cents' => $total,
            'customer_email' => $data['customer_email'] ?? null,
        ]);

        $fields += [
            'mode' => 'payment',
            // Al ritorno il sito riceve il codice della sessione e chiede all'hub se il pagamento è davvero arrivato
            // (con Klarna, Scalapay e simili il cliente può tornare senza aver finito).
            'success_url' => self::withSessionId($data['success_url']),
            'cancel_url' => $data['cancel_url'],
            // Il telefono serve per ritiro o prenotazione in salone (nessuna spedizione).
            'phone_number_collection[enabled]' => 'true',
            'client_reference_id' => (string) $order->id,
            'metadata[hub_order_id]' => (string) $order->id,
            'metadata[hub_tenant]' => $tenant->slug,
            'payment_intent_data[metadata][hub_order_id]' => (string) $order->id,
        ];

        if (! empty($data['customer_email'])) {
            $fields['customer_email'] = $data['customer_email'];
        }

        try {
            $session = (new StripePaymentLinkService($secretKey))->createCheckoutSession($fields);
        } catch (RuntimeException $e) {
            $order->delete();
            Log::warning('Checkout carrello fallito', ['tenant' => $tenant->slug, 'message' => $e->getMessage()]);

            return response()->json(['message' => 'Non riesco ad aprire la cassa in questo momento. Riprova.'], 502);
        }

        $host = strtolower((string) parse_url($session['url'], PHP_URL_HOST));

        if ($host !== 'stripe.com' && ! str_ends_with($host, '.stripe.com')) {
            $order->delete();

            return response()->json(['message' => 'Risposta di pagamento non valida.'], 502);
        }

        $order->update(['stripe_session_id' => $session['id'], 'checkout_url' => $session['url']]);

        return response()->json(['id' => $session['id'], 'url' => $session['url']], 201);
    }

    /**
     * Esito di un pagamento del carrello, per la pagina di ritorno del sito.
     * status: paid (incassato), processing (in attesa di conferma della banca), unpaid (non concluso), expired (cassa scaduta).
     */
    /**
     * Esito del pagamento per la pagina di ritorno del sito, letto da Stripe con la chiave dell'attività
     * (anche per i link di pagamento, che non hanno un ordine finché Stripe non avvisa).
     * paid | processing (la banca o la finanziaria deve ancora confermare) | unpaid | expired, con i dettagli di Stripe.
     */
    public function show(string $tenantSlug, string $sessionId): JsonResponse
    {
        $tenant = Tenant::where('slug', $tenantSlug)->firstOrFail();

        $order = PayableOrder::query()
            ->where('tenant_id', $tenant->id)
            ->where('channel', 'site')
            ->where('stripe_session_id', $sessionId)
            ->first();

        if ($order?->status === 'paid' && $order->receipt_url) {
            return response()->json(self::result('paid', $order, null));
        }

        $secretKey = TenantStripeConfig::secretKey($tenant);

        if (! $secretKey) {
            abort_unless($order, 404);

            return response()->json(['message' => 'Non riesco a leggere lo stato del pagamento.', 'status' => 'unknown'], 502);
        }

        try {
            $session = (new StripePaymentLinkService($secretKey))->retrieve('/v1/checkout/sessions/'.$sessionId, [
                'expand' => ['payment_intent.latest_charge', 'payment_intent.payment_method'],
            ]);
        } catch (RuntimeException $e) {
            if (! $order && str_contains($e->getMessage(), 'No such checkout')) {
                abort(404);
            }

            Log::warning('Stato del pagamento non leggibile', ['tenant' => $tenant->slug, 'session' => $sessionId, 'message' => $e->getMessage()]);

            return $order?->status === 'paid'
                ? response()->json(self::result('paid', $order, null))
                : response()->json(['message' => 'Non riesco a leggere lo stato del pagamento.', 'status' => 'unknown'], 502);
        }

        $intent = is_array($session['payment_intent'] ?? null) ? $session['payment_intent'] : [];

        $status = match (true) {
            $order?->status === 'paid', in_array($session['payment_status'] ?? null, ['paid', 'no_payment_required'], true) => 'paid',
            ($session['status'] ?? null) === 'complete', in_array($intent['status'] ?? null, ['processing', 'requires_capture'], true) => 'processing',
            ($session['status'] ?? null) === 'expired' => 'expired',
            default => 'unpaid',
        };

        // Il cliente è tornato prima dell'avviso di Stripe: si registra subito (stessi passaggi del webhook, email una volta sola).
        if ($status === 'paid' && $order?->status !== 'paid') {
            try {
                $order = PaymentRecorder::record($tenant, $session) ?? $order;
            } catch (\Throwable $e) {
                Log::warning('Pagamento non registrato al ritorno', ['tenant' => $tenant->slug, 'session' => $sessionId, 'message' => $e->getMessage()]);
            }
        }

        return response()->json(self::result($status, $order, $session));
    }

    /** @return array<string, mixed> esito con i dettagli di Stripe per la pagina di ritorno */
    private static function result(string $status, ?PayableOrder $order, ?array $session): array
    {
        $intent = is_array($session['payment_intent'] ?? null) ? $session['payment_intent'] : [];
        $charge = is_array($intent['latest_charge'] ?? null) ? $intent['latest_charge'] : [];
        $error = is_array($intent['last_payment_error'] ?? null) ? $intent['last_payment_error'] : [];
        $method = $charge['payment_method_details']['type'] ?? ($intent['payment_method']['type'] ?? null) ?? ($error['payment_method']['type'] ?? null) ?? $order?->payment_method_type;
        $link = is_string($session['payment_link'] ?? null) && $status !== 'paid'
            ? PayableService::query()->where('stripe_payment_link_id', $session['payment_link'])->where('status', 'active')->value('payment_url')
            : null;

        $receipt = $order?->receipt_url ?: ($charge['receipt_url'] ?? null);

        if ($order && $status === 'paid' && $receipt && ! $order->receipt_url) {
            $order->forceFill(['receipt_url' => $receipt, 'payment_method_type' => $order->payment_method_type ?: $method])->save();
        }

        return [
            'status' => $status,
            'order_id' => $order?->id,
            'amount_cents' => (int) ($session['amount_total'] ?? $order?->amount_cents ?? 0),
            'currency' => $session['currency'] ?? $order?->currency ?? 'eur',
            'items' => array_map(fn ($i) => ['title' => $i['title'] ?? 'Voce', 'quantity' => (int) ($i['quantity'] ?? 1)], (array) ($order?->items ?? [])),
            'payment_method' => $method ? (PayableOrder::METHODS[$method] ?? ucfirst(str_replace('_', ' ', $method))) : null,
            'receipt_url' => $status === 'paid' ? $receipt : null,
            'failure_reason' => $status !== 'paid' && $error ? trim(($error['message'] ?? '').(isset($error['decline_code']) ? ' ('.$error['decline_code'].')' : '')) : null,
            'customer_email' => $session['customer_details']['email'] ?? $order?->customer_email,
            'retry_url' => $link,
        ];
    }

    public static function withSessionId(string $url): string
    {
        if (str_contains($url, '{CHECKOUT_SESSION_ID}')) {
            return $url;
        }

        [$base, $fragment] = array_pad(explode('#', $url, 2), 2, null);

        return $base.(str_contains($base, '?') ? '&' : '?').'session_id={CHECKOUT_SESSION_ID}'.($fragment !== null ? '#'.$fragment : '');
    }
}
