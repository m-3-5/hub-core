<?php

namespace Tests\Feature;

use App\Models\Operatore\Operatore;
use App\Models\Operatore\OperatoreApprovazione;
use App\Models\Operatore\OperatoreConsenso;
use App\Models\Operatore\OperatoreToken;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\CambioEmailCodiceNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use M35\HubPayments\Models\PayableService;
use Tests\TestCase;

/**
 * 20/12/2026: Max dà il consenso per M 3.5 dal suo account (non per i clienti), profilo più completo,
 * email di accesso che si cambia con un codice, e Max Junior che prepara bozze di prodotti e servizi.
 */
class ConsensoProfiloMuseTest extends TestCase
{
    use RefreshDatabase;

    /** Attività verificata: riceve i token di benvenuto di Max Junior (con zero token niente bozze, 20/12/2026). */
    private static function verificata(array $dati): Tenant
    {
        $t = Tenant::create($dati);
        $t->forceFill(['guest_verified_at' => now()])->save();

        return $t;
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.hub_billing.pay_per_use.enabled' => true, 'hub.attivita_titolare_max' => ['m-35-srl', 'piramide35']]);
        Notification::fake();
    }

    private function consenso(Tenant $tenant): void
    {
        OperatoreConsenso::create([
            'tenant_id' => $tenant->id, 'nome_titolare' => 'Prova', 'versione' => OperatoreConsenso::VERSIONE,
            'lingua' => 'it', 'testo' => 'prova', 'prova' => true, 'accettato_il' => now(),
        ]);
    }

    public function test_max_da_il_consenso_per_m35_ma_non_per_un_cliente_nemmeno_in_vista_cliente(): void
    {
        $m35 = self::verificata(['name' => 'M 3.5 S.R.L.', 'type' => 'azienda', 'slug' => 'm-35-srl']);
        $cliente = self::verificata(['name' => 'Fiori di Anna', 'type' => 'azienda', 'slug' => 'fiori-anna']);
        $max = User::factory()->create(['is_super_admin' => true, 'name' => 'Super']);

        // M 3.5: spunta e tasto ci sono, il consenso si registra con chi e quando
        $this->actingAs($max)->get(route('admin.assistente-ia.show', $m35))->assertOk()->assertSee('name="accetto"', false)->assertSee('Attiva Max Junior');
        $this->post(route('admin.assistente-ia.accetta', $m35), ['nome_titolare' => 'Max Fucci', 'accetto' => '1'])->assertSessionHasNoErrors();
        $c = OperatoreConsenso::valido($m35->id);
        $this->assertNotNull($c);
        $this->assertSame($max->id, $c->user_id);
        $log = \App\Models\ActivityLog::where('event', 'operatore.consenso_dato')->first();
        $this->assertSame('super_admin_titolare', $log->input['come']);
        $this->assertSame($max->email, $log->input['da']);

        // Cliente: niente spunta, e il consenso non passa
        $this->get(route('admin.assistente-ia.show', $cliente))->assertOk()->assertDontSee('name="accetto"', false)->assertSee('non darlo al posto del cliente');
        $this->post(route('admin.assistente-ia.accetta', $cliente), ['nome_titolare' => 'Max', 'accetto' => '1'])->assertForbidden();

        // Neanche in «vista cliente»
        $this->post(route('admin.vista-cliente.entra', $cliente));
        $this->post(route('admin.assistente-ia.accetta', $cliente), ['nome_titolare' => 'Max', 'accetto' => '1'])->assertForbidden();
        $this->assertFalse(OperatoreConsenso::attivo($cliente->id));
    }

    public function test_il_testo_del_consenso_nuovo_dice_prodotti_servizi_e_prezzo_proposto(): void
    {
        $t = self::verificata(['name' => 'Bottega', 'type' => 'azienda', 'slug' => 'bottega']);
        $testo = \App\Support\Operatore\ConsensoTesto::comeTesto($t);
        $this->assertStringContainsString('prodotti, servizi', $testo);
        $this->assertStringContainsString('propone un prezzo', $testo);
        $this->assertStringContainsString('la mia approvazione nell\'app', $testo);
        $this->assertStringContainsString('foto, immagini, video e il logo', $testo);
        $this->assertSame('2026-12-20b', OperatoreConsenso::VERSIONE);
    }

    public function test_profilo_piu_completo_e_contatti_per_muse(): void
    {
        $t = self::verificata(['name' => 'Studio Bianchi', 'type' => 'azienda', 'slug' => 'studio-bianchi']);
        $u = User::factory()->create(['email' => 'titolare@example.com']);
        $t->users()->attach($u->id, ['role' => 'owner']);

        $this->actingAs($u)->get(route('admin.profile.edit', $t))->assertOk()
            ->assertSee('Email per i clienti')->assertSee('Che cosa sei')->assertSee('Studio medico o sanitario')->assertSee('Entri con titolare@example.com');

        $base = ['name' => 'Studio Bianchi', 'brand_font' => array_key_first(\App\Support\BrandFonts::PRESETS)];
        $this->put(route('admin.profile.update', $t), $base + ['email_contatto' => 'non-una-email'])->assertSessionHasErrors('email_contatto');
        $this->put(route('admin.profile.update', $t), $base + [
            'email_contatto' => 'Info@StudioBianchi.it', 'whatsapp' => '348 123 4567', 'categoria' => 'medico',
            'partita_iva' => '01234567890', 'pec' => 'studio@pec.it',
        ])->assertSessionHasNoErrors();

        $s = $t->fresh()->settings;
        $this->assertSame('info@studiobianchi.it', $s['email_contatto']);
        $this->assertSame('medico', $s['categoria']);
        $this->assertSame('01234567890', $s['partita_iva']);
        $this->assertSame('393481234567', $s['whatsapp']);

        // Il comando di sola lettura dice chi entra e l'email per i clienti
        $this->artisan('hub:titolari', ['slug' => 'studio-bianchi'])
            ->expectsOutputToContain('titolare@example.com')->expectsOutputToContain('info@studiobianchi.it')->assertSuccessful();
    }

