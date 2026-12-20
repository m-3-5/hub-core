<?php

namespace Tests\Feature;

use App\Models\AttivitaTrovata;
use App\Support\Correttore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ricerca seria (Max 20/12/2026): per paese, settore, prodotto o servizio, anche con parole simili («pane» → panificio)
 * e con gli errori di battitura («farmaca» → farmacia). Le schede escono solo cercando, mai in elenco.
 */
class RicercaTolleranteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.schede_pubbliche.comuni' => ['Senise', 'Teana'], 'hub.schede_pubbliche.indicizza' => false, 'hub.ricerca.web' => false]);
    }

    private function scheda(string $nome, string $categoria, ?string $chiave, string $comune = 'Senise', array $altro = []): AttivitaTrovata
    {
        return AttivitaTrovata::registra(['nome' => $nome, 'categoria' => $categoria, 'categoria_chiave' => $chiave,
            'indirizzo' => 'Via Roma 1, '.$comune, 'telefono' => '0973 000000'] + $altro, $comune, 'segnalata');
    }

    public function test_il_correttore_sistema_gli_errori_e_lascia_stare_le_parole_giuste(): void
    {
        $this->scheda('Farmacia Pisano', 'Farmacia', 'pharmacy');

        $this->assertSame('farmacia', Correttore::correggi('farmacai', 'Senise'));
        $this->assertSame('idraulico', Correttore::correggi('idraulco', 'Senise'));
        $this->assertSame('elettricista', Correttore::correggi('elettricsta'));
        $this->assertSame('hotel', Correttore::correggi('hotle'));
        $this->assertSame('parrucchiere', Correttore::correggi('parucchiere'));
        $this->assertSame('cerco farmacia', Correttore::correggi('cerco farmacai', 'Senise'));
        // Niente da correggere: parole giuste, inizi di parola («farmaca» trova già farmacia), parole vuote, numeri
        $this->assertNull(Correttore::correggi('farmacia'));
        $this->assertNull(Correttore::correggi('farmaca'));
        $this->assertNull(Correttore::correggi('panif'));
        $this->assertNull(Correttore::correggi('vorrei 12345'));
        // Troppo lontana da tutto: meglio niente che una parola a caso
        $this->assertNull(Correttore::correggi('zzqxwkj'));
    }

    public function test_la_pagina_del_paese_trova_con_le_parole_simili_e_con_gli_errori(): void
    {
        $this->scheda('Panificio Germano', 'Panificio', 'bakery');
        $this->scheda('Farmacia Pisano', 'Farmacia', 'pharmacy');
        $this->scheda('Hotel Teana', 'Albergo', 'hotel', 'Teana');

        // «pane» non è nel nome, ma è il tipo «panificio»
        $this->get('/attivita/senise?q=pane')->assertOk()->assertSee('Panificio Germano')->assertDontSee('Farmacia Pisano');
        // errore di battitura: lo corregge e lo dice
        $this->get('/attivita/senise?q=farmacai')->assertOk()->assertSee('Farmacia Pisano')->assertSee('Forse cercavi «farmacia»', false)
            ->assertDontSee('Panificio Germano');
        // le schede di un altro paese non escono
        $this->get('/attivita/senise?q=hotel')->assertOk()->assertDontSee('Hotel Teana');
        $this->get('/attivita/teana?q=hotle')->assertOk()->assertSee('Hotel Teana');
        // senza ricerca: niente elenco
        $this->get('/attivita/senise')->assertOk()->assertDontSee('Panificio Germano')->assertDontSee('Farmacia Pisano');
    }

    public function test_cerca_di_inm35_mostra_le_schede_del_paese_solo_se_cercate(): void
    {
        $this->scheda('Panificio Germano', 'Panificio', 'bakery');
        $this->scheda('Farmacia Pisano', 'Farmacia', 'pharmacy');

        $this->get('/cerca?q=pane&paese=Senise')->assertOk()->assertSee('Altre attività a Senise')
            ->assertSee('Panificio Germano')->assertSee('/attivita/senise/', false)->assertDontSee('Farmacia Pisano');
        $this->get('/cerca?q=farmacai&paese=Senise')->assertOk()->assertSee('Farmacia Pisano')->assertSee('Forse cercavi «farmacia»', false);
        // senza paese niente schede (non si sa dove)
        $this->get('/cerca?q=pane')->assertOk()->assertDontSee('Panificio Germano');
    }

    public function test_l_api_di_piramide35_dice_la_parola_corretta(): void
    {
        $secret = 'segreto-di-prova';
        config(['hub.annunci_condivisi.secret' => $secret]);
        $json = json_encode(['q' => 'farmacai', 'comune' => 'Senise', 'salva' => false]);
        $ts = (string) time();

        $this->call('POST', '/api/annunci-condivisi/cerca', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_TIMESTAMP' => $ts, 'HTTP_X_HUB_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$json, $secret),
        ], $json)->assertOk()->assertJsonPath('corretta', 'farmacia');
    }
}
