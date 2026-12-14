<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SitoNoiClienteNotification;
use App\Notifications\SitoNoiPagatoNotification;
use App\Support\Magazzino;
use App\Support\PayPerUse;
use App\Support\SitoFattoDaNoi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Sito fatto da noi (Max 14/12/2026): 50 € + IVA, 50 € di credito in regalo, 3 mesi tutto gratis, rinnovo annuale. */
class SitoFattoDaNoiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.hub_billing.pay_per_use.enabled' => true, 'mail.leads_monitor_email' => 'max@example.com']);
        Notification::fake();
    }

    /** @return array{0: Tenant, 1: User} */
    private function business(): array
    {
        $tenant = Tenant::create(['name' => 'Pizzeria Sole', 'slug' => 'pizzeria-sole', 'type' => 'azienda', 'plan' => 'demo', 'guest_verified_at' => now()]);
        $user = User::factory()->create();
        $user->tenants()->attach($tenant, ['role' => 'admin']);

        return [$tenant->fresh(), $user];
    }

    public function test_la_pagina_spiega_prezzo_regalo_e_mesi_gratis(): void
    {
        [$tenant, $user] = $this->business();

        $this->actingAs($user)->get(route('admin.sito-noi.show', $tenant))->assertOk()
            ->assertSee('Il tuo sito lo facciamo noi')->assertSee('50 € + IVA')
            ->assertSee('50 € di credito in regalo')->assertSee('3 mesi tutto gratis')
            ->assertSee('Paga 61 €')->assertSee('Klarna');
        $this->actingAs($user)->get(route('admin.credit.show', $tenant))->assertOk()
            ->assertSee(route('admin.sito-noi.show', $tenant), false);
        $this->get(route('pricing.show'))->assertOk()->assertSee('E se il sito me lo fate voi?');
    }

    public function test_primo_pagamento_regalo_tre_mesi_gratis_e_rinnovo_senza_regalo(): void
    {
        [$tenant, $user] = $this->business();
        $this->assertFalse(PayPerUse::exempt($tenant));

        $this->assertTrue(SitoFattoDaNoi::registra($tenant, 6100, 'cs_1'));
        $this->assertFalse(SitoFattoDaNoi::registra($tenant->fresh(), 6100, 'cs_1')); // stesso pagamento due volte (ritorno + webhook)

        $tenant = $tenant->fresh();
        $this->assertSame(5000, PayPerUse::creditCents($tenant));
        $this->assertSame(0, PayPerUse::rechargedCents($tenant)); // il regalo non conta per i pacchetti
        $this->assertTrue(SitoFattoDaNoi::gratis($tenant));
        $this->assertTrue(PayPerUse::exempt($tenant));
        $this->assertFalse(Magazzino::aPagamento($tenant)); // anche il magazzino gratis
        $this->assertTrue(SitoFattoDaNoi::scade($tenant)->isSameDay(now()->addYear()));
        Notification::assertSentTo(new AnonymousNotifiable, SitoNoiPagatoNotification::class);
        Notification::assertSentTo($user, SitoNoiClienteNotification::class);

        // Dopo 3 mesi: servizi a pagamento, il sito resta preso
        $this->travel(3)->months();
        $this->travel(1)->days();
        $this->assertFalse(SitoFattoDaNoi::gratis($tenant->fresh()));
        $this->assertFalse(PayPerUse::exempt($tenant->fresh()));
        $this->assertTrue(SitoFattoDaNoi::preso($tenant->fresh()));

        // Rinnovo: un anno in più dalla scadenza, nessun nuovo regalo
        $scade = SitoFattoDaNoi::scade($tenant->fresh());
        $this->assertTrue(SitoFattoDaNoi::registra($tenant->fresh(), 6100, 'cs_2'));
        $this->assertTrue(SitoFattoDaNoi::scade($tenant->fresh())->isSameDay($scade->copy()->addYear()));
        $this->assertSame(5000, PayPerUse::creditCents($tenant->fresh()));
    }

    public function test_avvisi_di_rinnovo_una_volta_sola(): void
    {
        [$tenant, $user] = $this->business();
        SitoFattoDaNoi::registra($tenant, 6100, 'cs_1');
        Notification::fake();

        $this->travel(340)->days();
        $this->artisan('hub:sito-noi-rinnovi')->assertSuccessful();
        $this->artisan('hub:sito-noi-rinnovi')->assertSuccessful();
        Notification::assertSentToTimes($user, SitoNoiClienteNotification::class, 1);

        $this->travel(30)->days();
        $this->artisan('hub:sito-noi-rinnovi')->assertSuccessful();
        Notification::assertSentToTimes($user, SitoNoiClienteNotification::class, 2);
        Notification::assertSentTo(new AnonymousNotifiable, SitoNoiClienteNotification::class); // a Max: scaduto
        $this->actingAs($user)->get(route('admin.sito-noi.show', $tenant))->assertSee('Rinnova: 61 €');
    }

    public function test_senza_stripe_chiede_il_bonifico_e_max_segna_a_mano(): void
    {
        [$tenant, $user] = $this->business();
        config(['services.hub_billing.secret_key' => null]);

        $this->actingAs($user)->from(route('admin.sito-noi.show', $tenant))->post(route('admin.sito-noi.checkout', $tenant))
            ->assertSessionHasErrors('sito');
        $this->actingAs($user)->post(route('admin.sito-noi.manual', $tenant), ['method' => 'bonifico'])->assertForbidden();

        $max = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($max)->post(route('admin.sito-noi.manual', $tenant), ['method' => 'bonifico'])->assertRedirect();
        $this->assertTrue(SitoFattoDaNoi::preso($tenant->fresh()));
    }
}
