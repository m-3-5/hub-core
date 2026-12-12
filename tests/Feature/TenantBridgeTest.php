<?php

namespace Tests\Feature;

use App\Models\Promo;
use App\Models\Tenant;
use App\Models\User;
use App\Services\WordPressWebhookDispatcher;
use App\Support\TenantBridge;
use App\Support\TenantSiteSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Siti esterni di più clienti sullo stesso hub (Max, 11/12/2026):
 * ogni cliente ha la sua chiave del ponte e i suoi avvisi; i vecchi indirizzi globali restano solo di Beauty.
 */
class TenantBridgeTest extends TestCase
{
    use RefreshDatabase;

    private const GLOBAL = 'chiave-globale-beauty';

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.bridge_secret' => self::GLOBAL]);
    }

    private function tenant(string $slug): Tenant
    {
        return Tenant::create(['name' => ucfirst($slug), 'slug' => $slug, 'type' => 'azienda', 'plan' => 'demo']);
    }

    private function signedQuotes(string $slug, string $secret)
    {
        $ts = (string) time();

        return $this->call('GET', "/api/v1/$slug/quotes", [], [], [], [
            'HTTP_X_HUB_TIMESTAMP' => $ts,
            'HTTP_X_HUB_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.', $secret),
            'HTTP_ACCEPT' => 'application/json',
        ]);
    }

    private function bridgeLink(string $slug, string $wpUser, string $secret): string
    {
        $ts = time();

        return '/auth/wp-bridge?'.http_build_query([
            'tenant' => $slug, 'wp_user' => $wpUser, 'ts' => $ts,
            'sig' => hash_hmac('sha256', $slug.'|'.$wpUser.'|'.$ts, $secret),
        ]);
    }

    public function test_a_tenant_with_its_own_key_accepts_only_that_key(): void
    {
        $this->tenant('beauty-of-image');
        $dtech = $this->tenant('d-technology');
        $own = TenantBridge::set($dtech);

        $this->assertNotSame(self::GLOBAL, $own);
        $this->signedQuotes('d-technology', $own)->assertOk();
        $this->signedQuotes('d-technology', self::GLOBAL)->assertStatus(401);

        // La chiave di D-Technology non apre Beauty, che continua con la chiave globale.
        $this->signedQuotes('beauty-of-image', $own)->assertStatus(401);
        $this->signedQuotes('beauty-of-image', self::GLOBAL)->assertOk();
    }

    public function test_the_key_is_stored_encrypted(): void
    {
        $dtech = $this->tenant('d-technology');
        $own = TenantBridge::set($dtech, 'una-chiave-di-prova-abbastanza-lunga');

        $this->assertStringNotContainsString($own, json_encode($dtech->fresh()->settings));
        $this->assertSame($own, TenantBridge::ownSecret($dtech->fresh()));
    }

    public function test_owner_login_uses_the_tenant_key_and_never_opens_a_super_admin(): void
    {
        $dtech = $this->tenant('d-technology');
        $own = TenantBridge::set($dtech);
        $alex = User::factory()->create(['wp_username' => 'alex']);
        $dtech->users()->attach($alex->id, ['role' => 'admin']);
        User::factory()->create(['wp_username' => 'max', 'is_super_admin' => true]);

        $this->get($this->bridgeLink('d-technology', 'alex', self::GLOBAL))->assertForbidden();
        $this->get($this->bridgeLink('d-technology', 'alex', $own))->assertRedirect(route('app.home', $dtech));
        auth()->logout();

        $this->get($this->bridgeLink('d-technology', 'max', $own))->assertForbidden();
        $this->assertGuest();
    }

    public function test_the_command_creates_and_reports_the_key(): void
    {
        $dtech = $this->tenant('d-technology');

        $this->artisan('hub:bridge-secret', ['tenant' => 'd-technology'])->expectsOutputToContain('HUB_BRIDGE_SECRET (comune)')->assertSuccessful();
        $this->artisan('hub:bridge-secret', ['tenant' => 'd-technology', '--generate' => true])->assertSuccessful();
        $this->assertTrue(TenantBridge::hasOwnSecret($dtech->fresh()));
        $this->artisan('hub:bridge-secret', ['tenant' => 'd-technology'])->expectsOutputToContain('propria del tenant')->assertSuccessful();
    }

    public function test_promos_of_other_clients_never_reach_the_old_beauty_address(): void
    {
        config([
            'services.hub.webhook_url' => 'https://vecchio.beauty.example/wp-json/sync',
            'services.hub.services_webhook_url' => 'https://vecchio.beauty.example/wp-json/services',
            'services.hub.webhook_secret' => 'segreto-globale',
            'services.hub.global_webhook_tenants' => ['beauty-of-image'],
        ]);
        Http::fake(['*' => Http::response(['ok' => true])]);

        $beauty = $this->tenant('beauty-of-image');
        $dtech = $this->tenant('d-technology');
        foreach ([$beauty, $dtech] as $t) {
            $t->forceFill(['settings' => ['auto_site_sync' => true]])->save();
        }

        $dispatcher = app(WordPressWebhookDispatcher::class);
        $dispatcher->promosSync($dtech->fresh());
        $dispatcher->servicesSync($dtech->fresh());
        Http::assertNothingSent();

        // Indirizzo proprio ma senza segreto proprio: non si firma con il segreto di Beauty.
        TenantSiteSync::update($dtech->fresh(), ['url' => 'https://d-technology.example/api/hub-sync.php']);
        $dispatcher->promosSync($dtech->fresh());
        Http::assertNothingSent();

        TenantSiteSync::update($dtech->fresh(), ['secret' => 'segreto-dtech']);
        $dispatcher->promosSync($dtech->fresh());
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r->url() === 'https://d-technology.example/api/hub-sync.php'
            && $r->header('X-Hub-Signature')[0] === 'sha256='.hash_hmac('sha256', $r->body(), 'segreto-dtech'));

        // Beauty continua a ricevere al vecchio indirizzo.
        $dispatcher->promosSync($beauty->fresh());
        Http::assertSent(fn ($r) => $r->url() === 'https://vecchio.beauty.example/wp-json/sync');
    }

    public function test_site_sync_can_generate_the_signing_secret(): void
    {
        $dtech = $this->tenant('d-technology');

        $this->artisan('hub:site-sync', ['tenant' => 'd-technology', 'url' => 'https://d-technology.example/api/hub-sync.php', '--generate-secret' => true, '--auto' => true])
            ->expectsOutputToContain('Segreto di firma nuovo')
            ->expectsOutputToContain('Segreto: dedicato')
            ->assertSuccessful();

        $this->assertNotNull(TenantSiteSync::secret($dtech->fresh()));
        $this->assertTrue($dtech->fresh()->hasAutoSiteSync());
    }
}
