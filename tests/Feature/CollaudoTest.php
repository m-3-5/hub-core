<?php

namespace Tests\Feature;

use App\Http\Controllers\RegistrationController;
use App\Models\ProdottoMagazzino;
use App\Services\TenantBrandManager;
use App\Support\Agenda;
use App\Support\ListinoFile;
use App\Support\RicercaLocale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use M35\HubSitebuilder\Models\GeneratedSite;
use Tests\TestCase;

/** Guasti trovati nel collaudo completo di inm35.it del 19/12/2026. */
class CollaudoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_ogni_indirizzo_ha_il_suo_limite_di_richieste(): void
    {
        Route::middleware(['web', 'throttle:2,1'])->post('/_collaudo/chat', fn () => 'ok');
        Route::middleware(['web', 'throttle:2,1'])->post('/_collaudo/ricarica', fn () => 'ok');
        [, $u] = RegistrationController::createAccount('azienda', 'Ferramenta Rossi', 'Mario', 'rossi@example.com', null, null, 'test');
        $this->actingAs($u)->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);

        $this->post('/_collaudo/chat')->assertOk();
        $this->post('/_collaudo/chat')->assertOk();
        $this->post('/_collaudo/chat')->assertStatus(429);
        // prima la ricarica dava 429 al primo tentativo, perché il contatore era lo stesso della chat
        $this->post('/_collaudo/ricarica')->assertOk();
    }

    public function test_excel_il_codice_articolo_non_diventa_il_nome(): void
    {
        $mappa = ListinoFile::indovinaColonne(['Cod. Articolo', 'EAN', 'Descrizione articolo', 'Reparto', 'Prezzo ivato', 'Giacenza']);
        $this->assertSame(2, $mappa['nome']);
        $this->assertSame(1, $mappa['codice']);
        $this->assertSame(4, $mappa['prezzo']);
        $this->assertSame(5, $mappa['quantita']);

        $this->assertSame(1, ListinoFile::indovinaColonne(['Codice', 'Articolo', 'Prezzo'])['nome']);
    }

    public function test_tasselli_trova_i_tasselli_non_il_tassellatore(): void
    {
        [$t] = RegistrationController::createAccount('azienda', 'Ferramenta Rossi', 'Mario', 'rossi@example.com', null, null, 'test');
        $t->update(['comune' => 'Senise']);
        ProdottoMagazzino::create(['tenant_id' => $t->id, 'nome' => 'Tassellatore SDS-plus 800W', 'quantita' => 3, 'trovabile' => true]);
        ProdottoMagazzino::create(['tenant_id' => $t->id, 'nome' => 'Tasselli nylon 8 mm conf. 100', 'quantita' => 70, 'trovabile' => true]);

        $this->assertSame('Tasselli nylon 8 mm conf. 100', RicercaLocale::cerca('tasselli', 'Senise', false)['attivita'][0]['cosa']);
        $this->assertSame('Tasselli nylon 8 mm conf. 100', RicercaLocale::cerca('tasselli 8', 'Senise', false)['attivita'][0]['cosa']);
        $this->assertSame('Tassellatore SDS-plus 800W', RicercaLocale::cerca('tassellatore', 'Senise', false)['attivita'][0]['cosa']);
    }

    public function test_niente_appuntamenti_a_natale_e_pasquetta(): void
    {
        $this->assertTrue(Agenda::festa(Carbon::parse('2026-12-25')));
        $this->assertTrue(Agenda::festa(Carbon::parse('2026-12-26')));
        $this->assertTrue(Agenda::festa(Carbon::parse('2027-03-29'))); // Pasquetta 2027
        $this->assertFalse(Agenda::festa(Carbon::parse('2026-12-23')));

        $this->travelTo(Carbon::parse('2026-12-21 08:00', 'Europe/Rome'));
        $giorni = collect(Agenda::liberi())->map(fn ($g) => $g['giorno']->format('Y-m-d'));
        $this->assertNotContains('2026-12-25', $giorni);
        $this->assertContains('2026-12-24', $giorni);
    }

    public function test_il_logo_del_sito_vale_anche_per_l_app(): void
    {
        Storage::fake('public');
        [$t] = RegistrationController::createAccount('azienda', 'Ferramenta Rossi', 'Mario', 'rossi@example.com', null, null, 'test');
        Storage::disk('public')->put('sites/ferramenta/logo.png', 'png');
        GeneratedSite::create(['tenant_id' => $t->id, 'status' => 'published', 'published_at' => now(), 'answers' => ['media' => ['logo' => 'sites/ferramenta/logo.png', 'photos' => []]]]);

        $this->assertSame('sites/ferramenta/logo.png', app(TenantBrandManager::class)->logoPath($t->fresh()));
    }
}
