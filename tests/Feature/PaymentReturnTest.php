<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use M35\HubPayments\Models\PayableOrder;
use M35\HubPayments\Models\PayableService;
use M35\HubPayments\Services\StripePaymentLinkService;
use M35\HubPayments\Support\PaymentReturnPage;
use Tests\TestCase;

/** Ogni pagamento come il carrello: tutti i metodi di Stripe e ritorno alla pagina di esito del sito con la risposta di Stripe. */
class PaymentReturnTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'bridge-test-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config(['hub.bridge_secret' => self::SECRET]);
    }

    private function tenant(): Tenant
    {
        $tenant = Tenant::create([
            'name' => 'Beauty', 'slug' => 'beauty', 'type' => 'azienda', 'plan' => 'demo', 'website' => 'https://beauty.example',
            'settings' => ['stripe' => ['secret_key' => Crypt::encryptString('sk_test_'.str_repeat('a', 24))]],
        ]);
        $tenant->users()->attach(User::factory()->create()->id, ['role' => 'admin']);

        return $tenant->fresh();
    }

    private function signedGet(string $path)
    {
        $ts = (string) time();

        return $this->call('GET', $path, [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_TIMESTAMP' => $ts,
            'HTTP_X_HUB_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.', self::SECRET),
        ]);
    }

    public function test_new_payment_links_offer_every_method_and_come_back_to_the_site(): void
    {
        $tenant = $this->tenant();
        PaymentReturnPage::store($tenant, 'https://beauty.example/ordine/grazie');
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'x_1', 'url' => 'https://buy.stripe.com/x'])]);

        StripePaymentLinkService::forTenant($tenant->fresh())->createPaymentLink('Percorso viso', null, 74000);

        Http::assertSent(function (HttpRequest $r) {
            $body = urldecode($r->body());

            return str_ends_with($r->url(), '/v1/payment_links')
                && ! str_contains($body, 'payment_method_types') && ! str_contains($body, 'automatic_payment_methods')
                && str_contains($body, 'after_completion[redirect][url]=https://beauty.example/ordine/grazie?session_id={CHECKOUT_SESSION_ID}');
        });

        // Un indirizzo fuori dal sito dell'attività non viene mai usato.
        PaymentReturnPage::store($tenant, 'https://evil.example/grazie');
        $this->assertNull(PaymentReturnPage::url($tenant->fresh()));
    }

    public function test_existing_links_are_opened_to_every_method(): void
    {
        $tenant = $this->tenant();
        PayableService::create([
            'tenant_id' => $tenant->id, 'type' => 'service', 'title' => 'Percorso viso', 'slug' => 'percorso-viso',
            'amount_cents' => 74000, 'currency' => 'eur', 'stripe_price_id' => 'price_1', 'stripe_payment_link_id' => 'plink_viso',
            'payment_url' => 'https://buy.stripe.com/viso', 'status' => 'active', 'published_to_site' => true,
        ]);
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'plink_viso'])]);

        $this->artisan('pagamenti:aggiorna-link beauty --ritorno=https://evil.example/x')->assertFailed();
        $this->artisan('pagamenti:aggiorna-link beauty --ritorno=https://beauty.example/ordine/grazie')->expectsOutputToContain('1 link aggiornati')->assertSuccessful();

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/payment_links/plink_viso')
            && str_contains($r->body(), 'payment_method_types=&')
            && str_contains(urldecode($r->body()), 'after_completion[type]=redirect'));
    }

    public function test_the_result_page_shows_what_stripe_said_even_for_payment_links(): void
    {
        $tenant = $this->tenant();
        PayableService::create([
            'tenant_id' => $tenant->id, 'type' => 'service', 'title' => 'Percorso viso', 'slug' => 'percorso-viso',
            'amount_cents' => 74000, 'currency' => 'eur', 'stripe_price_id' => 'price_1', 'stripe_payment_link_id' => 'plink_viso',
            'payment_url' => 'https://buy.stripe.com/viso', 'status' => 'active', 'published_to_site' => true,
        ]);

        Http::fake(function (HttpRequest $r) {
            $id = basename(parse_url($r->url(), PHP_URL_PATH));

            return Http::response(match ($id) {
                'cs_live_ok' => ['id' => $id, 'status' => 'complete', 'payment_status' => 'paid', 'amount_total' => 74000, 'currency' => 'eur', 'payment_link' => 'plink_viso',
                    'customer_details' => ['email' => 'lucia@example.com', 'name' => 'Lucia'],
                    'payment_intent' => ['id' => 'pi_ok', 'status' => 'succeeded', 'latest_charge' => ['receipt_url' => 'https://pay.stripe.com/receipts/ok', 'payment_method_details' => ['type' => 'klarna']]]],
                'cs_live_no' => ['id' => $id, 'status' => 'open', 'payment_status' => 'unpaid', 'amount_total' => 74000, 'currency' => 'eur', 'payment_link' => 'plink_viso',
                    'payment_intent' => ['id' => 'pi_no', 'status' => 'requires_payment_method', 'last_payment_error' => ['message' => 'Pagamento rifiutato da Scalapay', 'payment_method' => ['type' => 'scalapay']]]],
                default => ['error' => ['message' => 'No such checkout.session: '.$id]],
            }, str_starts_with($id, 'cs_live_') && in_array($id, ['cs_live_ok', 'cs_live_no'], true) ? 200 : 404);
        });

        $this->signedGet('/api/v1/beauty/checkout/cs_live_ok')->assertOk()
            ->assertJsonPath('status', 'paid')->assertJsonPath('payment_method', 'Klarna')
            ->assertJsonPath('receipt_url', 'https://pay.stripe.com/receipts/ok')->assertJsonPath('amount_cents', 74000);
        $this->assertSame('paid', PayableOrder::where('stripe_session_id', 'cs_live_ok')->sole()->status, 'registrato subito, senza aspettare il webhook');

        $this->signedGet('/api/v1/beauty/checkout/cs_live_no')->assertOk()
            ->assertJsonPath('status', 'unpaid')->assertJsonPath('payment_method', 'Scalapay')
            ->assertJsonPath('failure_reason', 'Pagamento rifiutato da Scalapay')->assertJsonPath('retry_url', 'https://buy.stripe.com/viso');

        $this->signedGet('/api/v1/beauty/checkout/cs_live_altro')->assertNotFound();
    }
}
