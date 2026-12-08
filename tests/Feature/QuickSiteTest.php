<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Notifications\QuickSiteCodeNotification;
use App\Services\ContentModerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use M35\HubSitebuilder\Notifications\SiteEditLinkNotification;
use Tests\TestCase;

/** Percorso veloce dal QR del manifesto: cosa fai → anteprima → codice o Google → sito online (1 € dai 15 € in regalo). */
class QuickSiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.hub_billing.pay_per_use.enabled' => true,
            'services.hub_billing.pay_per_use.welcome_credit_cents' => 1500,
            'services.gemini.api_key' => 'test-key',
        ]);
        Storage::fake('public');
        Cache::put('gemini.model_catalog', ['text_models' => ['gemini-test'], 'text_best' => 'gemini-test']);
        $this->mock(ContentModerator::class, fn ($m) => $m->shouldReceive('check')->andReturn(['allowed' => true, 'unavailable' => false, 'category' => 'ok', 'reason' => '']));
    }

    private function fakeGemini(bool $ok = true): void
    {
        $copy = [
            'tagline' => 'La pizza nel forno a legna di Senise',
            'services' => [['name' => 'Pizza', 'line' => 'Cotta nel forno a legna', 'icon' => '🍕'], ['name' => 'Asporto', 'line' => 'Pronta quando passi', 'icon' => '🥡'], ['name' => 'Feste', 'line' => 'Pranzi per comunioni', 'icon' => '🎉']],
            'strengths' => [], 'faq' => [], 'about' => 'Siamo una pizzeria di famiglia.', 'closing' => 'Passa a trovarci', 'cta_label' => 'Chiamaci', 'style' => '',
        ];
        Http::fake(['generativelanguage.googleapis.com/*' => $ok
            ? Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode($copy)]]]]]])
            : Http::response(['error' => ['message' => 'overloaded']], 503)]);
    }

    /** Un logo rosso, come una foto dell'insegna dal telefono. */
    private function logo(): UploadedFile
    {
        $img = imagecreatetruecolor(120, 120);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imagefilledellipse($img, 60, 60, 100, 100, imagecolorallocate($img, 200, 30, 30));
        ob_start();
        imagepng($img);

        return UploadedFile::fake()->createWithContent('logo.png', (string) ob_get_clean());
    }

    private function createSite(array $more = []): Tenant
    {
        $this->fakeGemini();
        $this->post(route('quick-site.create'), [
            'ref' => 'locandina-senise', 'name' => 'Pizzeria da Mario', 'description' => 'Pizza nel forno a legna, anche da asporto.',
            'comune' => 'Senise', 'phone' => '333 123 4567', 'logo' => $this->logo(), ...$more,
        ])->assertRedirect(route('quick-site.preview'));

        return Tenant::where('name', 'Pizzeria da Mario')->sole();
    }

    public function test_the_poster_qr_opens_the_quick_path_and_other_links_stay_as_before(): void
    {
        $this->get('/crea-sito?ref=locandina-senise')->assertOk()->assertSee('Il tuo sito web in pochi minuti')
            ->assertSee('Ti regaliamo 15 €')->assertSee('value="locandina-senise"', false);
        $this->get('/crea-sito?ref=volantino-rossano')->assertOk()->assertSee('Crea il mio sito');
        $this->get('/crea-sito?ref=piramide35')->assertOk()->assertSee('Il tuo sito, scritto dall', false);
    }

    public function test_facebook_and_google_campaigns_use_the_quick_path_in_three_languages(): void
    {
        $this->get('/crea-sito?ref=facebook-gennaio&lingua=en')->assertOk()
            ->assertSee('Your website in a few minutes')->assertSee('We give you €15')->assertSee('value="facebook-gennaio"', false);
        $this->get('/crea-sito?ref=google-siti&lingua=fr')->assertOk()
            ->assertSee('Votre site web en quelques minutes')->assertSee('Créer mon site');
        $this->get('/crea-sito?ref=campagna-prova&lingua=it')->assertOk()->assertSee('Il tuo sito web in pochi minuti');

        $this->fakeGemini();
        $this->post(route('quick-site.create'), ['ref' => 'facebook-gennaio', 'name' => 'Bar Prova', 'description' => 'Colazioni, aperitivi e panini tutto il giorno.', 'logo' => $this->logo()]);
        $this->assertSame('facebook-gennaio', Tenant::where('name', 'Bar Prova')->sole()->settings['source']);
        $this->get(route('quick-site.preview').'?lingua=en')->assertOk()->assertSee('Publish it for free: sign up');
    }

    public function test_the_site_is_created_as_a_guest_and_shown_before_registering(): void
    {
        $tenant = $this->createSite();

        $this->assertTrue($tenant->isGuestPending());
        $this->assertSame('locandina-senise', $tenant->settings['source']);
        $this->assertSame('draft', $tenant->generatedSite->status);
        // Niente scheda nella ricerca del comune finché non si registra.
        $this->assertNull($tenant->comune);

        $this->get(route('quick-site.preview'))->assertOk()
            ->assertSee('Pubblicalo gratis: registrati')
            ->assertSee(route('site.public.show', $tenant), false);
        $this->get(route('site.public.show', $tenant))->assertOk()->assertSee('La pizza nel forno a legna di Senise');

        // Tornando dal QR si rivede l'anteprima, non il modulo.
        $this->get('/crea-sito?ref=locandina-senise')->assertRedirect(route('quick-site.preview'));
    }

    public function test_email_code_registers_and_publishes_the_site_with_the_gift(): void
    {
        Notification::fake();
        $tenant = $this->createSite();

        $this->post(route('quick-site.code'), ['email' => 'Mario@Example.com'])
            ->assertRedirect(route('quick-site.preview', ['passo' => 'codice']));

        $code = null;
        Notification::assertSentTo(new AnonymousNotifiable, QuickSiteCodeNotification::class, function ($n, $channels, $notifiable) use (&$code) {
            $code = (fn () => $this->code)->call($n);

            return $notifiable->routes['mail'] === 'mario@example.com';
        });

        $this->get(route('quick-site.preview', ['passo' => 'codice']))->assertOk()->assertSee('Scrivi il codice')->assertSee('mario@example.com');

        $wrong = $code === '123456' ? '654321' : '123456';
        $this->post(route('quick-site.confirm'), ['code' => $wrong])->assertSessionHasErrors('code');
        $this->assertTrue($tenant->fresh()->isGuestPending());

        $this->post(route('quick-site.confirm'), ['code' => $code])->assertRedirect(route('quick-site.done'));

        $tenant = $tenant->fresh();
        $this->assertFalse($tenant->isGuestPending());
        $this->assertTrue($tenant->generatedSite->isLive());
        $this->assertSame('locandina-senise', $tenant->settings['source']);
        $this->assertSame('Senise', $tenant->comune);
        $this->assertSame(1400, \App\Support\PayPerUse::spendableCents($tenant));
        $this->assertSame('mario@example.com', $tenant->users()->sole()->email);
        Notification::assertSentTo($tenant->users()->sole(), SiteEditLinkNotification::class);

        $this->get(route('quick-site.done'))->assertOk()->assertSee('Il tuo sito è online!')
            ->assertSee(route('site.public.show', $tenant))->assertSee('14,00 €')->assertSee('348 756 4418');
        auth()->logout();
        $this->get(route('site.public.show', $tenant))->assertOk();
    }

    public function test_too_many_wrong_codes_start_again(): void
    {
        Notification::fake();
        $this->createSite();
        $this->post(route('quick-site.code'), ['email' => 'mario@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('quick-site.confirm'), ['code' => '000000']);
        }

        $this->post(route('quick-site.confirm'), ['code' => '000000'])->assertRedirect(route('quick-site.preview'))->assertSessionHasErrors('email');
    }

    public function test_google_registers_and_publishes_the_site(): void
    {
        Notification::fake();
        config(['services.google_login.client_id' => 'client-id', 'services.google_login.client_secret' => 'client-secret']);
        $tenant = $this->createSite();
        $this->get(route('quick-site.preview'))->assertOk()->assertSee('Continua con Google');

        $location = $this->get(route('google.login', ['ref' => 'locandina-senise']))->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'token-google']),
            'openidconnect.googleapis.com/*' => Http::response(['email' => 'mario@gmail.com', 'email_verified' => true]),
        ]);

        $this->get(route('google.callback', ['state' => $query['state'], 'code' => 'abc']))->assertRedirect(route('quick-site.done'));

        $tenant = $tenant->fresh();
        $this->assertTrue($tenant->generatedSite->isLive());
        $this->assertSame('mario@gmail.com', $tenant->users()->sole()->email);
        $this->assertSame(1400, \App\Support\PayPerUse::spendableCents($tenant));
    }

    public function test_an_owner_who_already_had_the_gift_is_asked_to_top_up(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'mario@example.com']);
        $old = Tenant::create(['name' => 'Vecchia', 'slug' => 'vecchia', 'type' => 'azienda', 'plan' => 'demo', 'subscription_status' => 'trialing', 'guest_verified_at' => now()]);
        $owner->tenants()->attach($old, ['role' => 'admin']);
        \App\Support\PayPerUse::creditCents($old); // riceve il regalo

        $tenant = $this->createSite();
        $this->post(route('quick-site.code'), ['email' => 'mario@example.com']);
        $code = null;
        Notification::assertSentTo(new AnonymousNotifiable, QuickSiteCodeNotification::class, function ($n) use (&$code) {
            $code = (fn () => $this->code)->call($n);

            return true;
        });

        $this->post(route('quick-site.confirm'), ['code' => $code])->assertRedirect(route('admin.credit.show', $tenant));
        $this->assertSame('awaiting_card', $tenant->fresh()->generatedSite->status);
        $this->assertTrue(auth()->user()->is($owner));
    }

    public function test_when_the_ai_does_not_answer_nothing_is_saved(): void
    {
        $this->fakeGemini(false);
        $this->from('/crea-sito?ref=locandina-senise')->post(route('quick-site.create'), [
            'ref' => 'locandina-senise', 'name' => 'Pizzeria da Mario', 'description' => 'Pizza nel forno a legna, anche da asporto.', 'logo' => $this->logo(),
        ])->assertSessionHasErrors('description');

        $this->assertNull(Tenant::where('name', 'Pizzeria da Mario')->first()?->generatedSite);
    }

    public function test_the_logo_is_required(): void
    {
        $this->fakeGemini();
        $this->from('/crea-sito?ref=locandina-senise')->post(route('quick-site.create'), [
            'ref' => 'locandina-senise', 'name' => 'Pizzeria da Mario', 'description' => 'Pizza nel forno a legna, anche da asporto.',
        ])->assertSessionHasErrors('logo');

        $this->assertNull(Tenant::where('name', 'Pizzeria da Mario')->first());
    }

    public function test_all_the_questions_make_a_complete_site_with_the_logo_colours_and_legal_pages(): void
    {
        $tenant = $this->createSite([
            'address' => 'Via Roma 1, Senise', 'days' => [2, 3, 4, 5, 6], 'open1' => '09:00', 'close1' => '13:00', 'open2' => '16:30', 'close2' => '20:00',
            'hours' => 'Domenica su prenotazione', 'vat' => '01234567890', 'facebook' => 'facebook.com/pizzeriamario', 'instagram' => '@pizzeriamario',
        ]);
        $answers = $tenant->generatedSite->answers;

        $this->assertSame('Via Roma 1, Senise', $tenant->address);
        $this->assertSame([2, 3, 4, 5, 6], $answers['info']['schedule']['days']);
        $this->assertSame('01234567890', $answers['info']['vat']);
        $this->assertSame('https://www.instagram.com/pizzeriamario', $answers['info']['instagram']);
        Storage::disk('public')->assertExists($answers['media']['logo']);
        // Il sito prende il rosso del logo.
        $this->assertMatchesRegularExpression('/^#([a-f0-9]{2})([a-f0-9]{2})\2$/', $tenant->primary_color);
        $this->assertGreaterThan(150, hexdec(substr($tenant->primary_color, 1, 2)));

        $this->get(route('site.public.show', $tenant))->assertOk()
            ->assertSee('class="hero-logo"', false)
            ->assertSee('P.IVA')->assertSee('01234567890')
            ->assertSee(route('site.public.privacy', $tenant), false)
            ->assertSee('Questo sito usa solo cookie tecnici.');
        $this->get(route('site.public.privacy', $tenant))->assertOk()
            ->assertSee('Pizzeria da Mario')->assertSee('Via Roma 1, Senise')->assertSee('P.IVA 01234567890')->assertSee('cookie tecnici', false);

        // Riscrivendo senza scegliere di nuovo il logo resta quello di prima.
        $this->get('/crea-sito?ref=locandina-senise&riscrivi=1')->assertOk()->assertSee('Cambia il logo')->assertSee('value="Via Roma 1, Senise"', false);
        $this->post(route('quick-site.create'), ['ref' => 'locandina-senise', 'name' => 'Pizzeria da Mario', 'description' => 'Pizza nel forno a legna e fritti.'])
            ->assertRedirect(route('quick-site.preview'));
        $this->assertSame($answers['media']['logo'], $tenant->fresh()->generatedSite->answers['media']['logo']);
    }

    public function test_the_privacy_page_of_a_site_is_not_public_before_it_goes_online(): void
    {
        $tenant = $this->createSite();
        auth()->logout();

        $this->get(route('site.public.privacy', $tenant))->assertNotFound();
    }
}
