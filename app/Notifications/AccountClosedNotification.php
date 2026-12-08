<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Al cliente, l'ultima email: l'account non esiste più. */
class AccountClosedNotification extends Notification
{
    public function __construct(private readonly string $name) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->from(config('mail.from.address'), 'inm35.it')
            ->subject(__('Account eliminato: :nome', ['nome' => $this->name]))
            ->line(__('Abbiamo cancellato per sempre l\'account di :nome e tutti i suoi dati.', ['nome' => $this->name]))
            ->line(__('Teniamo solo fatture e ricevute per 10 anni, come chiede la legge.'))
            ->line(__('Grazie per aver usato inm35.it. Se vuoi tornare, ti aspettiamo.'))
            ->salutation('inm35.it');
    }
}
