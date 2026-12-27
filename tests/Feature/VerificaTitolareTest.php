<?php

namespace Tests\Feature;

use App\Models\AttivitaTrovata;
use App\Models\RichiestaTitolare;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\AvvisoPrenotazioneNotification;
use App\Support\VerificaTitolare;
use App\Support\WhatsApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** «Sei il titolare?» verificato da solo (Max 27/12/2026): codice WhatsApp al numero della scheda, oppure Approva/Rifiuta di Max. */
class VerificaTitolareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.schede_pubbliche.comuni' => ['Senise'], 'mail.leads_monitor_email' => 'max@example.com',
            'services.callmebot' => ['phone' => '393480000000', 'apikey' => 'k'],
            'services.whatsapp_cloud' => ['token' => null, 'phone_id' => null, 'template' => 'codice_verifica', 'lingua' => 'it']]);
        Notification::fake();
        Http::fake(['*' => Http::response('ok')]);
    }

    /** @return array{0: AttivitaTrovata, 1: Tenant, 2: User} */
    private function richiedente(string $telefono = '0973 000000'): array
    {
        $scheda = AttivitaTrovata::registra(['nome' => 'Ricambi Prova', 'telefono' => $telefono], 'Senise', 'web:https://esempio.it');
        $tenant = Tenant::create(['name' => 'Ricambi Prova', 'slug' => 'ricambi-prova', 'type' => 'azienda', 'plan' => 'demo', 'guest_verified_at' => now()]);
        $user = User::factory()->create(['email' => 'titolare@esempio.it']);
        $user->tenants()->attach($tenant, ['role' => 'admin']);

        return [$scheda, $tenant->fresh(), $user];
    }

    public function test_cellulare_italiano_si_riconosce_il_fisso_no(): void
    {
        $this->assertSame('393401234567', WhatsApp::cellulare('+39 340 123 4567'));
        $this->assertSame('393401234567', WhatsApp::cellulare('340.1234567'));
        $this->assertNull(WhatsApp::cellulare('0973 584123'));
        $this->assertNull(WhatsApp::cellulare(null));
    }

    public function test_senza_meta_arriva_a_max_su_whatsapp_e_email_e_max_approva(): void
    {
        [$scheda, $tenant, $user] = $this->richiedente();
        $r = VerificaTitolare::apri($scheda, $tenant, $user->id);

        $this->assertTrue($r->aperta());
        $this->assertNull($r->codice_inviato_at);
        $this->assertNull($scheda->fresh()->tenant_id, 'la scheda non passa da sola');
        Notification::assertSentOnDemandTimes(AvvisoPrenotazioneNotification::class, 1);
        // WhatsApp a Max con CallMeBot: solo la scheda e il link, niente email di chi si registra
        Http::assertSent(fn (HttpRequest $q) => str_contains($q->url(), 'api.callmebot.com')
            && str_contains(urldecode($q->url()), 'Ricambi Prova') && str_contains(urldecode($q->url()), route('admin.titolari.show', $r))
            && ! str_contains(urldecode($q->url()), 'titolare@esempio.it'));

        // La seconda volta non apre un doppione e non riscrive a Max
        $this->assertTrue(VerificaTitolare::apri($scheda, $tenant, $user->id)->is($r));
        Http::assertSentCount(1);

        // Solo Max vede la pagina e decide
        $this->actingAs($user)->get(route('admin.titolari.show', $r))->assertForbidden();
        $this->actingAs($user)->post(route('admin.titolari.approva', $r))->assertForbidden();
        $max = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($max)->get(route('admin.titolari.show', $r))->assertOk()->assertSee('0973 000000')->assertSee('titolare@esempio.it')->assertSee('Collega la scheda');
        $this->actingAs($max)->post(route('admin.titolari.approva', $r))->assertRedirect(route('admin.titolari.show', $r));

        $this->assertSame('approvata', $r->fresh()->stato);
        $this->assertSame($tenant->id, $scheda->fresh()->tenant_id);
        $this->assertFalse($scheda->fresh()->pubblica(), 'una scheda presa non è più libera');
    }

    public function test_il_sito_si_prepara_ma_non_si_vede_finche_max_non_approva(): void
    {
        [$scheda, $tenant, $user] = $this->richiedente();
        $site = \M35\HubSitebuilder\Models\GeneratedSite::create(['tenant_id' => $tenant->id, 'status' => 'published', 'published_at' => now(), 'answers' => [], 'content' => []]);
        $this->assertTrue($site->fresh()->isLive());

        $r = VerificaTitolare::apri($scheda, $tenant, $user->id);
        $this->assertFalse($site->fresh()->isLive(), 'in attesa: nessuno lo vede');

        VerificaTitolare::rifiuta($r);
        $this->assertFalse($site->fresh()->isLive(), 'rifiutata: resta nascosto');

        VerificaTitolare::approva($r->fresh());
        $this->assertTrue($site->fresh()->isLive(), 'approvata: online');
        $this->get($scheda->fresh()->urlPubblico())->assertRedirect(route('site.public.show', $tenant));
    }

    public function test_max_rifiuta_e_la_scheda_resta_libera(): void
    {
        [$scheda, $tenant, $user] = $this->richiedente();
        $r = VerificaTitolare::apri($scheda, $tenant, $user->id);
        $this->actingAs(User::factory()->create(['is_super_admin' => true]))->post(route('admin.titolari.rifiuta', $r))->assertRedirect();

        $this->assertSame('rifiutata', $r->fresh()->stato);
        $this->assertNull($scheda->fresh()->tenant_id);
        $this->assertTrue($scheda->fresh()->pubblica());
    }

    public function test_col_cellulare_e_meta_parte_il_codice_e_chi_lo_scrive_giusto_prende_la_scheda(): void
    {
        config(['services.whatsapp_cloud.token' => 't', 'services.whatsapp_cloud.phone_id' => '123']);
        [$scheda, $tenant, $user] = $this->richiedente('340 123 4567');
        $codice = null;
        Http::fake(['graph.facebook.com/*' => function (HttpRequest $q) use (&$codice) {
            $codice = $q['template']['components'][0]['parameters'][0]['text'];

            return Http::response(['messages' => [['id' => 'x']]]);
        }, '*' => Http::response('ok')]);

        $r = VerificaTitolare::apri($scheda, $tenant, $user->id);
        $this->assertNotNull($r->fresh()->codice_inviato_at);
        Http::assertSent(fn (HttpRequest $q) => str_contains($q->url(), 'graph.facebook.com/v21.0/123/messages') && $q['to'] === '393401234567');
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $codice);

        // Codice sbagliato, poi giusto
        $this->actingAs($user)->from('/x')->post(route('titolare.codice', $r), ['codice' => '000000'])->assertRedirect('/x')->assertSessionHasErrors('codice');
        $this->assertSame(1, $r->fresh()->codice_tentativi);
        $this->actingAs($user)->from('/x')->post(route('titolare.codice', $r), ['codice' => $codice])->assertRedirect('/x')->assertSessionHas('titolare_ok');

        $this->assertSame('approvata', $r->fresh()->stato);
        $this->assertSame('codice', $r->fresh()->come);
        $this->assertSame($tenant->id, $scheda->fresh()->tenant_id);
    }

    public function test_un_altro_utente_non_puo_scrivere_il_codice(): void
    {
        [$scheda, $tenant, $user] = $this->richiedente();
        $r = VerificaTitolare::apri($scheda, $tenant, $user->id);

        $this->actingAs(User::factory()->create())->post(route('titolare.codice', $r), ['codice' => '123456'])->assertForbidden();
    }

    public function test_cinque_codici_sbagliati_e_il_codice_scade(): void
    {
        config(['services.whatsapp_cloud.token' => 't', 'services.whatsapp_cloud.phone_id' => '123']);
        [$scheda, $tenant, $user] = $this->richiedente('3401234567');
        $r = VerificaTitolare::apri($scheda, $tenant, $user->id);
        $r->update(['codice_tentativi' => VerificaTitolare::TENTATIVI]);

        $this->assertIsString(VerificaTitolare::controlla($r->fresh(), '123456'));
        $this->assertTrue($r->fresh()->aperta());
    }

    public function test_gia_dentro_con_la_sua_attivita_prendila_apre_subito_la_richiesta(): void
    {
        [$scheda, $tenant, $user] = $this->richiedente();

        $this->actingAs($user)->post(route('schede.prendi', $scheda->id), ['nome' => 'Mario Messuti', 'telefono' => '340 111 2222', 'consenso' => '1'])->assertRedirect(route('app.home', $tenant));
        $this->assertSame(1, RichiestaTitolare::where('attivita_trovata_id', $scheda->id)->where('tenant_id', $tenant->id)->count());
    }

    /** Caso DRAM (27/12/2026): chi preme lascia nome, cellulare e permesso; Max lo vede subito e gli scrivono su WhatsApp direttamente. */
    public function test_chi_chiede_la_scheda_lascia_nome_cellulare_e_permesso(): void
    {
        config(['landing.whatsapp' => '393487564418']);
        [$scheda, $tenant, $user] = $this->richiedente();
        $dati = ['nome' => 'Mario Messuti', 'telefono' => '340 111 2222', 'consenso' => '1'];

        // Senza dati o senza permesso non parte niente
        $this->post(route('schede.prendi', $scheda->id), ['vuole' => 'promo'])->assertSessionHasErrors(['nome', 'telefono', 'consenso']);
        $this->post(route('schede.prendi', $scheda->id), [...$dati, 'consenso' => null])->assertSessionHasErrors('consenso');
        $this->assertSame(0, RichiestaTitolare::count());

        $this->post(route('schede.prendi', $scheda->id), [...$dati, 'vuole' => 'promo'])->assertRedirect(route('schede.richiesta', $scheda->id));
        $this->post(route('schede.prendi', $scheda->id), [...$dati, 'vuole' => 'prodotti'])->assertRedirect(route('schede.richiesta', $scheda->id));
        $r = RichiestaTitolare::sole();
        $this->assertSame(['Mario Messuti', '340 111 2222', ['promo', 'prodotti']], [$r->nome, $r->telefono, $r->tasti()]);
        $this->assertNotNull($r->consenso_at);
        $this->assertNull($r->tenant_id);
        $mail = fn ($n) => implode(' ', (new \ReflectionProperty($n, 'righe'))->getValue($n));
        Notification::assertSentOnDemandTimes(AvvisoPrenotazioneNotification::class, 1);
        Notification::assertSentOnDemand(AvvisoPrenotazioneNotification::class, fn ($n) => str_contains($mail($n), 'Mario Messuti') && str_contains($mail($n), '340 111 2222'));
        // Su CallMeBot (servizio esterno) niente nome né telefono di chi chiede
        Http::assertSent(fn (HttpRequest $q) => str_contains($q->url(), 'callmebot') && ! str_contains(urldecode($q->url()), 'Mario'));

        // La pagina dopo: tasto per scrivere a Max su WhatsApp, col messaggio pronto
        $this->get(route('schede.richiesta', $scheda->id))->assertOk()->assertSee('Richiesta inviata')
            ->assertSee('https://wa.me/393487564418?text=', false)->assertSee(rawurlencode('Mario Messuti'), false);
        $this->get(route('schede.continua', $scheda->id))->assertRedirect(route('site.start', ['ref' => 'campagna-scheda']));
        $this->assertSame('Ricambi Prova', session('_old_input.name'));

        $max = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($max)->get(route('admin.titolari.show', $r))->assertOk()->assertSee('Mario Messuti')->assertSee('Chiama chi ha chiesto')
            ->assertSee('WhatsApp a chi ha chiesto')->assertSee('Ti autorizza')->assertDontSee('Collega la scheda');
        $this->actingAs($max)->get(route('admin.attivita-trovate.index', ['comune' => 'Senise']))->assertOk()->assertSee('Mario Messuti · 340 111 2222')->assertSee('pubblica · libera');
        $this->actingAs($max)->get(route('admin.notifiche'))->assertOk()->assertSee('Ricambi Prova');

        // Finisce la registrazione: stessa richiesta, ora con l'attività, e Max riceve la seconda email.
        $dopo = VerificaTitolare::apri($scheda, $tenant, $user->id, [], $r->id);
        $this->assertTrue($dopo->is($r));
        $this->assertSame([$tenant->id, 'Mario Messuti'], [$r->fresh()->tenant_id, $r->fresh()->nome]);
        Notification::assertSentOnDemandTimes(AvvisoPrenotazioneNotification::class, 2);
        $this->actingAs($max)->get(route('admin.titolari.show', $r))->assertSee('Collega la scheda')->assertSee('titolare@esempio.it');

        // Rifiutata: i dati di chi ha chiesto si cancellano
        VerificaTitolare::rifiuta($r->fresh());
        $this->assertSame([null, null], [$r->fresh()->nome, $r->fresh()->telefono]);
    }
}
