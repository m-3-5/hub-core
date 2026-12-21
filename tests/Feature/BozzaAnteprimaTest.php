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
}
