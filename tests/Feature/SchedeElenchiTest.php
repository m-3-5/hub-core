<?php

namespace Tests\Feature;

use App\Models\AttivitaTrovata;
use App\Support\ElencoAziende;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Elenchi di aziende di Max (20/12/2026): pulizia del CSV (doppioni, chiuse, persone, niente dati privati),
 * importazione senza doppioni nelle schede già presenti e i paesi intorno a Senise.
 */
class SchedeElenchiTest extends TestCase
{
    use RefreshDatabase;

    private const INTESTAZIONE = 'Comune;Provincia;CAP;Corona;Distanza_da_Senise_km;Ragione_Sociale;Forma_Giuridica;Stato;Settore;Cosa_Fa_o_Offre;Hashtag;Fatturato_Euro;Partita_IVA;Codice_ATECO;Indirizzo;Telefono;PEC_o_Email;Sito_Web;Fonte_Dati';

    private function riga(array $d): array
    {
        return array_merge(array_fill_keys(explode(';', self::INTESTAZIONE), ''), ['Comune' => 'Noepoli', 'Stato' => 'Attiva'], $d);
    }

    public function test_la_pulizia_toglie_chiuse_persone_e_senza_contatti_e_unisce_i_doppioni(): void
    {
        $p = new ElencoAziende;
        $out = $p->pulisci([
            $this->riga(['Ragione_Sociale' => 'Panificio Germano', 'Telefono' => '+39 0973 111111', 'Indirizzo' => 'Via Roma 3, 85035 Noepoli (PZ)', 'Hashtag' => '#Pane #Panificio #Noepoli #Basilicata', 'Partita_IVA' => '01234567890', 'Fatturato_Euro' => '€ 100.000', 'PEC_o_Email' => 'pane@pec.it']),
            $this->riga(['Ragione_Sociale' => 'Panificio Germano di Germano Alessandro Antonio', 'Partita_IVA' => '01234567890', 'Sito_Web' => 'https://www.panificiogermano.it/', 'Indirizzo' => '85035 Noepoli (PZ)']),
            $this->riga(['Ragione_Sociale' => 'EDIL ROSSI SRL IN LIQUIDAZIONE', 'Telefono' => '0973 222222', 'Stato' => 'In liquidazione']),
            $this->riga(['Ragione_Sociale' => 'Bar Vecchio', 'Telefono' => '0973 222223', 'Stato' => 'Da verificare - possibile cessazione']),
            $this->riga(['Ragione_Sociale' => 'Germano Alessandro', 'Telefono' => '0973 111111']),
            $this->riga(['Ragione_Sociale' => 'Avv. Mario Bianchi', 'Telefono' => '0973 333333']),
            $this->riga(['Ragione_Sociale' => 'Studio Notarile Anna Verdi', 'Indirizzo' => 'Corso Roma 5, Noepoli']),
            $this->riga(['Ragione_Sociale' => 'FRATELLI SRLS', 'Indirizzo' => '85035 Noepoli (PZ)', 'Cosa_Fa_o_Offre' => 'Società registrata sul territorio comunale']),
            // Stesso telefono ma attività diversa: non si uniscono
            $this->riga(['Ragione_Sociale' => 'B&B Rosso Paprika', 'Telefono' => '347 7481199']),
            $this->riga(['Ragione_Sociale' => 'Ferramenta Avvitasvita', 'Telefono' => '347 7481199', 'Cosa_Fa_o_Offre' => 'Ferramenta, utensili, bar di quartiere']),
            $this->riga(['Ragione_Sociale' => 'SERGIO PETROLI SRL', 'Comune' => 'Chiaromonte', 'Telefono' => '0973 571195 / 0973 629049', 'Sito_Web' => 'https://www.facebook.com/sergiopetroli']),
        ]);

        $this->assertSame(['Noepoli', 'Chiaromonte'], array_keys($out));
        $noepoli = collect($out['Noepoli'])->keyBy('nome');
        $this->assertEqualsCanonicalizing(['Panificio Germano', 'B&B Rosso Paprika', 'Ferramenta Avvitasvita'], $noepoli->keys()->all());

        // Il doppione ha completato la voce con il sito, che diventa la fonte
        $pane = $noepoli['Panificio Germano'];
        $this->assertSame('https://www.panificiogermano.it/', $pane['sito']);
        $this->assertSame('https://www.panificiogermano.it/', $pane['fonte']);
        $this->assertSame('Via Roma 3, Noepoli', $pane['indirizzo']);
        $this->assertSame('0973 111111', $pane['telefono']);
        $this->assertSame(['Panificio e pastificio', 'bakery'], [$pane['categoria'], $pane['categoria_chiave']]);
        $this->assertSame(['pane', 'panificio'], $pane['servizi']);
        // Mai fatturato, email, PEC o partita IVA
        $this->assertSame([], array_intersect(array_keys($pane), ['fatturato', 'email', 'pec', 'partita_iva', '_piva']));
        $this->assertStringNotContainsString('pec.it', json_encode($out));
        $this->assertStringNotContainsString('100.000', json_encode($out));

        // La categoria viene prima dal nome: «Ferramenta», anche se la descrizione dice «bar»
        $this->assertSame('hardware', $noepoli['Ferramenta Avvitasvita']['categoria_chiave']);
        $this->assertSame('segnalata', $noepoli['B&B Rosso Paprika']['fonte']);

        // Nome in maiuscolo reso leggibile, solo il primo numero, Facebook tra i social
        $sergio = $out['Chiaromonte'][0];
        $this->assertSame('Sergio Petroli Srl', $sergio['nome']);
        $this->assertSame('0973 571195', $sergio['telefono']);
        $this->assertSame(['https://www.facebook.com/sergiopetroli'], $sergio['social']);
        $this->assertArrayNotHasKey('sito', $sergio);

        $this->assertSame(1, $p->doppioni);
        $this->assertSame(['chiusa o in liquidazione' => 2, 'solo nome e cognome, senza insegna' => 1, 'professionista o persona' => 2, 'nessun telefono, via o sito' => 1], $p->scartate);
    }

