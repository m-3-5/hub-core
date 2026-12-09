<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Support\AndroidApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Regola di Google Play: nell'app Android (?app=android) niente ricariche, pacchetti o abbonamenti con la carta; sul sito resta tutto. */
class AndroidAppPaymentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.hub_billing.pay_per_use.enabled' => true, 'services.hub_billing.secret_key' => 'sk_test_hub',
            'services.hub_billing.pay_per_use.topup_min_cents' => 500,
        ]);
        Notification::fake();
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_1'])]);
    }

    /** @return array{0: Tenant, 1: User} */
    private function business(): array
    {
        $tenant = Tenant::create(['name' => 'Ferramenta Rossi', 'slug' => 'ferramenta-rossi', 'type' => 'azienda', 'plan' => 'demo', 'guest_verified_at' => now()]);
        $user = User::factory()->create(['email' => 'rossi@example.com']);
        $user->tenants()->attach($tenant, ['role' => 'admin']);

        return [$tenant->fresh(), $user];
    }

    public function test_on_the_website_top_up_buttons_show_and_lead_to_stripe(): void
    {
        [$tenant, $user] = $this->business();

        $this->actingAs($user)->get(route('admin.credit.show', $tenant))->assertOk()
            ->assertSee(route('admin.credit.topup', $tenant))
            ->assertDontSee('inm35_app=; Max-Age=0', false);

        $this->actingAs($user)->post(route('admin.credit.topup', $tenant), ['amount' => 10])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_1');
    }

    public function test_in_the_android_app_top_ups_and_packages_are_hidden_and_blocked(): void
    {
        [$tenant, $user] = $this->business();

        $this->actingAs($user)->get(route('admin.credit.show', [$tenant, 'app' => 'android']))->assertOk()
            ->assertCookie(AndroidApp::COOKIE, AndroidApp::VALUE, false)
            ->assertDontSee(route('admin.credit.topup', $tenant))
            ->assertDontSee(route('admin.credit.premium', $tenant))
            ->assertDontSee(route('admin.credit.checkout', $tenant))
            ->assertSee('inm35_app=; Max-Age=0', false);

        // anche se qualcuno manda il modulo, non si arriva a Stripe
        $this->withUnencryptedCookie(AndroidApp::COOKIE, AndroidApp::VALUE)
            ->actingAs($user)->post(route('admin.credit.topup', $tenant), ['amount' => 10])
            ->assertOk()->assertSee('Non disponibile nell\'app');

        $this->withUnencryptedCookie(AndroidApp::COOKIE, AndroidApp::VALUE)
            ->actingAs($user)->post(route('admin.credit.checkout', $tenant))
            ->assertOk()->assertSee('Non disponibile nell\'app');
    }
}
