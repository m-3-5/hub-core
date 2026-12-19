<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\SiteLead;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pezzo 4: dashboard operativa di Max e registro attività leggibile. */
class AdminOggiTest extends TestCase
{
    use RefreshDatabase;

    private function max(): User
    {
        return User::factory()->create(['is_super_admin' => true]);
    }

    public function test_la_dashboard_mostra_le_cose_da_fare_soldi_e_consensi(): void
    {
        $t = Tenant::create(['name' => 'Prova Oggi', 'slug' => 'prova-oggi']);
        SiteLead::create(['name' => 'Mario', 'phone' => '3330000000', 'package' => 'base', 'status' => 'new']);

        $this->actingAs($this->max())->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Richieste sito da contattare')
            ->assertSee('Credito dei clienti')
            ->assertSee('Consensi Max Junior')
            ->assertSee('Nuove (7 giorni)')
            ->assertSee('Prova Oggi');
    }

    public function test_senza_niente_da_fare_dice_tutto_in_ordine(): void
    {
        $this->actingAs($this->max())->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Niente di urgente: tutto in ordine.');
    }

    public function test_la_dashboard_resta_solo_per_max(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_il_registro_copre_email_e_telefoni_e_filtra_gli_errori(): void
    {
        $t = Tenant::create(['name' => 'Prova Registro', 'slug' => 'prova-registro']);
        ActivityLog::create(['tenant_id' => $t->id, 'event' => 'promo_creata', 'input' => ['email' => 'mario.rossi@example.com', 'telefono' => '+39 333 1234567', 'token' => 'segreto123'], 'output' => ['ok' => true]]);
        ActivityLog::create(['tenant_id' => $t->id, 'event' => 'promo_errore', 'input' => ['titolo' => 'Sconto'], 'output' => ['error' => 'Immagine troppo grande']]);

        $this->actingAs($max = $this->max())->get(route('admin.activity.index'))
            ->assertOk()
            ->assertSee('m•••@example.com')
            ->assertDontSee('mario.rossi@example.com')
            ->assertDontSee('1234567')
            ->assertDontSee('segreto123');

        $this->actingAs($max)->get(route('admin.activity.index', ['esito' => 'errore']))
            ->assertOk()
            ->assertSee('Immagine troppo grande')
            ->assertDontSee('m•••@example.com');
    }
}
