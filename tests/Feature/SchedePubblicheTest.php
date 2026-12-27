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

        // La pagina del paese non è un elenco: la scheda esce solo se la cerchi
        $this->get('/attivita/senise')->assertOk()->assertDontSee('Panificio Prova')->assertSee('noindex', false);
        $this->get('/attivita/senise?q=panificio')->assertOk()->assertSee('Panificio Prova')->assertSee('Via Roma 1, Senise');
        $this->get($a->urlPubblico())->assertOk()
            ->assertSee('Panificio Prova')->assertSee('Da verificare')->assertSee('esempio.it')
            ->assertSee('Sei il titolare?')->assertSee('Toglila')->assertSee('noindex', false);

        // Link vecchio o sbagliato: rimanda a quello giusto.
        $this->get('/attivita/senise/'.$a->id)->assertRedirect($a->urlPubblico());

        config(['hub.schede_pubbliche.indicizza' => true]);
        $this->get($a->urlPubblico())->assertOk()->assertDontSee('noindex', false);
        $this->get(route('sitemap'))->assertOk()->assertSee($a->urlPubblico(), false)->assertDontSee('<loc>'.url('/attivita/senise').'</loc>', false);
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
        $this->get('/attivita/senise?q=panificio bottega')->assertOk()->assertDontSee('Panificio Prova')->assertSee('Altra Bottega');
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

        $dati = ['nome' => 'Anna Rossi', 'telefono' => '340 123 4567', 'consenso' => '1'];
        $this->post(route('schede.prendi', $a->id), $dati)->assertRedirect(route('schede.richiesta', $a->id));
        $this->get(route('schede.continua', $a->id))->assertRedirect(route('site.start', ['ref' => 'campagna-scheda']));
        $this->assertSame($a->id, session('scheda_presa'));
        $this->assertSame('Panificio Prova', session('_old_input.name'));
        $this->assertSame('Senise', session('_old_input.comune'));
        Notification::assertSentOnDemandTimes(AvvisoPrenotazioneNotification::class, 1); // a Max subito, con nome e cellulare

        $this->get(route('site.start', ['ref' => 'campagna-scheda']))->assertOk()->assertSee('value="Panificio Prova"', false);
    }

    public function test_la_scheda_offre_il_sito_gratis_e_i_servizi_col_credito_in_regalo(): void
    {
        config(['services.hub_billing.pay_per_use.welcome_credit_cents' => 1500]);
        $a = $this->scheda();

        $this->get($a->urlPubblico())->assertOk()
            ->assertSee('Sei il titolare?')
            ->assertSee('Vuoi creare un sito web gratis?')
            ->assertSee('Con i 15 € in regalo puoi anche:')
            ->assertSee('name="vuole" value="promo"', false)
            ->assertSee('name="vuole" value="magazzino"', false);

        // Ogni tasto dei servizi parte dal sito già compilato; un valore inventato vale «sito».
        $dati = ['nome' => 'Anna Rossi', 'telefono' => '340 123 4567', 'consenso' => '1'];
        $this->post(route('schede.prendi', $a->id), [...$dati, 'vuole' => 'promo'])->assertRedirect(route('schede.richiesta', $a->id));
        $this->post(route('schede.prendi', $a->id), [...$dati, 'vuole' => '<script>'])->assertRedirect(route('schede.richiesta', $a->id));
        // I tasti si ricordano per la richiesta che parte a registrazione finita.
        $this->assertSame(['promo', 'sito'], session('scheda_vuole'));
        $this->assertSame(['promo', 'sito'], \App\Models\RichiestaTitolare::sole()->tasti());
        Notification::assertSentOnDemandTimes(AvvisoPrenotazioneNotification::class, 1);
    }

    /** Legge il primo blocco di dati strutturati della pagina. */
    private function datiGoogle(string $html): array
    {
        $this->assertSame(1, preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m), 'Mancano i dati per Google');

        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_la_scheda_ha_i_dati_per_google_titolo_e_descrizione(): void
    {
        $a = $this->scheda(['nome' => 'Farmacia </script> Prova', 'categoria' => 'Farmacia', 'categoria_chiave' => 'pharmacy', 'indirizzo' => 'Via Roma 1, Senise',
            'lat' => 40.14, 'lon' => 16.29, 'social' => ['https://facebook.com/farmaciaprova']]);

        $html = $this->get($a->urlPubblico())->assertOk()
            ->assertSee('<title>Farmacia &lt;/script&gt; Prova a Senise: indirizzo e telefono — inm35.it</title>', false)
            ->assertSee('Farmacia a Senise. Indirizzo: Via Roma 1, Senise. Telefono: 0973 000000.', false)
            ->getContent();

        $dati = $this->datiGoogle($html);
        [$attivita, $briciole] = $dati['@graph'];
        $this->assertSame('Pharmacy', $attivita['@type']);
        $this->assertSame('Farmacia </script> Prova', $attivita['name']);
        $this->assertSame('0973 000000', $attivita['telephone']);
        $this->assertSame(['@type' => 'PostalAddress', 'streetAddress' => 'Via Roma 1', 'addressLocality' => 'Senise', 'addressCountry' => 'IT'], $attivita['address']);
        $this->assertSame(40.14, $attivita['geo']['latitude']);
        $this->assertSame(['https://facebook.com/farmaciaprova'], $attivita['sameAs']);
        $this->assertArrayNotHasKey('email', $attivita);
        $this->assertArrayNotHasKey('aggregateRating', $attivita);
        $this->assertSame('BreadcrumbList', $briciole['@type']);
        $this->assertSame($a->urlPubblico(), end($briciole['itemListElement'])['item']);

        // Categoria sconosciuta e niente indirizzo: attività locale generica, «dove si trova».
        $b = $this->scheda(['nome' => 'Bottega Strana', 'categoria' => null, 'categoria_chiave' => 'boh', 'indirizzo' => null, 'telefono' => null]);
        $html = $this->get($b->urlPubblico())->assertOk()->assertSee('Bottega Strana a Senise: dove si trova', false)->getContent();
        $this->assertSame('LocalBusiness', $this->datiGoogle($html)['@graph'][0]['@type']);
        $this->assertArrayNotHasKey('telephone', $this->datiGoogle($html)['@graph'][0]);
    }

    public function test_la_pagina_del_paese_e_una_ricerca_non_un_elenco(): void
    {
        config(['hub.schede_pubbliche.indicizza' => true]);
        $this->scheda();
        $this->scheda(['nome' => 'Bar Centrale', 'categoria' => 'Bar', 'servizi' => ['caffe', 'aperitivo']]);
        $this->scheda(['nome' => 'Bar Tolto', 'categoria' => 'Bar'])->update(['stato' => 'rimossa']);

        // Anche con Google acceso la pagina del paese resta fuori (noindex) e non ha l'elenco per Google
        $html = $this->get('/attivita/senise')->assertOk()
            ->assertSee('<title>Cerca attività a Senise — inm35.it</title>', false)->assertSee('noindex, follow', false)
            ->assertSee('Cosa cerchi a Senise?')->assertDontSee('Panificio Prova')->assertDontSee('Bar Centrale')->getContent();
        $this->assertStringNotContainsString('ItemList', $html);

        $this->get('/attivita/senise?q=bar')->assertOk()->assertSee('Bar Centrale')->assertDontSee('Bar Tolto')->assertDontSee('Panificio Prova');
        $this->get('/attivita/senise?q=aperitivo')->assertOk()->assertSee('Bar Centrale');
        $this->get('/attivita/senise?q=dentista')->assertOk()->assertSee('Nessuna attività trovata per «dentista».', false)
            ->assertSee(route('search', ['q' => 'dentista', 'paese' => 'Senise']));
    }

    public function test_la_privacy_spiega_le_schede(): void
    {
        $this->get(route('privacy'))->assertOk()->assertSee('id="schede"', false)->assertSee('Toglila');
    }
}
