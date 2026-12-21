<?php

namespace Tests\Feature;

use App\Http\Controllers\RegistrationController;
use App\Models\ClassifiedAd;
use App\Models\RichiestaDomanda;
use App\Models\RichiestaRicerca;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\DomandaAziendaNotification;
use App\Notifications\RichiestaRicercaMaxNotification;
use App\Notifications\RichiestaTrovataDopoNotification;
use App\Notifications\RispostaCittadinoNotification;
use App\Support\EmailLogin;
use App\Support\RicercaLocale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Ricerca nel comune: prima aziende ed enti (anche quello che fanno ma non pubblicano), poi annunci dei privati.
 * Niente cataloghi: escono nome, contatti e la cosa trovata. Se non c'è, domanda alle aziende che l'hanno chiesto.
 */
class RicercaLocaleTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'segreto-di-prova';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'mail.leads_monitor_email' => 'max@example.com',
            'hub.annunci_condivisi.secret' => self::SECRET,
            'hub.ricerca.domande_aziende' => true,
        ]);
        Notification::fake();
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

    private function azienda(string $nome, string $email, array $dati): Tenant
    {
        [$tenant] = RegistrationController::createAccount('azienda', $nome, $nome, $email, null, null, 'test');
        $tenant->update($dati);

        return $tenant->fresh();
    }

    public function test_radici_tolgono_parole_vuote_e_plurali(): void
    {
        $this->assertSame(['trapan', 'elettric'], RicercaLocale::radici('Cerco un trapano elettrico a Senise'));
        $this->assertSame(['trapan'], RicercaLocale::radici('TRAPANI'));
        $this->assertSame([], RicercaLocale::radici('cerco un per'));
    }

    public function test_trova_prima_le_aziende_del_comune_anche_cose_non_pubblicate_poi_i_privati(): void
    {
        $ferramenta = $this->azienda('Ferramenta Rossi', 'rossi@example.com', ['comune' => 'Senise', 'settore' => 'Ferramenta', 'cosa_facciamo' => "trapani\nviti\nvernici"]);
        $this->azienda('Ferramenta Lontana', 'lontana@example.com', ['comune' => 'Matera', 'cosa_facciamo' => 'trapani']);
        // Servizio attivo ma NON pubblicato sul sito: la ricerca lo conosce lo stesso
        $idraulico = $this->azienda('Acqua Srl', 'acqua@example.com', ['comune' => 'Senise']);
        DB::table('payable_services')->insert(['tenant_id' => $idraulico->id, 'type' => 'service', 'title' => 'Riparazione caldaie', 'slug' => 'caldaie',
            'amount_cents' => 5000, 'status' => 'active', 'published_to_site' => false, 'created_at' => now(), 'updated_at' => now()]);
        $privato = EmailLogin::tenantFor(EmailLogin::userFor('anna@example.com', 'Anna'));
        ClassifiedAd::create(['tenant_id' => $privato->id, 'slug' => 'trapano-1', 'category' => 'oggetti', 'title' => 'Trapano Bosch usato', 'zone' => 'Senise',
            'description' => 'Funziona', 'features' => [], 'images' => [], 'status' => 'published', 'published_at' => now(), 'expires_at' => now()->addDays(90)]);

        $r = $this->cerca(['q' => 'Cerco un trapano', 'comune' => 'Senise (PZ)', 'email' => 'luca@example.com'])->assertOk()
            ->assertJsonPath('trovato', true)
            ->assertJsonCount(1, 'attivita')->assertJsonPath('attivita.0.nome', 'Ferramenta Rossi')->assertJsonPath('attivita.0.cosa', 'Ferramenta')
            ->assertJsonCount(1, 'annunci')->assertJsonPath('annunci.0.titolo', 'Trapano Bosch usato')
            ->assertJsonMissingPath('attivita.0.cosa_facciamo');
        $this->assertSame('trovata', RichiestaRicerca::find($r->json('richiesta_id'))->stato);
        Notification::assertNotSentTo(new AnonymousNotifiable, RichiestaRicercaMaxNotification::class);   // va nel riassunto della sera

        $this->cerca(['q' => 'caldaia rotta', 'comune' => 'Senise'])->assertJsonPath('attivita.0.nome', 'Acqua Srl')->assertJsonPath('attivita.0.cosa', 'Riparazione caldaie');
        $this->cerca(['q' => 'vorrei comprare dei trapani nuovi', 'comune' => 'Senise', 'salva' => false])->assertJsonPath('attivita.0.nome', 'Ferramenta Rossi');
        $this->cerca(['q' => 'trapano', 'comune' => 'Matera'])->assertJsonPath('attivita.0.nome', 'Ferramenta Lontana');
        $this->assertNotNull($ferramenta);
    }

    public function test_la_scheda_trovata_ha_prezzo_e_link_alla_pagina_dell_attivita(): void
    {
        $t = $this->azienda('Bottega Senise', 'bottega@example.com', ['comune' => 'Senise']);
        \App\Models\ProdottoMagazzino::create(['tenant_id' => $t->id, 'nome' => 'Peperoni cruschi 100g', 'prezzo_centesimi' => 450, 'quantita' => 3]);

        // Senza sito né vetrina: prezzo sì, il nome porta alla sua pagina su inm35.it (le promo)
        $this->cerca(['q' => 'peperoni cruschi', 'comune' => 'Senise', 'salva' => false])
            ->assertJsonPath('attivita.0.prezzo', '€ 4,50')->assertJsonPath('attivita.0.prezzo_centesimi', 450)->assertJsonPath('attivita.0.link', route('promo.archive', $t));

        // Col sito suo il nome resta su inm35.it (Max 21/12/2026); il sito esterno è in «sito»
        $t->update(['website' => 'https://bottega.example.com']);
        $this->cerca(['q' => 'peperoni cruschi', 'comune' => 'Senise', 'salva' => false])
            ->assertJsonPath('attivita.0.link', route('promo.archive', $t))->assertJsonPath('attivita.0.sito', 'https://bottega.example.com');

        // Servizio con prezzo
        $s = $this->azienda('Acqua Srl', 'acqua@example.com', ['comune' => 'Senise']);
        DB::table('payable_services')->insert(['tenant_id' => $s->id, 'type' => 'service', 'title' => 'Riparazione caldaie', 'slug' => 'caldaie',
            'amount_cents' => 5000, 'status' => 'active', 'published_to_site' => false, 'created_at' => now(), 'updated_at' => now()]);
        $this->cerca(['q' => 'caldaia', 'comune' => 'Senise', 'salva' => false])->assertJsonPath('attivita.0.prezzo', '€ 50,00');
    }

    public function test_cerca_su_inm35_trova_anche_nei_negozi_del_paese(): void
    {
        $t = $this->azienda('Bottega Senise', 'bottega@example.com', ['comune' => 'Senise', 'website' => 'https://bottega.example.com']);
        \App\Models\ProdottoMagazzino::create(['tenant_id' => $t->id, 'nome' => 'Peperoni cruschi 100g', 'prezzo_centesimi' => 450, 'quantita' => 3]);

        $this->get('/cerca?q=peperoni+cruschi')->assertOk()->assertSee('Scrivi anche il paese');
        $this->get('/cerca?q=peperoni+cruschi&paese=Senise')->assertOk()
            ->assertSee('Nei negozi di Senise')->assertSee('Bottega Senise')->assertSee('€ 4,50')->assertSee('https://bottega.example.com', false)->assertSee('Sito ufficiale ↗', false)->assertSee('📋 Scheda', false);
    }

    public function test_se_non_ce_chiede_alle_aziende_inerenti_con_avviso_acceso_e_il_si_insegna_e_avvisa(): void
    {
        $acceso = $this->azienda('Ferramenta Rossi', 'rossi@example.com', ['comune' => 'Senise', 'settore' => 'Ferramenta elettrica', 'riceve_domande' => true]);
        $spento = $this->azienda('Ferramenta Bianchi', 'bianchi@example.com', ['comune' => 'Senise', 'settore' => 'Ferramenta elettrica', 'riceve_domande' => false]);
        $altro = $this->azienda('Pizzeria', 'pizza@example.com', ['comune' => 'Senise', 'settore' => 'Ristorante', 'riceve_domande' => true]);

        $r = $this->cerca(['q' => 'saldatrice elettrica', 'comune' => 'Senise', 'email' => 'luca@example.com'])->assertOk()
            ->assertJsonPath('trovato', false)->assertJsonPath('chiesto_a', 1);

        $owner = User::where('email', 'rossi@example.com')->first();
        $link = null;
        Notification::assertSentTo($owner, DomandaAziendaNotification::class, function ($n, $c, $to) use (&$link) {
            $link = $n->toMail($to)->actionUrl;

            return true;
        });
        Notification::assertNotSentTo(User::where('email', 'bianchi@example.com')->first(), DomandaAziendaNotification::class);
        Notification::assertNotSentTo(User::where('email', 'pizza@example.com')->first(), DomandaAziendaNotification::class);

        // La stessa ricerca entro 7 giorni non richiede di nuovo
        $this->cerca(['q' => 'saldatrice elettrica', 'comune' => 'Senise'])->assertJsonPath('chiesto_a', 0);

        // «Sì»: il cittadino è avvisato, la ricerca impara, Max riceve la copia
        $this->get('/ricerca/risposta/1/si')->assertForbidden();
        $this->get($link)->assertOk()->assertSee('Perfetto');
        $this->get($link)->assertOk();   // un secondo clic non rimanda nulla
        Notification::assertSentToTimes(new AnonymousNotifiable, RispostaCittadinoNotification::class, 1);
        $this->assertSame('risposta', RichiestaRicerca::find($r->json('richiesta_id'))->stato);
        $this->cerca(['q' => 'saldatrice', 'comune' => 'Senise', 'salva' => false])->assertJsonPath('attivita.0.nome', 'Ferramenta Rossi');
        $this->assertNotNull($spento);
        $this->assertNotNull($altro);
    }

    public function test_parole_vicine_trovano_chi_fa_impianti_elettrici(): void
    {
        $this->azienda('M 3.5 S.R.L.', 'm35@example.com', ['comune' => 'Senise', 'settore' => 'Servizi digitali e impianti elettrici', 'cosa_facciamo' => 'siti web, impianti elettrici, fotovoltaico']);
        $this->azienda('Pizzeria', 'pizza@example.com', ['comune' => 'Senise', 'settore' => 'Ristorante']);

        foreach (['elettricista', 'mi è saltato il salvavita', 'Je cherche un électricien'] as $q) {
            $r = $this->cerca(['q' => $q, 'comune' => 'Senise'])->assertOk();
            $this->assertSame(['M 3.5 S.R.L.'], array_column($r->json('attivita'), 'nome'), $q);
        }
    }

        public function test_domande_spente_o_firma_sbagliata(): void
    {
        config(['hub.ricerca.domande_aziende' => false]);
        $this->azienda('Ferramenta Rossi', 'rossi@example.com', ['comune' => 'Senise', 'settore' => 'Ferramenta', 'riceve_domande' => true]);

        $this->cerca(['q' => 'ferramenta', 'comune' => 'Senise'])->assertJsonPath('trovato', true);
        $this->cerca(['q' => 'saldatrice', 'comune' => 'Senise'])->assertJsonPath('chiesto_a', 0);
        Notification::assertNothingSentTo(User::where('email', 'rossi@example.com')->first());
        $this->assertSame(0, RichiestaDomanda::count());

        $this->postJson('/api/annunci-condivisi/cerca', ['q' => 'trapano'])->assertStatus(401);
    }

    public function test_il_profilo_salva_comune_settore_e_avviso(): void
    {
        $t = $this->azienda('Ferramenta Rossi', 'rossi@example.com', []);
        $owner = User::where('email', 'rossi@example.com')->first();

        $this->actingAs($owner)->get(route('admin.profile.edit', $t))->assertOk()->assertSee('Fatti trovare da chi cerca nel tuo paese');
        $this->put(route('admin.profile.update', $t), ['name' => 'Ferramenta Rossi', 'brand_font' => array_key_first(\App\Support\BrandFonts::PRESETS),
            'comune' => 'Senise', 'settore' => 'Ferramenta', 'cosa_facciamo' => 'trapani', 'riceve_domande' => '1'])->assertRedirect();
        $t->refresh();
        $this->assertSame(['Senise', 'Ferramenta', 'trapani', true], [$t->comune, $t->settore, $t->cosa_facciamo, $t->riceve_domande]);
    }

    public function test_schede_solo_ricerca_senza_account_si_trovano_e_non_mandano_email(): void
    {
        $max = User::factory()->create(['email' => 'staff@example.com', 'is_super_admin' => true]);
        $this->actingAs($max)->get(route('admin.schede-ricerca.index'))->assertOk()->assertSee('Schede per la ricerca');
        $this->post(route('admin.schede-ricerca.store'), ['name' => 'IFLEM', 'type' => 'azienda', 'comune' => 'Colobraro', 'settore' => 'Infissi', 'cosa_facciamo' => 'finestre'])->assertRedirect();
        $t = Tenant::where('name', 'IFLEM')->firstOrFail();
        $this->assertSame(0, $t->users()->count());
        $this->assertTrue($t->settings['solo_ricerca']);
        $this->put(route('admin.schede-ricerca.update', $t), ['comune' => 'Colobraro', 'settore' => 'Infissi', 'cosa_facciamo' => 'finestre, porte'])->assertRedirect();
        $this->cerca(['q' => 'porte', 'comune' => 'Colobraro', 'salva' => false])->assertJsonPath('attivita.0.nome', 'IFLEM');

        // Invito pronto da mandare a mano (WhatsApp col testo già scritto): niente parte da solo
        $t->update(['phone' => '0835 123456']);
        $this->get(route('admin.schede-ricerca.index'))->assertSee('Invito pronto')->assertSee('wa.me/390835123456?text=Buongiorno%20IFLEM', false)
            ->assertSee('chi cerca a Colobraro');

        $altro = User::factory()->create();
        $this->actingAs($altro)->get(route('admin.schede-ricerca.index'))->assertForbidden();
    }

    public function test_abbinamento_dopo_avvisa_una_volta_chi_cercava_quando_la_cosa_arriva(): void
    {
        $this->cerca(['q' => 'cerco bombole gas', 'comune' => 'Senise', 'email' => 'luca@example.com'])->assertJsonPath('trovato', false);
        $this->cerca(['q' => 'cerco un violino', 'comune' => 'Senise'])->assertJsonPath('trovato', false);

        $this->artisan('ricerca:abbina')->assertSuccessful();
        Notification::assertNotSentTo(new AnonymousNotifiable, RichiestaTrovataDopoNotification::class);

        // Arriva un'azienda che ha le bombole
        $this->azienda('Gas Sud', 'gas@example.com', ['comune' => 'Senise', 'settore' => 'Distribuzione gas', 'cosa_facciamo' => 'bombole gas, GPL']);
        $this->artisan('ricerca:abbina --prova')->assertSuccessful();
        Notification::assertNotSentTo(new AnonymousNotifiable, RichiestaTrovataDopoNotification::class);

        $this->artisan('ricerca:abbina')->assertSuccessful();
        Notification::assertSentToTimes(new AnonymousNotifiable, RichiestaTrovataDopoNotification::class, 1);
        $this->assertSame('trovata_dopo', RichiestaRicerca::where('testo', 'cerco bombole gas')->first()->stato);
        $this->assertSame('aperta', RichiestaRicerca::where('testo', 'cerco un violino')->first()->stato);

        // Una volta sola
        $this->artisan('ricerca:abbina')->assertSuccessful();
        Notification::assertSentToTimes(new AnonymousNotifiable, RichiestaTrovataDopoNotification::class, 1);
    }

    public function test_interruttore_domande_dal_pannello_vince_sul_env(): void
    {
        $this->azienda('Ferramenta Rossi', 'rossi@example.com', ['comune' => 'Senise', 'settore' => 'Ferramenta elettrica', 'riceve_domande' => true]);
        $max = User::factory()->create(['email' => 'staff@example.com', 'is_super_admin' => true]);

        $this->actingAs($max)->get(route('admin.schede-ricerca.index'))->assertSee('Domande alle aziende: ACCESE');
        $this->post(route('admin.schede-ricerca.domande'), ['accese' => '0'])->assertRedirect();
        $this->get(route('admin.schede-ricerca.index'))->assertSee('Domande alle aziende: spente');
        $this->cerca(['q' => 'saldatrice elettrica', 'comune' => 'Senise'])->assertJsonPath('chiesto_a', 0);

        $this->post(route('admin.schede-ricerca.domande'), ['accese' => '1']);
        $this->cerca(['q' => 'saldatrice elettrica speciale', 'comune' => 'Senise'])->assertJsonPath('chiesto_a', 1);
    }
}
