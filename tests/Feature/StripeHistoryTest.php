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
use M35\HubPayments\Models\StripeCustomer;
use M35\HubPayments\Models\StripePayout;
use M35\HubPayments\Support\PaymentsAccess;
use Tests\TestCase;

/** Storico completo da Stripe, area titolari (sezioni scelte dal super admin) e comandi per sistemare. */
class StripeHistoryTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'bridge-test-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config(['hub.bridge_secret' => self::SECRET]);
    }

    private function tenant(string $slug = 'beauty'): Tenant
    {
        $tenant = Tenant::create([
            'name' => ucfirst($slug), 'slug' => $slug, 'type' => 'azienda', 'plan' => 'demo',
            'website' => 'https://'.$slug.'.example',
            'settings' => ['stripe' => ['secret_key' => Crypt::encryptString('sk_test_'.str_repeat('a', 24))]],
        ]);
        $tenant->users()->attach(User::factory()->create()->id, ['role' => 'admin']);

        return $tenant->fresh();
    }

    private function signed(string $method, string $path, array $payload = [])
    {
        $body = $method === 'GET' ? '' : json_encode($payload);
        $ts = (string) time();

        return $this->call($method, $path, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_TIMESTAMP' => $ts,
            'HTTP_X_HUB_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$body, self::SECRET),
        ], $body);
    }

    private function fakeStripe(): void
    {
        $created = now()->subMonths(3)->getTimestamp();

        Http::fake([
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_live_nuova', 'url' => 'https://checkout.stripe.com/c/pay/cs_live_nuova']),
            'api.stripe.com/v1/checkout/sessions/cs_live_vecchia/line_items*' => Http::response(['data' => [
                ['description' => 'Trattamento viso', 'quantity' => 1, 'amount_total' => 9000, 'price' => ['unit_amount' => 9000]],
            ], 'has_more' => false]),
            'api.stripe.com/v1/checkout/sessions/*/line_items*' => Http::response(['data' => [], 'has_more' => false]),
            'api.stripe.com/v1/checkout/sessions*' => Http::response(['data' => [
                ['id' => 'cs_live_vecchia', 'mode' => 'payment', 'status' => 'complete', 'payment_status' => 'paid', 'amount_total' => 9000, 'currency' => 'eur',
                    'created' => $created, 'payment_intent' => 'pi_vecchia', 'customer_details' => ['email' => 'Rosa@Example.com', 'name' => 'Rosa', 'phone' => '+39 333']],
                ['id' => 'cs_live_visita', 'mode' => 'payment', 'status' => 'expired', 'payment_status' => 'unpaid', 'amount_total' => 74000, 'created' => $created],
                ['id' => 'cs_live_scalapay', 'mode' => 'payment', 'status' => 'expired', 'payment_status' => 'unpaid', 'amount_total' => 74000, 'currency' => 'eur',
                    'created' => $created, 'expires_at' => $created + 86400, 'customer_details' => ['email' => 'lucia@example.com', 'name' => 'Lucia']],
            ], 'has_more' => false]),
            'api.stripe.com/v1/payment_intents*' => Http::response(['data' => [
                ['id' => 'pi_vecchia', 'status' => 'succeeded', 'amount' => 9000, 'currency' => 'eur', 'created' => $created,
                    'latest_charge' => ['id' => 'ch_1', 'created' => $created, 'receipt_url' => 'https://pay.stripe.com/receipts/1', 'amount_refunded' => 0,
                        'payment_method_details' => ['type' => 'card'], 'billing_details' => [], 'balance_transaction' => ['fee' => 160]]],
                ['id' => 'pi_wordpress', 'status' => 'succeeded', 'amount' => 5000, 'currency' => 'eur', 'created' => $created, 'description' => 'Carta regalo (vecchio sito)',
                    'receipt_email' => 'anna@example.com', 'latest_charge' => ['id' => 'ch_2', 'created' => $created, 'amount_refunded' => 5000, 'refunded' => true,
                        'payment_method_details' => ['type' => 'paypal'], 'billing_details' => ['name' => 'Anna']]],
                ['id' => 'pi_rifiutato', 'status' => 'requires_payment_method', 'amount' => 74000, 'currency' => 'eur', 'created' => $created,
                    'last_payment_error' => ['message' => 'Your card was declined.', 'decline_code' => 'insufficient_funds',
                        'payment_method' => ['type' => 'card', 'billing_details' => ['email' => 'marta@example.com', 'name' => 'Marta']]]],
                ['id' => 'pi_abbandonato', 'status' => 'requires_payment_method', 'amount' => 1000, 'currency' => 'eur', 'created' => $created],
            ], 'has_more' => false]),
            'api.stripe.com/v1/customers*' => Http::response(['data' => [
                ['id' => 'cus_1', 'email' => 'Giulia@Example.com', 'name' => 'Giulia', 'created' => $created],
            ], 'has_more' => false]),
            'api.stripe.com/v1/payouts*' => Http::response(['data' => [
                ['id' => 'po_1', 'amount' => 8840, 'currency' => 'eur', 'status' => 'paid', 'arrival_date' => $created + 172800, 'created' => $created],
            ], 'has_more' => false]),
            'api.stripe.com/v1/balance*' => Http::response(['available' => [['amount' => 12000, 'currency' => 'eur']], 'pending' => [['amount' => 3000, 'currency' => 'eur']]]),
        ]);
    }

    public function test_the_whole_stripe_history_is_imported_once_and_silently(): void
    {
        Notification::fake();
        $this->fakeStripe();
        $tenant = $this->tenant();

        $this->artisan('pagamenti:sincronizza-stripe beauty --storico')->assertSuccessful();
        $this->artisan('pagamenti:sincronizza-stripe beauty --storico')->assertSuccessful();

        $orders = PayableOrder::where('tenant_id', $tenant->id)->get()->keyBy(fn ($o) => $o->stripe_payment_intent_id ?? $o->stripe_session_id);
        $this->assertCount(4, $orders, 'pagato, carta del vecchio sito, rifiutato, cassa scaduta con dati; niente visite vuote né doppioni');

        $paid = $orders['pi_vecchia'];
        $this->assertSame('paid', $paid->outcome());
        $this->assertSame('stripe', $paid->source);
        $this->assertSame('rosa@example.com', $paid->customer_email);
        $this->assertSame('Trattamento viso', $paid->items[0]['title']);
        $this->assertSame(160, (int) $paid->stripe_fee_cents);
        $this->assertSame('https://pay.stripe.com/receipts/1', $paid->receipt_url);
        $this->assertSame('card', $paid->payment_method_type);
        $this->assertTrue($paid->created_at->lt(now()->subMonths(2)));

        $this->assertSame('refunded', $orders['pi_wordpress']->outcome());
        $this->assertSame('anna@example.com', $orders['pi_wordpress']->customer_email);
        $this->assertSame('failed', $orders['pi_rifiutato']->outcome());
        $this->assertStringContainsString('insufficient_funds', $orders['pi_rifiutato']->failure_reason);
        $this->assertSame('expired', $orders['cs_live_scalapay']->outcome());

        $this->assertSame(1, StripeCustomer::count());
        $this->assertSame(1, StripePayout::count());
        $this->assertNotNull($tenant->fresh()->settings['stripe']['synced_at']);
        Notification::assertNothingSent();
    }

    public function test_the_site_owners_area_sees_everything_and_can_fix_it(): void
    {
        $this->fakeStripe();
        $tenant = $this->tenant();
        $this->artisan('pagamenti:sincronizza-stripe beauty --storico')->assertSuccessful();
        $other = $this->tenant('salone');
        PayableOrder::create(['tenant_id' => $other->id, 'channel' => 'site', 'status' => 'paid', 'items' => [], 'currency' => 'eur', 'amount_cents' => 100, 'customer_email' => 'rosa@example.com']);

        $summary = $this->signed('GET', '/api/v1/beauty/staff/summary')->assertOk();
        $this->assertSame(PaymentsAccess::SECTIONS, array_combine($summary->json('sections'), array_map(fn ($k) => PaymentsAccess::SECTIONS[$k], $summary->json('sections'))));
        $this->assertSame(12000, $summary->json('balance.available_cents'));
        $this->assertSame(2, $summary->json('problems_open'));

        $this->assertSame(4, $this->signed('GET', '/api/v1/beauty/staff/orders')->json('total'));
        $problems = $this->signed('GET', '/api/v1/beauty/staff/orders?esito=problems')->assertOk()->json('orders');
        $this->assertCount(2, $problems);
        $this->assertSame(1, $this->signed('GET', '/api/v1/beauty/staff/orders?q=rosa')->json('total'), 'mai i dati di un\'altra attività');

        $customers = collect($this->signed('GET', '/api/v1/beauty/staff/customers')->assertOk()->json('customers'))->keyBy('email');
        $this->assertSame(9000, $customers['rosa@example.com']['paid_cents']);
        $this->assertSame(0, $customers['giulia@example.com']['orders']);
        $this->signed('GET', '/api/v1/beauty/staff/customer?email=rosa@example.com')->assertOk()->assertJsonCount(1, 'orders');
        $this->signed('GET', '/api/v1/beauty/staff/payouts')->assertOk()->assertJsonPath('payouts.0.amount_cents', 8840);

        $failed = PayableOrder::where('stripe_payment_intent_id', 'pi_rifiutato')->sole();
        $urls = ['success_url' => 'https://beauty.example/ordine/grazie', 'cancel_url' => 'https://beauty.example/'];
        $this->signed('POST', '/api/v1/beauty/staff/orders/'.$failed->id.'/link', $urls)->assertCreated()->assertJsonPath('url', 'https://checkout.stripe.com/c/pay/cs_live_nuova');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.stripe.com/v1/checkout/sessions' && str_contains(urldecode($r->body()), 'line_items[0][price_data][unit_amount]=74000'));
        $this->assertSame('marta@example.com', PayableOrder::where('stripe_session_id', 'cs_live_nuova')->sole()->customer_email);
        $this->signed('POST', '/api/v1/beauty/staff/orders/'.$failed->id.'/link', ['success_url' => 'https://evil.example/'] + $urls)->assertStatus(422);

        $this->signed('POST', '/api/v1/beauty/staff/orders/'.$failed->id.'/note', ['note' => 'Chiamata, ripaga sabato', 'resolved' => true])
            ->assertOk()->assertJsonPath('order.staff_note', 'Chiamata, ripaga sabato')->assertJsonPath('order.needs_attention', false);

        $paid = PayableOrder::where('stripe_payment_intent_id', 'pi_vecchia')->sole();
        $this->signed('POST', '/api/v1/beauty/staff/orders/'.$paid->id.'/link', $urls)->assertStatus(409);
        $this->signed('GET', '/api/v1/beauty/staff/orders/'.PayableOrder::where('tenant_id', $other->id)->value('id'))->assertNotFound();
        $this->getJson('/api/v1/beauty/staff/orders')->assertUnauthorized();
    }

    public function test_the_super_admin_chooses_what_each_business_sees(): void
    {
        $this->fakeStripe();
        $tenant = $this->tenant();
        $this->artisan('pagamenti:sincronizza-stripe beauty --storico')->assertSuccessful();
        PaymentsAccess::store($tenant, ['pagamenti']);

        $summary = $this->signed('GET', '/api/v1/beauty/staff/summary')->assertOk();
        $this->assertSame(['pagamenti'], $summary->json('sections'));
        $this->assertNull($summary->json('balance'));
        $this->assertNull($this->signed('GET', '/api/v1/beauty/staff/orders')->json('orders.0.fee_cents'));
        $this->assertFalse(collect($this->signed('GET', '/api/v1/beauty/staff/orders')->json('orders'))->contains('can_send_link', true));
        $this->signed('GET', '/api/v1/beauty/staff/customers')->assertForbidden();
        $this->signed('GET', '/api/v1/beauty/staff/payouts')->assertForbidden();
        $this->signed('POST', '/api/v1/beauty/staff/refresh')->assertForbidden();

        // Nell'hub: il titolare non vede le sezioni spente e non può cambiarle; il super admin sì.
        $owner = $tenant->users()->first();
        $this->actingAs($owner)->get(route('admin.orders.index', $tenant))->assertOk()->assertSee('Pagamenti')->assertDontSee('Bonifici');
        $this->actingAs($owner)->get(route('admin.orders.payouts', $tenant))->assertForbidden();
        $this->actingAs($owner)->post(route('admin.orders.sections', $tenant), ['sections' => ['bonifici']])->assertForbidden();

        $admin = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($admin)->post(route('admin.orders.sections', $tenant), ['sections' => ['pagamenti', 'bonifici', 'clienti']])->assertRedirect();
        $this->assertSame(['pagamenti', 'clienti', 'bonifici'], PaymentsAccess::sections($tenant->fresh()));
        $this->actingAs($owner)->get(route('admin.orders.payouts', $tenant->fresh()))->assertOk()->assertSee('88,40');
        $this->actingAs($owner)->get(route('admin.orders.customers', $tenant->fresh()))->assertOk()->assertSee('giulia@example.com');
    }

    public function test_the_check_command_finds_and_repairs_a_switched_off_webhook(): void
    {
        $this->fakeStripe();
        $tenant = $this->tenant();
        $settings = $tenant->settings;
        $settings['stripe']['webhook_endpoint_id'] = 'we_beauty';
        $tenant->update(['settings' => $settings]);
        Http::fake(['api.stripe.com/v1/webhook_endpoints/we_beauty*' => Http::response(['id' => 'we_beauty', 'status' => 'disabled', 'enabled_events' => ['checkout.session.completed']])]);

        $this->artisan('pagamenti:controlla beauty')->expectsOutputToContain('SPENTO')->assertSuccessful();
        $this->artisan('pagamenti:controlla beauty --ripara')->expectsOutputToContain('riacceso')->assertSuccessful();

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/webhook_endpoints/we_beauty') && $r->method() === 'POST' && str_contains($r->body(), 'disabled=false'));
    }
}
