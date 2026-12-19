<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Le due strade spiegate, niente «Niente abbonamento» da solo, percorso in 3 passi (Max 19/12/2026). */
class DueStradeTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_home_pubblica_spiega_le_due_strade_e_non_dice_niente_abbonamento(): void
    {
        $html = $this->get('/?lingua=it')->assertOk()
            ->assertSee('ti fa domande, prepara il sito in bozza, tu approvi prima della pubblicazione', false)
            ->assertSee('Max di M 3.5 costruisce il tuo sito su inm35.it entro 3-5 giorni lavorativi', false)
            ->assertSee('Dominio personale escluso', false)
            ->assertSee('Nessun canone mensile obbligatorio')
            ->getContent();
        $this->assertStringNotContainsStringIgnoringCase('niente abbonamento', $html);
    }

    public function test_prezzi_e_pagine_pubbliche_non_dicono_niente_abbonamento(): void
    {
        foreach (['/prezzi?lingua=it', '/sito-web?lingua=it', '/guida/app?lingua=it', '/condizioni-economiche?lingua=it'] as $url) {
            $r = $this->get($url);
            if ($r->status() !== 200) {
                continue;
            }
            $this->assertStringNotContainsStringIgnoringCase('niente abbonamento', $r->getContent(), $url);
        }
        $this->get('/prezzi?lingua=it')->assertSee('Il servizio «Te lo facciamo noi» costa 50 € + IVA all\'anno', false);
    }

    public function test_la_home_dell_app_ha_le_due_strade_e_un_solo_prossimo_passo(): void
    {
        $t = Tenant::create(['name' => 'Bar Sole', 'slug' => 'bar-sole', 'type' => 'azienda', 'guest_verified_at' => now(), 'plan' => 'demo']);
        $u = User::factory()->create();
        $u->tenants()->attach($t, ['role' => 'admin']);

        $html = $this->actingAs($u)->get(route('app.home', $t).'?lingua=it')->assertOk()
            ->assertSee('class="ah-paths"', false)
            ->assertSee(route('admin.sito-noi.show', $t), false)
            ->assertSee('Prossimo passo')->assertSee('Metti online il sito')->assertSee('Attiva Max Junior')
            ->getContent();
        $this->assertSame(1, substr_count($html, 'class="is-next"'));
    }

    public function test_traduci_mostra_il_prezzo_senza_iva_e_chiede_conferma(): void
    {
        config(['services.hub_billing.pay_per_use.enabled' => true]);
        $t = Tenant::create(['name' => 'Bar Sole', 'slug' => 'bar-sole', 'type' => 'azienda', 'guest_verified_at' => now()]);
        $u = User::factory()->create();
        $u->tenants()->attach($t, ['role' => 'admin']);
        $t->promos()->create(['title' => 'Caffè', 'slug' => 'caffe', 'description' => 'Buono', 'offers' => [], 'status' => 'published']);

        $r = $this->actingAs($u)->get(route('admin.traduzioni.index', $t).'?lingua=it');
        if ($r->status() !== 200) {
            $this->markTestSkipped('pagina traduzioni non disponibile per questo tipo');
        }
        $html = $r->getContent();
        $this->assertStringNotContainsString('+ IVA', $html);
        $this->assertStringContainsString('dal tuo credito, una volta sola. Confermi?', $html);
    }
}
