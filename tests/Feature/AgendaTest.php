<?php

namespace Tests\Feature;

use App\Models\Appuntamento;
use App\Notifications\AvvisoPrenotazioneNotification;
use App\Support\Agenda;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Agenda di M 3.5: lun-sab dalle 17 alle 20, un'ora; domenica chiuso; Max conferma; email; calendario .ics. */
class AgendaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.leads_monitor_email' => 'max@example.com', 'agenda.ics_token' => 'segreto-del-calendario-123']);
        Notification::fake();
        // sabato 19/12/2026 alle 9 a Roma
        Carbon::setTestNow(Carbon::create(2026, 12, 19, 9, 0, 0, 'Europe/Rome')->utc());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function dati(string $ora = '2026-12-21 17:00', array $altro = []): array
    {
        return array_merge(['ora' => $ora, 'nome' => 'Mario Rossi', 'email' => 'mario@example.com', 'telefono' => '333 1234567', 'attivita' => 'Pizzeria da Mario'], $altro);
    }

    public function test_lunedi_sabato_dalle_17_alle_20_domenica_chiuso_e_preavviso(): void
    {
        $giorni = collect(Agenda::liberi())->mapWithKeys(fn ($g) => [$g['giorno']->format('Y-m-d') => array_map(fn ($o) => $o->format('H:i'), $g['ore'])]);

        $this->assertArrayNotHasKey('2026-12-19', $giorni->all(), 'Oggi alle 9: con 12 ore di preavviso le 17 sono troppo vicine');
        $this->assertArrayNotHasKey('2026-12-20', $giorni->all(), 'Domenica è chiuso');
        $this->assertSame(['17:00', '18:00', '19:00'], $giorni['2026-12-21']);
        // 25 e 26 dicembre sono festa (config agenda.feste, collaudo 19/12/2026)
        $this->assertArrayNotHasKey('2026-12-25', $giorni->all());
        $this->assertArrayNotHasKey('2026-12-26', $giorni->all());
        $this->assertSame(['17:00', '18:00', '19:00'], $giorni['2026-12-24']);
        $this->assertArrayNotHasKey('2026-12-27', $giorni->all());
    }

    public function test_la_pagina_mostra_gli_orari_in_tre_lingue(): void
    {
        $this->get('/appuntamento')->assertOk()->assertSee('Prendi un appuntamento')->assertSee('2026-12-21 17:00')->assertDontSee('2026-12-20 17:00');
        $this->get('/appuntamento?lingua=en')->assertOk()->assertSee('Book an appointment')->assertSee('Monday 21 December');
        $this->get('/appuntamento?lingua=fr')->assertOk()->assertSee('Prendre rendez-vous');
    }

    public function test_richiesta_email_a_max_e_al_cliente_e_ora_occupata(): void
    {
        $this->post('/appuntamento', $this->dati())->assertRedirect(route('appuntamento.inviato'));

        $a = Appuntamento::sole();
        $this->assertSame('richiesta', $a->stato);
        $this->assertSame('2026-12-21 16:00', $a->inizio->format('Y-m-d H:i'), 'Salvato in UTC');
        $this->assertSame('2026-12-21 17:00', $a->inizioRoma()->format('Y-m-d H:i'));

        Notification::assertSentOnDemand(AvvisoPrenotazioneNotification::class, fn ($n, $c, $notifiable) => $notifiable->routes['mail'] === 'max@example.com');
        Notification::assertSentOnDemand(AvvisoPrenotazioneNotification::class, fn ($n, $c, $notifiable) => $notifiable->routes['mail'] === 'mario@example.com'
            && str_contains($n->toMail($notifiable)->subject, 'Richiesta ricevuta'));

        // la stessa ora non la prende nessun altro
        $this->post('/appuntamento', $this->dati(altro: ['email' => 'luigi@example.com']))->assertSessionHasErrors('ora');
        $this->get('/appuntamento')->assertDontSee('2026-12-21 17:00');
        $this->assertSame(1, Appuntamento::count());
    }

    public function test_orari_non_validi_e_robot(): void
    {
        $this->post('/appuntamento', $this->dati('2026-12-20 17:00'))->assertSessionHasErrors('ora');   // domenica
        $this->post('/appuntamento', $this->dati('2026-12-21 20:00'))->assertSessionHasErrors('ora');   // fuori orario
        $this->post('/appuntamento', $this->dati('2026-12-21 17:30'))->assertSessionHasErrors('ora');   // non è un'ora dell'agenda
        $this->post('/appuntamento', $this->dati(altro: ['sito' => 'spam']))->assertSessionHasErrors('sito');
        $this->assertSame(0, Appuntamento::count());
    }

    public function test_max_conferma_dal_link_e_il_cliente_riceve_aggiungi_al_calendario_in_francese(): void
    {
        $this->post('/appuntamento?lingua=fr', $this->dati());
        $a = Appuntamento::sole();
        $this->assertSame('fr', $a->lingua);

        $this->get(route('appuntamento.gestisci', $a))->assertForbidden();
        $this->post(route('appuntamento.rispondi', $a), ['stato' => 'confermato'])->assertForbidden();

        $this->get($a->linkMax())->assertOk()->assertSee('Confermo');
        $this->post(route('appuntamento.rispondi', $a), ['stato' => 'confermato', 'testo' => 'Vengo io da te'])->assertSessionHas('ok');

        $this->assertSame('confermato', $a->fresh()->stato);
        Notification::assertSentOnDemand(AvvisoPrenotazioneNotification::class, function ($n, $c, $notifiable) {
            $mail = $n->toMail($notifiable);

            return $notifiable->routes['mail'] === 'mario@example.com' && str_contains($mail->subject, 'Rendez-vous confirmé')
                && str_contains($mail->actionUrl, 'calendar.google.com') && str_contains(implode(' ', $mail->introLines), 'Vengo io da te');
        });

        // risponde una volta sola
        $this->post(route('appuntamento.rispondi', $a), ['stato' => 'rifiutato'])->assertStatus(422);
    }

    public function test_rifiutata_l_ora_torna_libera(): void
    {
        $this->post('/appuntamento', $this->dati());
        $a = Appuntamento::sole();
        $this->get($a->linkMax());
        $this->post(route('appuntamento.rispondi', $a), ['stato' => 'rifiutato']);

        Notification::assertSentOnDemand(AvvisoPrenotazioneNotification::class, fn ($n, $c, $notifiable) => $notifiable->routes['mail'] === 'mario@example.com'
            && str_contains($n->toMail($notifiable)->subject, 'non disponibile'));
        $this->get('/appuntamento')->assertSee('2026-12-21 17:00');
    }

    public function test_calendario_ics_per_google_con_la_parola_segreta(): void
    {
        $this->post('/appuntamento', $this->dati());
        $this->get('/agenda/sbagliato-sbagliato-123.ics')->assertNotFound();

        $r = $this->get('/agenda/segreto-del-calendario-123.ics')->assertOk();
        $this->assertStringStartsWith('text/calendar', $r->headers->get('Content-Type'));
        $ics = $r->getContent();
        $this->assertStringContainsString('BEGIN:VCALENDAR', $ics);
        $this->assertStringContainsString('DTSTART:20261221T160000Z', $ics);
        $this->assertStringContainsString('STATUS:TENTATIVE', $ics);
        $this->assertStringContainsString('(da confermare) Mario Rossi', $ics);

        config(['agenda.ics_token' => null]);
        $this->get('/agenda/segreto-del-calendario-123.ics')->assertNotFound();
    }

    public function test_massimo_tre_richieste_in_attesa_per_email(): void
    {
        foreach (['2026-12-21 17:00', '2026-12-21 18:00', '2026-12-21 19:00'] as $ora) {
            $this->post('/appuntamento', $this->dati($ora));
        }
        $this->post('/appuntamento', $this->dati('2026-12-22 17:00'))->assertSessionHasErrors('ora');
        $this->assertSame(3, Appuntamento::count());
    }

    public function test_link_firmato_scaduto_non_apre(): void
    {
        $this->post('/appuntamento', $this->dati());
        $a = Appuntamento::sole();
        $this->get(URL::temporarySignedRoute('appuntamento.gestisci', now()->subMinute(), $a))->assertForbidden();
    }
}
