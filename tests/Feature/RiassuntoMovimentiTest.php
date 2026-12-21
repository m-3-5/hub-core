<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\TenantUsageEntry;
use App\Models\User;
use App\Notifications\RiassuntoMovimentiMaxNotification;
use App\Notifications\RiassuntoMovimentiNotification;
use App\Notifications\UsageReceiptNotification;
use App\Support\CreditNotices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Max 21/12/2026: ricevute nell'app (campanella), la sera una sola email per cliente e una per Max. */
class RiassuntoMovimentiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.leads_monitor_email' => 'max@example.com', 'app.timezone' => 'Europe/Rome']);
    }

    /** @return array{0: Tenant, 1: User} */
    private function attivita(string $nome, string $email): array
    {
        $tenant = Tenant::create(['name' => $nome, 'slug' => \Illuminate\Support\Str::slug($nome), 'type' => 'azienda', 'plan' => 'demo', 'guest_verified_at' => now()]);
        $user = User::factory()->create(['email' => $email]);
        $user->tenants()->attach($tenant, ['role' => 'admin']);

        return [$tenant->fresh(), $user];
    }

    private function movimento(Tenant $tenant, string $quando, string $descrizione, string $reason = 'use', string $status = 'credit', int $cents = 100): TenantUsageEntry
    {
        $e = TenantUsageEntry::create(['tenant_id' => $tenant->id, 'amount_cents' => $cents, 'reason' => $reason, 'status' => $status, 'description' => $descrizione]);
        $e->forceFill(['created_at' => Carbon::parse($quando, 'Europe/Rome')->utc()])->save();

        return $e;
    }

    public function test_la_sera_una_sola_email_a_chi_ha_avuto_movimenti_e_una_a_max(): void
    {
        Notification::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-21 20:30', 'Europe/Rome'));
        [$rossi, $utenteRossi] = $this->attivita('Ferramenta Rossi', 'rossi@example.com');
        [$bianchi, $utenteBianchi] = $this->attivita('Bar Bianchi', 'bianchi@example.com');

        $this->movimento($rossi, '2026-12-21 09:10', 'Promo «Sconto trapani»');
        $this->movimento($rossi, '2026-12-21 18:00', 'Ricarica del credito (carta)', 'topup', 'credit', 1000);
        $this->movimento($rossi, '2026-12-20 20:00', 'Ieri, prima delle 20:30'); // già nel riassunto di ieri

        $this->artisan('hub:riassunto-movimenti')->assertSuccessful();

        Notification::assertSentToTimes($utenteRossi, RiassuntoMovimentiNotification::class, 1);
        Notification::assertSentTo($utenteRossi, RiassuntoMovimentiNotification::class, function ($n) use ($utenteRossi) {
            $testo = implode("\n", $n->toMail($utenteRossi)->introLines);

            return str_contains($testo, '2 movimenti') && str_contains($testo, 'Sconto trapani') && str_contains($testo, '+ 10 €')
                && ! str_contains($testo, 'Ieri, prima');
        });
        Notification::assertNotSentTo($utenteBianchi, RiassuntoMovimentiNotification::class); // niente movimenti = niente email
        Notification::assertSentTo(new AnonymousNotifiable, RiassuntoMovimentiMaxNotification::class,
            fn ($n, $c, $a) => $a->routes['mail'] === 'max@example.com' && str_contains(implode("\n", $n->toMail($a)->introLines), 'Ferramenta Rossi'));
        Carbon::setTestNow();
    }

    public function test_senza_movimenti_non_parte_nessuna_email(): void
    {
        Notification::fake();
        $this->attivita('Bar Bianchi', 'bianchi@example.com');

        $this->artisan('hub:riassunto-movimenti')->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_la_ricevuta_finisce_nella_campanella_e_si_legge_nella_pagina_avvisi(): void
    {
        [$rossi, $utente] = $this->attivita('Ferramenta Rossi', 'rossi@example.com');
        $voce = $this->movimento($rossi, 'now', 'Promo «Sconto trapani»');

        CreditNotices::receipt($rossi, $voce);

        $this->assertSame(1, $utente->unreadNotifications()->count());
        $this->assertSame(UsageReceiptNotification::class, $utente->notifications()->first()->type);

        $this->actingAs($utente)->get(route('app.home', $rossi))->assertOk()->assertSee('hub-bell__n', false);
        $this->get(route('admin.notifiche'))->assertOk()->assertSee('Sconto trapani')->assertSee(UsageReceiptNotification::number($voce));
        $this->assertSame(0, $utente->fresh()->unreadNotifications()->count()); // aperta = letta
    }
}
