<?php

namespace Tests\Feature;

use App\Http\Controllers\RegistrationController;
use App\Models\ProdottoMagazzino;
use App\Models\Tenant;
use App\Models\TenantUsageEntry;
use App\Models\User;
use App\Support\Magazzino;
use App\Support\PayPerUse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Prezzi del magazzino digitale (Max 12/12/2026): accensione 1 € una volta (300 prodotti),
 * ogni 500 prodotti in più 1 €, vetrina 1 €; chi aveva già prodotti resta gratis con 500.
 */
class MagazzinoPrezziTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 10:00:00'); // dopo i prezzi nuovi
        config(['services.hub_billing.pay_per_use.enabled' => true, 'services.hub_billing.pay_per_use.card_enabled' => false, 'mail.leads_monitor_email' => 'max@example.com']);
        Notification::fake();
    }

    /** @return array{0: Tenant, 1: User} */
    private function azienda(int $credito = 1500): array
    {
        [$t, $u] = RegistrationController::createAccount('azienda', 'Alimentari Rossi', 'Mario', 'rossi@example.com', null, null, 'test');
        if ($credito) {
            PayPerUse::topUp($t, $credito, 'cash');
        }

        return [$t->fresh(), $u];
    }

    public function test_si_accende_con_1_euro_una_volta_sola_fino_a_300_prodotti(): void
    {
        [$t, $u] = $this->azienda();
        $this->assertFalse(Magazzino::attivo($t));

        $this->actingAs($u)->get('/magazzino/'.$t->slug)->assertOk()
            ->assertSee('Accendi il magazzino')->assertSee('Accendi a 1 €');

        $this->post('/magazzino/'.$t->slug.'/accendi')->assertSessionHas('ok');
        $t = $t->fresh();
        $this->assertTrue(Magazzino::attivo($t));
        $this->assertSame(300, Magazzino::limite($t));
        $this->assertSame(1400, PayPerUse::spendableCents($t));

        // la seconda volta non costa
        $this->post('/magazzino/'.$t->slug.'/accendi');
        $this->assertSame(1, TenantUsageEntry::where('item_type', 'mag_attiva')->count());
        $this->get('/magazzino/'.$t->slug)->assertDontSee('Accendi il magazzino');
    }

    public function test_il_primo_prodotto_accende_il_magazzino_e_poi_non_costa_piu(): void
    {
        [$t, $u] = $this->azienda();

        $this->actingAs($u)->post('/magazzino/'.$t->slug, ['nome' => 'Pasta di Gragnano'])->assertRedirect();
        $this->post('/magazzino/'.$t->slug, ['nome' => 'Olio di Senise'])->assertRedirect();

        $this->assertSame(2, ProdottoMagazzino::where('tenant_id', $t->id)->count());
        $this->assertSame(1400, PayPerUse::spendableCents($t->fresh()));
    }

    public function test_senza_credito_si_ricarica_prima(): void
    {
        [$t, $u] = $this->azienda(0);

        $this->actingAs($u)->post('/magazzino/'.$t->slug, ['nome' => 'Pasta'])
            ->assertRedirect(route('admin.credit.show', $t))->assertSessionHasErrors('credito');
        $this->assertSame(0, ProdottoMagazzino::count());
        $this->assertFalse(Magazzino::attivo($t->fresh()));
    }

    public function test_500_prodotti_in_piu_e_vetrina_a_1_euro(): void
    {
        [$t, $u] = $this->azienda();
        $this->actingAs($u)->post('/magazzino/'.$t->slug.'/accendi');

        $this->post('/magazzino/'.$t->slug.'/posti')->assertSessionHas('ok');
        $this->assertSame(800, Magazzino::limite($t->fresh()));
        $this->post('/magazzino/'.$t->slug.'/posti');
        $this->assertSame(1300, Magazzino::limite($t->fresh()));

        $this->assertFalse(Magazzino::vetrinaAttiva($t->fresh()));
        $this->get('/magazzino/'.$t->slug)->assertSee('Accendi la vetrina: 1 € una volta sola');
        $this->post('/magazzino/'.$t->slug.'/vetrina/compra')->assertSessionHas('ok');
        $this->assertTrue(Magazzino::vetrinaAttiva($t->fresh()));
        $this->post('/magazzino/'.$t->slug.'/vetrina/compra');

        // accensione + 2 blocchi + vetrina = 4 €
        $this->assertSame(1100, PayPerUse::spendableCents($t->fresh()));
    }

    public function test_chi_aveva_gia_prodotti_resta_acceso_gratis_con_500(): void
    {
        [$t, $u] = $this->azienda();
        $p = ProdottoMagazzino::create(['tenant_id' => $t->id, 'nome' => 'Vecchio prodotto']);
        $p->forceFill(['created_at' => '2026-12-01 09:00:00'])->save();

        $this->assertTrue(Magazzino::attivo($t));
        $this->assertSame(500, Magazzino::limite($t));
        $this->actingAs($u)->post('/magazzino/'.$t->slug, ['nome' => 'Nuovo prodotto'])->assertRedirect();
        $this->assertSame(1500, PayPerUse::spendableCents($t->fresh()));
    }

    public function test_col_pacchetto_premium_magazzino_e_vetrina_inclusi(): void
    {
        [$t] = $this->azienda();
        $settings = $t->settings ?? [];
        $settings['ppu_premium'] = ['plan' => 'premium', 'months' => 1, 'bought_at' => now()->toIso8601String(), 'until' => now()->addDays(30)->toIso8601String(), 'renew' => true];
        $t->forceFill(['settings' => $settings])->save();
        $t = $t->fresh();

        $this->assertTrue(Magazzino::attivo($t));
        $this->assertTrue(Magazzino::vetrinaAttiva($t));
        $this->assertSame(5000, Magazzino::limite($t));
        $this->assertSame(0, Magazzino::prezzo($t, 'piu'));
    }
}
