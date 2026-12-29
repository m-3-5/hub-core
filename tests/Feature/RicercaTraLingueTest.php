<?php

namespace Tests\Feature;

use App\Http\Controllers\RegistrationController;
use App\Models\Tenant;
use App\Support\RicercaLingue;
use App\Support\RicercaLocale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ricerca tra lingue senza IA (Max 16/12/2026): «pharmacie», «boulangerie», «Apotheke» trovano le attività italiane, e viceversa. */
class RicercaTraLingueTest extends TestCase
{
    use RefreshDatabase;

    private function azienda(string $nome, string $email, array $dati): Tenant
    {
        [$tenant] = RegistrationController::createAccount('azienda', $nome, $nome, $email, null, null, 'test');
        $tenant->update($dati);

        return $tenant->fresh();
    }

    public function test_varianti_in_italiano_e_nelle_altre_lingue(): void
    {
        $this->assertContains('farmacia di turno', RicercaLingue::varianti('Pharmacie de garde')); // «de garde» = «di turno» (28/12/2026)
        $this->assertContains('panificio', RicercaLingue::varianti('Bäckerei'));
        $this->assertContains('agenzia immobiliare', RicercaLingue::varianti('agence immobilière'));
        $v = RicercaLingue::varianti('farmacia');
        $this->assertContains('pharmacie', $v);
        $this->assertContains('apotheke', $v);
        // una parola non tradotta resta com'è: nessuna variante inutile
        $this->assertSame([], RicercaLingue::varianti('trapano'));
    }

    public function test_ogni_dizionario_ha_parole_semplici(): void
    {
        foreach ((array) config('ricerca_lingue') as $lingua => $voci) {
            $this->assertGreaterThan(50, count($voci), $lingua);
            foreach ($voci as $straniera => $italiana) {
                $this->assertMatchesRegularExpression('/^[a-z ]+$/', $straniera, $lingua.': '.$straniera);
                $this->assertNotSame('', trim($italiana));
            }
        }
    }

    public function test_un_francese_trova_il_panificio_con_il_mestiere_spuntato(): void
    {
        $this->azienda('Forno Lucano', 'forno@example.com', ['comune' => 'Senise', 'settore' => 'Panificio', 'mestiere' => 'alimentari']);

        $this->assertSame([], RicercaLocale::cerca('boulangerie', 'Senise', false, false)['attivita'], 'senza varianti non la trova');
        $trovati = RicercaLocale::cerca('je cherche une boulangerie', 'Senise')['attivita'];
        $this->assertSame('Forno Lucano', $trovati[0]['nome'] ?? null);
        $this->assertSame('Forno Lucano', RicercaLocale::cerca('Bäckerei', 'Senise')['attivita'][0]['nome'] ?? null);
    }

    public function test_un_italiano_trova_la_pharmacie_in_francia(): void
    {
        $this->azienda('Pharmacie du Centre', 'pharma@example.com', ['comune' => 'Lyon', 'settore' => 'Pharmacie', 'mestiere' => 'alimentari']);

        $this->assertSame('Pharmacie du Centre', RicercaLocale::cerca('farmacia', 'Lyon')['attivita'][0]['nome'] ?? null);
    }

    public function test_la_ricerca_che_gia_funziona_non_cambia(): void
    {
        $this->azienda('Farmacia Rossi', 'rossi@example.com', ['comune' => 'Senise', 'settore' => 'Farmacia']);
        $this->assertSame('Farmacia Rossi', RicercaLocale::cerca('farmacia', 'Senise')['attivita'][0]['nome'] ?? null);
        $this->assertSame('Farmacia Rossi', RicercaLocale::cerca('pharmacie', 'Senise')['attivita'][0]['nome'] ?? null);
    }

    public function test_le_api_accettano_la_lingua_dell_app_di_piramide(): void
    {
        // spagnolo e tedesco ora sono lingue del sito: email nella loro lingua
        $this->assertContains('es', \App\Support\Lingua::accettate());
        $this->assertSame('es', \App\Support\Lingua::perEmail('es'));
        $this->assertSame('de', \App\Support\Lingua::perEmail('de'));
        // una lingua che arriva solo dall'app (non ancora nel sito) → email in inglese
        config(['lingue.dalle_app' => ['pt']]);
        $this->assertContains('pt', \App\Support\Lingua::accettate());
        $this->assertSame('en', \App\Support\Lingua::perEmail('pt'));
        $this->assertSame('fr', \App\Support\Lingua::perEmail('fr'));
        $this->assertSame('it', \App\Support\Lingua::perEmail('it'));
        $this->assertNull(\App\Support\Lingua::perEmail('xx'));
    }
}
