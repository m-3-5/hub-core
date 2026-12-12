<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Support\PayPerUse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use M35\HubSitebuilder\Models\GeneratedSite;
use Tests\TestCase;

/**
 * Report di test del 12/12/2026: il credito si vede in home e il costo si legge prima di pubblicare.
 */
class CreditVisibleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.hub_billing.pay_per_use.enabled' => true, 'services.hub_billing.pay_per_use.card_enabled' => false]);
    }

    /** @return array{0: Tenant, 1: User} */
    private function business(int $credit = 0, bool $site = false): array
    {
        $tenant = Tenant::create(['name' => 'Pizzeria Sole', 'slug' => 'pizzeria-sole', 'type' => 'azienda', 'plan' => 'demo', 'guest_verified_at' => now()]);
        $user = User::factory()->create();
        $user->tenants()->attach($tenant, ['role' => 'admin']);

        if ($credit) {
            PayPerUse::topUp($tenant, $credit, 'cash');
        }
        if ($site) {
            GeneratedSite::create(['tenant_id' => $tenant->id, 'status' => 'published', 'answers' => ['business_name' => 'Pizzeria Sole']]);
        }

        return [$tenant->fresh(), $user];
    }

    public function test_home_shows_the_credit_and_what_is_still_free(): void
    {
        [$tenant, $user] = $this->business(1200, site: true);

        $this->actingAs($user)->get(route('app.home', $tenant))->assertOk()
            ->assertSee('Il tuo credito: 12 €')
            ->assertSee('Ancora gratis col sito: 3 promo · 3 prodotti · 3 servizi')
            ->assertSee(route('admin.credit.show', $tenant), false);
    }

    public function test_home_asks_to_top_up_when_credit_is_over(): void
    {
        [$tenant, $user] = $this->business();

        $this->actingAs($user)->get(route('app.home', $tenant))->assertOk()
            ->assertSee('Il tuo credito: 0 €')
            ->assertSee('Ricarica per continuare a pubblicare');
    }

    public function test_no_credit_box_when_pay_per_use_is_off(): void
    {
        config(['services.hub_billing.pay_per_use.enabled' => false]);
        [$tenant, $user] = $this->business(1200);

        $this->actingAs($user)->get(route('app.home', $tenant))->assertOk()->assertDontSee('Il tuo credito');
    }

    public function test_wizard_says_the_price_before_publishing(): void
    {
        [$tenant, $user] = $this->business(1200);

        $this->actingAs($user)->get(route('admin.wizard.show', [$tenant, 'promo']))->assertOk()
            ->assertSee('Costa 1 €, dal tuo credito')
            ->assertSee('Credito: 12 € · dopo: 11 €')
            ->assertDontSee('Hai usato tutte le promo incluse');
    }

    public function test_wizard_says_it_is_free_when_included_with_the_site(): void
    {
        [$tenant, $user] = $this->business(1200, site: true);

        $this->actingAs($user)->get(route('admin.wizard.show', [$tenant, 'promo']))->assertOk()
            ->assertSee('Gratis: incluso col sito (ne hai ancora 3)');
    }

    public function test_wizard_says_to_top_up_when_credit_is_over(): void
    {
        [$tenant, $user] = $this->business();

        $this->actingAs($user)->get(route('admin.wizard.show', [$tenant, 'promo']))->assertOk()
            ->assertSee('Credito finito: ricarica e va online da solo')
            ->assertSee('Ricarica il credito');
    }
}
