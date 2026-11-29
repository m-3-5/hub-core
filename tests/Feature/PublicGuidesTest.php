<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pagine pubbliche «Cosa puoi fare» e «Guida all'app»: si aprono, mostrano le cose attive e il credito dei giochi. */
class PublicGuidesTest extends TestCase
{
    use RefreshDatabase;

    public function test_features_page_lists_active_things_and_links_the_app(): void
    {
        $this->get(route('guides.features'))->assertOk()
            ->assertSee('Cosa puoi fare con inm35.it')
            ->assertSee(route('app.index'), false)
            ->assertSee('Preventivi')
            ->assertSee('In arrivo');
    }

    public function test_app_guide_explains_every_section_and_game_credit(): void
    {
        $this->get(route('guides.app'))->assertOk()
            ->assertSee('id="promo"', false)->assertSee('id="sito"', false)->assertSee('id="facebook"', false)->assertSee('id="credito"', false)
            ->assertSee('marchi trattati', false)
            ->assertSee('piramide35.com');
    }

    public function test_guides_index_links_the_new_guides(): void
    {
        $this->get(route('guides.index'))->assertOk()
            ->assertSee(route('guides.features'), false)
            ->assertSee(route('guides.app'), false);
    }

    public function test_terms_and_prices_match_the_credit_rules(): void
    {
        config(['services.hub_billing.pay_per_use.enabled' => true]);
        $this->get(route('terms.economic'))->assertOk()->assertSee('per titolare')->assertSee('Pacchetti facoltativi')->assertSee('solo con credito ricaricato')
            ->assertSee('Business 39 € al mese (150 promo, prodotti e servizi).', false)->assertDontSee('IVA esclusa')->assertDontSee('In alternativa la carta')->assertDontSee('@endforeach');
        $this->get(route('pricing.show'))->assertOk()->assertDontSee('IVA esclusa')->assertSee('1 € è 1 €');
    }

    public function test_old_promo_form_has_no_paid_flyer_and_still_renders(): void
    {
        $tenant = \App\Models\Tenant::create(['name' => 'A', 'slug' => 'a', 'type' => 'azienda', 'plan' => 'demo', 'guest_verified_at' => now()]);
        $user = \App\Models\User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($user)->get(route('admin.promos.create', $tenant))->assertOk()->assertSee('name="visual_tier" value="base"', false)
            ->assertSee('name="image"', false)->assertDontSee('ai_flyer', false)->assertDontSee('fatto dall');
    }
}
