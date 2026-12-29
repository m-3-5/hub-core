<?php

namespace Tests\Feature;

use App\Models\AttivitaTrovata;
use App\Models\Tenant;
use App\Support\Misure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use M35\HubSitebuilder\Models\GeneratedSite;
use Tests\TestCase;

/** Banner dei cookie e conversioni di Google Ads / Facebook (Max 29/12/2026): niente prima di «Accetta». */
class BannerCookieTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.schede_pubbliche.comuni' => ['Senise'], 'mail.leads_monitor_email' => 'max@example.com']);
        Notification::fake();
        Http::fake(['*' => Http::response('ok')]);
    }

    private function codici(): void
    {
        config(['hub.misure.google_ads_id' => 'AW-123456789', 'hub.misure.meta_pixel_id' => '1234567890123',
            'hub.misure.google_ads_etichette' => ['iscrizione' => 'AbC-iscr1', 'sito_online' => 'AbC-sito1', 'scheda_chiesta' => 'AbC-sch1']]);
    }

    public function test_senza_codici_niente_banner_e_la_privacy_dice_solo_cookie_tecnici(): void
    {
        $this->get('/')->assertOk()->assertDontSee('consenso-cookie')->assertDontSee('googletagmanager');
        $this->get(route('privacy'))->assertOk()->assertSee('solo cookie tecnici', false)->assertDontSee('Google Ads');
    }

    public function test_con_i_codici_il_banner_c_e_ma_google_si_carica_solo_dopo_accetta(): void
    {
        $this->codici();
        $html = $this->get('/')->assertOk()->assertSee('id="consenso-cookie"', false)->assertSee('Rifiuta')->assertSee('Accetta')->getContent();
        // Il codice di Google è solo dentro la funzione che parte con «Accetta»: nessun <script src> di Google nella pagina.
        $this->assertDoesNotMatchRegularExpression('~<script[^>]+src=["\']https://www\.googletagmanager~', $html);
        $this->assertStringContainsString('"AW-123456789"', $html);

        $this->get('/?lingua=en')->assertSee('Reject')->assertSee('Accept');
        $this->get(route('privacy'))->assertSee('Google Ads')->assertSee('Pixel di Facebook')->assertSee('Cambia le scelte sui cookie');

        // Mai sui siti dei clienti.
        $t = Tenant::create(['name' => 'Bar Prova', 'slug' => 'bar-prova', 'type' => 'azienda', 'plan' => 'demo', 'guest_verified_at' => now()]);
        GeneratedSite::create(['tenant_id' => $t->id, 'status' => 'published', 'published_at' => now(), 'answers' => ['tagline' => 'Il caffè buono', 'services' => ['Caffè']]]);
        $this->get(route('site.public.show', $t))->assertOk()->assertDontSee('consenso-cookie');
    }

    public function test_la_scheda_chiesta_diventa_una_conversione_alla_pagina_dopo_senza_dati_personali(): void
    {
        $this->codici();
        $scheda = AttivitaTrovata::registra(['nome' => 'Ricambi Prova', 'categoria' => 'Ricambi', 'telefono' => '0973 000000'], 'Senise', 'segnalata');
        $this->post(route('schede.prendi', $scheda->id), ['nome' => 'Mario Messuti', 'telefono' => '340 111 2222', 'consenso' => '1'])->assertRedirect();

        $html = $this->get(route('schede.richiesta', $scheda->id))->assertOk()->getContent();
        $this->assertStringContainsString('"AW-123456789\/AbC-sch1"', $html);
        $this->assertStringNotContainsString('340 111 2222', substr($html, strpos($html, 'id="consenso-cookie"')));
        // Una volta sola.
        $this->assertStringNotContainsString('AbC-sch1', $this->get(route('schede.richiesta', $scheda->id))->getContent());

        $this->assertNull(Misure::invioGoogle('altro'));
        config(['hub.misure.google_ads_id' => 'AW-<script>']);
        $this->assertNull(Misure::googleAdsId());
    }
}
