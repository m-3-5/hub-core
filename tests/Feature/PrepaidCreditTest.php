<?php

namespace Tests\Feature;

use App\Models\Promo;
use App\Models\Tenant;
use App\Models\TenantUsageEntry;
use App\Models\User;
use App\Notifications\CreditOverdraftNotification;
use App\Notifications\UsageReceiptNotification;
use App\Support\PayPerUse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Credito prepagato: 15 € in regalo la prima volta, tutto a 1 € si scala da lì; poi ricarica (min 5 €),
 * carta salvata o fido fino a 5 € senza fermarsi. Ricevuta nell'app (campanella) a ogni acquisto e ricarica; la sera una sola email.
 */
class PrepaidCreditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.hub_billing.pay_per_use.enabled' => true, 'services.hub_billing.secret_key' => 'sk_test_hub',
            'services.hub_billing.pay_per_use.welcome_credit_cents' => 1500,
            'services.hub_billing.pay_per_use.overdraft_cents' => 500,
            'services.hub_billing.pay_per_use.topup_min_cents' => 500,
            'mail.leads_monitor_email' => 'max@example.com',
        ]);
        Notification::fake();
    }

    /** @return array{0: Tenant, 1: User} */
    private function business(): array
    {
        $tenant = Tenant::create(['name' => 'Ferramenta Rossi', 'slug' => 'ferramenta-rossi', 'type' => 'azienda', 'plan' => 'demo', 'guest_verified_at' => now()]);
        $user = User::factory()->create(['email' => 'rossi@example.com']);
        $user->tenants()->attach($tenant, ['role' => 'admin']);

        return [$tenant->fresh(), $user];
    }

    private function publish(Tenant $tenant, User $user, string $title)
    {
        $promo = $tenant->promos()->create(['title' => $title, 'slug' => \Illuminate\Support\Str::slug($title).'-'.uniqid(), 'status' => 'draft']);

        $this->actingAs($user)->post(route('admin.promos.publish', [$tenant, $promo]));

        return $promo->fresh();
    }

    public function test_everyone_gets_15_euro_once_and_publishing_uses_it_with_a_receipt_to_client_and_max(): void
    {
        [$tenant, $user] = $this->business();

        $this->assertSame(1500, PayPerUse::creditCents($tenant));
        $this->assertSame(1500, PayPerUse::creditCents($tenant->fresh())); // una volta sola

        $promo = $this->publish($tenant, $user, 'Sconto trapani');

        $this->assertSame('published', $promo->status);
        $this->assertSame(1400, PayPerUse::creditCents($tenant->fresh()));
        $this->assertSame(0, PayPerUse::pendingCents($tenant)); // niente da addebitare sulla carta
        $this->assertSame('credit', TenantUsageEntry::where('reason', 'use')->sole()->status);

        // Max 21/12/2026: la ricevuta resta nell'app (campanella), niente email una per una né copia a Max
        Notification::assertSentTo($user, UsageReceiptNotification::class, function ($n, $canali) use ($user) {
            $dati = $n->toArray($user);

            return $canali === ['database'] && str_starts_with($dati['numero'], now()->format('Y').'/') && $dati['credito_cents'] === 1400;
        });
        Notification::assertNotSentTo(new AnonymousNotifiable, UsageReceiptNotification::class);

        $this->get(route('admin.credit.show', $tenant))->assertOk()->assertSee('+ 15 €')->assertSee('− 1 €')->assertDontSee('(carta)');
    }

    public function test_when_credit_ends_work_goes_on_with_the_overdraft_and_both_are_told(): void
    {
        [$tenant, $user] = $this->business();
        $settings = $tenant->settings ?? [];
        $settings['ppu_credit'] = ['cents' => 100, 'welcome_at' => now()->toIso8601String()];
        $tenant->forceFill(['settings' => $settings])->save();

        $this->assertSame('published', $this->publish($tenant, $user, 'Prima')->status);   // ultimo euro di credito
        $this->assertSame('published', $this->publish($tenant, $user, 'Seconda')->status); // fido
        Notification::assertSentTo($user, CreditOverdraftNotification::class, fn ($n, $canali) => $canali === ['database']);
        Notification::assertNotSentTo(new AnonymousNotifiable, CreditOverdraftNotification::class);
        $this->assertSame(-100, PayPerUse::creditCents($tenant->fresh()));

        // Fino a -5 €: poi si chiede la ricarica.
        foreach (range(1, 4) as $i) {
            $this->publish($tenant, $user, 'Altra '.$i);
        }
        $this->assertSame(-480, PayPerUse::creditCents($tenant->fresh())); // dal 6° del mese 0,80 €
        $this->assertSame('draft', $this->publish($tenant, $user, 'Troppe')->status);

        $this->get(route('admin.credit.show', $tenant))->assertOk()->assertSee('stai usando il fido')->assertSee('Ricarica il credito');
    }

    public function test_top_up_with_card_settles_the_overdraft_and_counts_once(): void
    {
        [$tenant, $user] = $this->business();
        $settings = $tenant->settings ?? [];
        $settings['ppu_credit'] = ['cents' => -300, 'welcome_at' => now()->toIso8601String()];
        $tenant->forceFill(['settings' => $settings])->save();
        TenantUsageEntry::create(['tenant_id' => $tenant->id, 'amount_cents' => 100, 'reason' => 'use', 'status' => 'owed', 'item_type' => 'promo', 'item_id' => 1, 'description' => 'Promo «x»']);

        Http::fake(['api.stripe.com/v1/checkout/sessions/cs_1*' => Http::response([
            'id' => 'cs_1', 'mode' => 'payment', 'payment_status' => 'paid', 'amount_total' => 1000, 'metadata' => ['tenant_id' => (string) $tenant->id, 'ppu_topup' => '1'],
        ])]);

        $this->actingAs($user)->get(route('admin.credit.topup.return', [$tenant, 'session_id' => 'cs_1']))->assertRedirect(route('admin.credit.show', $tenant));
        $this->get(route('admin.credit.topup.return', [$tenant, 'session_id' => 'cs_1'])); // ritorno ripetuto (o webhook): non conta due volte

        $this->assertSame(700, PayPerUse::creditCents($tenant->fresh()));
        $this->assertSame(1, TenantUsageEntry::where('reason', 'topup')->count());
        $this->assertSame(0, TenantUsageEntry::where('status', 'owed')->count());
        Notification::assertSentTo($user, UsageReceiptNotification::class);
    }

    public function test_with_the_card_switched_off_only_credit_pays_even_if_a_card_was_saved(): void
    {
        config(['services.hub_billing.pay_per_use.card_enabled' => false, 'services.hub_billing.pay_per_use.overdraft_cents' => 0]);
        [$tenant, $user] = $this->business();
        $settings = $tenant->settings ?? [];
        $settings['ppu_credit'] = ['cents' => 0, 'welcome_at' => now()->toIso8601String()];
        $settings['ppu_card'] = ['payment_method' => 'pm_1', 'last4' => '4242'];
        $tenant->forceFill(['settings' => $settings, 'stripe_customer_id' => 'cus_1'])->save();

        $this->assertFalse(PayPerUse::hasCard($tenant->fresh()));
        $this->assertSame('draft', $this->publish($tenant, $user, 'Senza credito')->status);
        $this->assertSame(0, PayPerUse::pendingCents($tenant));

        $this->get(route('admin.credit.show', $tenant))->assertOk()->assertDontSee('Salva la carta')->assertSee('Ricarica il credito');
        $this->post(route('admin.credit.checkout', $tenant))->assertSessionHasErrors('credit');
    }

    public function test_overdraft_cannot_unlock_game_credit(): void
    {
        config(['services.hub_billing.pay_per_use.card_enabled' => false, 'services.hub_billing.pay_per_use.welcome_credit_cents' => 0]);
        [$tenant] = $this->business();
        PayPerUse::addVoucher($tenant, 500, 'A');
        PayPerUse::addVoucher($tenant, 300, 'B');
        $ok = collect(range(1, 10))->filter(fn ($i) => PayPerUse::charge($tenant->fresh(), 'promo', $i, 'x'))->count();
        $this->assertSame(3, $ok); // fido acceso (5 €), ma non sblocca i giochi
        PayPerUse::topUp($tenant->fresh(), 500, 'bonifico', 'm');
        $this->assertTrue(PayPerUse::canPay($tenant->fresh()));
    }

    public function test_welcome_gift_and_overdraft_once_per_owner(): void
    {
        [$first, $user] = $this->business();
        $this->assertSame(1500, PayPerUse::creditCents($first));
        $make = fn (string $slug, array $x = []) => Tenant::create($x + ['name' => $slug, 'slug' => $slug, 'type' => 'azienda', 'plan' => 'demo', 'guest_verified_at' => now()]);

        $second = $make('seconda');
        $second->users()->attach($user, ['role' => 'admin']);
        $this->assertSame(0, PayPerUse::creditCents($second->fresh()));
        $this->assertFalse(PayPerUse::canPay($second->fresh())); // nemmeno il fido

        $first->update(['phone' => '333 1234567']);
        $this->assertSame(0, PayPerUse::creditCents($make('terza', ['phone' => '+39 3331234567'])));
        $this->assertSame(1500, PayPerUse::creditCents($make('altra', ['phone' => '333 7654321'])));

        $admin = User::factory()->create(['is_super_admin' => true]);
        foreach (['c1', 'c2'] as $slug) { // clienti creati da Max: il regalo spetta a tutti
            $t = $make($slug);
            $t->users()->attach($admin, ['role' => 'admin']);
            $this->assertSame(1500, PayPerUse::creditCents($t->fresh()));
        }
        $guest = $make('ospite', ['guest_verified_at' => null]);
        $this->assertSame(0, PayPerUse::creditCents($guest));
        $guest->update(['guest_verified_at' => now()]);
        $this->assertSame(1500, PayPerUse::creditCents($guest->fresh()));
    }

    public function test_game_credit_is_spendable_up_to_three_euro_until_a_real_top_up(): void
    {
        config(['services.hub_billing.pay_per_use.card_enabled' => false, 'services.hub_billing.pay_per_use.overdraft_cents' => 0, 'services.hub_billing.pay_per_use.game_free_cents' => 300]);
        [$tenant, $user] = $this->business();
        $settings = $tenant->settings ?? [];
        $settings['ppu_credit'] = ['cents' => 0, 'welcome_at' => now()->toIso8601String()];
        $tenant->forceFill(['settings' => $settings])->save();

        PayPerUse::addVoucher($tenant, 500, 'M35G-A');
        PayPerUse::addVoucher($tenant, 300, 'M35G-B');

        $this->assertSame(800, PayPerUse::creditCents($tenant->fresh()));
        $this->assertSame(500, PayPerUse::gameLockedCents($tenant));
        $this->assertSame(300, PayPerUse::spendableCents($tenant->fresh()));

        foreach (['Uno', 'Due', 'Tre'] as $title) {
            $this->assertSame('published', $this->publish($tenant, $user, $title)->status);
        }
        $this->assertSame('draft', $this->publish($tenant, $user, 'Quattro')->status); // il resto è bloccato
        $this->get(route('admin.credit.show', $tenant))->assertSee('si sblocca con una ricarica');

        // un «regalo» segnato da Max non sblocca; una ricarica vera da 5 € sì
        PayPerUse::topUp($tenant, 500, 'regalo', 'manual-1');
        $this->assertSame(500, PayPerUse::gameLockedCents($tenant));
        PayPerUse::topUp($tenant, 500, 'bonifico', 'manual-2');
        $this->assertSame(0, PayPerUse::gameLockedCents($tenant));
        $this->assertSame(1500, PayPerUse::spendableCents($tenant->fresh()));
    }

    public function test_top_up_minimum_is_five_euro_and_only_staff_marks_bank_transfers(): void
    {
        [$tenant, $user] = $this->business();

        $this->actingAs($user)->post(route('admin.credit.topup', $tenant), ['amount' => 3])->assertSessionHasErrors('amount');
        $this->post(route('admin.credit.manual', $tenant), ['amount' => 20, 'method' => 'bonifico'])->assertForbidden();

        $admin = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($admin)->post(route('admin.credit.manual', $tenant), ['amount' => 20, 'method' => 'bonifico'])->assertRedirect();
        $this->assertSame(3500, PayPerUse::creditCents($tenant->fresh()));
    }
}
