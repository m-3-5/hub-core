<?php

namespace App\Notifications;

use App\Models\ContentReport;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A Max: qualcuno ha segnalato un annuncio, una promo o un sito. */
class ContentReportNotification extends Notification
{
    public function __construct(private readonly ContentReport $report) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->report;
        $kind = ContentReport::kindLabels()[$r->kind] ?? $r->kind;
        $mail = (new MailMessage)
            ->from(config('mail.from.address'), 'inm35.it')
            ->subject(__('🚩 :tipo segnalato: :titolo', ['tipo' => $kind, 'titolo' => $r->title]))
            ->line(__('Attività: :nome', ['nome' => $r->tenant?->name ?? '—']))
            ->line(__('Motivo: :testo', ['testo' => ContentReport::reasonLabels()[$r->reason] ?? $r->reason]));

        if ($r->details) {
            $mail->line(__('Dettagli: :testo', ['testo' => $r->details]));
        }
        if ($r->reporter_email) {
            $mail->line(__('Chi segnala: :email', ['email' => $r->reporter_email]));
        }

        return $mail->action(__('Apri il contenuto'), $r->url)
            ->line(__('Tutte le segnalazioni: :link', ['link' => route('admin.segnalazioni.index')]))
            ->salutation('inm35.it');
    }
}
