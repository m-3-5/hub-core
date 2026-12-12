<?php

namespace Tests\Feature;

use App\Http\Controllers\RegistrationController;
use App\Models\ProdottoMagazzino;
use App\Models\Tenant;
use App\Models\User;
use App\Support\ListinoFile;
use App\Support\Magazzino;
use App\Support\XlsxScrittore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Magazzino 35: prodotti dal telefono, scansione, carico/scarico con storico, scorta minima,
 * «trovabile» e «in vetrina», Excel/CSV, resoconto delle ricerche.
 */
class MagazzinoTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'segreto-di-prova';

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.annunci_condivisi.secret' => self::SECRET, 'mail.leads_monitor_email' => 'max@example.com']);
        Notification::fake();
    }

    /** @return array{0: Tenant, 1: User} */
    private function azienda(array $dati = []): array
    {
        [$t, $u] = RegistrationController::createAccount('azienda', 'Ferramenta Rossi', 'Mario', 'rossi@example.com', null, null, 'test');
        $t->update($dati);

        return [$t->fresh(), $u];
    }

    private function cerca(array $body)
    {
        $json = json_encode($body);
        $ts = (string) time();

        return $this->call('POST', '/api/annunci-condivisi/cerca', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_TIMESTAMP' => $ts, 'HTTP_X_HUB_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$json, self::SECRET),
        ], $json);
    }

    public function test_solo_chi_ha_accesso_entra_anche_dal_link_della_scheda(): void
    {
        [$t, $u] = $this->azienda();
        $this->get('/magazzino/'.$t->slug)->assertForbidden();

        $altro = User::factory()->create();
        $this->actingAs($altro)->get('/magazzino/'.$t->slug)->assertForbidden();

        $this->actingAs($u)->get('/magazzino/'.$t->slug)->assertOk()->assertSee('Magazzino')->assertSee('Scansiona');
    }

    public function test_link_personale_della_scheda_apre_il_magazzino(): void
    {
        [$t] = $this->azienda();
        $this->get(URL::temporarySignedRoute('scheda.mostra', now()->addDay(), ['tenant' => $t]))->assertOk()->assertSee('Apri il Magazzino');
        $this->get('/magazzino/'.$t->slug)->assertOk();
    }

    public function test_nuovo_prodotto_scansione_carico_scarico_e_scorta_minima(): void
    {
        Storage::fake('public');
        [$t, $u] = $this->azienda(['comune' => 'Senise']);
        $this->actingAs($u);

        // Codice scansionato che non c'è: si apre «nuovo» col codice già scritto
        $this->get('/magazzino/'.$t->slug.'/codice?c=8001234567890')->assertRedirect('/magazzino/'.$t->slug.'/nuovo?codice=8001234567890');
        $this->get('/magazzino/'.$t->slug.'/nuovo?codice=8001234567890')->assertOk()->assertSee('value="8001234567890"', false);

        $this->post('/magazzino/'.$t->slug, [
            'nome' => 'Trapano Bosch 18V', 'codice' => '8001234567890', 'categoria' => 'Utensili', 'prezzo' => '89,90',
            'quantita' => 3, 'scorta_minima' => 2, 'foto' => UploadedFile::fake()->image('t.jpg', 400, 400),
        ])->assertRedirect();
        $p = ProdottoMagazzino::firstOrFail();
        $this->assertSame(8990, $p->prezzo_centesimi);
        $this->assertTrue($p->trovabile);
        $this->assertFalse($p->in_vetrina);
        Storage::disk('public')->assertExists($p->foto);
        $this->assertDatabaseHas('movimenti_magazzino', ['prodotto_id' => $p->id, 'variazione' => 3, 'quantita_dopo' => 3]);

        // Stesso codice scansionato di nuovo: si apre il prodotto
        $this->get('/magazzino/'.$t->slug.'/codice?c=8001234567890')->assertRedirect('/magazzino/'.$t->slug.'/'.$p->id);

        // −1 venduto: 2 = scorta minima → da riordinare, anche nella home dell'app
        $this->post('/magazzino/'.$t->slug.'/'.$p->id.'/muovi', ['variazione' => -1])->assertSessionHas('ok', fn ($m) => str_contains($m, 'riordinare'));
        $this->assertSame(2, $p->fresh()->quantita);
        $this->get('/magazzino/'.$t->slug.'?filtro=riordinare')->assertSee('Trapano Bosch 18V')->assertSee('1 prodotto da riordinare');
        $this->get('/app/'.$t->slug)->assertSee('1 prodotto da riordinare');

        // Mai sotto zero; +12 con nota
        $this->post('/magazzino/'.$t->slug.'/'.$p->id.'/muovi', ['variazione' => -50]);
        $this->assertSame(0, $p->fresh()->quantita);
        $this->post('/magazzino/'.$t->slug.'/'.$p->id.'/muovi', ['variazione' => 12, 'nota' => 'Arrivo fornitore']);
        $this->assertSame(12, $p->fresh()->quantita);
        $this->get('/magazzino/'.$t->slug.'/'.$p->id)->assertOk()->assertSee('Arrivo fornitore')->assertSee('+12 → 12');

        // Codice doppio non si può
        $this->post('/magazzino/'.$t->slug, ['nome' => 'Altro', 'codice' => '8001234567890'])->assertSessionHasErrors('codice');
    }

    public function test_trovabile_decide_la_ricerca_e_le_ricerche_si_contano(): void
    {
        [$t, $u] = $this->azienda(['comune' => 'Senise']);
        $p = ProdottoMagazzino::create(['tenant_id' => $t->id, 'nome' => 'Trapano Bosch 18V', 'quantita' => 2]);

        $this->cerca(['q' => 'cerco un trapano', 'comune' => 'Senise'])->assertJsonPath('attivita.0.cosa', 'Trapano Bosch 18V');
        // Più prodotti con la stessa parola: esce quello che somiglia di più alla domanda
        $colonna = ProdottoMagazzino::create(['tenant_id' => $t->id, 'nome' => 'Trapano a colonna Einhell', 'quantita' => 1]);
        $this->cerca(['q' => 'trapano a colonna', 'comune' => 'Senise', 'salva' => false])->assertJsonPath('attivita.0.cosa', 'Trapano a colonna Einhell');
        $colonna->delete();
        $this->cerca(['q' => 'trapano', 'comune' => 'Senise', 'salva' => false]); // prova tecnica: non conta
        $this->assertSame(1, DB::table('prodotti_cercati')->where('prodotto_id', $p->id)->count());

        $this->actingAs($u)->get('/magazzino/'.$t->slug)->assertSee('volta negli ultimi 30 giorni')->assertSee('Trapano Bosch 18V (1)');

        $this->post('/magazzino/'.$t->slug.'/'.$p->id.'/interruttore/trovabile')->assertSessionHas('ok');
        $this->assertFalse($p->fresh()->trovabile);
        $this->cerca(['q' => 'cerco un trapano', 'comune' => 'Senise'])->assertJsonPath('attivita', []);
    }

    public function test_vetrina_solo_se_attiva_e_solo_i_prodotti_scelti(): void
    {
        [$t, $u] = $this->azienda(['comune' => 'Senise', 'phone' => '333 1234567']);
        $si = ProdottoMagazzino::create(['tenant_id' => $t->id, 'nome' => 'Vernice bianca 5L', 'prezzo_centesimi' => 2450, 'quantita' => 4]);
        $no = ProdottoMagazzino::create(['tenant_id' => $t->id, 'nome' => 'Prodotto segreto']);
        $this->actingAs($u);

        $this->post('/magazzino/'.$t->slug.'/'.$si->id.'/interruttore/in_vetrina')->assertSessionHasErrors('vetrina');
        $this->get('/vetrina/'.$t->slug)->assertNotFound();

        // Max accende la vetrina (senza pacchetto che la comprende); l'azienda da sola no
        $this->post('/magazzino/'.$t->slug.'/vetrina')->assertForbidden();
        $max = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($max)->post('/magazzino/'.$t->slug.'/vetrina')->assertSessionHas('ok', 'Vetrina accesa.');

        $this->actingAs($u)->post('/magazzino/'.$t->slug.'/'.$si->id.'/interruttore/in_vetrina')->assertSessionHas('ok', 'Messo in vetrina.');
        auth()->logout();
        $this->get('/vetrina/'.$t->slug)->assertOk()->assertSee('Vernice bianca 5L')->assertSee('€ 24,50')->assertDontSee('Prodotto segreto')
            ->assertSee('wa.me/393331234567', false)->assertSee('"@type":"Product"', false);
        $this->assertTrue(Magazzino::vetrinaAttiva($t->fresh()));
    }

    public function test_pacchetti_premium_e_business_danno_vetrina_e_5000_prodotti(): void
    {
        [$t, $u] = $this->azienda();
        $this->assertFalse(Magazzino::vetrinaAttiva($t));
        $this->assertSame(500, Magazzino::limite($t));

        $this->actingAs($u)->get('/magazzino/'.$t->slug)->assertOk()
            ->assertSee('che potete caricare')->assertDontSee('del vostro piano')
            ->assertSee('Accendi la vetrina')->assertDontSee('si attiva a parte');

        foreach (['base' => [false, 500], 'premium' => [true, 5000], 'business' => [true, 5000]] as $plan => [$vetrina, $limite]) {
            $settings = $t->settings ?? [];
            $settings['ppu_premium'] = ['plan' => $plan, 'months' => 1, 'bought_at' => now()->toIso8601String(), 'until' => now()->addDays(30)->toIso8601String(), 'renew' => true];
            $t->forceFill(['settings' => $settings])->save();
            $t = $t->fresh();

            $this->assertSame($vetrina, Magazzino::vetrinaAttiva($t), $plan);
            $this->assertSame($limite, Magazzino::limite($t), $plan);
        }

        // Pacchetto finito: si torna a 500 e vetrina spenta
        $settings = $t->settings;
        $settings['ppu_premium']['until'] = now()->subDay()->toIso8601String();
        $t->forceFill(['settings' => $settings])->save();
        $this->assertFalse(Magazzino::vetrinaAttiva($t->fresh()));
        $this->assertSame(500, Magazzino::limite($t->fresh()));
    }

    public function test_excel_aggiorna_senza_perdere_foto_e_rispetta_il_limite(): void
    {
        [$t, $u] = $this->azienda();
        $p = ProdottoMagazzino::create(['tenant_id' => $t->id, 'nome' => 'Trapano vecchio nome', 'codice' => 'T1', 'quantita' => 1, 'foto' => 'magazzino/x.jpg', 'in_vetrina' => true]);

        $e = ListinoFile::salva($t, [['T1', 'Trapano Bosch 18V', '89,90', '5', '2'], ['V2', 'Vernice', '24,50', '', ''], ['V2', 'Doppione', '', '', '']],
            ['codice' => 0, 'nome' => 1, 'prezzo' => 2, 'quantita' => 3, 'scorta' => 4, 'categoria' => null, 'descrizione' => null], 'prova');
        $this->assertSame(['salvati' => 2, 'nuovi' => 1, 'aggiornati' => 1, 'oltre' => 0], $e);
        $p->refresh();
        $this->assertSame('Trapano Bosch 18V', $p->nome);
        $this->assertSame(5, $p->quantita);
        $this->assertSame(2, $p->scorta_minima);
        $this->assertSame('magazzino/x.jpg', $p->foto);
        $this->assertTrue($p->in_vetrina);
        $this->assertDatabaseHas('movimenti_magazzino', ['prodotto_id' => $p->id, 'variazione' => 4, 'nota' => 'Dal file']);

        // Silver: 500 prodotti al massimo
        $righe = array_map(fn ($i) => ['X'.$i, 'Articolo '.$i], range(1, 520));
        $e = ListinoFile::salva($t, $righe, ['codice' => 0, 'nome' => 1] + array_fill_keys(['prezzo', 'quantita', 'categoria', 'descrizione', 'scorta'], null));
        $this->assertSame(498, $e['nuovi']);
        $this->assertSame(22, $e['oltre']);
        $this->assertSame(500, ProdottoMagazzino::where('tenant_id', $t->id)->count());
        $this->assertStringContainsString('altri 500 prodotti costano 1 €', Magazzino::esito($e));
    }

    public function test_esporta_excel_e_csv_e_modelli_per_settore(): void
    {
        [$t, $u] = $this->azienda();
        ProdottoMagazzino::create(['tenant_id' => $t->id, 'nome' => 'Vernice bianca 5L', 'codice' => 'V2', 'prezzo_centesimi' => 2450, 'quantita' => 4]);
        $this->actingAs($u);

        $csv = $this->get('/magazzino/'.$t->slug.'/esporta/csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Codice;"Nome prodotto"', $csv);
        $this->assertStringContainsString('V2;"Vernice bianca 5L";;24,5;4', $csv);

        $r = $this->get('/magazzino/'.$t->slug.'/esporta/xlsx')->assertOk();
        $file = $r->baseResponse->getFile()->getPathname();
        $righe = ListinoFile::leggi($file, 'x.xlsx');
        $this->assertSame(['V2', 'Vernice bianca 5L', '', '24.5', '4'], array_slice($righe[1], 0, 5));

        // Il file esportato si ricarica e le colonne si riconoscono da sole (anche la scorta minima)
        $this->assertSame(['nome' => 1, 'codice' => 0, 'prezzo' => 3, 'quantita' => 4, 'categoria' => 2, 'descrizione' => 6, 'scorta' => 5], ListinoFile::indovinaColonne($righe[0]));

        $this->get('/magazzino/'.$t->slug.'/modello/ferramenta')->assertOk()->assertDownload('modello-magazzino-ferramenta.xlsx');
        $this->get('/magazzino/'.$t->slug.'/modello/inesistente')->assertNotFound();
    }

    public function test_scrittore_excel_tiene_accenti_e_caratteri_strani(): void
    {
        $f = tempnam(sys_get_temp_dir(), 'xl').'.xlsx';
        XlsxScrittore::scrivi($f, [['Nome', 'Prezzo'], ['Caffè <buono> & "forte"', 3.5]]);
        $this->assertSame([['Nome', 'Prezzo'], ['Caffè <buono> & "forte"', '3.5']], ListinoFile::leggi($f, 'a.xlsx'));
        @unlink($f);
    }
}
