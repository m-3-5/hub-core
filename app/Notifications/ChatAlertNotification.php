<?php

namespace App\Notifications;

use App\Models\CustomerTicket;
use App\Support\ScamCheck;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A Max: una chat è stata segnalata o è sospetta. Il testo dei messaggi non è nell'email: si legge aprendo la chat (e la lettura resta scritta). */
class ChatAlertNotification extends Notification
{
    public function __construct(private readonly CustomerTicket $ticket, private readonly string $kind) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $t = $this->ticket;
        $mail = (new MailMessage)
            ->from(config('mail.from.address'), 'inm35.it')
            ->subject($this->kind === 'segnalata'
                ? __('🚩 Chat segnalata: :nome', ['nome' => $t->tenant->name])
                : __('⚠️ Chat sospetta: :nome', ['nome' => $t->tenant->name]))
            ->line(__('Venditore: :nome', ['nome' => $t->tenant->name]))
            ->line(__('Cliente: :nome', ['nome' => $t->name]));

        if ($subject = $t->subjectLabel()) {
            $mail->line(__('Per: :titolo', ['titolo' => $subject]));
        }
        if ($this->kind === 'segnalata') {
            $mail->line(__('Segnalata da: :chi', ['chi' => $t->reported_by === 'cliente' ? __('cliente') : __('venditore')]));
            if ($t->report_reason) {
                $mail->line(__('Motivo: :testo', ['testo' => $t->report_reason]));
            }
        } else {
            $mail->line(__('Avvisi: :elenco', ['elenco' => collect($t->suspicious_reasons ?? [])->map(fn ($k) => ScamCheck::shortName($k))->implode(', ')]));
        }

        return $mail->action(__('Apri la segnalazione'), route('admin.segnalazioni.show', $t))->salutation('inm35.it');
    }
}
