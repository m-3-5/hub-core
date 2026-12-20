<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** «Passa alla tua attività» / «Prova come azienda»: l'admin vede l'app come il titolare, poi torna al suo admin. */
class VistaClienteTest extends TestCase
{
    use RefreshDatabase;

    public function test_passa_alla_tua_attivita_e_torna_al_tuo_admin(): void
    {
        $m35 = Tenant::create(['name' => 'M 3.5', 'slug' => 'piramide35']);
        Tenant::create(['name' => 'Altra', 'slug' => 'altra']);
        $max = User::factory()->create(['is_super_admin' => true]);

        // Cambio di vista: un tasto per ogni attività di Max (config hub.attivita_titolare_max), le altre no
        $this->actingAs($max)->get('/admin')->assertOk()->assertSee('Vista piattaforma')->assertSee('👀 M 3.5')->assertDontSee('👀 Altra');

        $this->post('/admin/vista-cliente')->assertRedirect(route('app.home', $m35));
        $this->assertFalse($max->fresh()->isSuperAdmin());
        $this->get(route('app.home', $m35))->assertOk()->assertSee('Vista cliente')->assertSee('Torna al tuo admin');
        $this->get('/admin/tenants/altra')->assertForbidden();
        $this->get(route('app.home', 'altra'))->assertForbidden();

        $this->post('/vista-cliente/esci')->assertRedirect(route('admin.tenants.show', $m35));
        $this->assertTrue($max->fresh()->isSuperAdmin());
        $this->get('/admin/tenants/altra')->assertOk()->assertSee('Prova come azienda')->assertDontSee('Vista cliente');
    }

    public function test_prova_come_azienda_su_un_altra_attivita_e_solo_per_l_admin(): void
    {
        $altra = Tenant::create(['name' => 'Altra', 'slug' => 'altra']);
        $max = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($max)->post('/admin/vista-cliente/altra')->assertRedirect(route('app.home', $altra));

        $cliente = User::factory()->create();
        $cliente->tenants()->attach($altra, ['role' => 'owner']);
        $this->actingAs($cliente)->post('/admin/vista-cliente/altra')->assertForbidden();
    }
}