    public function test_le_attivita_gia_nelle_schede_non_si_ripetono(): void
    {
        $out = (new ElencoAziende)->pulisci([
            $this->riga(['Ragione_Sociale' => 'Farmacia Dott. Mele', 'Telefono' => '0973 683541']),
            $this->riga(['Ragione_Sociale' => 'Bar Nuovo', 'Telefono' => '0973 683541']),
        ], [['nome' => 'Farmacia Mele', 'telefono' => '0973 683541']]);

        $this->assertSame(['Bar Nuovo'], array_column($out['Noepoli'], 'nome'));
    }

    public function test_senza_contatti_restano_fuori_persone_e_nomi_generici(): void
    {
        $p = new ElencoAziende;
        $out = $p->pulisci([
            $this->riga(['Ragione_Sociale' => 'Barletta Vincenzo']),
            $this->riga(['Ragione_Sociale' => 'Fiore Maria Rosa']),
            $this->riga(['Ragione_Sociale' => 'Labanca Giuseppe Salvatore']),
            $this->riga(['Ragione_Sociale' => 'Villani Marco Salvatore']),
            $this->riga(['Ragione_Sociale' => 'Alimentari']),
            $this->riga(['Ragione_Sociale' => 'Bar Centrale']),
            $this->riga(['Ragione_Sociale' => 'Fiori di Campo Srl']),
            $this->riga(['Ragione_Sociale' => 'Villa Cheta Elite Srl']),
        ], [], true);

        $this->assertSame(['Bar Centrale', 'Fiori di Campo Srl', 'Villa Cheta Elite Srl'], array_column($out['Noepoli'], 'nome'));
        $this->assertSame(['solo nome e cognome, senza insegna' => 4, 'nome generico, senza insegna' => 1], $p->scartate);
    }

    public function test_la_categoria_viene_da_cosa_fa_prima_degli_hashtag(): void
    {
        $out = (new ElencoAziende)->pulisci([
            $this->riga(['Ragione_Sociale' => 'Clemente Srl', 'Indirizzo' => 'Via Alvino, Noepoli', 'Cosa_Fa_o_Offre' => "Fabbricazione di macchinari per l'industria alimentare", 'Hashtag' => '#IndustriaMeccanica #ConcessionarieAuto']),
            $this->riga(['Ragione_Sociale' => 'Taverna Rovita Snc', 'Indirizzo' => 'Via Rovita, Noepoli', 'Hashtag' => '#Hotel #Ristorante']),
            $this->riga(['Ragione_Sociale' => 'V.I.M. Srl', 'Indirizzo' => 'Via delle Fiere, Noepoli', 'Cosa_Fa_o_Offre' => "Commercio all'ingrosso di prodotti farmaceutici e parafarmaci"]),
        ]);

        $this->assertSame(['Industria e produzione', 'Ristorante e pizzeria', "Commercio all'ingrosso"], array_column($out['Noepoli'], 'categoria'));
    }

    public function test_il_comando_salta_piu_file_gia_fatti(): void
    {
        $csv = tempnam(sys_get_temp_dir(), 'elenco');
        file_put_contents($csv, "\xEF\xBB\xBF".self::INTESTAZIONE."\n"
            ."Teana;PZ;85032;;;BAR UNO SRL;S.r.l.;Attiva;;;;;;;;0973 000001;;;\n"
            ."Teana;PZ;85032;;;BAR DUE SRL;S.r.l.;Attiva;;;;;;;;0973 000002;;;\n"
            ."Teana;PZ;85032;;;BAR TRE SRL;S.r.l.;Attiva;;;;;;;;;;;\n");
        $scrivi = fn ($nome, $voci) => file_put_contents(base_path("database/data/schede/$nome.json"), json_encode(['comune' => 'Teana', 'attivita' => $voci]));

        try {
            $scrivi('prova-a', [['nome' => 'Bar Uno Srl', 'telefono' => '0973 000001']]);
            $scrivi('prova-b', [['nome' => 'Bar Due Srl', 'telefono' => '0973 000002']]);
            $this->artisan('schede:da-elenco', ['csv' => [$csv], '--file' => 'prova-c', '--salta' => 'prova-a,prova-b', '--anche-senza-contatti' => true])->assertSuccessful();
            $dati = json_decode((string) file_get_contents(base_path('database/data/schede/prova-c.json')), true);
            $this->assertSame(['Bar Tre Srl'], array_column($dati['attivita'], 'nome'));
            $this->assertStringContainsString('anche senza contatti', $dati['nota']);
        } finally {
            @unlink($csv);
            foreach (['a', 'b', 'c'] as $x) {
                @unlink(base_path("database/data/schede/prova-$x.json"));
            }
        }
    }

