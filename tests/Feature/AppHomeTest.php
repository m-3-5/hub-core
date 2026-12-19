<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Home dell'app pulita: «Sito web a 1 €» in cima, tutti i servizi con solo icona e nome; senza account si prova da ospite. */
class AppHomeTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(string $type = 'azienda'): array
    {
        $tenant = Tenant::create(['name' => 'Ferramenta Rossi', 'slug' => 'ferramenta-rossi', 'type' => $type, 'plan' => 'demo', 'guest_verified_at' => now(), 'subscription_status' => 'trialing', 'trial_ends_at' => now()->addDays(20)]);
        $user = User::factory()->create();
        $user->tenants()->attach($tenant, ['role' => 'admin']);

        return [$tenant, $user];
    }

    public function test_la_home_ha_max_junior_al_pc_i_numeri_veri_e_il_tasto_sempre_visibile(): void
    {
        [$tenant, $user] = $this->tenant();
        \App\Models\CustomerTicket::create(['tenant_id' => $tenant->id, 'name' => 'Anna', 'email' => 'anna@example.com', 'message' => 'Ciao', 'status' => 'new']);

        $html = $this->actingAs($user)->get(route('app.home', $tenant).'?lingua=it')->assertOk()
            ->assertSee('class="mjh"', false)
            ->assertSee('1 cosa da fare oggi')
            ->assertSee('messaggi nuovi')->assertSee('promo attive')->assertSee('prodotti e servizi')
            ->assertSee('Aiuto e assistenza')
            ->assertSee('Max Junior non è attivo: non legge i tuoi dati.')
            ->assertSee('images/max-junior/max-junior-lavora-pc.mp4', false)
            ->getContent();

        // niente visite finché non c'è il contatore senza cookie
        $this->assertStringNotContainsString('visite', $html);
        // Max Junior prima di tutto il resto
        $this->assertLessThan(strpos($html, 'Sito web a 1 €'), strpos($html, 'class="mjh"'));
    }

    public function test_con_il_consenso_la_home_dice_che_max_junior_e_attivo_e_si_puo_revocare(): void
    {
        [$tenant, $user] = $this->tenant();
        \App\Models\Operatore\OperatoreConsenso::create([
            'tenant_id' => $tenant->id, 'nome_titolare' => 'Prova', 'versione' => \App\Models\Operatore\OperatoreConsenso::VERSIONE,
            'lingua' => 'it', 'testo' => 'prova', 'prova' => true, 'accettato_il' => now(),
        ]);

        $this->actingAs($user)->get(route('app.home', $tenant).'?lingua=it')->assertOk()
            ->assertSee('Max Junior è attivo')->assertSee('Gestisci o revoca')
            ->assertSee(route('admin.assistente-ia.show', $tenant), false)
            ->assertDontSee('Max Junior non è attivo');

        \App\Models\Operatore\OperatoreConsenso::revoca($tenant->id, null);
        $this->actingAs($user)->get(route('app.home', $tenant).'?lingua=it')->assertSee('Max Junior non è attivo');
    }

    public function test_un_account_senza_lingua_resta_in_italiano_anche_col_browser_francese(): void
    {
        [$tenant, $user] = $this->tenant();
        $user->forceFill(['lingua' => null])->save();

        $this->actingAs($user)->withHeader('Accept-Language', 'fr-FR,fr;q=0.9')
            ->get(route('app.home', $tenant))->assertOk()->assertHeader('Content-Language', 'it');
        // chi non è entrato vede ancora la lingua del browser
        auth()->logout();
        $this->withHeader('Accept-Language', 'fr-FR,fr;q=0.9')->get('/')->assertHeader('Content-Language', 'fr');
    }

    public function test_a_business_home_shows_the_one_euro_site_first_and_every_service_without_descriptions(): void
    {
        [$tenant, $user] = $this->tenant();

        $html = $this->actingAs($user)->get(route('app.home', $tenant))->assertOk()
            ->assertSee('Sito web a 1 €')
            ->assertSee(route('admin.sitebuilder.show', $tenant), false)
            ->assertSee('class="ah-grid"', false)
            ->assertSee('Crea promo')->assertSee('Preventivi')->assertSee('Annunci')
            ->getContent();

        // niente spiegazioni dei moduli nella home
        foreach (config('hub.modules') as $module) {
            $this->assertStringNotContainsString($module['description'], $html, $module['key']);
        }
        $this->assertLessThan(strpos($html, 'class="ah-grid"'), strpos($html, 'Sito web a 1 €'));
    }

    public function test_app_pages_show_only_functions_and_send_costs_to_a_separate_page(): void
    {
        [$tenant, $user] = $this->tenant();
        $tenant->update(['trial_ends_at' => now()->addDays(3)]);
        $this->actingAs($user);

        foreach (['app.home', 'admin.promos.index', 'admin.promos.create', 'admin.services.index', 'admin.products.index', 'admin.quotes.index', 'admin.orders.index', 'admin.classifieds.index'] as $route) {
            $response = $this->get(route($route, $tenant))->assertOk();
            foreach (['per continuare', 'Pacchetto mensile', 'promo incluse', 'Demo inclusa', 'Trattenute di Stripe', 'senza costi extra', 'una volta sola', 'A carico dell\'azienda'] as $text) {
                $response->assertDontSee($text, false);
            }
        }

        $this->get(route('app.home', $tenant))->assertSee('Prova: 3 giorni')->assertSee('class="ui-trial"', false);
        $this->get(route('admin.services.index', $tenant))->assertSee('Costi e condizioni')->assertSee(route('terms.economic'), false);
    }

    public function test_a_guest_sees_one_button_to_register_and_comes_back_where_they_were(): void
    {
        $this->post(route('guest.start'), ['type' => 'azienda', 'company_name' => 'Pizzeria Da Gino']);
        $tenant = Tenant::where('slug', 'pizzeria-da-gino')->sole();
        $back = '/admin/tenants/pizzeria-da-gino/sitebuilder';

        $this->get(route('app.home', $tenant))->assertOk()
            ->assertSee('Vuoi andare online?')
            ->assertSee(route('guest.claim'), false);

        $this->get(route('guest.claim', ['torna' => $back]))->assertOk()->assertSee('Email o cellulare');
        $this->post(route('guest.claim.store'), ['contact' => '+39 340 000 1111', 'password' => 'password-di-prova', 'consent' => 1])
            ->assertRedirect($back);

        $this->assertNotNull($tenant->fresh()->guest_verified_at);
        $this->get(route('app.home', $tenant))->assertDontSee('Vuoi andare online?');
        // niente rimandi verso altri siti
        $this->get(route('guest.claim', ['torna' => '//evil.example']))->assertRedirect(route('app.index'));
    }

    public function test_menu_points_to_the_one_euro_site_and_the_home_has_no_register_login_prices_buttons(): void
    {
        $html = $this->get(route('welcome'))->assertOk()->getContent();
        $nav = substr($html, strpos($html, '<nav class="ui-pub"'), 3000);

        $this->assertStringContainsString('Sito a 1 €', $nav);
        $this->assertStringNotContainsString(route('landing.web'), $html);
        $this->assertStringNotContainsString('Registrati gratis', $html);
        $this->assertStringNotContainsString('Hai già un account? Accedi', $html);
        $this->assertStringNotContainsString('id="registrazione"', $html);
        $this->assertStringContainsString(route('site.start'), $html);
    }

    public function test_accedi_page_also_offers_registrati_and_back(): void
    {
        $this->get(route('admin.login'))->assertOk()
            ->assertSee('class="seg"', false)->assertSee(route('registration.create'), false);
        $this->get(route('registration.create'))->assertOk()->assertSee(route('admin.login'), false);
    }

    public function test_every_service_list_always_has_its_add_button(): void
    {
        [$tenant, $user] = $this->tenant();
        $this->actingAs($user);

        $this->get(route('admin.classifieds.index', $tenant))->assertSee('+ Nuovo annuncio');
        $this->get(route('admin.promos.index', $tenant))->assertSee('+ Nuova promo');
        // anche senza Stripe collegato
        $this->get(route('admin.services.index', $tenant))->assertSee('class="fab-bar"', false)->assertSee(route('admin.wizard.show', [$tenant, 'service']), false);
        $this->get(route('admin.products.index', $tenant))->assertSee('class="fab-bar"', false)->assertSee(route('admin.wizard.show', [$tenant, 'product']), false);
        $this->get(route('admin.quotes.index', $tenant))->assertSee('+ Nuovo preventivo');
    }

    public function test_a_private_account_can_make_a_website_too(): void
    {
        [$tenant, $user] = $this->tenant('privato');

        $this->actingAs($user)->get(route('app.home', $tenant))->assertOk()
            ->assertSee('Sito web a 1 €')
            ->assertSee('Annunci');
        $this->get(route('admin.sitebuilder.show', $tenant))->assertOk();
        // prodotti, servizi e preventivi restano di aziende ed enti
        $this->get(route('admin.products.index', $tenant))->assertForbidden();
    }

    public function test_the_app_without_an_account_shows_all_services_and_lets_you_start_as_a_guest(): void
    {
        $this->get(route('app.index'))->assertOk()
            ->assertSee('Sito web a 1 €')
            ->assertSee(route('site.start'), false)
            ->assertSee('data-guest-start="promo"', false)
            ->assertSee(route('guest.start'), false)
            ->assertSee('Accedi')->assertSee('Registrati');
    }

    public function test_starting_as_a_guest_from_a_tile_goes_straight_to_that_service(): void
    {
        $this->post(route('guest.start'), ['type' => 'azienda', 'company_name' => 'Pizzeria Da Gino', 'vai' => 'classifieds'])
            ->assertRedirect(route('admin.classifieds.index', 'pizzeria-da-gino'));

        $this->assertAuthenticated();
    }

    public function test_an_unknown_service_is_refused_and_a_logged_in_user_still_sees_their_businesses(): void
    {
        $this->post(route('guest.start'), ['type' => 'azienda', 'company_name' => 'X', 'vai' => 'billing'])->assertSessionHasErrors('vai');

        [$tenant, $user] = $this->tenant();
        // con una sola attività /app entra subito nella sua home (collaudo 19/12/2026)
        $this->actingAs($user)->get(route('app.index'))->assertRedirect(route('app.home', $tenant));
        $this->get(route('app.home', $tenant))->assertOk()->assertSee('Ferramenta Rossi')->assertDontSee('data-guest-start', false);
    }
}
