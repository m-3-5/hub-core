<?php

namespace Tests\Feature;

use App\Models\Promo;
use App\Models\Tenant;
use App\Models\TenantUsageEntry;
use App\Models\TraduzioneContenuto;
use App\Models\User;
use App\Support\PayPerUse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** «Traduci» (Max 16/12/2026): subito con l'IA 0,20 € dal credito, oppure gratis chiedendo a Max (la fa la notte). */
class TraduciContenutiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.hub_billing.pay_per_use.enabled' => true, 'services.gemini.api_key' => 'test-key', 'mail.leads_monitor_email' => 'max@example.com']);
        Cache::put('gemini.model_catalog', ['text_models' => ['gemini-test'], 'text_best' => 'gemini-test']);
        Notification::fake();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(
            ['title' => 'Bread at half price', 'description' => "Every Monday.\nOnly in the morning.", 'cta_label' => 'Call us'])]]]]]])]);
    }

    /** @return array{0: Tenant, 1: User, 2: Promo} */
    private function negozio(): array
    {
        $tenant = Tenant::create(['name' => 'Forno Lucano', 'slug' => 'forno-lucano', 'type' => 'azienda', 'plan' => 'demo', 'guest_verified_at' => now()]);
        $user = User::factory()->create();
        $user->tenants()->attach($tenant, ['role' => 'admin']);
        PayPerUse::topUp($tenant, 500, 'cash');
        $promo = Promo::create(['tenant_id' => $tenant->id, 'title' => 'Pane a metà prezzo', 'slug' => 'pane', 'description' => "Ogni lunedì.\nSolo la mattina.", 'cta_label' => 'Chiamaci', 'status' => 'published', 'published_at' => now(), 'always_active' => true]);

        return [$tenant->fresh(), $user, $promo];
    }

    public function test_traduci_subito_costa_20_centesimi_una_volta(): void
    {
        [$tenant, $user, $promo] = $this->negozio();
        $prima = PayPerUse::spendableCents($tenant);

        $this->actingAs($user)->get(route('admin.traduzioni.index', $tenant))->assertOk()
            ->assertSee('Pane a metà prezzo')->assertSee('0,20 €')->assertDontSee('+ IVA');

        $dati = ['tipo' => 'promo', 'oggetto' => (string) $promo->id, 'lingua' => 'en'];
        $this->from(route('admin.traduzioni.index', $tenant))->post(route('admin.traduzioni.traduci', $tenant), $dati)->assertSessionHas('success');

        $this->assertSame(20, $prima - PayPerUse::spendableCents($tenant->fresh()));
        $this->assertSame('trad_promo_en', TenantUsageEntry::where('item_type', 'like', 'trad_%')->value('item_type'));
        $riga = TraduzioneContenuto::first();
        $this->assertSame('fatta', $riga->stato);
        $this->assertSame("Every Monday.\nOnly in the morning.", $riga->campi['description']);

        // di nuovo: non si paga due volte
        $this->post(route('admin.traduzioni.traduci', $tenant), $dati);
        $this->assertSame(20, $prima - PayPerUse::spendableCents($tenant->fresh()));

        // il visitatore inglese vede la promo tradotta
        $this->withHeader('Accept-Language', 'en')->get(route('promo.show', [$tenant, $promo]).'?lingua=en')->assertOk()->assertSee('Bread at half price');
    }

    public function test_chiedi_a_max_e_gratis_e_la_fa_la_notte(): void
    {
        [$tenant, $user, $promo] = $this->negozio();
        $prima = PayPerUse::spendableCents($tenant);

        $this->actingAs($user)->from(route('admin.traduzioni.index', $tenant))
            ->post(route('admin.traduzioni.chiedi', $tenant), ['tipo' => 'promo', 'oggetto' => (string) $promo->id, 'lingua' => 'fr'])->assertSessionHas('success');
        $this->assertSame('richiesta', TraduzioneContenuto::value('stato'));
        Notification::assertSentOnDemand(\App\Notifications\AvvisoPrenotazioneNotification::class);
        $this->get(route('admin.traduzioni.index', $tenant))->assertSee('Chiesto a Max');

        $this->artisan('traduzioni:richieste')->assertSuccessful();
        $this->assertSame('fatta', TraduzioneContenuto::value('stato'));
        $this->assertSame($prima, PayPerUse::spendableCents($tenant->fresh()));
        $this->assertSame(0, TenantUsageEntry::where('item_type', 'like', 'trad_%')->count());

        // il titolare cambia la promo: la notte dopo si ritraduce, gratis
        $vecchio = TraduzioneContenuto::value('hash');
        $promo->update(['title' => 'Pane e focaccia a metà prezzo']);
        $this->artisan('traduzioni:richieste')->expectsOutputToContain('Ritradotte perché cambiate: 1')->assertSuccessful();
        $this->assertNotSame($vecchio, TraduzioneContenuto::value('hash'));
        $this->assertSame(0, TenantUsageEntry::where('item_type', 'like', 'trad_%')->count());
    }

    public function test_non_si_traduce_nella_lingua_dei_testi_ne_contenuti_di_altri(): void
    {
        [$tenant, $user, $promo] = $this->negozio();
        $altro = Tenant::create(['name' => 'Altro', 'slug' => 'altro', 'type' => 'azienda', 'plan' => 'demo']);
        $suo = Promo::create(['tenant_id' => $altro->id, 'title' => 'Sua', 'slug' => 'sua', 'status' => 'published']);

        $this->actingAs($user)->post(route('admin.traduzioni.traduci', $tenant), ['tipo' => 'promo', 'oggetto' => (string) $promo->id, 'lingua' => 'it'])->assertSessionHasErrors('lingua');
        $this->post(route('admin.traduzioni.traduci', $tenant), ['tipo' => 'promo', 'oggetto' => (string) $suo->id, 'lingua' => 'en'])->assertSessionHasErrors('tipo');
        $this->assertSame(0, TraduzioneContenuto::count());
    }
}
