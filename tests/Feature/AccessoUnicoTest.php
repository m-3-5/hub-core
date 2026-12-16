<?php

namespace Tests\Feature;

use App\Http\Controllers\RegistrationController;
use App\Http\Middleware\ProvaPontePiramide;
use App\Models\Promo;
use App\Models\User;
use App\Support\RicercaLocale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Max 16/12/2026: chi è dentro su piramide35.com è riconosciuto anche qui; «Sito» di M 3.5 apre la sua scheda con il servizio cercato. */
class AccessoUnicoTest extends TestCase
{
    use RefreshDatabase;

    private const TELEFONO = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/131 Mobile Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.annunci_condivisi.secret' => 'segreto-di-prova', 'hub.annunci_condivisi.piramide_url' => 'https://piramide35.test']);
    }

    public function test_chi_apre_l_app_senza_essere_dentro_passa_un_attimo_da_piramide_una_volta_sola(): void
    {
        // Dall'accesso si torna all'accesso: a chi è già dentro apre da solo la pagina che voleva, gli altri vedono il modulo
        $vai = $this->withHeader('User-Agent', self::TELEFONO)->get('/entra?next=/annunci/nuovo')->headers->get('Location');
        $this->assertStringEndsWith('vai='.urlencode('/entra?next=/annunci/nuovo'), (string) $vai);
        $this->defaultCookies = [];
        $this->flushSession();
        $vai = $this->withHeader('User-Agent', self::TELEFONO)->get('/app?da=piramide')->assertRedirect()->headers->get('Location');
        $this->assertSame('https://piramide35.test/app/inm35?'.http_build_query(['vai' => '/app?da=piramide']), $vai);

        // Tornato da piramide (cookie del giorno): resta qui, niente giri
        $this->withCookie(ProvaPontePiramide::COOKIE, '1')->withHeader('User-Agent', self::TELEFONO)->get('/app')->assertOk();
    }

    public function test_motori_di_ricerca_chi_e_dentro_e_senza_segreto_non_passano(): void
    {
        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1)')->get('/app')->assertOk();
        $this->withHeader('User-Agent', self::TELEFONO)->actingAs(User::factory()->create())->get('/prezzi')->assertOk();
        auth()->logout();
        // Le pagine pubbliche non si toccano
        $this->withHeader('User-Agent', self::TELEFONO)->get('/prezzi')->assertOk();
        config(['hub.annunci_condivisi.secret' => '']);
        $this->withHeader('User-Agent', self::TELEFONO)->get('/app')->assertOk();
    }

    public function test_sito_di_m35_porta_alla_scheda_sul_servizio_cercato(): void
    {
        [$tenant] = RegistrationController::createAccount('azienda', 'M 3.5 S.R.L.', 'M 3.5 S.R.L.', 'm35@example.com', null, null, 'test');
        $tenant->update(['comune' => 'Senise', 'website' => 'https://piramide35.com', 'settore' => 'Servizi digitali e impianti elettrici', 'cosa_facciamo' => 'siti web, impianti elettrici']);
        $tenant = $tenant->fresh();
        $this->assertNull(RicercaLocale::scheda($tenant, RicercaLocale::radici('elettricista')));

        foreach ([['Siti web su misura', 'siti-web'], ['Impianti elettrici civili e industriali', 'impianti-elettrici']] as [$titolo, $slug]) {
            $tenant->promos()->create(['title' => $titolo, 'slug' => $slug, 'description' => $titolo.'.', 'status' => 'published', 'always_active' => true, 'published_at' => now()]);
        }

        $this->assertStringEndsWith('/p/'.$tenant->slug.'/impianti-elettrici', (string) RicercaLocale::scheda($tenant, RicercaLocale::radici('elettricista')));
        $this->assertStringEndsWith('/p/'.$tenant->slug, (string) RicercaLocale::scheda($tenant, RicercaLocale::radici('pizzeria')));
        $r = RicercaLocale::cerca('elettricista', 'Senise');
        $this->assertStringEndsWith('/impianti-elettrici', (string) ($r['attivita'][0]['scheda'] ?? ''));
    }

    public function test_sync_porta_tutti_i_servizi_di_piramide(): void
    {
        Storage::fake('public');
        $feed = 'https://piramide35.com/feed/inm35.json';
        config(['hub.piramide_feed' => $feed, 'hub.piramide_selezione' => ['senise']]);
        Http::fake([$feed => Http::response(['voci' => [
            ['id' => 'senise', 'tipo' => 'paese', 'titolo' => 'Siti web a Senise', 'url' => 'https://piramide35.com/siti-web/senise', 'immagine' => 'https://piramide35.com/images/a.png'],
            ['id' => 'roma', 'tipo' => 'paese', 'titolo' => 'Siti web a Roma', 'url' => 'https://piramide35.com/siti-web/roma'],
            ['id' => 'servizio-impianti-elettrici', 'tipo' => 'servizio', 'titolo' => 'Impianti elettrici', 'url' => 'https://piramide35.com/servizi/impianti-elettrici', 'prezzo_da' => 300, 'immagine' => 'https://piramide35.com/images/b.png'],
        ]]), 'piramide35.com/images/*' => Http::response(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='), 200, ['Content-Type' => 'image/png'])]);
        \App\Models\Tenant::create(['name' => 'Piramide 35', 'slug' => 'piramide35', 'type' => 'azienda', 'plan' => 'dedicated', 'website' => 'https://piramide35.com', 'guest_verified_at' => now()]);

        $this->artisan('piramide:sync')->assertSuccessful();

        $this->assertEqualsCanonicalizing(['Siti web a Senise', 'Impianti elettrici'], Promo::pluck('title')->all());
    }
}
