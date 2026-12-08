<?php

namespace Tests\Feature;

use App\Models\ClosedAccount;
use App\Models\CustomerTicket;
use App\Models\Tenant;
use App\Models\TenantModuleCharge;
use App\Models\User;
use App\Notifications\AccountClosedNotification;
use App\Notifications\AccountClosingCanceledNotification;
use App\Notifications\AccountClosingNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use M35\HubPayments\Models\PayableOrder;
use M35\HubPayments\Models\PayableService;
use M35\HubSitebuilder\Models\GeneratedSite;
use Tests\TestCase;

/** «Spegni il sito» ed «Elimina account»: tutto offline subito, 30 giorni per annullare, poi cancellato (fatture escluse). */
class AccountClosureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    /** @return array{0: Tenant, 1: User, 2: GeneratedSite} */
    private function shop(): array
    {
        $tenant = Tenant::create(['name' => 'Bar Sole', 'slug' => 'bar-sole', 'type' => 'azienda', 'plan' => 'demo', 'subscription_status' => 'free', 'guest_verified_at' => now()]);
        $user = User::factory()->create(['email' => 'titolare@example.com']);
        $user->tenants()->attach($tenant, ['role' => 'admin']);
        $site = GeneratedSite::create(['tenant_id' => $tenant->id, 'status' => 'published', 'published_at' => now(), 'answers' => ['tagline' => 'Il caffè buono', 'services' => ['Caffè']]]);
        $tenant->classifiedAds()->create([
            'slug' => 'tavoli', 'category' => 'vendo', 'title' => 'Tavoli', 'zone' => 'Senise', 'description' => 'Usati',
            'contact_phone' => '3330000000', 'status' => 'published', 'published_at' => now(),
        ]);
        PayableService::create([
            'tenant_id' => $tenant->id, 'type' => 'product', 'title' => 'Moka', 'slug' => 'moka', 'amount_cents' => 2000,
            'currency' => 'eur', 'payment_url' => 'https://buy.stripe.com/test_x', 'status' => 'active', 'published_to_site' => true,
        ]);

        return [$tenant, $user, $site];
    }

    public function test_account_page_shows_switch_off_and_delete(): void
    {
        [$tenant, $user] = $this->shop();

        $this->actingAs($user)->get(route('admin.account.show', $tenant))
            ->assertOk()
            ->assertSee('Spegni il sito')
            ->assertSee('Elimina account');

        $this->actingAs($user)->get(route('admin.profile.edit', $tenant))->assertSee(route('admin.account.show', $tenant), false);
    }

    public function test_switch_off_site_hides_it_and_switch_on_brings_it_back(): void
    {
        [$tenant, $user] = $this->shop();

        $this->actingAs($user)->post(route('admin.sitebuilder.visibility', $tenant))->assertRedirect();
        $this->assertFalse($tenant->generatedSite->fresh()->isLive());
        auth()->logout();
        $this->get(route('site.public.show', $tenant))->assertNotFound();

        $this->actingAs($user)->post(route('admin.sitebuilder.visibility', $tenant));
        $this->assertTrue($tenant->generatedSite->fresh()->isLive());
    }

    public function test_delete_needs_the_checkbox(): void
    {
        [$tenant, $user] = $this->shop();

        $this->actingAs($user)->post(route('admin.account.close', $tenant))->assertSessionHasErrors('capito');
        $this->assertFalse($tenant->fresh()->isClosing());
    }

    public function test_delete_puts_everything_offline_and_cancel_brings_it_back(): void
    {
        [$tenant, $user, $site] = $this->shop();

        $this->actingAs($user)->post(route('admin.account.close', $tenant), ['capito' => '1'])->assertRedirect(route('admin.account.show', $tenant));

        $tenant->refresh();
        $this->assertTrue($tenant->isClosing());
        $this->assertTrue($tenant->delete_after->isAfter(now()->addDays(29)));
        $this->assertFalse($site->fresh()->isLive());
        $this->assertSame('draft', $tenant->classifiedAds()->first()->status);
        $this->assertSame('archived', PayableService::first()->status);
        Notification::assertSentTo($user, AccountClosingNotification::class);

        // Mentre è in eliminazione il sito non si riaccende dal tasto.
        $this->actingAs($user)->post(route('admin.sitebuilder.visibility', $tenant))->assertSessionHasErrors('tagline');

        $this->actingAs($user)->get(route('admin.account.show', $tenant))->assertSee('Annulla l\'eliminazione');
        $this->actingAs($user)->post(route('admin.account.cancel', $tenant))->assertRedirect();

        $tenant->refresh();
        $this->assertFalse($tenant->isClosing());
        $this->assertTrue($site->fresh()->isLive());
        $this->assertSame('published', $tenant->classifiedAds()->first()->status);
        $this->assertSame('active', PayableService::first()->status);
        Notification::assertSentTo($user, AccountClosingCanceledNotification::class);
    }

    public function test_site_switched_off_before_stays_off_after_cancel(): void
    {
        [$tenant, $user, $site] = $this->shop();
        $this->actingAs($user)->post(route('admin.sitebuilder.visibility', $tenant));

        $this->actingAs($user)->post(route('admin.account.close', $tenant), ['capito' => '1']);
        $this->actingAs($user)->post(route('admin.account.cancel', $tenant));

        $this->assertTrue($site->fresh()->isOffline());
    }

    public function test_delete_is_blocked_by_protected_payment_or_unpaid_charges(): void
    {
        [$tenant, $user] = $this->shop();
        PayableOrder::create(['tenant_id' => $tenant->id, 'channel' => 'hub', 'flow' => 'protected', 'status' => 'paid', 'payout_status' => 'held', 'items' => [], 'amount_cents' => 2500, 'paid_at' => now()]);
        TenantModuleCharge::create(['tenant_id' => $tenant->id, 'module' => 'promo', 'charge_type' => 'activation', 'period' => '2026-12', 'description' => 'Promo', 'amount_cents' => 900, 'paid' => false]);

        $this->actingAs($user)->get(route('admin.account.show', $tenant))
            ->assertSee('pagamenti protetti ancora in corso')
            ->assertSee('9,00 € di addebiti');

        $this->actingAs($user)->post(route('admin.account.close', $tenant), ['capito' => '1'])->assertSessionHasErrors('capito');
        $this->assertFalse($tenant->fresh()->isClosing());
    }

    public function test_after_30_days_everything_is_deleted_except_invoices(): void
    {
        [$tenant, $user] = $this->shop();
        $other = User::factory()->create(['email' => 'socio@example.com']);
        $other->tenants()->attach($tenant, ['role' => 'admin']);
        $otherShop = Tenant::create(['name' => 'Altro', 'slug' => 'altro', 'type' => 'azienda', 'plan' => 'demo', 'subscription_status' => 'free']);
        $other->tenants()->attach($otherShop, ['role' => 'admin']);
        PayableOrder::create(['tenant_id' => $tenant->id, 'channel' => 'site', 'flow' => 'direct', 'status' => 'paid', 'items' => [], 'amount_cents' => 1200, 'paid_at' => now()]);

        $this->actingAs($user)->post(route('admin.account.close', $tenant), ['capito' => '1']);

        // Prima dei 30 giorni non succede niente.
        $this->artisan('hub:chiudi-account')->assertSuccessful();
        $this->assertNotNull(Tenant::find($tenant->id));

        $this->travel(31)->days();
        $this->artisan('hub:chiudi-account')->assertSuccessful();

        $this->assertNull(Tenant::find($tenant->id));
        $this->assertNull(User::find($user->id));
        $this->assertNotNull(User::find($other->id)); // ha un'altra attività: resta
        $this->assertSame(0, GeneratedSite::count());
        $this->assertSame(0, PayableOrder::count());

        $closed = ClosedAccount::firstOrFail();
        $this->assertSame('bar-sole', $closed->tenant_slug);
        $this->assertSame(1200, $closed->fiscal_records['vendite'][0]['amount_cents']);
        $this->assertTrue($closed->keep_until->isAfter(now()->addYears(9)));
        Notification::assertSentTo(new AnonymousNotifiable, AccountClosedNotification::class);
    }

    public function test_open_reported_chat_postpones_the_deletion(): void
    {
        [$tenant, $user] = $this->shop();
        CustomerTicket::create(['tenant_id' => $tenant->id, 'name' => 'Cliente', 'email' => 'c@example.com', 'message' => 'Ciao', 'status' => 'open', 'reported_at' => now(), 'reported_by' => 'cliente']);

        $this->actingAs($user)->post(route('admin.account.close', $tenant), ['capito' => '1']);
        $this->travel(31)->days();
        $this->artisan('hub:chiudi-account')->assertSuccessful();

        $this->assertNotNull(Tenant::find($tenant->id));

        CustomerTicket::query()->update(['review_closed_at' => now()]);
        $this->artisan('hub:chiudi-account')->assertSuccessful();
        $this->assertNull(Tenant::find($tenant->id));
    }
}
