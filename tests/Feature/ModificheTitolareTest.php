<?php

namespace Tests\Feature;

use App\Models\AttivitaTrovata;
use App\Models\ModificaTitolare;
use App\Models\RichiestaTitolare;
use App\Models\SegnalazioneTitolare;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ContentModerator;
use App\Support\ModificheTitolare;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use M35\HubSitebuilder\Models\GeneratedSite;
use Tests\TestCase;

/** Strada C (Max 29/12/2026): le modifiche di chi ha preso una scheda, con le 5 protezioni. */
class ModificheTitolareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.schede_pubbliche.comuni' => ['Senise'], 'mail.leads_monitor_email' => 'max@example.com', 'services.hub_billing.pay_per_use.enabled' => true,
            'services.callmebot' => ['phone' => '393480000000', 'apikey' => 'k']]);
        Storage::fake('public');
        Notification::fake();
        Http::fake(['*' => Http::response('ok')]);
        $this->mock(ContentModerator::class, fn ($m) => $m->shouldReceive('check')->andReturn(['allowed' => true, 'unavailable' => false, 'category' => 'ok', 'reason' => '']));
    }

    /** Una scheda presa (approvata $giorni fa) col suo sito online. @return array{0: Tenant, 1: User, 2: GeneratedSite, 3: AttivitaTrovata} */
    private function presa(int $giorni = 40): array
    {
        $scheda = AttivitaTrovata::registra(['nome' => 'Ricambi Prova', 'telefono' => '0973 000000', 'indirizzo' => 'Via Roma 1, Senise'], 'Senise', 'segnalata');
        $tenant = Tenant::create(['name' => 'Ricambi Prova', 'slug' => 'ricambi-prova', 'type' => 'azienda', 'plan' => 'demo', 'guest_verified_at' => now(), 'phone' => '0973 000000', 'address' => 'Via Roma 1, Senise']);
        $user = User::factory()->create(['email' => 'titolare@esempio.it', 'name' => 'Mario Messuti']);
        $user->tenants()->attach($tenant, ['role' => 'admin']);
        RichiestaTitolare::create(['attivita_trovata_id' => $scheda->id, 'tenant_id' => $tenant->id, 'user_id' => $user->id, 'nome' => 'Mario Messuti',
            'telefono' => '340 111 2222', 'consenso_at' => now(), 'stato' => 'approvata', 'come' => 'max', 'deciso_at' => now()->subDays($giorni)]);
        $scheda->update(['tenant_id' => $tenant->id, 'stato' => 'esiste']);
        Storage::disk('public')->put('sites/ricambi-prova/media/a.jpg', 'x');
        $site = GeneratedSite::create(['tenant_id' => $tenant->id, 'status' => 'published', 'published_at' => now()->subDays($giorni), 'answers' => [
            'tagline' => 'Ricambi auto a Senise', 'services' => ['Ricambi'], 'cta_label' => 'Chiamaci',
            'media' => ['logo' => null, 'photos' => ['sites/ricambi-prova/media/a.jpg']], 'info' => ['hours' => null, 'schedule' => null],
            'i18n' => ['en' => ['tagline' => 'Car parts']],
        ]]);

        return [$tenant->fresh(), $user, $site, $scheda->fresh()];
    }

    private function orari(string $indirizzo = 'Via Roma 1, Senise'): array
    {
        return ['address' => $indirizzo, 'same_hours' => '1', 'days' => [1, 2, 3, 4, 5], 'open1' => '08:30', 'close1' => '18:00'];
    }

    public function test_nei_primi_30_giorni_tutto_aspetta_max_che_accetta(): void
    {
        [$tenant, $user, $site] = $this->presa(5);

        $this->actingAs($user)->post(route('admin.site-complete.save', [$tenant, 'orari']), $this->orari())
            ->assertRedirect(route('admin.site-complete.index', $tenant))->assertSessionHas('success', 'Modifica inviata a Max: va online appena la controlla. Ti scriviamo per email.');

        $this->assertNull($site->fresh()->answers['info']['schedule']); // online resta com'era
        $m = ModificaTitolare::sole();
        $this->assertSame(['in_attesa', 'prova'], [$m->stato, $m->motivo]);
        $this->assertSame(['nome' => 'Mario Messuti', 'email' => 'titolare@esempio.it', 'cellulare' => '340 111 2222', 'via' => 'app'], $m->chi);

        $max = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($user)->get(route('admin.modifiche.show', $m))->assertForbidden();
        $this->actingAs($max)->get(route('admin.modifiche.index'))->assertOk()->assertSee('Ricambi Prova')->assertSee('primi 30 giorni');
        $this->get(route('admin.modifiche.show', $m))->assertOk()->assertSee('titolare@esempio.it')->assertSee('340 111 2222')->assertSee('Orari')->assertSee('Accetta e metti online');
        $this->post(route('admin.modifiche.decidi', [$m, 'approva']))->assertRedirect(route('admin.modifiche.show', $m));

        $this->assertSame([1, 2, 3, 4, 5], $site->fresh()->answers['info']['schedule']['days']);
        $this->assertSame(['en' => ['tagline' => 'Car parts']], $site->fresh()->answers['i18n']); // le traduzioni restano
        $this->assertSame('approvata', $m->fresh()->stato);
        Notification::assertSentTo($user, \App\Notifications\AvvisoPrenotazioneNotification::class);
    }

    public function test_dopo_la_prova_orari_da_soli_indirizzo_nuovo_aspetta_e_quello_della_scheda_passa(): void
    {
        [$tenant, $user, $site] = $this->presa();

        $this->actingAs($user)->post(route('admin.site-complete.save', [$tenant, 'orari']), $this->orari())->assertSessionHas('success', 'Fatto! Il sito è già aggiornato.');
        $this->assertSame([1, 2, 3, 4, 5], $site->fresh()->answers['info']['schedule']['days']);
        $this->assertSame('automatica', ModificaTitolare::sole()->stato);

        // Indirizzo diverso dalla scheda: aspetta Max, e online resta quello di prima.
        $this->post(route('admin.site-complete.save', [$tenant, 'orari']), $this->orari('Via Falsa 9, Senise'))->assertSessionHas('success', 'Modifica inviata a Max: va online appena la controlla. Ti scriviamo per email.');
        $this->assertSame('Via Roma 1, Senise', $tenant->fresh()->address);
        $attesa = ModificaTitolare::where('stato', 'in_attesa')->sole();
        $this->assertSame('dati', $attesa->motivo);
        $this->assertContains('tenant.address', $attesa->campi);

        // Rifiutata: il sito non cambia.
        $this->actingAs(User::factory()->create(['is_super_admin' => true]))->post(route('admin.modifiche.decidi', [$attesa, 'rifiuta']));
        $this->assertSame('Via Roma 1, Senise', $tenant->fresh()->address);
        $this->assertSame('rifiutata', $attesa->fresh()->stato);
    }

    public function test_telefono_uguale_alla_scheda_passa_diverso_aspetta_con_avviso_al_numero_di_prima(): void
    {
        [$tenant, $user] = $this->presa();
        $r = ModificheTitolare::richiesta($tenant);

        $prima = ModificheTitolare::foto($tenant);
        $tenant->update(['phone' => '340 111 2222']); // il cellulare che Max ha chiamato
        $this->assertFalse(ModificheTitolare::dopo($tenant, $prima, $user));

        $prima = ModificheTitolare::foto($tenant);
        $tenant->update(['phone' => '333 999 8888']);
        $this->assertTrue(ModificheTitolare::dopo($tenant, $prima, $user));
        $this->assertSame('340 111 2222', $tenant->fresh()->phone);

        $m = ModificaTitolare::where('stato', 'in_attesa')->sole();
        $this->assertStringStartsWith('https://wa.me/393401112222?text=', ModificheTitolare::linkAvviso($m));
        $this->assertNotNull($r);
    }

    public function test_annulla_rimette_com_era_e_le_foto_vecchie_restano_sul_disco(): void
    {
        [$tenant, $user, $site] = $this->presa();
        $img = imagecreatetruecolor(300, 200);
        ob_start();
        imagejpeg($img);
        $foto = UploadedFile::fake()->createWithContent('b.jpg', (string) ob_get_clean());

        $this->actingAs($user)->post(route('admin.site-complete.save', [$tenant, 'foto']), ['photos' => [$foto]])->assertRedirect();
        $nuove = $site->fresh()->answers['media']['photos'];
        $this->assertCount(1, $nuove);
        $this->assertNotSame('sites/ricambi-prova/media/a.jpg', $nuove[0]);
        Storage::disk('public')->assertExists('sites/ricambi-prova/media/a.jpg'); // serve per annullare

        $m = ModificaTitolare::sole();
        $this->actingAs(User::factory()->create(['is_super_admin' => true]))->post(route('admin.modifiche.decidi', [$m, 'annulla']))->assertRedirect();
        $this->assertSame(['sites/ricambi-prova/media/a.jpg'], $site->fresh()->answers['media']['photos']);
        $this->assertSame('annullata', $m->fresh()->stato);
    }

    public function test_segnalazione_ferma_le_modifiche_e_se_vera_la_scheda_torna_libera(): void
    {
        [$tenant, $user, $site, $scheda] = $this->presa();

        $this->get(route('site.public.show', $tenant))->assertOk()->assertSee(route('schede.segnala-titolare', $scheda->id), false);
        $this->get(route('schede.segnala-titolare', $scheda->id))->assertOk()->assertSee('Non è la sua attività?');
        $this->post(route('schede.segnala-titolare.invia', $scheda->id), ['nome' => 'Anna Vera', 'telefono' => '347 555 6666'])->assertSessionHasErrors('consenso');
        $this->post(route('schede.segnala-titolare.invia', $scheda->id), ['nome' => 'Anna Vera', 'telefono' => '347 555 6666', 'consenso' => '1', 'messaggio' => 'Il negozio è mio'])
            ->assertRedirect(route('schede.segnala-titolare', $scheda->id));
        $s = SegnalazioneTitolare::sole();

        // Con la segnalazione aperta anche gli orari aspettano Max.
        $this->actingAs($user)->post(route('admin.site-complete.save', [$tenant, 'orari']), $this->orari());
        $this->assertSame('segnalata', ModificaTitolare::sole()->motivo);
        $this->assertNull($site->fresh()->answers['info']['schedule']);

        $this->actingAs(User::factory()->create(['is_super_admin' => true]))->get(route('admin.modifiche.index'))->assertOk()->assertSee('Anna Vera')->assertSee('Il negozio è mio');
        $this->post(route('admin.modifiche.segnalazione', [$s, 'vera']))->assertRedirect(route('admin.modifiche.index'));

        $this->assertNull($scheda->fresh()->tenant_id);
        $this->assertTrue(Tenant::find($tenant->id)->isWaitingOwnerCheck());
        $this->assertFalse(ModificheTitolare::sorvegliato($tenant));
        $this->assertSame('rifiutata', ModificaTitolare::sole()->stato);
    }

    public function test_senza_email_confermata_non_si_modifica_e_gli_altri_siti_non_cambiano(): void
    {
        [$tenant, $user, $site] = $this->presa();
        $tenant->forceFill(['guest_verified_at' => null])->save();
        $user->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($user)->from(route('admin.site-complete.show', [$tenant, 'orari']))
            ->post(route('admin.site-complete.save', [$tenant, 'orari']), $this->orari())->assertSessionHasErrors('complete');
        $this->assertNull($site->fresh()->answers['info']['schedule']);
        $this->assertSame(0, ModificaTitolare::count());

        // Un sito qualunque (nessuna scheda presa): nessuna regola, nessuno storico.
        $altro = Tenant::create(['name' => 'Bar Prova', 'slug' => 'bar-prova', 'type' => 'azienda', 'plan' => 'demo']);
        $this->assertFalse(ModificheTitolare::sorvegliato($altro));
        $this->assertFalse(ModificheTitolare::dopo($altro, ModificheTitolare::foto($altro), $user));
    }
}