    public function test_il_comando_scrive_i_file_dei_paesi(): void
    {
        $csv = tempnam(sys_get_temp_dir(), 'elenco');
        file_put_contents($csv, "\xEF\xBB\xBF".self::INTESTAZIONE."\n"
            ."Teana;PZ;85032;Seconda corona;11.9;BAR CENTRALE TEANA SRL;S.r.l.;Attiva;Ristorazione;Bar;#Bar #Teana;€ 1;;;\"Via Roma 1, 85032 Teana (PZ)\";0973 000001;;;Prova\n");

        try {
            $this->artisan('schede:da-elenco', ['csv' => [$csv], '--file' => 'prova-teana'])->assertSuccessful();
            $f = base_path('database/data/schede/prova-teana.json');
            $dati = json_decode((string) file_get_contents($f), true);
            $this->assertSame('Teana', $dati['comune']);
            $this->assertSame('Bar Centrale Teana Srl', $dati['attivita'][0]['nome']);
            $this->assertSame('cafe', $dati['attivita'][0]['categoria_chiave']);
        } finally {
            @unlink($csv);
            @unlink(base_path('database/data/schede/prova-teana.json'));
        }
    }

    public function test_l_importazione_completa_la_scheda_scritta_in_un_altro_modo(): void
    {
        config(['hub.schede_pubbliche.comuni' => ['Senise']]);
        $mele = AttivitaTrovata::registra(['nome' => 'Farmacia Dott. Mele', 'categoria' => 'Farmacia'], 'Senise', 'osm:node/1');
        $ferr = AttivitaTrovata::registra(['nome' => 'Ferramenta Avvitasvita', 'telefono' => '347 7481199'], 'Senise', 'osm:node/2');
        $f = base_path('database/data/schede/prova-import.json');
        file_put_contents($f, json_encode(['comune' => 'Senise', 'attivita' => [
            ['nome' => 'Farmacia Mele', 'telefono' => '0973 683541', 'fonte' => 'https://farmaciamelesenise.it/'],
            ['nome' => 'B&B Rosso Paprika', 'telefono' => '347 7481199', 'fonte' => 'segnalata'],
        ]]));

        try {
            $this->artisan('schede:importa', ['paese' => ['prova-import']])->assertSuccessful();
        } finally {
            @unlink($f);
        }

        $this->assertSame(3, AttivitaTrovata::count());
        $this->assertSame('0973 683541', $mele->fresh()->telefono);
        $this->assertContains('web:https://farmaciamelesenise.it/', $mele->fresh()->fonti);
        $this->assertTrue(AttivitaTrovata::where('nome', 'B&B Rosso Paprika')->exists());
        $this->assertSame(['osm:node/2'], $ferr->fresh()->fonti);
    }

    public function test_i_file_dei_paesi_si_caricano_tutti_e_le_pagine_si_aprono(): void
    {
        $this->artisan('schede:importa', ['--tutti' => true])->assertSuccessful();
        $this->artisan('schede:importa')->assertFailed();

        foreach (glob(base_path('database/data/schede/*.json')) as $file) {
            $dati = json_decode((string) file_get_contents($file), true);
            $this->assertContains($dati['comune'], config('hub.schede_pubbliche.comuni'), basename($file).': paese non acceso');
            foreach ($dati['attivita'] as $a) {
                $this->assertSame([], array_intersect(array_keys($a), ['email', 'pec', 'fatturato', 'partita_iva']), basename($file).': '.$a['nome']);
            }
        }

        // Paesi con l'apostrofo e con più parole
        $this->get('/attivita/santarcangelo')->assertOk()->assertSee("Cosa cerchi a Sant&#039;Arcangelo?", false);
        $this->get('/attivita/san-giorgio-lucano?q=hotel')->assertOk()->assertSee('Hotel San Giorgio');
        $this->get('/attivita/castronuovo-di-santandrea')->assertOk();
        $hotel = AttivitaTrovata::where('nome', 'Hotel San Giorgio')->first();
        $this->get($hotel->urlPubblico())->assertOk()->assertSee('Hotel San Giorgio a San Giorgio Lucano');

        // Il doppione di Senise già nelle schede non è stato ricreato dall'elenco
        $this->assertSame(1, AttivitaTrovata::where('comune', 'Senise')->where('telefono', '0973 683541')->count());
    }
}
