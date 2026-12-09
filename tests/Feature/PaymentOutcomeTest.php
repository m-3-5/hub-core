<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use M35\HubPayments\Models\PayableOrder;
use M35\HubPayments\Models\PayableService;
use M35\HubPayments\Notifications\PaymentProblemNotification;
use M35\HubPayments\Support\TenantStripeWebhook;
use Tests\TestCase;

/** Pagamenti non andati a buon fine: registrati, segnalati al titolare e visibili al cliente con «paga di nuovo». */
class PaymentOutcomeTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'bridge-test-secret';

    private string $whsec;

    protected function setUp(): void
    {
        parent::setUp();

        config(['hub.bridge_secret' => self::SECRET]);
        $this->whsec = 'whsec'.'_'.str_repeat('t', 32);
    }

    private function tenant(string $slug = 'beauty'): Tenant
    {
        $tenant = Tenant::create([
            'name' => ucfirst($slug), 'slug' => $slug, 'type' => 'azienda', 'plan' => 'demo',
            'website' => 'https://'.$slug.'.example',
            'settings' => ['stripe' => ['secret_key' => Crypt::encryptString('sk_test_'.str_repeat('a', 24))]],
        ]);
        TenantStripeWebhook::store($tenant, $this->whsec);
        $tenant->users()->attach(User::factory()->create()->id, ['role' => 'admin']);

        return $tenant->fresh();
    }

    private function cartOrder(Tenant $tenant, array $extra = []): PayableOrder
    {
        $item = PayableService::create([
            'tenant_id' => $tenant->id, 'type' => 'service', 'title' => 'Percorso viso',
            'slug' => PayableService::uniqueSlugForTenant($tenant->id, 'Percorso viso'),
            'amount_cents' => 74000, 'currency' => 'eur', 'stripe_price_id' => 'price_viso',
            'payment_url' => 'https://buy.stripe.com/viso', 'status' => 'active', 'published_to_site' => true,
        ]);

        return PayableOrder::create(array_merge([
            'tenant_id' => $tenant->id, 'channel' => 'site', 'status' => 'pending',
            'items' => [['id' => $item->id, 'type' => 'service', 'title' => 'Percorso viso', 'quantity' => 1, 'unit_amount_cents' => 74000]],
            'currency' => 'eur', 'amount_cents' => 74000, 'stripe_session_id' => 'cs_live_viso',
            'checkout_url' => 'https://checkout.stripe.com/c/pay/cs_live_viso',
        ], $extra));
    }

    private function webhook(Tenant $tenant, string $type, array $object)
    {
        $body = json_encode(['id' => 'evt_'.uniqid(), 'type' => $type, 'data' => ['object' => $object]]);
        $ts = (string) time();

        return $this->call('POST', '/api/v1/'.$tenant->slug.'/stripe-webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t=$ts,v1=".hash_hmac('sha256', $ts.'.'.$body, $this->whsec),
        ], $body);
    }

    private function signed(string $method, string $path, array $payload = [])
    {
        $body = $method === 'GET' ? '' : json_encode($payload);
        $ts = (string) time();

        return $this->call($method, $path, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_TIMESTAMP' => $ts,
            'HTTP_X_HUB_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$body, self::SECRET),
        ], $body);
    }

    private function klarnaFailure(PayableOrder $order): array
    {
        return [
            'id' => 'pi_klarna', 'object' => 'payment_intent', 'metadata' => ['hub_order_id' => (string) $order->id],
            'last_payment_error' => [
                'code' => 'payment_intent_payment_attempt_failed', 'message' => 'The customer did not complete the payment.',
                'payment_method' => ['type' => 'klarna', 'billing_details' => ['email' => 'Lucia@example.com', 'name' => 'Lucia', 'phone' => '+393331234567']],
            ],
        ];
    }

    public function test_a_refused_payment_is_recorded_and_emailed_once_per_burst(): void
    {
        Notification::fake();
        $tenant = $this->tenant();
        $order = $this->cartOrder($tenant);

        $this->webhook($tenant, 'payment_intent.payment_failed', $this->klarnaFailure($order))->assertOk();
        $this->webhook($tenant, 'payment_intent.payment_failed', $this->klarnaFailure($order))->assertOk();

        $order->refresh();
        $this->assertSame('failed', $order->status);
        $this->assertSame('klarna', $order->payment_method_type);
        $this->assertSame(2, $order->failed_attempts);
        $this->assertSame('Lucia@example.com', $order->customer_email);
        $this->assertStringContainsString('did not complete', $order->failure_reason);

        Notification::assertSentTimes(PaymentProblemNotification::class, 1);
        $mail = (new PaymentProblemNotification($tenant, $order, 'failed'))->toMail($tenant->users->first());
        $this->assertStringContainsString('Pagamento rifiutato', $mail->subject);
        $this->assertStringContainsString('Klarna', implode("\n", $mail->introLines));
    }

    public function test_an_expired_checkout_is_recorded_and_emailed_and_a_paid_order_is_never_downgraded(): void
    {
        Notification::fake();
        $tenant = $this->tenant();
        $order = $this->cartOrder($tenant);
        $paid = $this->cartOrder($tenant, ['status' => 'paid', 'stripe_session_id' => 'cs_live_paid']);

        $session = ['id' => 'cs_live_viso', 'object' => 'checkout.session', 'status' => 'expired', 'payment_status' => 'unpaid',
            'metadata' => ['hub_order_id' => (string) $order->id], 'customer_details' => ['email' => 'lucia@example.com']];

        $this->webhook($tenant, 'checkout.session.expired', $session)->assertOk();
        $this->webhook($tenant, 'checkout.session.expired', $session)->assertOk();
        $this->webhook($tenant, 'payment_intent.payment_failed', $this->klarnaFailure($paid))->assertOk();
        $this->webhook($tenant, 'checkout.session.expired', ['metadata' => ['hub_order_id' => (string) $paid->id]] + $session)->assertOk();

        $this->assertSame('expired', $order->fresh()->status);
        $this->assertSame('lucia@example.com', $order->fresh()->customer_email);
        $this->assertSame('paid', $paid->fresh()->status);
        Notification::assertSentTimes(PaymentProblemNotification::class, 1);
    }

    public function test_abandoned_payment_links_are_recorded_only_when_the_customer_left_details(): void
    {
        Notification::fake();
        $tenant = $this->tenant();
        $link = PayableService::create([
            'tenant_id' => $tenant->id, 'type' => 'quote', 'title' => 'Preventivo sposa',
            'slug' => PayableService::uniqueSlugForTenant($tenant->id, 'Preventivo sposa'),
            'amount_cents' => 35000, 'currency' => 'eur', 'stripe_payment_link_id' => 'plink_sposa',
            'payment_url' => 'https://buy.stripe.com/sposa', 'status' => 'active',
        ]);

        $base = ['object' => 'checkout.session', 'status' => 'expired', 'payment_status' => 'unpaid', 'payment_link' => 'plink_sposa', 'amount_total' => 35000];
        $this->webhook($tenant, 'checkout.session.expired', ['id' => 'cs_live_visto'] + $base)->assertOk();
        $this->webhook($tenant, 'checkout.session.expired', ['id' => 'cs_live_provato', 'customer_details' => ['email' => 'anna@example.com']] + $base)->assertOk();

        $order = PayableOrder::sole();
        $this->assertSame('expired', $order->status);
        $this->assertSame('Preventivo sposa', $order->items[0]['title']);
        Notification::assertSentTimes(PaymentProblemNotification::class, 1);
    }

    public function test_the_customer_sees_receipts_refusals_and_can_pay_again(): void
    {
        $tenant = $this->tenant();
        $other = $this->tenant('salone');
        $failed = $this->cartOrder($tenant, ['status' => 'failed', 'customer_email' => 'lucia@example.com', 'failure_reason' => 'Rifiutato', 'payment_method_type' => 'klarna']);
        $expired = $this->cartOrder($tenant, ['status' => 'expired', 'customer_email' => 'LUCIA@example.com', 'stripe_session_id' => 'cs_live_old']);
        $paid = $this->cartOrder($tenant, ['status' => 'paid', 'customer_email' => 'lucia@example.com', 'stripe_session_id' => 'cs_live_ok', 'stripe_payment_intent_id' => 'pi_ok', 'paid_at' => now()]);
        $this->cartOrder($tenant, ['customer_email' => 'altra@example.com', 'stripe_session_id' => 'cs_live_altra']);
        $this->cartOrder($other, ['status' => 'paid', 'customer_email' => 'lucia@example.com', 'stripe_session_id' => 'cs_live_salone']);

        Http::fake([
            'api.stripe.com/v1/payment_intents/pi_ok*' => Http::response(['id' => 'pi_ok', 'latest_charge' => ['receipt_url' => 'https://pay.stripe.com/receipts/ok']]),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_live_new', 'url' => 'https://checkout.stripe.com/c/pay/cs_live_new']),
        ]);

        $orders = collect($this->signed('GET', '/api/v1/beauty/customer-orders?email=lucia@example.com')->assertOk()->json('orders'))->keyBy('id');

        $this->assertCount(3, $orders);
        $this->assertSame('https://pay.stripe.com/receipts/ok', $orders[$paid->id]['receipt_url']);
        $this->assertFalse($orders[$paid->id]['can_retry']);
        $this->assertSame('failed', $orders[$failed->id]['status']);
        $this->assertSame('Rifiutato', $orders[$failed->id]['failure_reason']);
        $this->assertTrue($orders[$expired->id]['retry_starts_over']);
        $this->assertSame('https://pay.stripe.com/receipts/ok', $paid->fresh()->receipt_url);

        $urls = ['email' => 'lucia@example.com', 'success_url' => 'https://beauty.example/ordine/grazie', 'cancel_url' => 'https://beauty.example/account/acquisti'];

        // Cassa ancora aperta: si riapre la stessa. Scaduta: se ne apre una nuova con gli stessi articoli.
        $this->signed('POST', '/api/v1/beauty/customer-orders/'.$failed->id.'/retry', $urls)->assertOk()->assertJsonPath('url', 'https://checkout.stripe.com/c/pay/cs_live_viso');
        $this->signed('POST', '/api/v1/beauty/customer-orders/'.$expired->id.'/retry', $urls)->assertCreated()->assertJsonPath('url', 'https://checkout.stripe.com/c/pay/cs_live_new');
        $this->assertSame('lucia@example.com', PayableOrder::where('stripe_session_id', 'cs_live_new')->sole()->customer_email);

        $this->signed('POST', '/api/v1/beauty/customer-orders/'.$paid->id.'/retry', $urls)->assertStatus(409);
        $this->signed('POST', '/api/v1/beauty/customer-orders/'.$failed->id.'/retry', ['email' => 'altra@example.com'] + $urls)->assertNotFound();
        $this->signed('POST', '/api/v1/beauty/customer-orders/'.$expired->id.'/retry', ['success_url' => 'https://evil.example/x'] + $urls)->assertStatus(422);
        $this->get('/api/v1/beauty/customer-orders?email=lucia@example.com')->assertUnauthorized();

        Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), 'expand'));
    }

    public function test_an_old_pending_order_counts_as_not_completed(): void
    {
        $tenant = $this->tenant();
        $order = $this->cartOrder($tenant, ['customer_email' => 'lucia@example.com']);
        $order->forceFill(['created_at' => now()->subDays(2)])->save();

        $this->assertSame('expired', $order->fresh()->outcome());
        $this->assertFalse($order->fresh()->checkoutStillOpen());
    }

    public function test_existing_stripe_webhooks_get_the_new_events(): void
    {
        $tenant = $this->tenant();
        $settings = $tenant->settings;
        $settings['stripe']['webhook_endpoint_id'] = 'we_beauty';
        $tenant->update(['settings' => $settings]);
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'we_beauty'])]);

        $this->artisan('pagamenti:aggiorna-webhook')->expectsOutputToContain('OK beauty')->assertSuccessful();

        Http::assertSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/v1/webhook_endpoints/we_beauty')
            && str_contains(urldecode($request->body()), 'checkout.session.expired')
            && str_contains(urldecode($request->body()), 'payment_intent.payment_failed'));
    }
}
