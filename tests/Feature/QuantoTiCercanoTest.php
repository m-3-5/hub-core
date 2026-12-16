<?php

namespace Tests\Feature;

use App\Models\AttivitaTrovata;
use App\Models\User;
use App\Support\QuantoTiCercano;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Fase 2 (Max 16/12/2026): «Quanto ti cercano?» e messaggi pronti per le attività di Senise. */
class QuantoTiCercanoTest extends TestCase
{
    use RefreshDatabase;

    private function pizzeria(array $extra = []): AttivitaTrovata
    {
        $a = AttivitaTrovata::registra(['nome' => 'Pizzeria Il Forno', 'tipo' => 'cibo', 'categoria' => 'Ristorante', 'categoria_chiave' => 'restaurant', 'telefono' => '+39 348 111 2233'], 'Senise', 'osm:node/1');
        $a->update($extra);

        return $a;
    }

    public function test_i_numeri_veri_del_paese_e_della_categoria(): void
    {
        $d = QuantoTiCercano::domanda($this->pizzeria());
        $this->assertSame('ristorazione', $d['chiave']);
        $this->assertSame(636, $d['frasi']);
        $farmacia = AttivitaTrovata::registra(['nome' => 'Farmacia Mele', 'tipo' => 'salute', 'categoria_chiave' => 'pharmacy'], 'Senise', 'osm:node/2');
        $this->assertSame('farmacia', QuantoTiCercano::domanda($farmacia)['chiave']);
        // paese senza ricerca: nessun numero inventato
        $altrove = AttivitaTrovata::registra(['nome' => 'Bar Roma', 'tipo' => 'cibo', 'categoria_chiave' => 'bar'], 'Tursi', 'osm:node/3');
        $this->assertNull(QuantoTiCercano::domanda($altrove));
        $this->assertStringNotContainsString('modi diversi', QuantoTiCercano::messaggio($altrove));
    }

    public function test_whatsapp_solo_ai_cellulari_e_messaggio_con_link_firmato(): void
    {
        $a = $this->pizzeria(['volte_trovata' => 3]);
        $this->assertSame('393481112233', QuantoTiCercano::cellulare($a->telefono));
        $this->assertNull(QuantoTiCercano::cellulare('+39 0973 686 735'));
        $tasti = collect(QuantoTiCercano::tasti($a))->pluck(1, 0);
        $this->assertStringStartsWith('https://wa.me/393481112233?text=', $tasti['💬 WhatsApp']);
        $this->assertStringContainsString('facebook.com/search', $tasti['📘 Facebook']);
        $msg = QuantoTiCercano::messaggio($a);
        $this->assertStringContainsString('636 modi diversi', $msg);
        $this->assertStringContainsString('trovato 3 volte', $msg);
        $this->assertStringContainsString('signature=', $msg);

        $fisso = AttivitaTrovata::registra(['nome' => 'Hotel Lago', 'tipo' => 'altro', 'categoria_chiave' => 'hotel', 'telefono' => '+39 0973 686 735'], 'Senise', 'osm:node/4');
        $this->assertSame('📞 Chiama', QuantoTiCercano::tasti($fisso)[0][0]);
    }

    public function test_la_pagina_si_apre_solo_col_link_firmato(): void
    {
        $a = $this->pizzeria(['volte_trovata' => 2, 'cose_cercate' => ['pizza asporto']]);
        $this->get(route('quanto-ti-cercano.show', $a))->assertForbidden();
        $this->get(QuantoTiCercano::link($a))->assertOk()
            ->assertSee('Pizzeria Il Forno')->assertSee('636 modi diversi')->assertSee('ti hanno trovato 2 volte')
            ->assertSee('pizza asporto')->assertSee('noindex', false)->assertSee('50 € + IVA');
        $a->update(['stato' => 'non_esiste']);
        $this->get(QuantoTiCercano::link($a))->assertNotFound();
    }

    public function test_la_pagina_del_paese(): void
    {
        $this->get('/quanto-ti-cercano/senise')->assertOk()->assertSee('Quanto ti cercano a Senise?')->assertSee('2.094')->assertSee('100-1.000');
        $this->get('/quanto-ti-cercano/milano')->assertNotFound();
    }

    public function test_max_vede_messaggio_e_tasti_nelle_attivita_trovate(): void
    {
        $this->pizzeria();
        $max = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($max)->get(route('admin.attivita-trovate.index', ['comune' => 'Senise']))->assertOk()
            ->assertSee('📣 Contatta')->assertSee('https://wa.me/393481112233', false)->assertSee('📋 Copia il messaggio');
    }
}
