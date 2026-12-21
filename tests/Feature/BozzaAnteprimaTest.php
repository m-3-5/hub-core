<?php

namespace Tests\Feature;

use App\Models\ChatJuniorMessaggio;
use App\Models\Operatore\Operatore;
use App\Models\Operatore\OperatoreApprovazione;
use App\Models\Operatore\OperatoreConsenso;
use App\Models\Operatore\OperatoreToken;
use App\Models\RichiestaMaxJunior;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use M35\HubSitebuilder\Models\GeneratedSite;
use Tests\TestCase;

/**
 * Scheda della bozza in chat e anteprima grande (Max 21/12/2026): il sito proposto da Junior si vede davvero
 * (non quello online), se la bozza non c'è più lo dice chiaro, «Modifica» rimanda il lavoro a Junior.
 */
class BozzaAnteprimaTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $t;

    private User $titolare;

    private string $chiave;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Notification::fake();
        $this->t = Tenant::create(['name' => 'Oggetti fatti a mano', 'type' => 'azienda', 'slug' => 'oggetti-fatti-a-mano']);
        $this->t->forceFill(['guest_verified_at' => now()])->save();
        $this->titolare = User::factory()->create();
        $this->t->users()->attach($this->titolare->id, ['role' => 'owner']);
        OperatoreConsenso::create(['tenant_id' => $this->t->id, 'user_id' => $this->titolare->id, 'nome_titolare' => 'Prova', 'versione' => OperatoreConsenso::VERSIONE, 'lingua' => 'it', 'testo' => 'x', 'prova' => true, 'accettato_il' => now()]);
        $op = Operatore::create(['nome' => 'Max Junior', 'attivo' => true]);
        [, $this->chiave] = OperatoreToken::emetti($op, 'Muse', OperatoreToken::SCOPE, [OperatoreToken::TUTTE_COL_CONSENSO], 90);
    }

    private function api(string $chiave): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => 'Bearer '.$this->chiave, 'Accept' => 'application/json', 'Idempotency-Key' => $chiave]);
    }

    private function sitoOnline(): GeneratedSite
    {
        return GeneratedSite::create(['tenant_id' => $this->t->id, 'status' => 'published', 'published_at' => now(), 'answers' => [
            'tagline' => 'Fatto a mano', 'extra' => 'Siamo a Senise.', 'services' => [['name' => 'Uncinetto', 'line' => '', 'icon' => '🧶']], 'media' => ['logo' => null, 'photos' => []],
        ]]);
    }

    public function test_il_sito_proposto_da_junior_si_vede_in_anteprima_e_online_non_cambia(): void
    {
        $site = $this->sitoOnline();
        $id = $this->api('s1')->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/sito/proposta', [
            'tagline' => 'Sottovasi e centrini a uncinetto', 'servizi' => [['name' => 'Centrini su misura', 'line' => 'In cotone, colori a scelta', 'icon' => '🧵']],
        ])->assertStatus(201)->json('id');
        $r = RichiestaMaxJunior::create(['tenant_id' => $this->t->id, 'user_id' => $this->titolare->id, 'tipo' => 'sito', 'testo' => 'Migliora il sito', 'stato' => 'nuova']);
        $this->api('s2')->patchJson("/api/operatore/v1/richieste/{$r->id}", ['stato' => 'pronta', 'approvazione_id' => $id])->assertOk();

        // In chat: la scheda, niente «Guarda la bozza»
        $scheda = collect($this->actingAs($this->titolare)->getJson(route('admin.chat-junior.index', $this->t))->assertOk()->json('messaggi'))
            ->firstWhere('ruolo', 'muse')['azioni'][0]['bozza'];
        $this->assertSame('sito_modifica', $scheda['tipo']);
        $this->assertSame('Sottovasi e centrini a uncinetto', $scheda['titolo']);
        $this->assertSame('in_attesa', $scheda['stato']);

        // Anteprima grande: il sito con le modifiche, prima/dopo, i tasti
        $this->actingAs($this->titolare)->get($scheda['url'])->assertOk()
            ->assertSee(route('admin.aiuto.bozza.sito', [$this->t, $id]), false)
            ->assertSee('Adesso online')->assertSee('Sì, metti la nuova')->assertSee('Modifica');
        // Il sito in anteprima ha la frase nuova; online resta quella di prima
        $this->actingAs($this->titolare)->get(route('admin.aiuto.bozza.sito', [$this->t, $id]))->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Sottovasi e centrini a uncinetto')->assertSee('Anteprima della bozza di Junior');
        $this->assertSame('Fatto a mano', $site->fresh()->answers['tagline']);
        $this->actingAs($this->titolare)->get(route('admin.aiuto.show', $this->t))->assertSee(route('admin.aiuto.bozza', [$this->t, $id]), false);
        $this->get(route('site.public.show', $this->t))->assertDontSee('Sottovasi e centrini a uncinetto');
        // Col sì il sito online cambia e si vede (i servizi nel formato del sito, niente errore)
        $this->actingAs($this->titolare)->post(route('admin.aiuto.approva', [$this->t, $id]))->assertSessionHasNoErrors();
        $answers = $site->fresh()->answers;
        $this->assertSame(['Centrini su misura'], $answers['services']);
        $this->assertSame('🧵', $answers['extras']['service_details'][0]['icon']);
        $this->get(route('site.public.show', $this->t))->assertOk()->assertSee('Centrini su misura')->assertSee('In cotone, colori a scelta');
        $this->actingAs($this->titolare)->get(route('admin.aiuto.bozza', [$this->t, $id]))->assertOk()->assertSee('Approvata')->assertDontSee('Manda a Junior');
        // Anche in Aiuto il link porta alla versione nuova
        $this->actingAs($this->titolare)->get(route('admin.aiuto.show', $this->t))->assertOk()->assertSee('Cambiate da Junior');
    }

    public function test_messaggio_vecchio_con_guarda_la_bozza_diventa_scheda_e_bozza_sparita_da_errore_chiaro(): void
    {
        $promo = $this->t->promos()->create(['title' => 'Sottovasi', 'slug' => 'sottovasi', 'status' => 'draft', 'offers' => []]);
        $a = OperatoreApprovazione::create(['tenant_id' => $this->t->id, 'operatore_id' => Operatore::first()->id, 'tipo' => 'promo', 'oggetto_id' => $promo->id, 'stato' => 'in_attesa']);
        $r = RichiestaMaxJunior::create(['tenant_id' => $this->t->id, 'user_id' => $this->titolare->id, 'tipo' => 'promo', 'testo' => 'Promo sottovasi', 'stato' => 'pronta', 'approvazione_id' => $a->id]);
        ChatJuniorMessaggio::create(['tenant_id' => $this->t->id, 'ruolo' => 'muse', 'testo' => 'Pronta', 'richiesta_id' => $r->id,
            'azioni' => [['etichetta' => 'Guarda la bozza', 'url' => route('admin.aiuto.show', $this->t)]]]);

        $az = $this->actingAs($this->titolare)->getJson(route('admin.chat-junior.index', $this->t))->json('messaggi.0.azioni');
        $this->assertCount(1, $az);
        $this->assertSame('Sottovasi', $az[0]['bozza']['titolo']);
        $this->assertNull($az[0]['bozza']['errore']);

        // La promo non c'è più: errore chiaro, in chat e nell'anteprima, senza tasti per approvare
        $promo->delete();
        $this->actingAs($this->titolare)->getJson(route('admin.chat-junior.index', $this->t))
            ->assertJsonPath('messaggi.0.azioni.0.bozza.errore', 'Non trovo più la promo di questa bozza.');
        $this->actingAs($this->titolare)->get(route('admin.aiuto.bozza', [$this->t, $a->id]))->assertOk()
            ->assertSee('Non trovo più la promo di questa bozza.')->assertSee('Riprova')->assertDontSee('Manda a Junior');
    }

    public function test_modifica_rimanda_il_lavoro_a_junior_e_un_altra_attivita_non_vede_la_bozza(): void
    {
        $promo = $this->t->promos()->create(['title' => 'Sottovasi', 'slug' => 'sottovasi', 'status' => 'draft', 'offers' => []]);
        $a = OperatoreApprovazione::create(['tenant_id' => $this->t->id, 'operatore_id' => Operatore::first()->id, 'tipo' => 'promo', 'oggetto_id' => $promo->id, 'stato' => 'in_attesa']);
        // Junior è attivo solo se letto da poco: nelle prove il controllo è spento (HUB_JUNIOR_PRESENZA=false)
        $this->actingAs($this->titolare)->post(route('admin.aiuto.modifica', [$this->t, $a->id]), ['testo' => 'Metti il prezzo nel titolo'])
            ->assertSessionHasNoErrors();
        $r = RichiestaMaxJunior::sole();
        $this->assertSame('promo', $r->tipo);
        $this->assertSame($a->id, $r->approvazione_id);
        $this->assertStringContainsString('Metti il prezzo nel titolo', $r->testo);
        $this->assertTrue($a->fresh()->inAttesa()); // la bozza resta finché non arriva quella nuova
        $this->assertSame(1, ChatJuniorMessaggio::where('richiesta_id', $r->id)->count());

        $altro = Tenant::create(['name' => 'Altro', 'type' => 'azienda', 'slug' => 'altro']);
        $u = User::factory()->create();
        $altro->users()->attach($u->id, ['role' => 'owner']);
        $this->actingAs($u)->get(route('admin.aiuto.bozza', [$altro, $a->id]))->assertNotFound();
        $this->actingAs($u)->post(route('admin.aiuto.modifica', [$altro, $a->id]), ['testo' => 'Cambia tutto'])->assertNotFound();
    }
    public function test_pronta_senza_bozza_e_rifiutata_e_la_chat_non_dice_bozza_pronta(): void
    {
        $this->sitoOnline();
        $r = RichiestaMaxJunior::create(['tenant_id' => $this->t->id, 'user_id' => $this->titolare->id, 'tipo' => 'sito', 'testo' => 'Rifai il sito', 'stato' => 'in_lavoro']);
        // il sito è online: la bozza nuova non si può, l'errore indica la proposta
        $this->api('b1')->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/sito/bozza', ['descrizione' => 'Sito per oggetti fatti a mano', 'lingua' => 'it'])
            ->assertStatus(409)->assertJsonPath('error.code', 'sito_pubblicato');
        $this->api('b2')->patchJson("/api/operatore/v1/richieste/{$r->id}", ['stato' => 'pronta', 'nota' => 'Proposta solo a parole'])
            ->assertStatus(422)->assertJsonPath('error.code', 'bozza_mancante');
        $this->assertSame('in_lavoro', $r->fresh()->stato);
        $this->assertSame(0, ChatJuniorMessaggio::where('richiesta_id', $r->id)->count());

        // con la proposta vera sì
        $id = $this->api('b3')->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/sito/proposta', ['tagline' => 'Nuova frase'])->assertStatus(201)->json('id');
        $this->api('b4')->patchJson("/api/operatore/v1/richieste/{$r->id}", ['stato' => 'pronta', 'approvazione_id' => $id])->assertOk();
        // annullata e «altro» restano libere
        $altro = RichiestaMaxJunior::create(['tenant_id' => $this->t->id, 'user_id' => $this->titolare->id, 'tipo' => 'altro', 'testo' => 'Domanda', 'stato' => 'in_lavoro']);
        $this->api('b5')->patchJson("/api/operatore/v1/richieste/{$altro->id}", ['stato' => 'pronta'])->assertOk();
    }
    private function jpg(int $w = 800, int $h = 500): string
    {
        $im = imagecreatetruecolor($w, $h);
        ob_start();
        imagejpeg($im);

        return base64_encode((string) ob_get_clean());
    }

    public function test_proposta_solo_foto_in_alto_cambia_solo_quella_e_si_torna_a_prima(): void
    {
        $site = $this->sitoOnline();
        $vecchie = ['sites/oggetti-fatti-a-mano/media/a.webp', 'sites/oggetti-fatti-a-mano/media/b.webp'];
        foreach ($vecchie as $v) {
            Storage::disk('public')->put($v, 'x');
        }
        $site->update(['answers' => array_merge($site->answers, ['media' => ['logo' => null, 'photos' => $vecchie]])]);

        // Solo la foto in alto: le altre foto e i testi restano
        $r = $this->api('h1')->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/sito/proposta', ['hero_base64' => 'data:image/jpeg;base64,'.$this->jpg()])
            ->assertStatus(201)->assertJsonPath('proposta.cambi.0.campo', 'foto');
        $this->assertNotNull($r->json('anteprima_url'));
        $this->assertNotNull($r->json('anteprima_sito_url'));
        $a = OperatoreApprovazione::find($r->json('id'));
        $nuova = $a->dati['dopo']['foto'];
        $this->assertCount(2, $nuova);
        $this->assertNotSame($vecchie[0], $nuova[0]);
        $this->assertSame($vecchie[1], $nuova[1]);
        Storage::disk('public')->assertExists($nuova[0]);
        $this->assertSame($vecchie, $site->fresh()->answers['media']['photos']); // online niente cambia

        // La scheda in chat e l'anteprima mostrano la foto nuova
        $this->actingAs($this->titolare)->get(route('admin.aiuto.bozza', [$this->t, $a->id]))->assertOk()
            ->assertSee(Storage::disk('public')->url($nuova[0]), false)->assertSee(Storage::disk('public')->url($vecchie[0]), false);

        // Sì: online cambia solo la foto in alto, il testo resta
        $this->actingAs($this->titolare)->post(route('admin.aiuto.approva', [$this->t, $a->id]))->assertSessionHasNoErrors();
        $answers = $site->fresh()->answers;
        $this->assertSame($nuova, $answers['media']['photos']);
        $this->assertSame('Fatto a mano', $answers['tagline']);
        // Torna a prima
        $this->actingAs($this->titolare)->post(route('admin.aiuto.ripristina', [$this->t, $a->id]))->assertSessionHasNoErrors();
        $this->assertSame($vecchie, $site->fresh()->answers['media']['photos']);
    }

    public function test_foto_con_nome_sbagliato_o_non_valida_da_errore_e_non_201(): void
    {
        $this->sitoOnline();
        $url = '/api/operatore/v1/attivita/oggetti-fatti-a-mano/sito/proposta';
        $this->api('e1')->postJson($url, ['tagline' => 'Nuova', 'foto_hero_base64' => $this->jpg()])
            ->assertStatus(422)->assertJsonPath('error.code', 'campo_sconosciuto');
        $this->api('e2')->postJson($url, ['tagline' => 'Nuova', 'immagine' => $this->jpg()])
            ->assertStatus(422)->assertJsonPath('error.code', 'campo_sconosciuto');
        $this->api('e3')->postJson($url, ['tagline' => 'Nuova', 'foto_base64' => [['data' => $this->jpg(), 'tipo' => 'image/jpeg']]])
            ->assertStatus(422)->assertJsonPath('error.code', 'immagine_non_valida');
        $this->api('e4')->postJson($url, ['tagline' => 'Nuova', 'hero_base64' => base64_encode('non è una foto')])
            ->assertStatus(422)->assertJsonPath('error.code', 'immagine_non_valida');
        $this->api('e5')->postJson($url, ['tagline' => 'Nuova', 'hero_base64' => $this->jpg(100, 100)])
            ->assertStatus(422)->assertJsonPath('error.code', 'immagine_non_valida');
        $this->assertSame(0, OperatoreApprovazione::count()); // niente proposte a metà
    }

    public function test_proposta_completa_con_hero_logo_e_una_foto_al_suo_posto(): void
    {
        $site = $this->sitoOnline();
        $url = '/api/operatore/v1/attivita/oggetti-fatti-a-mano/sito/proposta';
        $id = $this->api('c1')->postJson($url, [
            'tagline' => 'Siti web e app', 'chi_siamo' => 'Da Senise.', 'cta' => 'Scrivici',
            'servizi' => [['name' => 'Siti web', 'line' => 'Veloci', 'icon' => '🌐']],
            'hero_base64' => $this->jpg(), 'logo_base64' => $this->jpg(400, 400),
        ])->assertStatus(201)->json('id');
        // Seconda chiamata: solo la foto n. 2 (foto_indice 1), aggiorna la stessa proposta
        $this->api('c2')->postJson($url, ['foto_base64' => [$this->jpg()], 'foto_indice' => 1])->assertOk()->assertJsonPath('id', $id);
        $dopo = OperatoreApprovazione::find($id)->dati['dopo'];
        $this->assertCount(2, $dopo['foto']);
        $this->assertNotNull($dopo['logo']);
        $this->assertSame('Siti web e app', $dopo['tagline']);
        $this->api('c3')->postJson($url, ['foto_base64' => [$this->jpg(), $this->jpg()], 'foto_indice' => 1])->assertStatus(422);

        // No: online resta tutto com'era
        $this->actingAs($this->titolare)->post(route('admin.aiuto.rifiuta', [$this->t, $id]))->assertSessionHasNoErrors();
        $this->assertSame('Fatto a mano', $site->fresh()->answers['tagline']);
        $this->assertSame([], $site->fresh()->answers['media']['photos']);
    }
    public function test_foto_mandata_nel_campo_foto_come_testo_si_salva_e_si_vede(): void
    {
        $this->sitoOnline();
        // il caso di Max Junior (richiesta 8): hero JPEG in «foto» come testo base64, con data URI
        $r = $this->api('f1')->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/sito/proposta', [
            'tagline' => 'Nuova', 'foto' => 'data:image/jpeg;base64,'.$this->jpg(),
        ])->assertStatus(201);
        $foto = OperatoreApprovazione::find($r->json('id'))->dati['dopo']['foto'];
        $this->assertCount(1, $foto);
        Storage::disk('public')->assertExists($foto[0]);
        $this->assertContains(Storage::disk('public')->url($foto[0]), collect($r->json('proposta.cambi'))->firstWhere('campo', 'foto')['dopo']);
        // anche senza data URI, e il logo come testo
        $this->api('f2')->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/sito/proposta', ['logo' => $this->jpg(400, 400)])->assertOk();
        $this->assertNotNull(OperatoreApprovazione::find($r->json('id'))->dati['dopo']['logo']);
        // la scheda in chat ha la foto
        $this->assertSame('immagine', \App\Support\Operatore\BozzaAnteprima::scheda(OperatoreApprovazione::find($r->json('id')))['media']['tipo']);
    }

    public function test_stile_grafico_solo_quello_cambia_prima_dopo_e_torna_a_prima(): void
    {
        $site = $this->sitoOnline();
        $url = '/api/operatore/v1/attivita/oggetti-fatti-a-mano/sito/proposta';
        // colori poco leggibili: no
        $this->api('g0')->postJson($url, ['colori' => ['testo' => '#eeeeee', 'sfondo' => '#ffffff']])
            ->assertStatus(422)->assertJsonPath('error.code', 'contrasto_basso');
        $this->api('g9')->postJson($url, ['colori' => ['bordo' => '#000000']])->assertStatus(422);
        $this->api('g8')->postJson($url, ['stile' => 'inventato'])->assertStatus(422);

        $id = $this->api('g1')->postJson($url, ['stile' => 'tech', 'disposizione' => 'brand', 'colori' => ['principale' => '#0b5394']])
            ->assertStatus(201)->json('id');
        // solo il colore del tasto, il resto della proposta resta
        $this->api('g2')->postJson($url, ['colori' => ['tasto' => '#b45309']])->assertOk();
        $dopo = OperatoreApprovazione::find($id)->dati['dopo'];
        $this->assertSame(['principale' => '#0b5394', 'tasto' => '#b45309'], $dopo['colori']);
        $this->assertSame('tech', $dopo['stile']);

        // prima/dopo e anteprima del sito con i colori nuovi; online niente cambia
        $this->actingAs($this->titolare)->get(route('admin.aiuto.bozza', [$this->t, $id]))->assertOk()
            ->assertSee('Caratteri')->assertSee('Tech')->assertSee('Colori e logo, senza foto')->assertSee('Prima (online)');
        $this->actingAs($this->titolare)->get(route('admin.aiuto.bozza.sito', [$this->t, $id]))->assertOk()
            ->assertSee('--primary: #0b5394', false)->assertSee('--tasto: #b45309', false);
        $this->get(route('site.public.show', $this->t))->assertOk()->assertDontSee('#0b5394', false);

        // sì: online cambia solo lo stile, testi intatti; poi torna a prima
        $this->actingAs($this->titolare)->post(route('admin.aiuto.approva', [$this->t, $id]))->assertSessionHasNoErrors();
        $a = $site->fresh()->answers;
        $this->assertSame('tech', $a['extras']['style']);
        $this->assertSame('brand', $a['extras']['hero_mode']);
        $this->assertSame('Fatto a mano', $a['tagline']);
        $this->get(route('site.public.show', $this->t))->assertOk()->assertSee('--primary: #0b5394', false)->assertSee('Servizi');
        $this->actingAs($this->titolare)->post(route('admin.aiuto.ripristina', [$this->t, $id]))->assertSessionHasNoErrors();
        $a = $site->fresh()->answers;
        $this->assertArrayNotHasKey('colors', $a['extras']);
        $this->assertArrayNotHasKey('hero_mode', $a['extras']);
        $this->get(route('site.public.show', $this->t))->assertOk()->assertDontSee('#0b5394', false);
    }
}
