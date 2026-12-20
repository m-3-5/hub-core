<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\CustomerTicket;
use App\Models\Operatore\Operatore;
use App\Models\Operatore\OperatoreApprovazione;
use App\Models\Operatore\OperatoreRegistro;
use App\Models\Operatore\OperatoreToken;
use App\Models\Promo;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\AvvisoPrenotazioneNotification;
use App\Services\ContentModerator;
use App\Support\BuyerChat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * API operatore (Max Junior, 18/12/2026): chiave dedicata, solo bozze, Max approva.
 * Pubblicare o rispondere a un cliente senza il sì di Max non è possibile.
 */
class OperatoreApiTest extends TestCase
{
    use RefreshDatabase;

    /** Attività verificata: riceve i token di benvenuto di Max Junior (con zero token niente bozze, 20/12/2026). */
    private static function verificata(array $dati): Tenant
    {
        $t = Tenant::create($dati);
        $t->forceFill(['guest_verified_at' => now()])->save();

        return $t;
    }

    private Tenant $tenant;

    private Operatore $operatore;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.hub_billing.pay_per_use.enabled' => true,
            'services.gemini.api_key' => 'test-key',
            'mail.leads_monitor_email' => 'max@example.com',
        ]);
        Storage::fake('public');
        Notification::fake();
        Cache::put('gemini.model_catalog', ['text_models' => ['gemini-test'], 'text_best' => 'gemini-test']);

        $this->tenant = self::verificata(['name' => 'Boulangerie Prova', 'type' => 'azienda', 'slug' => 'prova-max-junior']);
        $this->operatore = Operatore::create(['nome' => 'Max Junior']);
        $this->consenso($this->tenant);
    }

    private function consenso(Tenant $tenant): \App\Models\Operatore\OperatoreConsenso
    {
        return \App\Models\Operatore\OperatoreConsenso::create([
            'tenant_id' => $tenant->id, 'nome_titolare' => 'Prova', 'versione' => \App\Models\Operatore\OperatoreConsenso::VERSIONE,
            'lingua' => 'it', 'testo' => 'prova', 'prova' => true, 'accettato_il' => now(),
        ]);
    }

    public function test_senza_consenso_del_titolare_l_api_non_vede_l_attivita_e_max_non_approva(): void
    {
        $altra = self::verificata(['name' => 'Senza consenso', 'type' => 'azienda', 'slug' => 'senza-consenso']);
        [, $chiaro] = $this->chiave(tenantIds: [$this->tenant->id, $altra->id]);

        $this->api($chiaro)->getJson('/api/operatore/v1/attivita')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'prova-max-junior');
        $this->api($chiaro)->getJson('/api/operatore/v1/attivita/senza-consenso')->assertStatus(404)->assertJsonPath('error.code', 'non_trovato');

        // il titolare revoca: da subito l'attività sparisce anche per la chiave
        \App\Models\Operatore\OperatoreConsenso::revoca($this->tenant->id, null);
        $this->api($chiaro)->getJson('/api/operatore/v1/attivita/prova-max-junior')->assertStatus(404);
        $this->api($chiaro)->getJson('/api/operatore/v1/attivita')->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('operatore_token', ['id' => \App\Models\Operatore\OperatoreToken::first()->id]);
        $this->assertSame([$this->tenant->id, $altra->id], \App\Models\Operatore\OperatoreToken::first()->fresh()->tenant_ids);

        // un'approvazione in attesa non si può approvare dopo la revoca
        $approvazione = \App\Models\Operatore\OperatoreApprovazione::create([
            'tenant_id' => $this->tenant->id, 'operatore_id' => $this->operatore->id, 'tipo' => 'promo', 'oggetto_id' => 1, 'stato' => 'in_attesa',
        ]);
        $this->actingAs($this->max())->post(route('admin.operatori.approva', $approvazione))->assertSessionHasErrors('approva');
        $this->assertSame('in_attesa', $approvazione->fresh()->stato);
    }

    public function test_il_titolare_mette_la_spunta_e_puo_revocare_max_no_al_suo_posto(): void
    {
        $tenant = self::verificata(['name' => 'Fiori di Anna', 'type' => 'azienda', 'slug' => 'fiori-anna']);
        $titolare = \App\Models\User::factory()->create(['name' => 'Anna Rossi']);
        $tenant->users()->attach($titolare->id, ['role' => 'owner']);

        $this->actingAs($titolare)->get(route('admin.assistente-ia.show', $tenant))->assertOk()
            ->assertSee('Max Junior')->assertSee('mai email né telefono')->assertSee('Attiva Max Junior');

        // senza spunta: niente
        $this->actingAs($titolare)->post(route('admin.assistente-ia.accetta', $tenant), ['nome_titolare' => 'Anna Rossi'])->assertSessionHasErrors('accetto');
        $this->assertFalse(\App\Models\Operatore\OperatoreConsenso::attivo($tenant->id));

        // Max (amministratore, non titolare) non può dare il consenso al posto del titolare
        $this->actingAs($this->max())->post(route('admin.assistente-ia.accetta', $tenant), ['nome_titolare' => 'Max', 'accetto' => '1'])->assertForbidden();

        // con spunta e nome: consenso registrato col testo esatto
        $this->actingAs($titolare)->post(route('admin.assistente-ia.accetta', $tenant), ['nome_titolare' => 'Anna Rossi', 'accetto' => '1'])->assertSessionHasNoErrors();
        $c = \App\Models\Operatore\OperatoreConsenso::valido($tenant->id);
        $this->assertNotNull($c);
        $this->assertSame('Anna Rossi', $c->nome_titolare);
        $this->assertSame($titolare->id, $c->user_id);
        $this->assertStringContainsString('[x]', $c->testo);
        $this->assertStringContainsString('Fiori di Anna', $c->testo);

        // revoca dal titolare
        $this->actingAs($titolare)->post(route('admin.assistente-ia.revoca', $tenant))->assertSessionHasNoErrors();
        $this->assertFalse(\App\Models\Operatore\OperatoreConsenso::attivo($tenant->id));

        // in francese la pagina è in francese
        $this->actingAs($titolare)->get(route('admin.assistente-ia.show', $tenant).'?lingua=fr')->assertOk()->assertSee('jamais l', false);
    }

    private function chiave(array $scope = OperatoreToken::SCOPE, ?array $tenantIds = null, int $giorni = 90): array
    {
        return OperatoreToken::emetti($this->operatore, 'Prova', $scope, $tenantIds ?? [$this->tenant->id], $giorni);
    }

    private function api(string $chiaro): static
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$chiaro, 'Accept' => 'application/json']);
    }

    private function max(): User
    {
        return User::factory()->create(['is_super_admin' => true]);
    }

    public function test_senza_chiave_o_con_chiave_revocata_scaduta_o_operatore_spento_risponde_401_o_403_strutturato(): void
    {
        $this->getJson('/api/operatore/v1/me')->assertStatus(401)
            ->assertJsonPath('error.code', 'token_non_valido')
            ->assertJsonStructure(['error' => ['code', 'message', 'details', 'request_id']])
            ->assertHeader('X-Request-Id');

        [$token, $chiaro] = $this->chiave();
        $this->api($chiaro)->getJson('/api/operatore/v1/me')->assertOk()->assertJsonPath('operatore.nome', 'Max Junior')
            ->assertJsonPath('attivita.0', 'prova-max-junior');

        $token->update(['revocato_il' => now()]);
        $this->api($chiaro)->getJson('/api/operatore/v1/me')->assertStatus(401)->assertJsonPath('error.code', 'token_revocato');

        [$token2, $chiaro2] = $this->chiave();
        $token2->update(['scade_il' => now()->subMinute()]);
        $this->api($chiaro2)->getJson('/api/operatore/v1/me')->assertStatus(401)->assertJsonPath('error.code', 'token_scaduto');

        [, $chiaro3] = $this->chiave();
        $this->operatore->update(['attivo' => false]);
        $this->api($chiaro3)->getJson('/api/operatore/v1/me')->assertStatus(403)->assertJsonPath('error.code', 'operatore_disattivato');

        // La chiave intera non si salva: solo l'impronta.
        $this->assertDatabaseMissing('operatore_token', ['hash' => $chiaro]);
        $this->assertSame(hash('sha256', $chiaro), $token->fresh()->hash);
    }

    public function test_scope_mancante_e_attivita_non_sua_sono_rifiutate(): void
    {
        $altra = self::verificata(['name' => 'Altra', 'type' => 'azienda', 'slug' => 'altra']);
        [, $chiaro] = $this->chiave(['attivita:leggi']);

        $this->api($chiaro)->getJson('/api/operatore/v1/attivita/prova-max-junior')->assertOk()->assertJsonPath('slug', 'prova-max-junior');
        $this->api($chiaro)->getJson('/api/operatore/v1/attivita/altra')->assertStatus(404)->assertJsonPath('error.code', 'non_trovato');
        $this->api($chiaro)->getJson('/api/operatore/v1/attivita/prova-max-junior/promo')->assertStatus(403)
            ->assertJsonPath('error.code', 'scope_mancante')->assertJsonPath('error.details.scope', 'promo:leggi');
        $this->api($chiaro)->getJson('/api/operatore/v1/attivita')->assertOk()->assertJsonCount(1, 'data');
        $this->assertNotNull($altra->id);
    }

    public function test_indirizzi_e_metodi_inesistenti_danno_404_strutturato(): void
    {
        [, $chiaro] = $this->chiave();
        $promo = $this->tenant->promos()->create(['title' => 'Bozza', 'slug' => 'bozza-405', 'status' => 'draft']);
        $base = '/api/operatore/v1';

        $prove = [
            ['post', $base.'/attivita/prova-max-junior/promo/'.$promo->id.'/pubblica'],
            ['post', $base.'/pagamenti'],
            ['post', $base.'/rimborsi'],
            ['patch', $base.'/prezzi'],
            ['delete', $base.'/attivita/prova-max-junior/promo/'.$promo->id],
            ['put', $base.'/attivita/prova-max-junior/sito/bozza'],
            ['get', $base.'/non-esiste'],
        ];

        foreach ($prove as [$metodo, $url]) {
            $this->api($chiaro)->json(strtoupper($metodo), $url, [], ['Idempotency-Key' => 'k-'.md5($url.$metodo)])
                ->assertStatus(404)->assertJsonPath('error.code', 'non_trovato')->assertHeader('X-Request-Id');
        }

        $this->assertDatabaseHas('promos', ['id' => $promo->id, 'status' => 'draft']);
        $this->flushHeaders()->json('DELETE', $base.'/attivita/prova-max-junior/promo/'.$promo->id, [], ['Accept' => 'application/json'])
            ->assertStatus(401)->assertJsonPath('error.code', 'token_non_valido')->assertHeader('X-Request-Id');
    }

    public function test_il_registro_si_cancella_dopo_12_mesi_e_la_privacy_lo_dice(): void
    {
        $vecchio = \App\Models\Operatore\OperatoreRegistro::create(['operatore_id' => $this->operatore->id, 'request_id' => 'req_vecchio', 'metodo' => 'GET', 'percorso' => 'me', 'status' => 200]);
        $vecchio->forceFill(['created_at' => now()->subMonths(13)])->saveQuietly();
        $nuovo = \App\Models\Operatore\OperatoreRegistro::create(['operatore_id' => $this->operatore->id, 'request_id' => 'req_nuovo', 'metodo' => 'GET', 'percorso' => 'me', 'status' => 200]);

        $this->artisan('model:prune', ['--model' => [\App\Models\Operatore\OperatoreRegistro::class]])->assertSuccessful();

        $this->assertDatabaseMissing('operatore_registro', ['id' => $vecchio->id]);
        $this->assertDatabaseHas('operatore_registro', ['id' => $nuovo->id]);

        foreach (['it' => 'Max Junior', 'en' => 'first name only', 'fr' => 'seul prénom', 'es' => 'solo el nombre de pila', 'de' => 'nur dem Vornamen'] as $lingua => $testo) {
            $this->get('/privacy?lingua='.$lingua)->assertOk()->assertSee($testo, false)->assertSee('Muse', false);
        }
    }

    public function test_idempotency_key_obbligatoria_e_niente_doppioni(): void
    {
        [, $chiaro] = $this->chiave();
        $url = '/api/operatore/v1/attivita/prova-max-junior/promo';
        $dati = ['titolo' => 'Croissant à 1 €', 'descrizione' => 'Tous les matins jusqu\'à 10 h.'];

        $this->api($chiaro)->postJson($url, $dati)->assertStatus(400)->assertJsonPath('error.code', 'idempotency_key_mancante');

        $prima = $this->api($chiaro)->withHeader('Idempotency-Key', 'k-1')->postJson($url, $dati)->assertStatus(201)->assertJsonPath('stato', 'draft');
        $this->api($chiaro)->withHeader('Idempotency-Key', 'k-1')->postJson($url, $dati)->assertStatus(201)
            ->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('id', $prima->json('id'));
        $this->assertSame(1, Promo::count());

        $this->api($chiaro)->withHeader('Idempotency-Key', 'k-1')->postJson($url, ['titolo' => 'Autre chose'])->assertStatus(422)
            ->assertJsonPath('error.code', 'idempotency_conflitto');
    }

    public function test_errori_di_validazione_strutturati(): void
    {
        [, $chiaro] = $this->chiave();
        $this->api($chiaro)->withHeader('Idempotency-Key', 'v-1')->postJson('/api/operatore/v1/attivita/prova-max-junior/promo', [])
            ->assertStatus(422)->assertJsonPath('error.code', 'dati_non_validi')->assertJsonStructure(['error' => ['details' => ['campi' => ['titolo']], 'request_id']]);
    }

    public function test_promo_resta_bozza_finche_max_non_approva_e_tutto_finisce_nel_registro(): void
    {
        [, $chiaro] = $this->chiave();
        $promo = $this->api($chiaro)->withHeader('Idempotency-Key', 'p-1')
            ->postJson('/api/operatore/v1/attivita/prova-max-junior/promo', ['titolo' => 'Pain au levain', 'descrizione' => 'Cuit au feu de bois.'])
            ->assertStatus(201)->json();

        $this->api($chiaro)->withHeader('Idempotency-Key', 'p-2')
            ->patchJson('/api/operatore/v1/attivita/prova-max-junior/promo/'.$promo['id'], ['titolo' => 'Pain au levain naturel'])
            ->assertOk()->assertJsonPath('titolo', 'Pain au levain naturel');

        $a = $this->api($chiaro)->withHeader('Idempotency-Key', 'p-3')
            ->postJson('/api/operatore/v1/approvazioni', ['tipo' => 'promo', 'attivita' => 'prova-max-junior', 'oggetto_id' => $promo['id'], 'nota' => 'Prima promo'])
            ->assertStatus(201)->assertJsonPath('stato', 'in_attesa')->json();
        $this->assertTrue(Promo::find($promo['id'])->isDraft());

        // Il registro: chi, cosa, prima e dopo.
        $modifica = OperatoreRegistro::where('metodo', 'PATCH')->first();
        $this->assertSame('Pain au levain', $modifica->prima['titolo']);
        $this->assertSame('Pain au levain naturel', $modifica->dopo['titolo']);
        $this->assertSame('promo:bozza', $modifica->scope);
        $this->assertSame($this->tenant->id, $modifica->tenant_id);
        $this->assertTrue(ActivityLog::where('event', 'operatore.promo_modifica')->exists());

        // Max approva dal pannello: la promo va online e l'operatore vede l'indirizzo.
        $this->actingAs($this->max())->post(route('admin.operatori.approva', $a['id']))->assertSessionHasNoErrors();
        $this->assertTrue(Promo::find($promo['id'])->isPublished());

        $this->app['auth']->forgetGuards();
        $this->api($chiaro)->getJson('/api/operatore/v1/approvazioni/'.$a['id'])->assertOk()
            ->assertJsonPath('stato', 'approvata')->assertJsonPath('pubblicato', true)
            ->assertJsonPath('url_pubblicato', Promo::find($promo['id'])->publicUrl());
        $this->api($chiaro)->getJson('/api/operatore/v1/approvazioni?aggiornate_dopo='.urlencode(now()->subHour()->toIso8601String()))
            ->assertOk()->assertJsonCount(1, 'data');

        // Una promo già online non si cambia via API.
        $this->api($chiaro)->withHeader('Idempotency-Key', 'p-4')
            ->patchJson('/api/operatore/v1/attivita/prova-max-junior/promo/'.$promo['id'], ['titolo' => 'Altro'])
            ->assertStatus(409)->assertJsonPath('error.code', 'promo_non_bozza');
    }

    public function test_risposta_al_cliente_parte_solo_col_si_di_max_e_niente_email_o_telefono_nell_api(): void
    {
        $ticket = BuyerChat::start($this->tenant, ['name' => 'Claire Dupont', 'email' => 'claire@example.com', 'phone' => '+33 6 12 34 56 78', 'message' => 'Bonjour, vous livrez ?']);
        [, $chiaro] = $this->chiave();

        $elenco = $this->api($chiaro)->getJson('/api/operatore/v1/ticket?nuovi=1')->assertOk()->assertJsonPath('data.0.cliente', 'Claire');
        $this->assertStringNotContainsString('claire@example.com', $elenco->getContent());
        $this->assertStringNotContainsString('12 34', $elenco->getContent());
        $uno = $this->api($chiaro)->getJson('/api/operatore/v1/ticket/'.$ticket->id)->assertOk()->assertJsonPath('conversazione.0.da', 'cliente');
        $this->assertStringNotContainsString('claire@example.com', $uno->getContent());

        $a = $this->api($chiaro)->withHeader('Idempotency-Key', 't-1')
            ->postJson('/api/operatore/v1/ticket/'.$ticket->id.'/risposta', ['testo' => 'Bonjour Claire, oui, nous livrons à Lyon.', 'lingua' => 'fr'])
            ->assertStatus(201)->assertJsonPath('tipo', 'risposta_ticket')->json();
        $this->assertSame(1, $ticket->messages()->count()); // non è partita

        $this->actingAs($this->max())->post(route('admin.operatori.approva', $a['id']))->assertSessionHasNoErrors();
        $ultimo = $ticket->messages()->get()->last();
        $this->assertSame('venditore', $ultimo->sender);
        $this->assertSame('Bonjour Claire, oui, nous livrons à Lyon.', $ultimo->body);
        $this->assertSame('approvata', OperatoreApprovazione::find($a['id'])->stato);
    }

    public function test_max_rifiuta_e_passa_a_max_manda_un_avviso(): void
    {
        $ticket = BuyerChat::start($this->tenant, ['name' => 'Paul', 'email' => 'paul@example.com', 'message' => 'Remboursement ?']);
        [, $chiaro] = $this->chiave();

        $a = $this->api($chiaro)->withHeader('Idempotency-Key', 'r-1')
            ->postJson('/api/operatore/v1/ticket/'.$ticket->id.'/risposta', ['testo' => 'Bonjour Paul'])->json();
        $this->actingAs($this->max())->post(route('admin.operatori.rifiuta', $a['id']), ['motivo' => 'Ci penso io'])->assertSessionHasNoErrors();
        $this->assertSame(1, $ticket->messages()->count());

        $this->app['auth']->forgetGuards();
        $this->api($chiaro)->getJson('/api/operatore/v1/approvazioni/'.$a['id'])->assertJsonPath('stato', 'rifiutata')->assertJsonPath('motivo_rifiuto', 'Ci penso io');

        $this->api($chiaro)->withHeader('Idempotency-Key', 'r-2')
            ->postJson('/api/operatore/v1/ticket/'.$ticket->id.'/passa-a-max', ['motivo' => 'Chiede un rimborso'])
            ->assertOk()->assertJsonPath('passato_a_max', true);
        Notification::assertSentOnDemandTimes(AvvisoPrenotazioneNotification::class, 1);
    }

    public function test_bozza_sito_nella_lingua_chiesta_mai_online_da_sola(): void
    {
        $this->mock(ContentModerator::class, fn ($m) => $m->shouldReceive('check')->andReturn(['allowed' => true, 'unavailable' => false, 'category' => 'ok', 'reason' => '']));
        $copy = [
            'tagline' => 'Le pain au levain de Lyon',
            'services' => [['name' => 'Pain', 'line' => 'Au levain naturel', 'icon' => '🥖'], ['name' => 'Viennoiseries', 'line' => 'Chaque matin', 'icon' => '🥐'], ['name' => 'Gâteaux', 'line' => 'Sur commande', 'icon' => '🎂']],
            'strengths' => [], 'faq' => [], 'about' => 'Une boulangerie de quartier.', 'closing' => 'Passez nous voir', 'cta_label' => 'Appelez-nous', 'style' => '',
        ];
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode($copy)]]]]]])]);
        [, $chiaro] = $this->chiave();
        $url = '/api/operatore/v1/attivita/prova-max-junior/sito/bozza';

        $this->api($chiaro)->withHeader('Idempotency-Key', 's-1')->postJson($url, ['descrizione' => 'Boulangerie à Lyon : pain au levain, viennoiseries.', 'lingua' => 'fr'])
            ->assertStatus(201)->assertJsonPath('stato', 'bozza')->assertJsonPath('lingua', 'fr')->assertJsonPath('tagline', 'Le pain au levain de Lyon');
        $site = $this->tenant->fresh()->generatedSite;
        $this->assertNull($site->published_at);
        $this->assertSame('fr', $site->answers['lingua']);
        $this->assertStringContainsString('in francese', json_encode(Http::recorded()->first()[0]->data(), JSON_UNESCAPED_UNICODE) ?: '');

        // Un'altra lingua sulla bozza esistente: prima lo dice, poi riscrive solo se confermato.
        $this->api($chiaro)->withHeader('Idempotency-Key', 's-2')->postJson($url, ['descrizione' => 'Boulangerie à Lyon : pain au levain.', 'lingua' => 'it'])
            ->assertStatus(409)->assertJsonPath('error.code', 'lingua_diversa')->assertJsonPath('error.details.lingua_attuale', 'fr');

        $this->api($chiaro)->withHeader('Idempotency-Key', 's-3')->patchJson($url, ['tagline' => 'Le vrai pain de Lyon'])->assertOk()->assertJsonPath('tagline', 'Le vrai pain de Lyon');

        // Max approva: va online.
        $a = $this->api($chiaro)->withHeader('Idempotency-Key', 's-4')->postJson('/api/operatore/v1/approvazioni', ['tipo' => 'sito', 'attivita' => 'prova-max-junior'])->assertStatus(201)->json();
        $this->assertNull($this->tenant->fresh()->generatedSite->published_at);
        $this->actingAs($this->max())->post(route('admin.operatori.approva', $a['id']))->assertSessionHasNoErrors();
        $this->assertNotNull($this->tenant->fresh()->generatedSite->published_at);

        // Un sito online non si riscrive via API.
        $this->app['auth']->forgetGuards();
        $this->api($chiaro)->withHeader('Idempotency-Key', 's-5')->postJson($url, ['descrizione' => 'Boulangerie à Lyon : pain au levain.', 'lingua' => 'fr'])
            ->assertStatus(409)->assertJsonPath('error.code', 'sito_pubblicato');
    }

    public function test_limite_di_chiamate_con_retry_after(): void
    {
        [, $chiaro] = $this->chiave();
        for ($i = 0; $i < 60; $i++) {
            $this->api($chiaro)->getJson('/api/operatore/v1/me')->assertOk();
        }
        $this->api($chiaro)->getJson('/api/operatore/v1/me')->assertStatus(429)
            ->assertJsonPath('error.code', 'troppe_richieste')->assertHeader('Retry-After');
    }

    public function test_pannello_solo_per_max_e_la_chiave_si_vede_una_volta(): void
    {
        $cliente = User::factory()->create();
        $this->actingAs($cliente)->get(route('admin.operatori.index'))->assertForbidden();

        $max = $this->max();
        $pagina = $this->actingAs($max)->post(route('admin.operatori.token', $this->operatore), [
            'nome' => 'Prova', 'attivita' => 'prova-max-junior', 'scope' => ['attivita:leggi'], 'giorni' => 30,
        ])->assertOk()->assertSee(OperatoreToken::PREFISSO);

        preg_match('/'.OperatoreToken::PREFISSO.'[A-Za-z0-9]{48}/', $pagina->getContent(), $m);
        $token = OperatoreToken::trova($m[0]);
        $this->assertNotNull($token);
        $this->assertSame(['attivita:leggi'], $token->scope);
        $this->assertSame([$this->tenant->id], $token->tenant_ids);

        // Ricaricando la pagina la chiave non c'è più.
        $this->actingAs($max)->get(route('admin.operatori.index'))->assertOk()->assertDontSee($m[0]);

        $this->actingAs($max)->post(route('admin.operatori.revoca', $token))->assertRedirect();
        $this->assertNotNull($token->fresh()->revocato_il);
    }

    public function test_la_pagina_da_approvare_mostra_la_risposta_e_la_promo(): void
    {
        $ticket = BuyerChat::start($this->tenant, ['name' => 'Claire', 'email' => 'claire@example.com', 'message' => 'Bonjour']);
        [, $chiaro] = $this->chiave();
        $this->api($chiaro)->withHeader('Idempotency-Key', 'a-1')->postJson('/api/operatore/v1/ticket/'.$ticket->id.'/risposta', ['testo' => 'Merci Claire !', 'lingua' => 'fr']);
        $promo = $this->api($chiaro)->withHeader('Idempotency-Key', 'a-2')->postJson('/api/operatore/v1/attivita/prova-max-junior/promo', ['titolo' => 'Galette des rois'])->json();
        $this->api($chiaro)->withHeader('Idempotency-Key', 'a-3')->postJson('/api/operatore/v1/approvazioni', ['tipo' => 'promo', 'attivita' => 'prova-max-junior', 'oggetto_id' => $promo['id']]);

        $this->actingAs($this->max())->get(route('admin.operatori.approvazioni'))->assertOk()
            ->assertSee('Merci Claire !')->assertSee('Galette des rois')->assertSee('Max Junior');
    }

    public function test_il_comando_crea_l_attivita_di_prova_fuori_dalla_ricerca(): void
    {
        $this->artisan('hub:operatore-prova', ['--slug' => 'prova-nuova'])->assertSuccessful();
        $t = Tenant::where('slug', 'prova-nuova')->first();
        $this->assertNull($t->comune);
        $this->assertSame(1, CustomerTicket::where('tenant_id', $t->id)->count());
        $this->artisan('hub:operatore-prova', ['--slug' => 'prova-nuova'])->assertSuccessful();
        $this->assertSame(1, CustomerTicket::where('tenant_id', $t->id)->count());
    }
}
