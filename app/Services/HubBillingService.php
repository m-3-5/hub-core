<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class HubBillingService
{
    public function __construct(private readonly string $secretKey) {}

    /**
     * @return array{id: string, url: string}
     */
    public function createCheckoutSession(Tenant $tenant, string $interval, string $tier = 'silver'): array
    {
        $priceId = $this->resolvePriceId($interval, $tier);

        $customerId = $tenant->stripe_customer_id ?? $this->createCustomer($tenant)['id'];

        if (! $tenant->stripe_customer_id) {
            $tenant->forceFill(['stripe_customer_id' => $customerId])->save();
        }

        return $this->post('/v1/checkout/sessions', [
            'mode' => 'subscription',
            'customer' => $customerId,
            'line_items[0][price]' => $priceId,
            'line_items[0][quantity]' => 1,
            'success_url' => route('admin.billing.show', $tenant).'?checkout=success',
            'cancel_url' => route('admin.billing.show', $tenant).'?checkout=cancelled',
            'client_reference_id' => (string) $tenant->id,
            'metadata[tenant_id]' => (string) $tenant->id,
            'metadata[interval]' => $interval,
            'metadata[tier]' => $tier,
            'subscription_data[metadata][tenant_id]' => (string) $tenant->id,
        ]);
    }

    /**
     * Checkout dell'offerta di lancio per un nuovo tenant: 1€ subito (copre anche
     * l'attivazione del modulo scelto) + abbonamento che parte al prezzo pieno solo
     * dopo trial_days giorni (subscription_data[trial_period_days]) — Stripe fattura
     * l'importo one-time subito e rimanda il primo addebito ricorrente a fine trial.
     *
     * @return array{id: string, url: string}
     */
    public function createLaunchOfferCheckoutSession(Tenant $tenant, string $module, bool $existingAccount = false, string $tier = 'silver'): array
    {
        $recurringPriceId = $this->resolvePriceId('month', $tier);
        $launchPriceId = $this->resolveLaunchOfferPriceId();

        $customerId = $tenant->stripe_customer_id ?? $this->createCustomer($tenant)['id'];

        if (! $tenant->stripe_customer_id) {
            $tenant->forceFill(['stripe_customer_id' => $customerId])->save();
        }

        return $this->post('/v1/checkout/sessions', [
            'mode' => 'subscription',
            'customer' => $customerId,
            'line_items[0][price]' => $launchPriceId,
            'line_items[0][quantity]' => 1,
            'line_items[1][price]' => $recurringPriceId,
            'line_items[1][quantity]' => 1,
            'subscription_data[trial_period_days]' => (string) config('services.hub_billing.trial_days', 90),
            'subscription_data[metadata][tenant_id]' => (string) $tenant->id,
            // Cliente già dentro (paga dopo la prima settimana): torna alla sua pagina abbonamento, non alla home.
            'success_url' => $existingAccount ? route('admin.billing.show', $tenant).'?checkout=success' : route('welcome').'?checkout=success',
            'cancel_url' => $existingAccount ? route('admin.billing.show', $tenant).'?checkout=cancelled' : route('welcome').'?checkout=cancelled',
            'client_reference_id' => (string) $tenant->id,
            'metadata[tenant_id]' => (string) $tenant->id,
            'metadata[interval]' => 'month',
            'metadata[tier]' => $tier,
            'metadata[first_module]' => $module,
            'metadata[launch_offer]' => '1',
            'metadata[existing_account]' => $existingAccount ? '1' : '0',
        ]);
    }

    private function resolveLaunchOfferPriceId(): string
    {
        $amountEur = (int) config('services.hub_billing.launch_offer_price_eur', 1);

        $productId = $this->findOrCreateLaunchOfferProduct();

        $prices = $this->get('/v1/prices?product='.$productId.'&active=true&limit=100');

        foreach ($prices['data'] ?? [] as $price) {
            if (($price['unit_amount'] ?? null) === $amountEur * 100
                && empty($price['recurring'])
                && ($price['currency'] ?? null) === 'eur') {
                return $price['id'];
            }
        }

        return $this->post('/v1/prices', [
            'product' => $productId,
            'currency' => 'eur',
            'unit_amount' => $amountEur * 100,
        ])['id'];
    }

    private function findOrCreateLaunchOfferProduct(): string
    {
        $products = $this->get('/v1/products?active=true&limit=100');

        foreach ($products['data'] ?? [] as $product) {
            if (($product['metadata']['app'] ?? null) === 'hub-core-launch-offer') {
                return $product['id'];
            }
        }

        return $this->post('/v1/products', [
            'name' => 'Offerta di lancio Hub M3.5 — attivazione',
            'metadata[app]' => 'hub-core-launch-offer',
        ])['id'];
    }

    /**
     * Trova (o crea al volo) il prezzo Stripe corrispondente all'importo attualmente
     * configurato (HUB_MONTHLY_PRICE_EUR / HUB_ANNUAL_PRICE_EUR) per l'intervallo dato —
     * nessun prodotto/prezzo da creare a mano su Stripe: basta cambiare l'importo in .env.
     */
    private function resolvePriceId(string $interval, string $tier = 'silver'): string
    {
        $tier = in_array($tier, ['silver', 'premium'], true) ? $tier : 'silver';
        $key = $interval === 'year' ? 'annual' : 'monthly';
        $amountEur = (int) config('services.hub_billing.tiers.'.$tier.'.'.$key);

        if ($amountEur <= 0) {
            throw new RuntimeException('Prezzo hub non configurato per l\'intervallo "'.$interval.'".');
        }

        $productId = $this->findOrCreateProduct();

        return $this->findOrCreatePrice($productId, $interval, $amountEur * 100);
    }

    private function findOrCreateProduct(): string
    {
        $products = $this->get('/v1/products?active=true&limit=100');

        foreach ($products['data'] ?? [] as $product) {
            if (($product['metadata']['app'] ?? null) === 'hub-core-subscription') {
                return $product['id'];
            }
        }

        return $this->post('/v1/products', [
            'name' => 'Abbonamento Hub M3.5',
            'metadata[app]' => 'hub-core-subscription',
        ])['id'];
    }

    private function findOrCreatePrice(string $productId, string $interval, int $amountCents): string
    {
        $prices = $this->get('/v1/prices?product='.$productId.'&active=true&limit=100');

        foreach ($prices['data'] ?? [] as $price) {
            if (($price['unit_amount'] ?? null) === $amountCents
                && ($price['recurring']['interval'] ?? null) === $interval
                && ($price['currency'] ?? null) === 'eur') {
                return $price['id'];
            }
        }

        return $this->post('/v1/prices', [
            'product' => $productId,
            'currency' => 'eur',
            'unit_amount' => $amountCents,
            'recurring[interval]' => $interval,
        ])['id'];
    }

    /**
     * Paghi quello che pubblichi: salva la carta (niente addebito adesso). Il primo prelievo arriva dopo un mese.
     *
     * @return array{id: string, url: string}
     */
    public function createCardSetupSession(Tenant $tenant, string $successUrl, string $cancelUrl): array
    {
        $customerId = $tenant->stripe_customer_id ?? $this->createCustomer($tenant)['id'];

        if (! $tenant->stripe_customer_id) {
            $tenant->forceFill(['stripe_customer_id' => $customerId])->save();
        }

        return $this->post('/v1/checkout/sessions', [
            'mode' => 'setup',
            'currency' => 'eur',
            'customer' => $customerId,
            'payment_method_types[0]' => 'card',
            'success_url' => $successUrl.(str_contains($successUrl, '?') ? '&' : '?').'session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $cancelUrl,
            'client_reference_id' => (string) $tenant->id,
            'metadata[tenant_id]' => (string) $tenant->id,
            'metadata[ppu_setup]' => '1',
            'setup_intent_data[metadata][tenant_id]' => (string) $tenant->id,
        ]);
    }

    /**
     * Chiude il salvataggio della carta: la rende predefinita per il cliente (così gli addebiti mensili la usano).
     *
     * @return array{tenant_id: string, customer: string, payment_method: string, brand: ?string, last4: ?string}|null
     */
    public function finishCardSetup(string $sessionId): ?array
    {
        $session = $this->get('/v1/checkout/sessions/'.rawurlencode($sessionId).'?expand[]=setup_intent.payment_method');
        $intent = $session['setup_intent'] ?? null;
        $pm = is_array($intent) ? ($intent['payment_method'] ?? null) : null;

        if (($session['mode'] ?? null) !== 'setup' || ($session['status'] ?? null) !== 'complete'
            || ! is_array($intent) || ($intent['status'] ?? null) !== 'succeeded' || ! is_array($pm) || empty($session['customer'])) {
            return null;
        }

        $this->post('/v1/customers/'.$session['customer'], ['invoice_settings[default_payment_method]' => $pm['id']]);

        return [
            'tenant_id' => (string) ($session['metadata']['tenant_id'] ?? ''),
            'customer' => (string) $session['customer'],
            'payment_method' => (string) $pm['id'],
            'brand' => $pm['card']['brand'] ?? null,
            'last4' => $pm['card']['last4'] ?? null,
        ];
    }

    /** Ricarica del credito: pagamento singolo su Stripe Checkout (la carta resta salvata per la prossima volta). */
    public function createTopUpSession(Tenant $tenant, int $amountCents, string $successUrl, string $cancelUrl): array
    {
        $customerId = $tenant->stripe_customer_id ?? $this->createCustomer($tenant)['id'];

        if (! $tenant->stripe_customer_id) {
            $tenant->forceFill(['stripe_customer_id' => $customerId])->save();
        }

        return $this->post('/v1/checkout/sessions', [
            'mode' => 'payment',
            'customer' => $customerId,
            'line_items[0][quantity]' => 1,
            'line_items[0][price_data][currency]' => 'eur',
            'line_items[0][price_data][unit_amount]' => $amountCents,
            'line_items[0][price_data][product_data][name]' => 'Ricarica credito Hub Core — '.$tenant->name,
            'success_url' => $successUrl.(str_contains($successUrl, '?') ? '&' : '?').'session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $cancelUrl,
            'client_reference_id' => (string) $tenant->id,
            'metadata[tenant_id]' => (string) $tenant->id,
            'metadata[ppu_topup]' => '1',
            'payment_intent_data[metadata][tenant_id]' => (string) $tenant->id,
            'payment_intent_data[metadata][ppu_topup]' => '1',
        ]);
    }

    /**
     * «Sito fatto da noi»: 50 € + IVA (primo anno o rinnovo). Nessun metodo forzato: Stripe mostra tutti quelli attivi
     * (carta, Klarna, Scalapay…).
     *
     * @return array{id: string, url: string}
     */
    public function createSitoNoiSession(Tenant $tenant, int $amountCents, bool $rinnovo, string $successUrl, string $cancelUrl): array
    {
        $customerId = $tenant->stripe_customer_id ?? $this->createCustomer($tenant)['id'];

        if (! $tenant->stripe_customer_id) {
            $tenant->forceFill(['stripe_customer_id' => $customerId])->save();
        }

        return $this->post('/v1/checkout/sessions', [
            'mode' => 'payment',
            'customer' => $customerId,
            'line_items[0][quantity]' => 1,
            'line_items[0][price_data][currency]' => 'eur',
            'line_items[0][price_data][unit_amount]' => $amountCents,
            'line_items[0][price_data][product_data][name]' => ($rinnovo ? 'Rinnovo annuale sito fatto da noi' : 'Sito fatto da noi (primo anno)').' — '.$tenant->name.' (IVA inclusa)',
            'success_url' => $successUrl.(str_contains($successUrl, '?') ? '&' : '?').'session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $cancelUrl,
            'client_reference_id' => (string) $tenant->id,
            'metadata[tenant_id]' => (string) $tenant->id,
            'metadata[sito_noi]' => '1',
            'payment_intent_data[metadata][tenant_id]' => (string) $tenant->id,
            'payment_intent_data[metadata][sito_noi]' => '1',
        ]);
    }

    /**
     * Controlla con Stripe che il «sito fatto da noi» sia pagato davvero.
     *
     * @return array{tenant_id: string, amount: int, session: string}|null
     */
    public function finishSitoNoi(string $sessionId): ?array
    {
        $session = $this->get('/v1/checkout/sessions/'.rawurlencode($sessionId));

        if (($session['mode'] ?? null) !== 'payment' || ($session['payment_status'] ?? null) !== 'paid'
            || ($session['metadata']['sito_noi'] ?? null) !== '1' || (int) ($session['amount_total'] ?? 0) <= 0) {
            return null;
        }

        return [
            'tenant_id' => (string) ($session['metadata']['tenant_id'] ?? ''),
            'amount' => (int) $session['amount_total'],
            'session' => (string) $session['id'],
        ];
    }

    /**
     * Controlla con Stripe che la ricarica sia pagata davvero.
     *
     * @return array{tenant_id: string, amount: int, session: string}|null
     */
    public function finishTopUp(string $sessionId): ?array
    {
        $session = $this->get('/v1/checkout/sessions/'.rawurlencode($sessionId));

        if (($session['mode'] ?? null) !== 'payment' || ($session['payment_status'] ?? null) !== 'paid'
            || ($session['metadata']['ppu_topup'] ?? null) !== '1' || (int) ($session['amount_total'] ?? 0) <= 0) {
            return null;
        }

        return [
            'tenant_id' => (string) ($session['metadata']['tenant_id'] ?? ''),
            'amount' => (int) $session['amount_total'],
            'session' => (string) $session['id'],
        ];
    }

    public function cancelSubscription(string $subscriptionId): void
    {
        $this->post('/v1/subscriptions/'.$subscriptionId, ['cancel_at_period_end' => 'true']);
    }

    /**
     * Addebita un importo extra (fuori quota) sulla carta già salvata dal tenant
     * quando si è abbonato — nessuna nuova richiesta di pagamento, "off-session".
     *
     * @return array{id: string, status: string}
     */
    public function chargeOffSession(Tenant $tenant, int $amountCents, string $description): array
    {
        if (! $tenant->stripe_customer_id) {
            throw new RuntimeException('Il tenant non ha ancora un metodo di pagamento salvato (nessun abbonamento attivo).');
        }

        $customer = $this->get('/v1/customers/'.$tenant->stripe_customer_id);
        $paymentMethodId = $customer['invoice_settings']['default_payment_method'] ?? null;

        if (! $paymentMethodId) {
            throw new RuntimeException('Nessun metodo di pagamento predefinito trovato per questo tenant.');
        }

        return $this->post('/v1/payment_intents', [
            'amount' => $amountCents,
            'currency' => 'eur',
            'customer' => $tenant->stripe_customer_id,
            'payment_method' => $paymentMethodId,
            'off_session' => 'true',
            'confirm' => 'true',
            'description' => $description,
        ]);
    }

    /** @return array<string, mixed> */
    private function get(string $path): array
    {
        try {
            $response = Http::withToken($this->secretKey)
                ->timeout(30)
                ->get('https://api.stripe.com'.$path)
                ->throw();
        } catch (RequestException $e) {
            $message = $e->response?->json('error.message') ?? $e->getMessage();

            throw new RuntimeException('Stripe ('.$path.'): '.$message, 0, $e);
        }

        return $response->json();
    }

    /** @return array{id: string} */
    private function createCustomer(Tenant $tenant): array
    {
        return $this->post('/v1/customers', [
            'name' => $tenant->name,
            'metadata[tenant_id]' => (string) $tenant->id,
            'metadata[tenant_slug]' => $tenant->slug,
        ]);
    }

    /** @param  array<string, mixed>  $fields */
    private function post(string $path, array $fields): array
    {
        try {
            $response = Http::withToken($this->secretKey)
                ->asForm()
                ->timeout(30)
                ->post('https://api.stripe.com'.$path, $fields)
                ->throw();
        } catch (RequestException $e) {
            $message = $e->response?->json('error.message') ?? $e->getMessage();

            throw new RuntimeException('Stripe ('.$path.'): '.$message, 0, $e);
        }

        return $response->json();
    }
}
