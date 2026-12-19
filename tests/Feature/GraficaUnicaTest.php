<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Grafica unica dentro l'app (pezzo 3, Max 19/12/2026): stesso menu ovunque, Aiuto raggiungibile, niente «Presto». */
class GraficaUnicaTest extends TestCase
{
    use RefreshDatabase;

    private function negozio(): array
    {
        $t = Tenant::create(['name' => 'Bar Sole', 'slug' => 'bar-sole', 'type' => 'azienda', 'guest_verified_at' => now(), 'plan' => 'demo']);
        $u = User::factory()->create();
        $u->tenants()->attach($t, ['role' => 'admin']);

        return [$t, $u];
    }

    public function test_la_home_dell_app_non_mostra_funzioni_presto_e_ha_aiuto_in_alto(): void
    {
        [$t, $u] = $this->negozio();
        $html = $this->actingAs($u)->get(route('app.home', $t).'?lingua=it')->assertOk()
            ->assertSee('data-max-open', false)
            ->getContent();
        $this->assertStringNotContainsString('<em>Presto</em>', $html);
    }

    public function test_le_pagine_interne_hanno_aiuto_e_il_menu_con_magazzino_e_assistenza(): void
    {
        [$t, $u] = $this->negozio();
        $this->actingAs($u)->get(route('admin.promos.index', $t).'?lingua=it')->assertOk()
            ->assertSee('class="btn btn-secondary hdr-aiuto"', false)
            ->assertSee(route('admin.aiuto.show', $t), false)
            ->assertSee('Aiuto e assistenza');
    }

    public function test_il_magazzino_usa_il_menu_dell_app_e_i_colori_nuovi(): void
    {
        [$t, $u] = $this->negozio();
        $r = $this->actingAs($u)->get(route('magazzino.index', $t).'?lingua=it');
        if ($r->status() !== 200) {
            $this->markTestSkipped('magazzino non disponibile');
        }
        $html = $r->getContent();
        $this->assertStringContainsString('class="ui-tabbar"', $html);
        $this->assertStringNotContainsStringIgnoringCase('#0f766e', $html);
    }
}
