<?php

namespace Tests\Feature;

use App\Models\AttivitaTrovata;
use App\Models\Tenant;
use App\Models\User;
use App\Support\BozzaSito;
use Illuminate\Foundation\Testing\RefreshDatabase;
use M35\HubSitebuilder\Services\SiteCopyWriter;
use Tests\TestCase;

/** Fase 4 (Max 16/12/2026): bozza del sito preparata da Max per chi dice sì, con link privato per il titolare. */
class BozzaSitoTest extends TestCase
{
    use RefreshDatabase;

    private function scrittore(?array $copy = ['tagline' => 'La pizza di Senise', 'services' => ['Pizza al forno a legna', 'Asporto'],
        'cta_label' => 'Prenota', 'about' => 'Dal 1990 in paese.', 'extras' => []]): void
    {
        $this->mock(SiteCopyWriter::class, fn ($m) => $m->shouldReceive('write')->andReturn($copy));
    }

    private function attivita(): AttivitaTrovata
    {
        return AttivitaTrovata::registra(['nome' => 'Pizzeria Il Forno', 'tipo' => 'cibo', 'categoria' => 'Ristorante', 'categoria_chiave' => 'restaurant',
            'telefono' => '+39 348 111 2233', 'indirizzo' => 'Via Roma 1'], 'Senise', 'osm:node/1');
    }

    public function test_max_prepara_la_bozza_che_non_e_online(): void
    {
        $this->scrittore();
        $a = $this->attivita();
        $max = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($max)->from(route('admin.attivita-trovate.index'))->post(route('admin.attivita-trovate.bozza', $a))->assertRedirect()->assertSessionHas('success');

        $t = BozzaSito::di($a);
        $this->assertNotNull($t);
        $this->assertSame('Pizzeria Il Forno', $t->name);
        $this->assertNull($t->guest_verified_at);
        $this->assertNull($t->comune);   // non esce nella ricerca finché non è sua
        $this->assertNotNull($t->generatedSite);
        // una seconda pressione non crea doppioni
        $this->actingAs($max)->post(route('admin.attivita-trovate.bozza', $a));
        $this->assertSame(1, Tenant::where('settings->bozza_da', $a->id)->count());

        // Max la vede, chi non è dentro no
        $this->get(route('site.public.show', $t))->assertOk();
        auth()->logout();
        $this->get(route('site.public.show', $t))->assertNotFound();

        $this->actingAs($max)->get(route('admin.attivita-trovate.index', ['comune' => 'Senise']))->assertOk()->assertSee('👀 Vedi la bozza')->assertSee('/bozza/'.$t->slug, false);
    }

    public function test_se_l_ia_non_risponde_non_resta_niente(): void
    {
        $this->scrittore(null);
        $a = $this->attivita();
        $max = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($max)->post(route('admin.attivita-trovate.bozza', $a))->assertSessionHas('warning');
        $this->assertNull(BozzaSito::di($a));
    }

    public function test_solo_max_puo_preparare(): void
    {
        $this->scrittore();
        $this->actingAs(User::factory()->create())->post(route('admin.attivita-trovate.bozza', $this->attivita()))->assertForbidden();
    }

    public function test_il_titolare_apre_il_link_privato_e_quando_la_prende_l_attivita_e_sua(): void
    {
        $this->scrittore();
        $a = $this->attivita();
        $t = BozzaSito::prepara($a, app(SiteCopyWriter::class));

        $this->get(route('bozza-sito.apri', $t))->assertForbidden();   // senza firma no
        $this->get(BozzaSito::link($t))->assertRedirect(route('quick-site.preview'));
        $this->assertTrue(auth()->user()->belongsToTenant($t));
        $this->get(route('quick-site.preview'))->assertOk()->assertSee('Pizzeria Il Forno');

        $t->update(['guest_verified_at' => now()]);
        $this->assertSame($t->id, $a->fresh()->tenant_id);
        auth()->logout();
        $this->get(BozzaSito::link($t))->assertNotFound();   // presa: il link non serve più
    }
}
