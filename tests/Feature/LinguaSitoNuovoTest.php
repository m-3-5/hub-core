<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Notifications\AvvisoPrenotazioneNotification;
use App\Services\ContentModerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use M35\HubSitebuilder\Services\SiteTranslations;
use Tests\TestCase;

/**
 * Il sito nasce nella lingua di chi lo crea (Max 18/12/2026): quella scelta su inm35.it, altrimenti quella del browser.
 * Una lingua che non abbiamo: il sito si fa in inglese e Max riceve un'email (una al giorno per lingua).
 */
class LinguaSitoNuovoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.hub_billing.pay_per_use.enabled' => true,
            'services.gemini.api_key' => 'test-key',
            'mail.leads_monitor_email' => 'max@example.com',
        ]);
        Storage::fake('public');
        Notification::fake();
        Cache::put('gemini.model_catalog', ['text_models' => ['gemini-test'], 'text_best' => 'gemini-test']);
        $this->mock(ContentModerator::class, fn ($m) => $m->shouldReceive('check')->andReturn(['allowed' => true, 'unavailable' => false, 'category' => 'ok', 'reason' => '']));
        $copy = [
            'tagline' => 'La pizza nel forno a legna',
            'services' => [['name' => 'Pizza', 'line' => 'Cotta nel forno a legna', 'icon' => '🍕'], ['name' => 'Asporto', 'line' => 'Pronta quando passi', 'icon' => '🥡'], ['name' => 'Feste', 'line' => 'Pranzi per comunioni', 'icon' => '🎉']],
            'strengths' => [], 'faq' => [], 'about' => 'Siamo una pizzeria di famiglia.', 'closing' => 'Passa a trovarci', 'cta_label' => 'Chiamaci', 'style' => '',
        ];
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode($copy)]]]]]])]);
    }

    private function logo(): UploadedFile
    {
        $img = imagecreatetruecolor(60, 60);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
        ob_start();
        imagepng($img);

        return UploadedFile::fake()->createWithContent('logo.png', (string) ob_get_clean());
    }

    private function crea(string $browser, array $query = []): Tenant
    {
        $this->withHeader('Accept-Language', $browser)
            ->post(route('quick-site.create', $query), [
                'ref' => 'locandina-prova', 'name' => 'Pizzeria Prova', 'description' => 'Pizza nel forno a legna, anche da asporto.', 'logo' => $this->logo(),
            ])->assertRedirect(route('quick-site.preview'));

        return Tenant::where('name', 'Pizzeria Prova')->sole();
    }

    private function scrittoIn(string $lingua): void
    {
        Http::assertSent(fn ($r) => str_contains((string) $r->body(), 'I testi vanno scritti in '.$lingua));
    }

    public function test_dal_qr_con_il_browser_in_francese_il_sito_nasce_in_francese(): void
    {
        $this->withHeader('Accept-Language', 'fr-FR,fr;q=0.9')->get('/crea-sito?ref=locandina-prova')
            ->assertOk()->assertSee('Français');

        $tenant = $this->crea('fr-FR,fr;q=0.9');

        $this->scrittoIn('francese');
        $this->assertSame('fr', $tenant->generatedSite->answers['lingua']);
        // l'italiano si può aggiungere come le altre lingue
        $this->assertContains('it', SiteTranslations::others($tenant->generatedSite));
        Notification::assertNothingSent();
    }

    public function test_tedesco_e_spagnolo_dal_browser_anche_se_le_pagine_non_li_hanno(): void
    {
        $this->assertSame('de', $this->crea('de-CH,de;q=0.9,en;q=0.8')->generatedSite->answers['lingua']);
        $this->scrittoIn('tedesco');
    }

    public function test_la_lingua_scelta_su_inm35_vale_piu_del_browser(): void
    {
        $tenant = $this->crea('fr-FR,fr;q=0.9', ['lingua' => 'it']);

        $this->assertSame('it', $tenant->generatedSite->answers['lingua']);
        $this->scrittoIn('italiano');
    }

    public function test_una_lingua_che_non_abbiamo_fa_il_sito_in_inglese_e_avvisa_max_una_volta(): void
    {
        $tenant = $this->crea('pl-PL,pl;q=0.9');

        $this->assertSame('en', $tenant->generatedSite->answers['lingua']);
        $this->scrittoIn('inglese');
        Notification::assertSentOnDemand(AvvisoPrenotazioneNotification::class, function ($n, $channels, $notifiable) {
            $mail = $n->toMail($notifiable);

            return $notifiable->routes['mail'] === 'max@example.com'
                && str_contains($mail->subject, 'lingua non disponibile')
                && str_contains(implode(' ', $mail->introLines), '(pl)');
        });

        // un'altra persona dalla Polonia lo stesso giorno: niente seconda email
        request()->headers->set('Accept-Language', 'pl');
        $this->assertSame('en', SiteTranslations::forNewSite());
        Notification::assertSentOnDemandTimes(AvvisoPrenotazioneNotification::class, 1);
    }

    public function test_se_il_browser_ha_anche_una_lingua_nostra_si_usa_quella_e_max_lo_sa_lo_stesso(): void
    {
        request()->headers->set('Accept-Language', 'pt-BR,pt;q=0.9,es;q=0.8');
        $this->assertSame('es', SiteTranslations::forNewSite());
        Notification::assertSentOnDemandTimes(AvvisoPrenotazioneNotification::class, 1);
    }

    public function test_un_anteprima_riscritta_in_un_altra_lingua_prende_la_nuova(): void
    {
        $this->crea('fr-FR,fr;q=0.9');

        $tenant = $this->crea('en-GB,en;q=0.9', ['riscrivi' => 1]);

        $this->assertSame('en', $tenant->generatedSite->answers['lingua']);
    }
}
