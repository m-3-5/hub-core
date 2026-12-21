<?php

namespace Tests\Feature;

use App\Models\ChatJuniorMessaggio;
use App\Models\Operatore\OperatoreConsenso;
use App\Models\RichiestaMaxJunior;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\User;
use App\Services\GeminiTextClient;
use App\Support\TokenMaxJunior;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Chat di Junior nell'app: Gemini risponde subito, Muse a schermo intero, Max automatico quando i token finiscono (Max 19/12/2026). */
class ChatJuniorTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $t;

    private User $u;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->t = Tenant::create(['name' => 'Forno Chat', 'type' => 'azienda', 'slug' => 'forno-chat']);
        $this->t->forceFill(['guest_verified_at' => now()])->save();
        $this->u = User::factory()->create();
        $this->t->users()->attach($this->u->id, ['role' => 'owner']);
    }

    private function consenso(): void
    {
        OperatoreConsenso::create(['tenant_id' => $this->t->id, 'user_id' => $this->u->id, 'nome_titolare' => 'Mario Prova', 'versione' => OperatoreConsenso::VERSIONE, 'lingua' => 'it', 'testo' => 'x', 'accettato_il' => now()]);
    }

    private function gemini(array $risposta): void
    {
        $this->mock(GeminiTextClient::class, function ($m) use ($risposta) {
            $m->shouldReceive('isConfigured')->andReturn(true);
            $m->shouldReceive('generate')->andReturn(json_encode($risposta));
        });
    }

    public function test_la_chat_c_e_nell_app_e_la_fascia_in_alto_la_apre(): void
    {
        $this->consenso();
        $this->actingAs($this->u)->get(route('app.home', $this->t).'?lingua=it')->assertOk()
            ->assertSee('id="jc"', false)->assertSee('data-stato="attivo"', false)
            ->assertSee('class="mjh__band" role="button" tabindex="0" data-junior-apri', false)
            // la tastiera del telefono non copre la chat (21/12/2026)
            ->assertSee('interactive-widget=resizes-content', false)->assertSee('visualViewport', false)->assertSee('is-typing', false);
    }

    public function test_max_super_admin_ha_la_chat_nelle_sue_attivita_ma_non_in_quelle_dei_clienti(): void
    {
        config(['hub.attivita_titolare_max' => ['m-35-srl']]);
        $m35 = Tenant::create(['name' => 'M 3.5 S.R.L.', 'type' => 'azienda', 'slug' => 'm-35-srl']);
        $m35->forceFill(['guest_verified_at' => now()])->save();
        $max = User::factory()->create(['is_super_admin' => true]);
        OperatoreConsenso::create(['tenant_id' => $m35->id, 'user_id' => $max->id, 'nome_titolare' => 'Max', 'versione' => OperatoreConsenso::VERSIONE, 'lingua' => 'it', 'testo' => 'x', 'accettato_il' => now()]);
        $this->gemini(['reply' => 'Ciao Max, cosa preparo?', 'azione' => 'none', 'tipo' => 'altro', 'richiesta' => '']);

        // Su tutte le pagine della sua attività: chat e «Crea con Max Junior»
        $this->actingAs($max)->get(route('app.home', $m35).'?lingua=it')->assertOk()->assertSee('id="jc"', false)->assertSee('data-stato="attivo"', false);
        $this->get(route('admin.promos.index', $m35).'?lingua=it')->assertOk()->assertSee('id="jc"', false)->assertSee('Crea con Max Junior');
        $this->postJson(route('admin.chat-junior.scrivi', $m35), ['testo' => 'Fammi una promo'])->assertOk()->assertJsonPath('messaggi.1.ruolo', 'junior');

        // Nell'attività di un cliente no
        $this->get(route('app.home', $this->t).'?lingua=it')->assertOk()->assertDontSee('id="jc"', false);
        $this->postJson(route('admin.chat-junior.scrivi', $this->t), ['testo' => 'ciao'])->assertForbidden();
    }

    public function test_la_barra_mostra_a_che_punto_e_il_lavoro_e_max_junior_ha_tutto_il_contesto(): void
    {
        $this->consenso();
        $this->t->promos()->create(['title' => 'Sottovasi a uncinetto', 'slug' => 'sottovasi', 'status' => 'published', 'offers' => [], 'always_active' => true]);
        \M35\HubPayments\Models\PayableService::create(['tenant_id' => $this->t->id, 'type' => 'product', 'title' => 'Centrotavola', 'slug' => 'centrotavola', 'amount_cents' => 1500, 'currency' => 'eur', 'status' => 'active', 'published_to_site' => true]);

        $this->actingAs($this->u)->postJson(route('admin.chat-junior.muse', $this->t), ['tipo' => 'promo', 'testo' => 'Migliora la promo dei sottovasi'])
            ->assertOk()->assertJsonPath('lavoro.fase', 'ricevuta')
            ->assertJsonPath('messaggi.0.testo', 'Junior ha preso il lavoro. Attendi massimo 5 minuti: la bozza arriva qui e va online solo con il tuo sì.');
        $r = RichiestaMaxJunior::where('tenant_id', $this->t->id)->sole();

        $r->update(['stato' => 'in_lavoro']);
        $this->getJson(route('admin.chat-junior.index', $this->t))->assertJsonPath('lavoro.fase', 'creando');
        $r->update(['stato' => 'pronta']);
        $this->getJson(route('admin.chat-junior.index', $this->t))->assertJsonPath('lavoro.fase', 'pronta');

        // Mai presa da Max Junior dopo 15 minuti: errore
        $r->update(['stato' => 'nuova']);
        $r->forceFill(['created_at' => now()->subMinutes(20)])->save();
        $this->getJson(route('admin.chat-junior.index', $this->t))->assertJsonPath('lavoro.fase', 'errore');

        // Max Junior legge la richiesta con tutto il contesto dell'attività
        $op = \App\Models\Operatore\Operatore::create(['nome' => 'Max Junior']);
        [, $chiaro] = \App\Models\Operatore\OperatoreToken::emetti($op, 'Muse', \App\Models\Operatore\OperatoreToken::SCOPE, [\App\Models\Operatore\OperatoreToken::TUTTE_COL_CONSENSO], 90);
        $this->app['auth']->forgetGuards();
        $api = $this->withHeaders(['Authorization' => 'Bearer '.$chiaro, 'Accept' => 'application/json']);
        $api->getJson('/api/operatore/v1/richieste/'.$r->id)->assertOk()
            ->assertJsonPath('contesto.attivita.slug', 'forno-chat')->assertJsonPath('contesto.consenso', true)
            ->assertJsonPath('contesto.promo.0.titolo', 'Sottovasi a uncinetto')
            ->assertJsonPath('contesto.prodotti_servizi.0.prezzo_cents', 1500)
            ->assertJsonStructure(['contesto' => ['attivita' => ['logo_url', 'token_max_junior'], 'sito', 'magazzino', 'annunci', 'promo' => [['immagine_url']]]]);
        $api->getJson('/api/operatore/v1/richieste?contesto=1')->assertOk()->assertJsonPath('data.0.contesto.attivita.slug', 'forno-chat');
    }

    public function test_junior_risponde_subito_e_propone_muse(): void
    {
        $this->consenso();
        $this->gemini(['reply' => 'Che bello! Lo faccio preparare a Muse?', 'azione' => 'muse', 'tipo' => 'promo', 'richiesta' => 'Promo pane di grano duro 3 € al chilo']);

        $r = $this->actingAs($this->u)->postJson(route('admin.chat-junior.scrivi', $this->t), ['testo' => 'Voglio una promo sul pane'])->assertOk();
        $r->assertJsonPath('stato', 'attivo')->assertJsonPath('messaggi.1.ruolo', 'junior')
            ->assertJsonPath('messaggi.1.azioni.0.muse.tipo', 'promo');
        $this->assertSame(2, ChatJuniorMessaggio::where('tenant_id', $this->t->id)->count());

        // attivare Muse: richiesta per Muse e chat a schermo intero (muse = true)
        $this->actingAs($this->u)->postJson(route('admin.chat-junior.muse', $this->t), ['tipo' => 'promo', 'testo' => 'Promo pane di grano duro 3 € al chilo'])
            ->assertOk()->assertJsonPath('muse', true);
        $rich = RichiestaMaxJunior::where('tenant_id', $this->t->id)->sole();
        $this->assertSame('nuova', $rich->stato);
        $this->assertSame(0, Ticket::count());

        // Muse aggiorna la richiesta: scrive nella chat
        $rich->update(['stato' => 'pronta', 'nota' => 'Ho preparato la promo.']);
        ChatJuniorMessaggio::daMuse($rich->fresh());
        $this->actingAs($this->u)->getJson(route('admin.chat-junior.index', $this->t).'?dopo=0')->assertOk()
            ->assertJsonPath('muse', false)->assertJsonFragment(['ruolo' => 'muse']);
    }

    public function test_token_finiti_risponde_max_e_muse_va_a_max(): void
    {
        $this->consenso();
        TokenMaxJunior::assicuraRegalo($this->t);
        TokenMaxJunior::scala($this->t, TokenMaxJunior::saldo($this->t)['totale'], 'prova');
        $this->gemini(['reply' => 'Ti aiuto io.', 'azione' => 'max', 'richiesta' => 'Aiuto col sito']);

        $this->actingAs($this->u)->get(route('app.home', $this->t).'?lingua=it')->assertSee('data-stato="finiti"', false)
            ->assertSee('Ora parlerai con il risponditore automatico Max.');
        $this->actingAs($this->u)->postJson(route('admin.chat-junior.scrivi', $this->t), ['testo' => 'Mi aiuti col sito?'])
            ->assertOk()->assertJsonPath('stato', 'finiti')->assertJsonPath('messaggi.1.ruolo', 'max')->assertJsonPath('messaggi.1.azioni.0.max', 'Aiuto col sito');

        $this->actingAs($this->u)->postJson(route('admin.chat-junior.muse', $this->t), ['tipo' => 'sito', 'testo' => 'Fammi il sito'])->assertOk();
        $this->assertSame(0, RichiestaMaxJunior::count());
        $this->assertSame(1, Ticket::where('context_type', 'max-junior')->count());

        // con la ricarica torna Junior da solo
        \App\Models\TokenMaxJunior::create(['tenant_id' => $this->t->id, 'tipo' => 'ricarica', 'token' => 100, 'descrizione' => 'prova']);
        $this->actingAs($this->u)->getJson(route('admin.chat-junior.index', $this->t))->assertJsonPath('stato', 'attivo');
    }

    public function test_spiega_come_collegare_il_proprio_assistente_ia(): void
    {
        $this->consenso();
        $this->gemini(['reply' => 'Vai in Profilo attività → Collegamenti.', 'azione' => 'collega']);
        $this->actingAs($this->u)->postJson(route('admin.chat-junior.scrivi', $this->t), ['testo' => 'Come collego il mio Meta AI?'])
            ->assertOk()->assertJsonPath('messaggi.1.azioni.0.url', route('admin.collegamenti.show', $this->t));
    }

    public function test_senza_gemini_c_e_una_risposta_di_ripiego(): void
    {
        $this->mock(GeminiTextClient::class, fn ($m) => $m->shouldReceive('isConfigured')->andReturn(false));
        $this->actingAs($this->u)->postJson(route('admin.chat-junior.scrivi', $this->t), ['testo' => 'Ciao'])
            ->assertOk()->assertJsonPath('stato', 'spento')->assertJsonPath('messaggi.1.ruolo', 'max');
    }

    public function test_chi_non_e_dell_attivita_non_entra(): void
    {
        $altro = User::factory()->create();
        $this->actingAs($altro)->getJson(route('admin.chat-junior.index', $this->t))->assertForbidden();
        $this->actingAs($altro)->postJson(route('admin.chat-junior.scrivi', $this->t), ['testo' => 'Ciao'])->assertForbidden();
    }
}
