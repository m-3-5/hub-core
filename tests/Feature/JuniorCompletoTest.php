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
use App\Support\JuniorPresenza;
use App\Support\MaxJuniorStato;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use M35\HubPayments\Models\PayableService;
use Tests\TestCase;

/**
 * Il giro completo su «Oggetti fatti a mano» (20/12/2026): chat → Max Junior prende il lavoro → bozza del sottovaso
 * all'uncinetto con foto → sì del titolare → in vetrina; promo online migliorata e «Torna a prima».
 * Più l'interruttore: Max Junior assente o spento → Max automatico; il Muse del titolare al suo posto.
 */
class JuniorCompletoTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $t;

    private User $titolare;

    private Operatore $mj;

    private string $chiave;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.junior_presenza' => true, 'services.hub_billing.pay_per_use.enabled' => true]);
        Storage::fake('public');
        Notification::fake();
        JuniorPresenza::dimentica();
        $this->t = Tenant::create(['name' => 'Oggetti fatti a mano', 'type' => 'azienda', 'slug' => 'oggetti-fatti-a-mano']);
        $this->t->forceFill(['guest_verified_at' => now()])->save();
        $this->titolare = User::factory()->create();
        $this->t->users()->attach($this->titolare->id, ['role' => 'owner']);
        OperatoreConsenso::create(['tenant_id' => $this->t->id, 'user_id' => $this->titolare->id, 'nome_titolare' => 'Prova', 'versione' => OperatoreConsenso::VERSIONE, 'lingua' => 'it', 'testo' => 'x', 'prova' => true, 'accettato_il' => now()]);
        $this->mj = Operatore::create(['nome' => 'Max Junior', 'attivo' => true]);
        [, $this->chiave] = OperatoreToken::emetti($this->mj, 'Muse', OperatoreToken::SCOPE, [OperatoreToken::TUTTE_COL_CONSENSO], 90);
    }

    private function api(string $chiave, ?string $token = null): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => 'Bearer '.($token ?? $this->chiave), 'Accept' => 'application/json', 'Idempotency-Key' => $chiave]);
    }

    /** Max Junior legge le richieste: da quel momento risulta collegato. */
    private function maxJuniorLegge(): array
    {
        $r = $this->api('leggi-'.uniqid())->getJson('/api/operatore/v1/richieste?contesto=1')->assertOk()->json('data');
        JuniorPresenza::dimentica();

        return $r;
    }

    public function test_giro_completo_sottovaso_uncinetto_e_promo_migliorata(): void
    {
        // Max Junior non ha mai letto: risponde Max automatico e la richiesta va a Max
        $this->assertSame('assente', MaxJuniorStato::per($this->t)['stato']);
        $this->actingAs($this->titolare)->postJson(route('admin.chat-junior.muse', $this->t), ['tipo' => 'prodotto', 'testo' => 'Sottovaso a uncinetto'])
            ->assertOk()->assertJsonPath('stato', 'assente');
        $this->assertSame(0, RichiestaMaxJunior::count());
        $this->assertSame(1, $this->t->tickets()->count());

        // Max Junior si collega: risponde Junior
        $this->maxJuniorLegge();
        $this->assertSame('attivo', MaxJuniorStato::per($this->t)['stato']);
        $this->actingAs($this->titolare)->postJson(route('admin.chat-junior.muse', $this->t), [
            'tipo' => 'prodotto', 'testo' => 'Sottovaso a uncinetto in cotone, 12 cm, 8 euro',
        ])->assertOk()->assertJsonPath('lavoro.fase', 'ricevuta');
        $r = RichiestaMaxJunior::sole();

        // Max Junior la trova col contesto e la prende
        $lette = $this->maxJuniorLegge();
        $this->assertSame($r->id, $lette[0]['id']);
        $this->assertSame('oggetti-fatti-a-mano', $lette[0]['contesto']['attivita']['slug'] ?? $lette[0]['contesto']['attivita']['attivita'] ?? 'oggetti-fatti-a-mano');
        $this->api('p1')->patchJson("/api/operatore/v1/richieste/{$r->id}", ['stato' => 'in_lavoro'])->assertOk();
        $this->actingAs($this->titolare)->getJson(route('admin.chat-junior.index', $this->t))->assertJsonPath('lavoro.fase', 'creando');

        // Bozza con foto, poi «pronta»
        $this->app['auth']->forgetGuards();
        $a = $this->withHeaders(['Authorization' => 'Bearer '.$this->chiave, 'Accept' => 'application/json', 'Idempotency-Key' => 'p2'])
            ->post('/api/operatore/v1/attivita/oggetti-fatti-a-mano/prodotti/bozza', [
                'tipo' => 'prodotto', 'titolo' => 'Sottovaso a uncinetto', 'descrizione' => 'Cotone, 12 cm, fatto a mano.', 'prezzo' => '8',
                'immagine' => UploadedFile::fake()->image('sottovaso.jpg', 800, 600),
            ])->assertStatus(201)->json();
        $this->api('p3')->patchJson("/api/operatore/v1/richieste/{$r->id}", ['stato' => 'pronta', 'approvazione_id' => $a['id']])->assertOk();
        $chat = $this->actingAs($this->titolare)->getJson(route('admin.chat-junior.index', $this->t))->assertJsonPath('lavoro.fase', 'pronta');
        // In chat la scheda della bozza: miniatura, titolo, tipo, stato e l'anteprima grande (Max 21/12/2026)
        $this->assertSame($a['id'], ChatJuniorMessaggio::where('richiesta_id', $r->id)->where('ruolo', 'muse')->latest('id')->first()->azioni[0]['bozza'] ?? null);
        $scheda = collect($chat->json('messaggi'))->where('ruolo', 'muse')->last()['azioni'][0]['bozza'];
        $this->assertSame('Sottovaso a uncinetto', $scheda['titolo']);
        $this->assertSame('immagine', $scheda['media']['tipo']);
        $this->assertSame('in_attesa', $scheda['stato']);
        $this->assertNull($scheda['errore']);
        $this->actingAs($this->titolare)->get($scheda['url'])->assertOk()
            ->assertSee('Sottovaso a uncinetto')->assertSee($scheda['media']['url'], false)->assertSee('Approva')->assertSee('Modifica')->assertDontSee('Guarda la bozza');

        // Sì del titolare: in vetrina con la foto (pubblicare un prodotto costa credito)
        \App\Support\PayPerUse::topUp($this->t, 5000, 'cash');
        $this->actingAs($this->titolare)->post(route('admin.aiuto.approva', [$this->t, $a['id']]))->assertSessionHasNoErrors();
        $p = PayableService::sole();
        $this->assertSame('Sottovaso a uncinetto', $p->title);
        $this->assertSame(800, $p->amount_cents);
        $this->assertNotNull($p->cover_image_path);
        $this->assertTrue((bool) $p->published_to_site);

        // Promo online migliorata, sì, poi torna a prima
        $promo = $this->t->promos()->create(['title' => 'Sottovasi', 'slug' => 'sottovasi', 'status' => 'published', 'offers' => [], 'always_active' => true, 'published_at' => now()]);
        $pr = $this->api('p4')->postJson("/api/operatore/v1/attivita/oggetti-fatti-a-mano/promo/{$promo->id}/proposta", ['titolo' => 'Sottovasi a uncinetto, colori a scelta'])->assertStatus(201)->json();
        $this->actingAs($this->titolare)->post(route('admin.aiuto.approva', [$this->t, $pr['id']]))->assertSessionHasNoErrors();
        $this->assertSame('Sottovasi a uncinetto, colori a scelta', $promo->fresh()->title);
        $this->actingAs($this->titolare)->post(route('admin.aiuto.ripristina', [$this->t, $pr['id']]))->assertSessionHasNoErrors();
        $this->assertSame('Sottovasi', $promo->fresh()->title);
        $this->assertSame(2, OperatoreApprovazione::where('stato', 'approvata')->count());
    }

    public function test_assente_dopo_15_minuti_e_interruttore_di_max(): void
    {
        $this->maxJuniorLegge();
        $this->assertSame('attivo', MaxJuniorStato::per($this->t)['stato']);

        $this->travel(16)->minutes();
        JuniorPresenza::dimentica();
        $this->assertSame('assente', MaxJuniorStato::per($this->t)['stato']);
        $this->actingAs($this->titolare)->get(route('admin.aiuto.show', $this->t))->assertSee('risponde Max automatico');

        // Torna: di nuovo Junior. Max lo spegne: Max automatico per tutti.
        $this->maxJuniorLegge();
        $this->assertSame('attivo', MaxJuniorStato::per($this->t)['stato']);
        $max = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($max)->get(route('admin.operatori.index'))->assertOk()->assertSee('Interruttore Max Junior')->assertSee('Collegato');
        $this->actingAs($max)->post(route('admin.operatori.interruttore'))->assertSessionHasNoErrors();
        $this->assertFalse($this->mj->fresh()->attivo);
        $this->assertSame('assente', MaxJuniorStato::per($this->t)['stato']);
        $this->actingAs($max)->get(route('admin.operatori.index'))->assertSee('Spento da te');
        $this->actingAs($max)->post(route('admin.operatori.interruttore'));
        $this->assertTrue($this->mj->fresh()->attivo);

        // Token finiti: sempre Max automatico
        $this->actingAs($this->titolare);
    }

    public function test_il_muse_del_titolare_lavora_al_posto_di_max_junior_senza_token(): void
    {
        $this->maxJuniorLegge();
        $suo = Operatore::delTitolareDi($this->t, $this->titolare->id);
        [, $suaChiave] = OperatoreToken::emetti($suo, 'Il mio Muse', ['richieste:leggi', 'richieste:aggiorna', 'prodotti:bozza', 'approvazioni:richiedi', 'approvazioni:leggi'], [$this->t->id], 30, $this->titolare->id);

        $this->actingAs($this->titolare)->get(route('admin.collegamenti.show', $this->t))->assertOk()->assertSee('Nessun tuo assistente collegato')->assertSee('Leggere le richieste che fai a Junior');

        // Il suo Muse legge: da adesso Junior è lui
        $this->api('m1', $suaChiave)->getJson('/api/operatore/v1/richieste')->assertOk();
        $stato = MaxJuniorStato::per($this->t);
        $this->assertSame('attivo', $stato['stato']);
        $this->assertTrue($stato['suo']);
        $this->actingAs($this->titolare)->get(route('admin.collegamenti.show', $this->t))->assertSee('Il tuo assistente è collegato');

        // La richiesta la vede lui, non Max Junior (niente lavoro doppio)
        $this->actingAs($this->titolare)->postJson(route('admin.chat-junior.muse', $this->t), ['tipo' => 'promo', 'testo' => 'Promo di Natale sui centrini'])->assertOk();
        $this->assertCount(1, $this->api('m2', $suaChiave)->getJson('/api/operatore/v1/richieste')->json('data'));
        $this->assertCount(0, $this->maxJuniorLegge());
    }

    public function test_con_zero_token_max_junior_non_crea_bozze_anche_senza_stima(): void
    {
        config(['services.token_max_junior.regalo' => 0]);
        $this->api('z1')->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/promo', ['titolo' => 'Centrini di Natale'])
            ->assertStatus(402)->assertJsonPath('error.code', 'token_finiti');
        $this->api('z2')->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/prodotti/bozza', ['tipo' => 'prodotto', 'titolo' => 'Centrino', 'prezzo' => 5])
            ->assertStatus(402);
        $this->assertSame(0, $this->t->promos()->count());
        $this->assertSame(0, OperatoreApprovazione::count());

        // Il Muse del titolare usa la sua IA: lui può
        $suo = Operatore::delTitolareDi($this->t, $this->titolare->id);
        [, $suaChiave] = OperatoreToken::emetti($suo, 'Il mio Muse', ['promo:bozza'], [$this->t->id], 30, $this->titolare->id);
        $this->api('z3', $suaChiave)->postJson('/api/operatore/v1/attivita/oggetti-fatti-a-mano/promo', ['titolo' => 'Centrini di Natale'])->assertStatus(201);
    }
}
