<?php

namespace App\Notifications;

use App\Models\CustomerTicket;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Al cliente: il link segreto per continuare la chat con chi vende, senza password. */
class ChatStartedNotification extends Notification
{
    public function __construct(private readonly CustomerTicket $ticket) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $tenant = $this->ticket->tenant;
        $subject = $this->ticket->subjectLabel();

        return (new MailMessage)
            ->from(config('mail.from.address'), 'inm35.it')
            ->subject(__('La tua chat con :nome', ['nome' => $tenant->name]))
            ->greeting(__('Messaggio inviato!'))
            ->line($subject ? __('Hai scritto a :nome per «:titolo».', ['nome' => $tenant->name, 'titolo' => $subject]) : __('Hai scritto a :nome.', ['nome' => $tenant->name]))
            ->line(__('Le risposte le trovi nella chat. Ti avvisiamo noi per email.'))
            ->action(__('💬 Apri la chat'), $this->ticket->buyerChatUrl())
            ->line(__('Per stare sicuro: non pagare con ricariche o carte regalo, non dare codici SMS e usa il tasto «Segnala un problema» se qualcosa non va.'))
            ->line(__('Il link è solo tuo: non inoltrare questa email.'))
            ->salutation('inm35.it');
    }
}
