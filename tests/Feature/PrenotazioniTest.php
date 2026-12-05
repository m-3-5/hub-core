<?php

namespace Tests\Feature;

use App\Http\Controllers\RegistrationController;
use App\Models\Prenotazione;
use App\Models\ProdottoMagazzino;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\AvvisoPrenotazioneNotification;
use App\Support\Impostazioni;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Prenotazioni dalla ricerca nel paese: proposta d'acquisto, risposta del negozio, chat, email, avviso al telefono, copia a Max. */
class PrenotazioniTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'segreto-di-prova';

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.annunci_condivisi.secret' => self::SECRET, 'hub.annunci_condivisi.piramide_url' => 'https://piramide.test', 'mail.leads_monitor_email' => 'max@example.com']);
        Notification::fake();
        Http::fake(['piramide.test/*' => Http::response(['ok' => true])]);
    }

    private function api(string $azione, array $body)
    {
        $json = json_encode($body);
        $ts = (string) time();

        return $this->call('POST', '/api/annunci-condivisi/'.$azione, [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_TIMESTAMP' => $ts, 'HTTP_X_HUB_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$json, self::SECRET),
        ], $json);
    }

    /** @return array{0: Tenant, 1: User, 2: ProdottoMagazzino} */
    private function negozio(): array
    {
        [$t, $u] = RegistrationController::createAccount('azienda', 'Ferramenta Rossi', 'Mario', 'rossi@example.com', null, null, 'test');
        $t->update(['comune' => 'Senise', 'phone' => '333 1234567']);
        $p = ProdottoMagazzino::create(['tenant_id' => $t->id, 'nome' => 'Trapano Bosch 18V', 'quantita' => 3]);

        return [$t->fresh(), $u, $p];
    }

    private function mailA(string $email): \Closure
    {
        return fn ($n, $ch, $notifiable) => $notifiable instanceof AnonymousNotifiable && ($notifiable->routes['mail'] ?? null) === $email;
    }

    public function test_la_ricerca_da_il_prodotto_da_prenotare(): void
    {
        [$t, , $p] = $this->negozio();
        $this->api('cerca', ['q' => 'cerco un trapano', 'comune' => 'Senise', 'salva' => false])->assertJsonPath('attivita.0.prodotto_id', $p->id);
    }

    public function test_prenota_risponde_scrive_e_scala_il_magazzino(): void
    {
        [$t, $u, $p] = $this->negozio();

        // Il cliente prenota da piramide35: con l'interruttore spento al negozio non parte niente, a Max sì
        $r = $this->api('prenota', ['tenant_id' => $t->id, 'prodotto_id' => $p->id, 'prodotto' => 'Trapano', 'quantita' => 2, 'messaggio' => 'Passo sabato', 'email' => 'Luca@Example.test', 'nome' => 'Luca', 'rif' => '7', 'comune' => 'Senise', 'lingua' => 'it'])
            ->assertCreated()->assertJsonPath('prenotazione.prodotto', 'Trapano Bosch 18V')->assertJsonPath('prenotazione.stato', 'in_attesa');
        $id = $r->json('prenotazione.id');
        Notification::assertNotSentTo($u, AvvisoPrenotazioneNotification::class);
        Notification::assertSentTo(new AnonymousNotifiable, AvvisoPrenotazioneNotification::class, $this->mailA('max@example.com'));

        // Le sue prenotazioni e la chat, solo con la sua email
        $this->api('prenotazioni', ['email' => 'luca@example.test'])->assertJsonCount(1, 'prenotazioni');
        $this->api('prenotazione', ['id' => $id, 'email' => 'altro@example.test'])->assertNotFound();
        $this->api('prenotazione', ['id' => $id, 'email' => 'luca@example.test'])->assertJsonPath('prenotazione.messaggi.0.testo', 'Passo sabato');

        // Il negozio apre il link dell'email (senza password) e conferma: i pezzi si scalano, il cliente riceve email e avviso sul telefono
        $pr = Prenotazione::findOrFail($id);
        $this->get($pr->linkAzienda())->assertOk()->assertSee('2 × Trapano Bosch 18V')->assertSee('Passo sabato')->assertSee('Confermo');
        $this->post(route('prenotazione.rispondi', $pr), ['stato' => 'confermata'])->assertSessionHas('ok');
        $this->assertSame(1, $p->fresh()->quantita);
        $this->assertDatabaseHas('movimenti_magazzino', ['prodotto_id' => $p->id, 'variazione' => -2, 'nota' => 'Prenotazione n. '.$id]);
        Notification::assertSentTo(new AnonymousNotifiable, AvvisoPrenotazioneNotification::class, $this->mailA('luca@example.test'));
        Http::assertSent(fn ($q) => $q->url() === 'https://piramide.test/api/hub/avviso' && $q['email'] === 'luca@example.test' && $q['prenotazione'] === $id
            && $q->hasHeader('X-Hub-Signature'));

        // Chat: il cliente scrive, il negozio risponde
        $this->api('prenotazione/scrivi', ['id' => $id, 'email' => 'luca@example.test', 'testo' => 'Grazie, a sabato!'])->assertOk()->assertJsonCount(3, 'prenotazione.messaggi');
        $this->post(route('prenotazione.scrivi', $pr), ['testo' => 'Vi aspettiamo'])->assertSessionHas('ok');
        $this->assertSame(4, $pr->messaggi()->count());

        // Confermata: non si annulla più da sola e non si scala due volte
        $this->api('prenotazione/annulla', ['id' => $id, 'email' => 'luca@example.test'])->assertStatus(422);
    }

    public function test_interruttore_acceso_l_email_arriva_al_negozio_e_tutto_nel_pannello_di_max(): void
    {
        [$t, $u, $p] = $this->negozio();
        Impostazioni::set('prenotazioni.email_aziende', '1');
        $id = $this->api('prenota', ['tenant_id' => $t->id, 'prodotto_id' => $p->id, 'prodotto' => 'Trapano', 'email' => 'luca@example.test'])->json('prenotazione.id');
        Notification::assertSentTo($u, AvvisoPrenotazioneNotification::class);

        // Il negozio dall'app (account) la vede nell'elenco e in «Da fare adesso»
        $this->actingAs($u)->get('/magazzino/'.$t->slug.'/prenotazioni')->assertOk()->assertSee('1 × Trapano Bosch 18V');
        $this->get('/app/'.$t->slug)->assertSee('1 prenotazione da rispondere');
        $this->get('/magazzino/'.$t->slug)->assertSee('1 da rispondere');
        $this->get('/admin/prenotazioni')->assertForbidden();

        $max = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($max)->get('/admin/prenotazioni')->assertOk()->assertSee('Ferramenta Rossi')->assertSee('Email ai negozi: ACCESE')->assertSee('Prenotazioni e chat (Max)')->assertSee('data-aiuto-apri', false);
        $this->post(route('prenotazione.rispondi', $id), ['stato' => 'proposta'])->assertSessionHasErrors('testo');
        $this->post(route('prenotazione.rispondi', $id), ['stato' => 'proposta', 'testo' => 'Arriva giovedì'])->assertSessionHas('ok');
        $this->assertSame('max', Prenotazione::find($id)->messaggi()->latest('id')->value('da'));
        $this->assertSame(3, $p->fresh()->quantita);

        // Chi non c'entra non entra
        auth()->logout();
        $this->flushSession();
        $this->get(route('prenotazione.mostra', $id))->assertForbidden();
    }

    public function test_cliente_annulla_e_limite_prenotazioni_aperte(): void
    {
        [$t, , $p] = $this->negozio();
        $id = $this->api('prenota', ['tenant_id' => $t->id, 'prodotto' => 'Una cosa', 'email' => 'luca@example.test'])->json('prenotazione.id');
        $this->api('prenotazione/annulla', ['id' => $id, 'email' => 'luca@example.test'])->assertOk();
        $this->assertSame('annullata', Prenotazione::find($id)->stato);

        for ($i = 0; $i < 10; $i++) {
            $this->api('prenota', ['tenant_id' => $t->id, 'prodotto' => 'Cosa '.$i, 'email' => 'luca@example.test'])->assertCreated();
        }
        $this->api('prenota', ['tenant_id' => $t->id, 'prodotto' => 'Troppe', 'email' => 'luca@example.test'])->assertStatus(429);
    }

    public function test_aiuto_in_ogni_pagina_e_guida_in_tre_lingue(): void
    {
        [$t, $u, $p] = $this->negozio();
        $this->actingAs($u);
        foreach (['/magazzino/'.$t->slug, '/magazzino/'.$t->slug.'/'.$p->id, '/magazzino/'.$t->slug.'/scansiona', '/magazzino/'.$t->slug.'/prenotazioni'] as $url) {
            $this->get($url)->assertOk()->assertSee('data-aiuto-apri', false)->assertSee('lang="en"', false)->assertSee('lang="fr"', false);
        }
        $this->withHeader('Accept-Language', 'it-IT,it;q=0.9')->get('/magazzino-guida')->assertOk()->assertSee('Guida al Magazzino 35')->assertSee('La proposta d\'acquisto')->assertSee('Come funziona lo scambio con piramide35')->assertDontSee('Prenotazioni e chat (Max)');
        $this->get('/magazzino-guida?lingua=fr')->assertOk()->assertSee('Guide du Magazzino 35');
        // chi è entrato ha scelto il francese: resta sull'account; l'inglese si sceglie col selettore (?lingua=en)
        $this->withHeader('Accept-Language', 'en-GB,en;q=0.9')->get('/magazzino-guida')->assertSee('Guide du Magazzino 35');
        $this->get('/magazzino-guida?lingua=en')->assertSee('Magazzino 35 guide');
    }

    public function test_magazzino_digitale_in_home_menu_e_guide(): void
    {
        $this->get('/')->assertOk()->assertSee('Magazzino digitale')->assertSee('Crea il tuo magazzino digitale')
            ->assertSee('https://piramide35.com/app/cerca', false)->assertSee(route('magazzino.guida'), false);
        $this->get('/cosa-puoi-fare')->assertOk()->assertSee('Magazzino digitale');
        $this->get('/guida/app')->assertOk()->assertSee('id="magazzino"', false);
    }
}