    public function test_cambio_email_di_accesso_con_codice_senza_perdere_l_attivita(): void
    {
        $t = self::verificata(['name' => 'Bottega', 'type' => 'azienda', 'slug' => 'bottega']);
        $u = User::factory()->create(['email' => 'vecchia@example.com']);
        $t->users()->attach($u->id, ['role' => 'owner']);
        User::factory()->create(['email' => 'presa@example.com']);

        $this->actingAs($u)->get(route('admin.account.show', $t))->assertOk()->assertSee('vecchia@example.com')->assertSee('Cambia email di accesso');
        $this->post(route('admin.account.email', $t), ['nuova_email' => 'presa@example.com'])->assertSessionHasErrors('nuova_email');

        $codice = null;
        $this->post(route('admin.account.email', $t), ['nuova_email' => 'Nuova@Gmail.com'])->assertSessionHasNoErrors();
        Notification::assertSentOnDemand(CambioEmailCodiceNotification::class, function ($n, $canali, $notifiable) use (&$codice) {
            $codice = (fn () => $this->codice)->call($n);

            return $notifiable->routes['mail'] === 'nuova@gmail.com';
        });
        $this->assertSame('vecchia@example.com', $u->fresh()->email); // niente cambia prima del codice

        $this->post(route('admin.account.email.conferma', $t), ['codice' => $codice === '000000' ? '111111' : '000000'])->assertSessionHasErrors('codice');
        $this->post(route('admin.account.email.conferma', $t), ['codice' => $codice])->assertSessionHasNoErrors();

        $this->assertSame('nuova@gmail.com', $u->fresh()->email);
        $this->assertTrue($u->fresh()->belongsToTenant($t));
        $this->get(route('admin.account.show', $t))->assertSee('Continua con Google');
    }

    public function test_max_junior_prepara_un_prodotto_che_nasce_solo_col_si(): void
    {
        $t = self::verificata(['name' => 'Forno Prova', 'type' => 'azienda', 'slug' => 'forno-prova']);
        $this->consenso($t);
        $op = Operatore::create(['nome' => 'Max Junior']);
        [, $chiaro] = OperatoreToken::emetti($op, 'Prova', OperatoreToken::SCOPE, [OperatoreToken::TUTTE_COL_CONSENSO], 90);
        $api = fn () => $this->withHeaders(['Authorization' => 'Bearer '.$chiaro, 'Accept' => 'application/json']);

        $a = $api()->withHeader('Idempotency-Key', 'pr-1')->postJson('/api/operatore/v1/attivita/forno-prova/prodotti/bozza', [
            'tipo' => 'prodotto', 'titolo' => 'Pane casereccio', 'descrizione' => 'Cotto a legna.', 'prezzo' => 3.5,
        ])->assertStatus(201)->assertJsonPath('stato', 'in_attesa')->assertJsonPath('bozza.prezzo_cents', 350)->json();

        $this->assertSame(0, PayableService::where('tenant_id', $t->id)->count()); // niente nel catalogo prima del sì

        // Il titolare la vede tra le bozze da approvare, con prezzo
        $titolare = User::factory()->create();
        $t->users()->attach($titolare->id, ['role' => 'owner']);
        $this->actingAs($titolare)->get(route('admin.aiuto.show', $t))->assertOk()->assertSee('Pane casereccio')->assertSee('3,50 €');

        // Max approva: il prodotto nasce in vetrina
        $max = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($max)->post(route('admin.operatori.approva', $a['id']))->assertSessionHasNoErrors();
        $p = PayableService::where('tenant_id', $t->id)->first();
        $this->assertNotNull($p);
        $this->assertSame('product', $p->type);
        $this->assertSame(350, (int) $p->amount_cents);
        $this->assertTrue((bool) $p->published_to_site);
        $this->assertSame($p->id, (int) OperatoreApprovazione::find($a['id'])->oggetto_id);

        // Un privato non ha prodotti
        $privato = self::verificata(['name' => 'Mario', 'type' => 'privato', 'slug' => 'mario-privato']);
        $this->consenso($privato);
        $this->app['auth']->forgetGuards();
        $api()->withHeader('Idempotency-Key', 'pr-2')->postJson('/api/operatore/v1/attivita/mario-privato/prodotti/bozza', [
            'tipo' => 'servizio', 'titolo' => 'Ripetizioni', 'prezzo' => 10,
        ])->assertStatus(409)->assertJsonPath('error.code', 'tipo_non_adatto');
    }

    public function test_chiave_che_segue_i_consensi_riceve_i_permessi_nuovi(): void
    {
        $op = Operatore::create(['nome' => 'Max Junior']);
        [$token] = OperatoreToken::emetti($op, 'Muse', ['attivita:leggi', 'richieste:leggi', 'richieste:aggiorna'], [OperatoreToken::TUTTE_COL_CONSENSO], 90);
        $this->assertTrue($token->fresh()->mancanoPermessiNuovi());

        $max = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($max)->get(route('admin.operatori.index'))->assertOk()->assertSee('Dai i nuovi permessi');
        $this->post(route('admin.operatori.segui', $token))->assertSessionHasNoErrors();
        $this->assertContains('prodotti:bozza', $token->fresh()->scope);
        $this->assertFalse($token->fresh()->mancanoPermessiNuovi());
    }
}
