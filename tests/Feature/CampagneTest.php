<?php

namespace Tests\Feature;

use App\Models\AttivitaTrovata;
use App\Models\RichiestaTitolare;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Campagne;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Il conteggio delle campagne (Max 29/12/2026): visite, iscritti, siti, schede chieste e prese per ogni link. */
class CampagneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.schede_pubbliche.comuni' => ['Senise'], 'hub.schede_pubbliche.indicizza' => false, 'mail.leads_monitor_email' => 'max@example.com']);
        Notification::fake();
        Http::fake(['*' => Http::response('ok')]);
    }

    public function test_chi_arriva_dal_link_si_conta_una_volta_e_la_sua_richiesta_resta_della_campagna(): void
    {
        $scheda = AttivitaTrovata::registra(['nome' => 'Ricambi Prova', 'categoria' => 'Ricambi', 'telefono' => '0973 000000'], 'Senise', 'segnalata');

        $this->get('/attivita/senise?ref=google-senise')->assertOk();
        $this->get('/attivita/senise?ref=google-senise')->assertOk();   // stessa persona: non conta di nuovo
        $this->get($scheda->urlPubblico())->assertOk();
        $this->post(route('schede.prendi', $scheda->id), ['nome' => 'Mario Messuti', 'telefono' => '340 111 2222', 'consenso' => '1'])
            ->assertRedirect(route('schede.richiesta', $scheda->id));
        // dopo la richiesta, «Crea il sito» porta con sé la campagna
        $this->get(route('schede.continua', $scheda->id))->assertRedirect(route('site.start', ['ref' => 'google-senise']));

        $this->assertSame(1, (int) DB::table('visite_campagne')->where('ref', 'google-senise')->sum('visite'));
        $this->assertSame('google-senise', RichiestaTitolare::sole()->campagna);

        // un robot e un link qualunque non contano
        $this->withHeader('User-Agent', 'Googlebot/2.1')->get('/attivita/senise?ref=google-altro')->assertOk();
        $this->get('/attivita/senise?ref=amico')->assertOk();
        $this->assertSame(1, (int) DB::table('visite_campagne')->sum('visite'));
    }

    public function test_i_link_utm_di_google_diventano_un_nome_di_campagna(): void
    {
        $this->get('/?utm_source=google&utm_campaign=Senise%20Dintorni');
        $this->assertSame('google-senise-dintorni', DB::table('visite_campagne')->value('ref'));
    }

    public function test_max_vede_i_risultati_di_ogni_campagna(): void
    {
        DB::table('visite_campagne')->insert(['ref' => 'facebook-gennaio', 'giorno' => now()->toDateString(), 'visite' => 40, 'created_at' => now(), 'updated_at' => now()]);
        Tenant::create(['name' => 'Bar Prova', 'slug' => 'bar-prova', 'type' => 'azienda', 'plan' => 'demo', 'settings' => ['source' => 'facebook-gennaio']]);
        Tenant::create(['name' => 'Bar Amico', 'slug' => 'bar-amico', 'type' => 'azienda', 'plan' => 'demo', 'settings' => ['source' => 'amico']]);

        $riga = collect(Campagne::risultati(30))->firstWhere('ref', 'facebook-gennaio');
        $this->assertSame(['visite' => 40, 'iscritti' => 1], ['visite' => $riga['visite'], 'iscritti' => $riga['iscritti']]);
        $this->assertNull(collect(Campagne::risultati(30))->firstWhere('ref', 'amico'));

        $this->actingAs(User::factory()->create())->get(route('admin.campagne.index'))->assertForbidden();
        $this->actingAs(User::factory()->create(['is_super_admin' => true]))->get(route('admin.campagne.index'))
            ->assertOk()->assertSee('facebook-gennaio')->assertSee('3%');
    }
}
