<?php

namespace Tests\Feature;

use App\Http\Controllers\RegistrationController;
use App\Models\RichiestaDomanda;
use App\Models\RichiestaRicerca;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Fase 6: i numeri per la dashboard dell'azienda e il cruscotto di Max su piramide35 (chiamate firmate). */
class CruscottoRicercheTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'segreto-di-prova';

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.leads_monitor_email' => 'max@example.com', 'hub.annunci_condivisi.secret' => self::SECRET, 'hub.ricerca.domande_aziende' => false]);
        Notification::fake();
    }

    private function firmata(string $azione, array $body)
    {
        $json = json_encode($body);
        $ts = (string) time();

        return $this->call('POST', '/api/annunci-condivisi/'.$azione, [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_TIMESTAMP' => $ts, 'HTTP_X_HUB_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$json, self::SECRET),
        ], $json);
    }

    public function test_l_azienda_vede_quante_volte_e_stata_trovata_e_le_domande(): void
    {
        [$tenant] = RegistrationController::createAccount('azienda', 'Ferramenta Rossi', 'Ferramenta Rossi', 'rossi@example.com', null, null, 'test');
        $tenant->update(['comune' => 'Senise', 'settore' => 'Ferramenta', 'description' => 'Vendiamo viti, chiodi e trapani']);

        $this->firmata('cerca', ['q' => 'trapani', 'comune' => 'Senise'])->assertOk()->assertJsonPath('attivita.0.nome', 'Ferramenta Rossi');
        $this->firmata('cerca', ['q' => 'viti', 'comune' => 'Senise'])->assertOk();
        $this->assertSame([$tenant->id], RichiestaRicerca::first()->aziende);

        $altra = RichiestaRicerca::create(['testo' => 'saldatrice', 'comune' => 'Senise', 'trovati' => 0, 'stato' => 'aperta']);
        RichiestaDomanda::create(['richiesta_id' => $altra->id, 'tenant_id' => $tenant->id]);

        $this->firmata('azienda', ['email' => 'rossi@example.com'])->assertOk()
            ->assertJsonPath('trovata', true)->assertJsonPath('tipo', 'azienda')
            ->assertJsonPath('numeri.trovata_7', 2)->assertJsonPath('numeri.domande_30', 1)
            ->assertJsonPath('domande.0.testo', 'saldatrice')
            ->assertJsonPath('domande.0.risposta', null);
    }

    public function test_cruscotto_di_max_con_ricerche_non_trovate_e_firma_obbligatoria(): void
    {
        foreach (['idraulico', 'idraulico', 'sarta'] as $q) {
            RichiestaRicerca::create(['testo' => $q, 'comune' => 'Senise', 'trovati' => 0, 'stato' => 'aperta']);
        }
        RichiestaRicerca::create(['testo' => 'pane', 'comune' => 'Senise', 'trovati' => 2, 'stato' => 'trovata']);
        RichiestaRicerca::create(['testo' => 'prova di Max', 'comune' => 'Senise', 'email' => 'max@example.com', 'trovati' => 0, 'stato' => 'aperta']);

        $this->postJson('/api/annunci-condivisi/cruscotto', [])->assertUnauthorized();
        $this->firmata('cruscotto', [])->assertOk()
            ->assertJsonPath('oggi.totale', 4)->assertJsonPath('oggi.trovate', 1)
            ->assertJsonPath('non_trovate.0.testo', 'idraulico')->assertJsonPath('non_trovate.0.volte', 2)
            ->assertJsonCount(2, 'non_trovate');
    }
}
