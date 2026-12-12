<?php

namespace App\Notifications;

use App\Models\ClassifiedAd;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ClassifiedContactRequestNotification extends Notification
{
    public function __construct(
        private readonly ClassifiedAd $ad,
        private readonly string $visitorName,
        private readonly ?string $visitorEmail,
        private readonly ?string $visitorPhone,
        private readonly string $message,
        private readonly ?\App\Models\CustomerTicket $ticket = null,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->from(config('mail.from.address'), 'Hub Core - '.$this->ad->tenant->name)
            ->subject(__('Nuovo contatto per l\'annuncio «:titolo»', ['titolo' => $this->ad->title]))
            ->greeting(__('Hai un nuovo messaggio!'))
            ->line(__('**Da:** :nome', ['nome' => $this->visitorName]));

        if ($this->visitorEmail) {
            $mail->line(__('**Email:** :email', ['email' => $this->visitorEmail]));
        }
        if ($this->visitorPhone) {
            $mail->line(__('**Telefono:** :telefono', ['telefono' => $this->visitorPhone]));
        }

        $mail->line(__('**Messaggio:**'))
            ->line($this->message)
            ->line(__('Rispondi direttamente a questa email o contatta la persona ai recapiti sopra.'))
            ->line(__('Puoi rivedere questo e tutti gli altri messaggi ricevuti, e segnarli come gestiti una volta risposto, nella sezione "Messaggi clienti" del tuo pannello.'));

        foreach ($this->ticket?->messages()->first()?->warnings ?? [] as $key) {
            $mail->line('⚠️ '.\App\Support\ScamCheck::label($key));
        }

        if ($this->ticket?->hasChat()) {
            $mail->line(__("Consigliato: rispondi nella chat dell'app. Se c'è un problema possiamo leggerla e aiutarti."))
                ->action(__('💬 Rispondi in chat'), route('admin.customer-tickets.show', [$this->ad->tenant, $this->ticket]));
        } else {
            $mail->action(__('Vai ai messaggi clienti'), route('admin.customer-tickets.index', $this->ad->tenant));
        }

        $mail
            ->salutation('Hub Core');

        if ($this->visitorEmail) {
            $mail->replyTo($this->visitorEmail, $this->visitorName);
        }
        if ($monitor = config('mail.leads_monitor_email')) {
            $mail->bcc($monitor);
        }

        return $mail;
    }
}
