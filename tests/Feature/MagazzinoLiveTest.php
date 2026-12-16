<?php

namespace Tests\Feature;

use App\Http\Controllers\RegistrationController;
use App\Models\ProdottoMagazzino;
use App\Models\Tenant;
use App\Support\MagazzinoFile;
use App\Support\RicercaLocale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Fase 7 (Max 16/12/2026): magazzino live. */
class MagazzinoLiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function azienda(): array
    {
        [$t, $u] = RegistrationController::createAccount('azienda', 'Ferramenta Rossi', 'Mario', 'rossi@example.com', null, null, 'test');
        $t->update(['comune' => 'Senise']);

        return [$t->fresh(), $u];
    }

    public function test_hai_ancora_questi_e_chi_non_conferma_scende(): void
    {
        [$t, $u] = $this->azienda();
        $vecchio = ProdottoMagazzino::create(['tenant_id' => $t->id, 'nome' => 'Secchio zincato vecchio', 'quantita' => 4, 'trovabile' => true]);
        $nuovo = ProdottoMagazzino::create(['tenant_id' => $t->id, 'nome' => 'Secchio zincato nuovo', 'quantita' => 4, 'trovabile' => true]);
        $vecchio->update(['confermato_il' => now()->subDays(70)]);
        $this->assertTrue($vecchio->fresh()->daConfermare());
        $this->assertFalse($nuovo->fresh()->daConfermare());

        // nella ricerca scende: prima quello confermato
        $this->assertSame([$nuovo->id, $vecchio->id], \Illuminate\Support\Facades\DB::table('prodotti_ricerca')->where('tenant_id', $t->id)
            ->orderByRaw('case when confermato_il is null or confermato_il < ? then 1 else 0 end', [now()->subDays(ProdottoMagazzino::GIORNI_CONFERMA)])->orderBy('id')->pluck('id')->all());

        $this->actingAs($u)->get('/magazzino/'.$t->slug)->assertOk()->assertSee('Hai ancora questi?')->assertSee('Secchio zincato vecchio')->assertSee('da confermare');
        $this->post('/magazzino/'.$t->slug.'/conferma', ['azione' => 'si', 'prodotti' => [$vecchio->id]])->assertRedirect();
        $this->assertFalse($vecchio->fresh()->daConfermare());

        $vecchio->update(['confermato_il' => now()->subDays(10)]);
        $this->post('/magazzino/'.$t->slug.'/conferma', ['azione' => 'finito', 'prodotti' => [$vecchio->id]]);
        $this->assertSame(0, $vecchio->fresh()->quantita);
        $this->assertTrue($vecchio->fresh()->confermato_il->gt(now()->subMinute()));

        // un altro negozio non conferma i prodotti altrui
        [$t2] = RegistrationController::createAccount('azienda', 'Altro negozio', 'Anna', 'altro@example.com', null, null, 'test');
        $altro = ProdottoMagazzino::create(['tenant_id' => $t2->id, 'nome' => 'Altro', 'trovabile' => true]);
        $altro->update(['confermato_il' => now()->subDays(90)]);
        $this->post('/magazzino/'.$t->slug.'/conferma', ['azione' => 'si', 'prodotti' => [$altro->id]]);
        $this->assertTrue($altro->fresh()->daConfermare());
    }

    public function test_file_sempre_aggiornato_si_collega_e_si_rilegge(): void
    {
        [$t, $u] = $this->azienda();
        $csv = "Nome;Codice;Prezzo;Quantità\nTrapano;T1;89,90;3\nViti 4x40;V4;2,50;100\n";
        Http::fake(['93.184.216.34/*' => function () use (&$csv) {
            return Http::response($csv, 200, ['Content-Type' => 'text/csv']);
        }]);

        $this->actingAs($u)->post('/magazzino/'.$t->slug.'/file', ['url' => 'https://93.184.216.34/listino.csv'])->assertRedirect('/magazzino/'.$t->slug)->assertSessionHas('ok');
        $this->assertSame(2, ProdottoMagazzino::where('tenant_id', $t->id)->count());
        $this->assertSame('https://93.184.216.34/listino.csv', $t->fresh()->settings['magazzino_file']['url']);

        // di notte: prezzi e quantità nuove, niente doppioni
        $csv = "Nome;Codice;Prezzo;Quantità\nTrapano;T1;79,90;2\n";
        $this->artisan('magazzino:notte', ['--senza-foto' => true])->assertSuccessful();
        $this->assertSame(2, ProdottoMagazzino::where('tenant_id', $t->id)->count());
        $this->assertSame(7990, ProdottoMagazzino::where('codice', 'T1')->value('prezzo_centesimi'));
        $this->actingAs($u)->get('/magazzino/'.$t->slug)->assertSee('Collegato: lo rileggiamo ogni notte.');

        $this->delete('/magazzino/'.$t->slug.'/file')->assertRedirect();
        $this->assertArrayNotHasKey('magazzino_file', $t->fresh()->settings ?? []);
    }

    public function test_link_non_sicuri_e_pagine_rifiutati(): void
    {
        $this->assertFalse(MagazzinoFile::sicuro('http://93.184.216.34/a.csv'));
        $this->assertFalse(MagazzinoFile::sicuro('https://127.0.0.1/a.csv'));
        $this->assertFalse(MagazzinoFile::sicuro('https://192.168.1.10/a.csv'));
        $this->assertFalse(MagazzinoFile::sicuro('https://93.184.216.34:8080/a.csv'));
        $this->assertTrue(MagazzinoFile::sicuro('https://93.184.216.34/a.csv'));
        $this->assertSame('https://drive.google.com/uc?export=download&id=ABC_12-x', MagazzinoFile::normalizza('https://drive.google.com/file/d/ABC_12-x/view?usp=sharing'));
        $this->assertSame('https://docs.google.com/spreadsheets/d/XYZ/export?format=xlsx', MagazzinoFile::normalizza('https://docs.google.com/spreadsheets/d/XYZ/edit#gid=0'));
        $this->assertSame('https://www.dropbox.com/s/k/l.xlsx?dl=1', MagazzinoFile::normalizza('https://www.dropbox.com/s/k/l.xlsx?dl=0'));

        [$t, $u] = $this->azienda();
        Http::fake(['93.184.216.34/*' => Http::response('<html>login</html>', 200, ['Content-Type' => 'text/html'])]);
        $this->actingAs($u)->post('/magazzino/'.$t->slug.'/file', ['url' => 'https://93.184.216.34/pagina'])->assertSessionHasErrors('url');
        $this->assertSame(0, ProdottoMagazzino::count());
    }

    public function test_codice_a_barre_nome_e_foto_da_open_food_facts(): void
    {
        config(['hub.magazzino_live.open_food_facts' => true]);
        Storage::fake('public');
        Http::fake([
            'world.openfoodfacts.org/api/v2/product/8001505005707.json*' => Http::response(['status' => 1, 'product' => ['product_name' => 'Peperoni cruschi', 'brands' => 'Sapori di Senise', 'quantity' => '100 g', 'image_front_url' => 'https://images.openfoodfacts.org/images/products/800/150/500/5707/front_it.3.400.jpg']]),
            'world.openfoodfacts.org/*' => Http::response(['status' => 0]),
            'images.openfoodfacts.org/*' => Http::response('JPEGDATA', 200, ['Content-Type' => 'image/jpeg']),
        ]);
        [$t, $u] = $this->azienda();
        $this->actingAs($u)->get('/magazzino/'.$t->slug.'/codice?c=8001505005707')
            ->assertRedirect('/magazzino/'.$t->slug.'/nuovo?codice=8001505005707&nome=Peperoni%20cruschi%20Sapori%20di%20Senise%20100%20g');

        $p = ProdottoMagazzino::create(['tenant_id' => $t->id, 'nome' => 'Peperoni cruschi', 'codice' => '8001505005707', 'trovabile' => true]);
        $senza = ProdottoMagazzino::create(['tenant_id' => $t->id, 'nome' => 'Sconosciuto', 'codice' => '8000000000001', 'trovabile' => true]);
        $prima = $p->fresh()->confermato_il;
        $this->travel(1)->days();
        $this->artisan('magazzino:notte')->assertSuccessful();
        $p->refresh();
        $this->assertSame('Open Food Facts', $p->foto_fonte);
        Storage::disk('public')->assertExists($p->foto);
        $this->assertTrue($p->confermato_il->equalTo($prima));   // la foto della notte non vale come conferma del negozio
        $this->assertSame('-', $senza->fresh()->foto_fonte);     // provato una volta, non si riprova
    }
}
