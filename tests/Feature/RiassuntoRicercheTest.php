<?php

namespace Tests\Feature;

use App\Models\RichiestaRicerca;
use App\Notifications\RiassuntoRicercheMaxNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RiassuntoRicercheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.leads_monitor_email' => 'max@example.com', 'hub.ricerca.avvisa_max' => true]);
        Notification::fake();
    }

    private function ricerca(string $testo, string $comune, int $trovati, ?string $email = null): RichiestaRicerca
    {
        return RichiestaRicerca::create(['testo' => $testo, 'comune' => $comune, 'email' => $email, 'origine' => 'piramide35',
            'lingua' => 'it', 'trovati' => $trovati, 'stato' => $trovati ? 'trovata' : 'aperta']);
    }

    public function test_una_sola_email_con_le_ricerche_del_giorno_senza_le_prove_di_max(): void
    {
        $this->ricerca('elettricista', 'Senise', 0);
        $this->ricerca('Elettricista', 'senise', 0);
        $this->ricerca('pane', 'Senise', 2);
        $this->ricerca('prova di Max', 'Senise', 0, 'MAX@example.com');
        $vecchia = $this->ricerca('idraulico', 'Matera', 0);
        $vecchia->forceFill(['created_at' => now()->subDays(2)])->save();

        $this->artisan('ricerca:riassunto')->assertSuccessful();

        Notification::assertSentOnDemandTimes(RiassuntoRicercheMaxNotification::class, 1);
        Notification::assertSentTo(new AnonymousNotifiable, RiassuntoRicercheMaxNotification::class, function ($n, $canali, $chi) {
            $mail = $n->toMail($chi);
            $testo = implode("\n", $mail->introLines);

            return $chi->routes['mail'] === 'max@example.com'
                && $mail->subject === 'Ricerche di oggi: 3 (1 trovate, 2 no)'
                && str_contains($testo, '«elettricista» · Senise (×2)')
                && ! str_contains($testo, 'prova di Max')
                && ! str_contains($testo, 'idraulico');
        });
    }

    public function test_niente_ricerche_niente_email(): void
    {
        $this->artisan('ricerca:riassunto')->assertSuccessful();
        Notification::assertNothingSent();
    }

    public function test_la_ricerca_non_manda_piu_un_email_a_max(): void
    {
        \App\Http\Controllers\Api\RicercaLocaleController::avvisaMax($this->ricerca('pane', 'Senise', 1), 'trovata', ['Forno']);
        Notification::assertNothingSent();

        config(['hub.ricerca.avvisa_max_subito' => true]);
        \App\Http\Controllers\Api\RicercaLocaleController::avvisaMax($this->ricerca('pane', 'Senise', 1), 'trovata', ['Forno']);
        Notification::assertSentOnDemandTimes(\App\Notifications\RichiestaRicercaMaxNotification::class, 1);
    }

    public function test_annunci_da_controllare_e_segnalazioni_vanno_nel_riassunto_non_subito(): void
    {
        [$t] = \App\Http\Controllers\RegistrationController::createAccount('privato', 'Luca', 'Luca', 'luca@example.com', null, null, 'test');
        \App\Models\ClassifiedAd::create(['tenant_id' => $t->id, 'slug' => 'bici', 'category' => 'altro', 'title' => 'Bici da corsa', 'zone' => 'Senise', 'description' => 'Come nuova', 'status' => 'review']);
        \App\Models\ContentReport::create(['kind' => 'annuncio', 'item_id' => 1, 'title' => 'Truffa', 'url' => 'https://x.test', 'reason' => 'spam']);

        $this->artisan('ricerca:riassunto')->assertSuccessful();
        Notification::assertSentTo(new AnonymousNotifiable, RiassuntoRicercheMaxNotification::class, function ($n, $canali, $chi) {
            $testo = implode("\n", $n->toMail($chi)->introLines);

            return str_contains($testo, 'Annunci da controllare') && str_contains($testo, '«Bici da corsa» · Senise') && str_contains($testo, '«Truffa»');
        });
    }
}
