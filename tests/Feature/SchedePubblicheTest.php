<?php

namespace Tests\Feature;

use App\Models\AttivitaTrovata;
use App\Models\Tenant;
use App\Notifications\AvvisoPrenotazioneNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Schede pubbliche delle attività trovate (Max 19/12/2026): elenco del paese, scheda con fonte e data,
 * «Prendila» (porta al sito veloce compilato) e «Toglila» (esce subito da schede e ricerche).
 */
class SchedePubblicheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.schede_pubbliche.comuni' => ['Senise'], 'hub.schede_pubbliche.indicizza' => false, 'mail.leads_monitor_email' => 'max@example.com']);
        Notification::fake();
    }

    private function scheda(array $d = [], string $comune = 'Senise'): AttivitaTrovata
    {
        return AttivitaTrovata::registra($d + ['nome' => 'Panificio Prova', 'categoria' => 'Panificio', 'categoria_chiave' => 'bakery', 'indirizzo' => 'Via Roma 1, Senise', 'telefono' => '0973 000000'],
            $comune, 'web:https://esempio.it/panificio');
    }

    public function test_il_comando_carica_le_schede_di_senise_con_la_fonte(): void
    {
        $this->artisan('schede:importa', ['paese' => 'senise'])->assertSuccessful();
        $mele = AttivitaTrovata::where('nome', 'Farmacia Mele')->first();
        $this->assertSame('Senise', $mele->comune);
        $this->assertContains('web:https://farmaciamelesenise.it/?page_id=103', $mele->fonti);
        $this->assertGreaterThanOrEqual(40, AttivitaTrovata::where('comune', 'Senise')->count());

        // Segnalata da Max senza pagina pubblica: si vede «Segnalata a inm35.it».
        $tenuta = AttivitaTrovata::where('nome', "Tenuta D'Agostino")->first();
        $this->assertSame(['segnalata'], $tenuta->fonti);
        $this->get($tenuta->urlPubblico())->assertOk()->assertSee('Segnalata a inm35.it');

        // Una seconda volta non fa doppioni.
        $prima = AttivitaTrovata::count();
        $this->artisan('schede:importa', ['paese' => 'senise'])->assertSuccessful();
        $this->assertSame($prima, AttivitaTrovata::count());
    }

    public function test_elenco_e_scheda_con_fonte_da_verificare_e_niente_google_finche_max_non_lo_accende(): void
    {
        $a = $this->scheda();

        $this->get('/attivita/senise')->assertOk()->assertSee('Panificio Prova')->assertSee('Panificio')->assertSee('noindex', false);
        $this->get($a->urlPubblico())->assertOk()
            ->assertSee('Panificio Prova')->assertSee('Da verificare')->assertSee('esempio.it')
            ->assertSee('Sei il titolare? Prendila')->assertSee('Toglila')->assertSee('noindex', false);

        // Link vecchio o sbagliato: rimanda a quello giusto.
        $this->get('/attivita/senise/'.$a->id)->assertRedirect($a->urlPubblico());

        config(['hub.schede_pubbliche.indicizza' => true]);
        $this->get($a->urlPubblico())->assertOk()->assertDontSee('noindex', false);
        $this->get(route('sitemap'))->assertOk()->assertSee($a->urlPubblico(), false)->assertSee(url('/attivita/senise'), false);
        config(['hub.schede_pubbliche.indicizza' => false]);
        \Illuminate\Support\Facades\Cache::forget('sitemap.xml');
        $this->get(route('sitemap'))->assertOk()->assertDontSee($a->urlPubblico(), false);
    }

    public function test_paesi_non_accesi_e_schede_gia_prese_non_si_vedono(): void
    {
        $altrove = $this->scheda(['nome' => 'Bar Altrove'], 'Noepoli');
        $this->get('/attivita/noepoli')->assertNotFound();
        $this->get($altrove->urlPubblico())->assertNotFound();

        $presa = $this->scheda(['nome' => 'Bar Preso']);
        $presa->forceFill(['tenant_id' => Tenant::create(['name' => 'Bar Preso', 'type' => 'azienda', 'slug' => 'bar-preso'])->id])->save();
        $this->get('/attivita/senise')->assertNotFound(); // l'unica scheda è già un'attività iscritta
    }

    public function test_toglila_la_toglie_subito_da_schede_e_ricerche_e_avvisa_max(): void
    {
        $a = $this->scheda();
        $this->scheda(['nome' => 'Altra Bottega']);

        $this->post(route('schede.togli', $a->id), ['motivo' => 'Ho chiuso'])->assertRedirect('/attivita/senise');
        $this->assertSame('rimossa', $a->fresh()->stato);
        $this->get($a->urlPubblico())->assertNotFound();
        $this->get('/attivita/senise')->assertOk()->assertDontSee('Panificio Prova')->assertSee('Altra Bottega');
        $this->assertFalse(AttivitaTrovata::pubbliche()->whereKey($a->id)->exists());
        Notification::assertSentOnDemandTimes(AvvisoPrenotazioneNotification::class, 1);

        // Ritrovata da una ricerca: resta tolta.
        $this->assertSame('rimossa', AttivitaTrovata::registra(['nome' => 'Panificio Prova'], 'Senise', 'osm:node/1')->stato);
    }

    public function test_chi_ha_chiesto_di_non_comparire_non_compare_mai(): void
    {
        $a = $this->scheda(['nome' => 'Avv. Teresa De Fina']);
        $this->assertSame('rimossa', $a->stato);
        $this->assertSame('rimossa', AttivitaTrovata::registra(['nome' => 'Studio Legale De Fina'], 'Senise', 'osm:node/9')->stato);
        $this->assertSame('nascosta', $this->scheda(['nome' => 'Ferramenta Fina'])->fresh()->stato);
        $this->artisan('schede:importa', ['paese' => 'senise'])->assertSuccessful();
        $this->assertSame(0, AttivitaTrovata::pubbliche()->get()->filter(fn ($x) => str_contains(Str::slug($x->nome), 'de-fina'))->count());
    }

    public function test_le_parole_dei_servizi_entrano_nella_ricerca_senza_doppioni(): void
    {
        $this->artisan('schede:importa', ['paese' => 'senise'])->assertSuccessful();
        $this->artisan('schede:importa', ['paese' => 'senise'])->assertSuccessful();
        $f = AttivitaTrovata::where('nome', 'Ferramenta Avvitasvita')->first();
        $this->assertStringContainsString('duplicazionechiavi', $f->paroleProdotti());
        $this->assertSame(1, substr_count($f->paroleProdotti(), 'duplicazionechiavi'));
    }

    public function test_i_robot_non_tolgono_schede(): void
    {
        $a = $this->scheda();
        $this->post(route('schede.togli', $a->id), ['sito' => 'http://spam'])->assertSessionHasErrors('sito');
        $this->assertSame('nascosta', $a->fresh()->stato);
    }

    public function test_prendila_apre_il_sito_veloce_compilato_e_avvisa_max(): void
    {
        $a = $this->scheda();

        $this->post(route('schede.prendi', $a->id))->assertRedirect(route('site.start', ['ref' => 'campagna-scheda']));
        $this->assertSame($a->id, session('scheda_presa'));
        $this->assertSame('Panificio Prova', session('_old_input.name'));
        $this->assertSame('Senise', session('_old_input.comune'));
        Notification::assertSentOnDemandTimes(AvvisoPrenotazioneNotification::class, 1);

        $this->get(route('site.start', ['ref' => 'campagna-scheda']))->assertOk()->assertSee('value="Panificio Prova"', false);
    }

    public function test_la_privacy_spiega_le_schede(): void
    {
        $this->get(route('privacy'))->assertOk()->assertSee('id="schede"', false)->assertSee('Toglila');
    }
}
