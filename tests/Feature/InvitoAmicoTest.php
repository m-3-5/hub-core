<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\TenantUsageEntry;
use App\Models\User;
use App\Support\Invito;
use App\Support\PayPerUse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Invito amico (Max 14/12/2026): 5 € a chi invita quando l'amico arrivato dal suo link
 * ha pagato il sito da 1 € e ha fatto una ricarica vera. Niente premi per account finti.
 */
class InvitoAmicoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.hub_billing.pay_per_use.enabled' => true,
            'services.hub_billing.pay_per_use.welcome_credit_cents' => 1500,
            'services.hub_billing.pay_per_use.topup_min_cents' => 500,
            'services.hub_billing.pay_per_use.invite_cents' => 500,
        ]);
        Notification::fake();
    }

    private function attivita(string $nome, string $email, ?string $tel = null): array
    {
        $tenant = Tenant::create(['name' => $nome, 'slug' => \Illuminate\Support\Str::slug($nome), 'type' => 'azienda', 'plan' => 'demo', 'guest_verified_at' => now(), 'phone' => $tel]);
        $user = User::factory()->create(['email' => $email]);
        $user->tenants()->attach($tenant, ['role' => 'admin']);

        return [$tenant->fresh(), $user];
    }

    /** L'amico arriva dal link e la sua attività nasce in quella visita. */
    private function amicoDalLink(string $codice, string $nome, string $email, ?string $tel = null): array
    {
        $this->get('/crea-sito?invito='.$codice)->assertOk();
        $this->assertSame($codice, session(Invito::SESSIONE));

        return $this->attivita($nome, $email, $tel);
    }

    private function pagaSito(Tenant $t): void
    {
        $this->assertTrue(PayPerUse::charge($t, PayPerUse::SITE, 1, 'Sito'));
    }

    public function test_il_premio_arriva_solo_dopo_sito_pagato_e_ricarica_vera_e_una_volta_sola(): void
    {
        [$max] = $this->attivita('Ferramenta Rossi', 'rossi@example.com', '3330000001');
        $codice = Invito::codice($max);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{6}$/', $codice);
        $this->assertSame($codice, Invito::codice($max->fresh())); // sempre lo stesso
        $this->assertStringContainsString('invito='.$codice, Invito::link($max));

        [$amico] = $this->amicoDalLink($codice, 'Pizzeria Bianchi', 'bianchi@example.com', '3330000002');
        $this->assertSame($max->id, $amico->fresh()->settings['invito']['da']);
        $prima = PayPerUse::creditCents($max->fresh());

        // Sito pagato col regalo di benvenuto: non basta (potrebbe essere un account finto)
        $this->pagaSito($amico->fresh());
        $this->assertSame($prima, PayPerUse::creditCents($max->fresh()));

        // Un «regalo» segnato da Max non è una ricarica vera
        PayPerUse::topUp($amico->fresh(), 1000, 'regalo', null);
        TenantUsageEntry::where('tenant_id', $amico->id)->where('reason', 'topup')->update(['description' => 'Ricarica del credito (regalo)']);
        Invito::forsePremia($amico);
        $this->assertSame($prima, PayPerUse::creditCents($max->fresh()));

        // Ricarica vera: arrivano i 5 €
        PayPerUse::topUp($amico->fresh(), 500, 'carta', 'pi_vero_1');
        $this->assertSame($prima + 500, PayPerUse::creditCents($max->fresh()));
        $this->assertTrue(TenantUsageEntry::where('tenant_id', $max->id)->where('reason', 'gift')->where('description', 'like', 'Invito amico: Pizzeria Bianchi%')->exists());

        // Una volta sola, anche con altre ricariche
        PayPerUse::topUp($amico->fresh(), 500, 'carta', 'pi_vero_2');
        $this->assertSame($prima + 500, PayPerUse::creditCents($max->fresh()));
        $this->assertSame(['invitati' => 1, 'premiati' => 1], Invito::conteggio($max->fresh()));

        // Il premio non conta come ricarica vera per chi lo riceve
        $this->assertFalse(PayPerUse::hasRealTopUp($max->fresh()));
    }

    public function test_stesso_titolare_o_stesso_telefono_non_prende_il_premio(): void
    {
        [$max] = $this->attivita('Bar Centrale', 'bar@example.com', '+39 333 000 0009');
        $codice = Invito::codice($max);

        [$finto] = $this->amicoDalLink($codice, 'Bar Centrale 2', 'altro@example.com', '3330000009');
        $this->pagaSito($finto->fresh());
        PayPerUse::topUp($finto->fresh(), 500, 'carta', 'pi_finto');

        $this->assertFalse(TenantUsageEntry::where('tenant_id', $max->id)->where('description', 'like', 'Invito amico%')->exists());
    }

    public function test_codice_sbagliato_o_senza_invito_non_collega_niente(): void
    {
        $this->get('/crea-sito?invito=ZZZZZZ')->assertOk();
        $this->assertNull(session(Invito::SESSIONE));

        [$t] = $this->attivita('Forno Verdi', 'verdi@example.com');
        $this->assertArrayNotHasKey('invito', $t->fresh()->settings ?? []);
    }

    public function test_la_pagina_pagamenti_mostra_link_e_tasto_whatsapp(): void
    {
        [$t, $u] = $this->attivita('Ottica Neri', 'neri@example.com');

        $this->actingAs($u)->get(route('admin.credit.show', $t))->assertOk()
            ->assertSee('Invita un amico')
            ->assertSee('invito='.Invito::codice($t->fresh()), false)
            ->assertSee('https://wa.me/?text=', false);
    }
}
