<?php

namespace Tests\Feature;

use App\Http\Controllers\RegistrationController;
use App\Models\ProdottoMagazzino;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Fase 8 (Max 16/12/2026): il gestionale del negozio manda i prodotti con una chiave personale. */
class PonteMagazzinoTest extends TestCase
{
    use RefreshDatabase;

    public function test_chiave_invio_json_e_csv_poi_spento(): void
    {
        Notification::fake();
        [$t, $u] = RegistrationController::createAccount('azienda', 'Ferramenta Rossi', 'Mario', 'rossi@example.com', null, null, 'test');
        $url = '/api/v1/'.$t->slug.'/magazzino/ponte';

        $this->postJson($url, ['prodotti' => [['nome' => 'Trapano']]])->assertStatus(401);   // nessuna chiave

        $this->actingAs($u)->post('/magazzino/'.$t->slug.'/ponte')->assertSessionHas('chiave_ponte');
        $chiave = session('chiave_ponte');
        $this->assertStringStartsWith('m35_', $chiave);
        $this->assertStringNotContainsString($chiave, json_encode($t->fresh()->settings));   // salviamo solo l'impronta

        $this->postJson($url, ['prodotti' => [['codice' => 'T1', 'nome' => 'Trapano 18V', 'prezzo' => '89,90', 'quantita' => 3], ['nome' => 'Viti 4x40', 'prezzo' => 2.5]]], ['Authorization' => 'Bearer '.$chiave])
            ->assertOk()->assertJson(['ok' => true, 'nuovi' => 2]);
        $this->assertSame(8990, ProdottoMagazzino::where('codice', 'T1')->value('prezzo_centesimi'));
        $this->assertSame(250, ProdottoMagazzino::where('nome', 'Viti 4x40')->value('prezzo_centesimi'));

        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'text/csv', 'HTTP_AUTHORIZATION' => 'Bearer '.$chiave], "codice;nome;prezzo;quantita\nT1;Trapano 18V;79,90;2\n")
            ->assertOk()->assertJson(['ok' => true, 'aggiornati' => 1, 'nuovi' => 0]);
        $this->assertSame(2, ProdottoMagazzino::count());
        $this->assertSame(7990, ProdottoMagazzino::where('codice', 'T1')->value('prezzo_centesimi'));

        $this->postJson($url, ['prodotti' => []], ['Authorization' => 'Bearer '.$chiave])->assertStatus(422);
        $this->actingAs($u)->get('/magazzino/'.$t->slug)->assertSee('Ponte acceso.');

        $this->actingAs($u)->delete('/magazzino/'.$t->slug.'/ponte');
        $this->postJson($url, ['prodotti' => [['nome' => 'Martello']]], ['Authorization' => 'Bearer '.$chiave])->assertStatus(401);
    }
}
