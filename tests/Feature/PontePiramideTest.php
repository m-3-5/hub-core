<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PontePiramide;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Fase 8: un solo accesso tra piramide35.com e inm35.it (biglietto firmato, 2 minuti, una volta sola, una direzione). */
class PontePiramideTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.annunci_condivisi.secret' => 'segreto-di-prova', 'hub.annunci_condivisi.piramide_url' => 'https://piramide35.test']);
    }

    public function test_da_piramide_entra_con_la_stessa_email_una_volta_sola(): void
    {
        $user = User::factory()->create(['email' => 'anna@example.test', 'email_verified_at' => null]);
        $t = PontePiramide::crea('Anna@example.test', '/app?da=piramide', 'p2h');

        $this->get('/da-piramide?t='.urlencode($t))->assertRedirect('/app?da=piramide');
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->email_verified_at);

        // Lo stesso biglietto non vale una seconda volta
        auth()->logout();
        $this->get('/da-piramide?t='.urlencode($t))->assertRedirect();
        $this->assertGuest();
    }

    public function test_biglietti_falsi_scaduti_o_al_contrario_non_valgono(): void
    {
        User::factory()->create(['email' => 'anna@example.test']);
        $giusto = PontePiramide::crea('anna@example.test', '/app', 'p2h');

        $this->get('/da-piramide?t='.urlencode(substr($giusto, 0, -2).'xx'))->assertRedirect();
        $this->get('/da-piramide?t='.urlencode(PontePiramide::crea('anna@example.test', '/app', 'h2p')))->assertRedirect();
        $this->travel(5)->minutes();
        $this->get('/da-piramide?t='.urlencode($giusto))->assertRedirect();
        $this->assertGuest();

        // Mai verso un altro sito
        $this->assertSame('/app', PontePiramide::percorso('//cattivo.example/x'));
        $this->assertSame('/app', PontePiramide::percorso('https://cattivo.example'));
    }

    public function test_lo_staff_non_passa_dal_ponte(): void
    {
        User::factory()->create(['email' => 'max@example.test', 'is_super_admin' => true]);
        $this->get('/da-piramide?t='.urlencode(PontePiramide::crea('max@example.test', '/app', 'p2h')))->assertRedirect(route('admin.login'));
        $this->assertGuest();
    }

    public function test_verso_piramide_porta_dentro_solo_chi_ha_l_email_verificata(): void
    {
        $this->get('/vai-a-piramide?vai=/app/annunci/miei')->assertRedirect('https://piramide35.test/app/annunci/miei');

        $nuovo = User::factory()->create(['email_verified_at' => null]);
        $this->actingAs($nuovo)->get('/vai-a-piramide?vai=/app')->assertRedirect('https://piramide35.test/app');

        $verificato = User::factory()->create(['email' => 'luca@example.test', 'email_verified_at' => now()]);
        $vai = $this->actingAs($verificato)->get('/vai-a-piramide?vai=/fr/app')->headers->get('Location');
        $this->assertStringStartsWith('https://piramide35.test/app/da-inm35?t=', $vai);
        parse_str((string) parse_url($vai, PHP_URL_QUERY), $q);
        $this->assertNull(PontePiramide::leggi($q['t'], 'p2h'));   // non vale nella direzione sbagliata
        $this->assertSame(['email' => 'luca@example.test', 'vai' => '/fr/app'], PontePiramide::leggi($q['t'], 'h2p'));
    }
}
