<?php

namespace Tests\Feature;

use App\Models\AttivitaTrovata;
use App\Support\ElencoAziende;
use App\Support\Orari;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Gli orari delle schede (elenchi di Max, 29/12/2026): scritti in italiano, letti solo se si capiscono tutti,
 * e «aperto ora» vero sulla pagina del paese e sulla scheda.
 */
class OrariSchedeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.schede_pubbliche.comuni' => ['Senise'], 'hub.schede_pubbliche.indicizza' => false]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_gli_orari_in_italiano_si_leggono_e_quelli_a_meta_no(): void
    {
        $lunedi10 = CarbonImmutable::parse('2026-12-28 10:00', 'Europe/Rome');
        $stato = fn (string $t) => Orari::stato(Orari::leggi($t), $lunedi10)['orario'];

        $this->assertSame('Aperto ora · chiude alle 13:00', $stato('Lun-Ven 9:00-13:00, 15:30-19:00; Sab 9:00-13:00'));
        $this->assertSame('Aperto ora · chiude alle 21:00', $stato('Tutti i giorni 7:00-21:00 circa'));
        $this->assertSame('Chiuso ora · apre domani alle 09:00', $stato('Mar-Sab 9:00-19:00; Dom-Lun chiuso'));
        $this->assertSame('Aperto ora · chiude alle 12:30', $stato('Lunedì, Mercoledì 8.30-12.30'));
        $this->assertSame('Aperto ora · 24 ore su 24', $stato('h24'));
        // una parte non si capisce: niente orario, meglio che «chiuso» a chi è aperto
        $this->assertNull(Orari::leggi('Autoscuola (Via Roma 1): Lun, Mer 9:00-12:00; Sab 9:00-12:00'));
        $this->assertNull(Orari::leggi('su appuntamento'));
    }

    public function test_la_pagina_del_paese_dice_chi_e_aperto_e_lo_mette_prima(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-28 21:00', 'Europe/Rome'));
        $base = ['categoria' => 'Bar', 'categoria_chiave' => 'cafe', 'telefono' => '0973 000000'];
        AttivitaTrovata::registra($base + ['nome' => 'Bar Mattina', 'orari' => 'Lun-Sab 6:00-13:00'], 'Senise', 'segnalata');
        AttivitaTrovata::registra($base + ['nome' => 'Bar Sera', 'orari' => 'Tutti i giorni 18:00-24:00'], 'Senise', 'segnalata');
        AttivitaTrovata::registra($base + ['nome' => 'Bar Strano', 'orari' => 'su appuntamento'], 'Senise', 'segnalata');

        $this->assertNull(AttivitaTrovata::where('nome', 'Bar Strano')->value('orari'));
        $this->get('/attivita/senise?q=bar+aperto+ora')->assertOk()
            ->assertSeeInOrder(['Bar Sera', 'Aperto ora · chiude alle 00:00', 'Bar Strano', 'Bar Mattina', 'Chiuso ora · apre domani alle 06:00'])
            ->assertDontSee('Non conosciamo gli orari di queste attività');

        $sera = AttivitaTrovata::where('nome', 'Bar Sera')->sole();
        $this->get($sera->urlPubblico())->assertOk()->assertSee('Tutti i giorni 18:00-24:00')->assertSee('Aperto ora');
    }

    public function test_dagli_elenchi_entrano_orari_e_insegne_con_il_nome_del_titolare(): void
    {
        $riga = fn (string $nome, string $orari = '') => ['Comune' => 'Senise', 'Ragione_Sociale' => $nome, 'Stato' => 'Attiva', 'Settore' => 'Calzature',
            'Telefono' => '0973 585731', 'Indirizzo' => 'Via Roma 1', 'Orari' => $orari, 'Latitudine' => '40.14', 'Longitudine' => '16.28'];
        $voci = (new ElencoAziende)->pulisci([
            $riga('Happy Walk di Retta Pietro', 'Lun 16:00-20:00; Mar-Sab 9:00-13:00, 16:00-20:00'),
            $riga('Marino di Appella Gina'),
            $riga('Bellusci Rocco'),
            $riga('Brico OK Senise', 'su appuntamento'),
        ])['Senise'];

        $this->assertSame(['Happy Walk di Retta Pietro', 'Brico OK Senise'], array_column($voci, 'nome'));
        $this->assertSame('Lun 16:00-20:00; Mar-Sab 9:00-13:00, 16:00-20:00', $voci[0]['orari']);
        $this->assertSame(40.14, $voci[0]['lat']);
        $this->assertArrayNotHasKey('orari', $voci[1]);
    }

    public function test_un_file_di_soli_orari_completa_e_non_crea_schede_vuote(): void
    {
        AttivitaTrovata::registra(['nome' => 'Ermetelan Viaggi', 'categoria' => 'Agenzia viaggi', 'telefono' => '0973 585735'], 'Senise', 'segnalata');
        $file = base_path('database/data/schede/prova-orari-test.json');
        file_put_contents($file, json_encode(['comune' => 'Senise', 'attivita' => [
            ['nome' => 'Ermetelan Viaggi (Ermete Lan S.r.l.)', 'telefono' => '0973 585735', 'orari' => 'Lun-Ven 9:00-13:00', 'fonte' => 'segnalata'],
            ['nome' => 'Calzature Che Non Esiste', 'orari' => 'Lun-Sab 9:00-13:00', 'lat' => 40.14, 'lon' => 16.28, 'fonte' => 'segnalata'],
        ]]));
        try {
            $this->artisan('schede:importa prova-orari-test')->expectsOutputToContain('Saltate 1')->assertSuccessful();
        } finally {
            @unlink($file);
        }

        $this->assertSame(1, AttivitaTrovata::count());
        $this->assertSame('Lun-Ven 9:00-13:00', AttivitaTrovata::sole()->orari);
    }

    public function test_dalla_mappa_il_nome_e_gia_l_insegna_ma_le_persone_restano_fuori(): void
    {
        $riga = fn (string $nome) => ['Insegna' => 'si', 'Comune' => 'Policoro', 'Ragione_Sociale' => $nome, 'Stato' => 'Attiva', 'Settore' => 'Ristoranti',
            'Telefono' => '0835 0000'.strlen($nome), 'Fonte' => 'https://www.openstreetmap.org/node/1'];
        $voci = (new ElencoAziende)->pulisci([$riga('Lo Spuntino'), $riga('Da Peppe'), $riga('Di Colucci Donato Vito'), $riga('Enrico Massocchi - Skipper')])['Policoro'];

        $this->assertSame(['Lo Spuntino', 'Da Peppe'], array_column($voci, 'nome'));
        // la mappa libera va citata: la fonte è la sua pagina
        $this->assertSame('https://www.openstreetmap.org/node/1', $voci[0]['fonte']);
    }
}

