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

        $this->actingAs($user)->post(route('schede.prendi', $scheda->id))->assertRedirect(route('app.home', $tenant));
        $this->assertSame(1, RichiestaTitolare::where('attivita_trovata_id', $scheda->id)->where('tenant_id', $tenant->id)->count());
    }

    /** Caso DRAM (Junior 27/12/2026): chi preme senza registrarsi lascia comunque una richiesta che Max vede, con «anonimo». */
    public function test_anche_senza_registrazione_la_richiesta_si_salva_e_max_vede_chi(): void
    {
        [$scheda, $tenant, $user] = $this->richiedente();

        $this->post(route('schede.prendi', $scheda->id), ['vuole' => 'promo'])->assertRedirect();
        $this->post(route('schede.prendi', $scheda->id), ['vuole' => 'prodotti'])->assertRedirect();

        $r = RichiestaTitolare::sole();
        $this->assertNull($r->tenant_id);
        $this->assertSame(['promo', 'prodotti'], $r->tasti());
        $this->assertTrue($r->aperta());
        $mail = fn ($n) => (new \ReflectionProperty($n, 'righe'))->getValue($n);
        Notification::assertSentOnDemandTimes(AvvisoPrenotazioneNotification::class, 1);
        Notification::assertSentOnDemand(AvvisoPrenotazioneNotification::class, fn ($n) => str_contains(implode(' ', $mail($n)), 'ANONIMO'));

        $max = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($max)->get(route('admin.titolari.show', $r))->assertOk()->assertSee('Anonimo')->assertSee('promo, prodotti')->assertSee('Chiama la scheda')->assertDontSee('Collega la scheda');
        $this->actingAs($max)->post(route('admin.titolari.approva', $r))->assertStatus(422);
        $this->actingAs($max)->get(route('admin.attivita-trovate.index', ['comune' => 'Senise']))->assertOk()->assertSee('Sei il titolare?')->assertSee('anonimo, non registrato')->assertSee('pubblica · libera');
        $this->actingAs($max)->get(route('admin.notifiche'))->assertOk()->assertSee('Ricambi Prova');

        // Finisce la registrazione: è la stessa richiesta, ora con l'attività e l'email, e Max riceve la seconda email.
        $dopo = VerificaTitolare::apri($scheda, $tenant, $user->id, $r->id);
        $this->assertTrue($dopo->is($r));
        $this->assertSame($tenant->id, $r->fresh()->tenant_id);
        $this->assertSame(1, RichiestaTitolare::count());
        Notification::assertSentOnDemandTimes(AvvisoPrenotazioneNotification::class, 2);
        Notification::assertSentOnDemand(AvvisoPrenotazioneNotification::class, fn ($n) => str_contains(implode(' ', $mail($n)), 'titolare@esempio.it'));
        $this->actingAs($max)->get(route('admin.titolari.show', $r))->assertSee('Collega la scheda')->assertSee('titolare@esempio.it');
    }
}
