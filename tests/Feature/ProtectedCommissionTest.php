<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use M35\HubPayments\Support\SellerTerms;
use M35\HubPayments\Support\TenantCommission;
use Tests\TestCase;

/** Trattenuta di Hub Core sui pagamenti protetti (Max, 08/12/2026): 3% + 0,30 €, solo con le condizioni nuove accettate. */
class ProtectedCommissionTest extends TestCase
{
    use RefreshDatabase;

    private function seller(?string $version, array $settings = []): Tenant
    {
        return Tenant::create(['name' => 'Negozio', 'slug' => 'negozio-'.uniqid(), 'type' => 'azienda', 'plan' => 'demo', 'settings' => array_filter([
            'seller_terms' => $version ? ['version' => $version, 'accepted_at' => now()->toIso8601String()] : null,
            ...$settings,
        ])]);
    }

    public function test_protected_sales_keep_three_percent_plus_thirty_cents(): void
    {
        $tenant = $this->seller(SellerTerms::VERSION);

        $this->assertSame(180, TenantCommission::compute($tenant, TenantCommission::CHANNEL, 5000, protected: true));
        // Mai più dell'importo.
        $this->assertSame(20, TenantCommission::compute($tenant, TenantCommission::CHANNEL, 20, protected: true));
        // Vendita diretta (conto Stripe del venditore): niente trattenuta.
        $this->assertSame(0, TenantCommission::compute($tenant, TenantCommission::CHANNEL, 5000));
        $this->assertSame('3% + 0,30 €', TenantCommission::protectedRateLabel());
    }

    public function test_who_accepted_the_old_terms_still_sells_without_the_new_commission(): void
    {
        $tenant = $this->seller(SellerTerms::STILL_VALID[0]);

        $this->assertTrue(SellerTerms::accepted($tenant));
        $this->assertFalse(SellerTerms::acceptedCurrent($tenant));
        $this->assertSame(0, TenantCommission::compute($tenant, TenantCommission::CHANNEL, 5000, protected: true));
    }

    public function test_a_commission_set_by_max_wins(): void
    {
        $tenant = $this->seller(SellerTerms::VERSION, ['commission' => ['percent' => 0, 'fixed_cents' => 0]]);

        $this->assertSame(0, TenantCommission::compute($tenant, TenantCommission::CHANNEL, 5000, protected: true));
    }

    public function test_the_economic_terms_show_the_commission(): void
    {
        $this->get(route('terms.economic'))->assertOk()->assertSee('3% + 0,30 €')->assertSee('1,80 €')->assertSee('Vendita diretta sul tuo conto Stripe');
    }
}
