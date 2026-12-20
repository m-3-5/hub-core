<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Codice di 6 cifre per cambiare l'email di accesso (20/12/2026): arriva alla NUOVA email, così si sa che è davvero tua. */
class CambioEmailCodiceNotification extends Notification
{
    // Invio sincrono: su Plesk il worker della coda non è attivo.
    public function __construct(private readonly string $codice) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Il tuo codice: :codice', ['codice' => $this->codice]))
            ->greeting(__('Ecco il tuo codice'))
            ->line(__('Per entrare in inm35.it con questa email scrivi il codice nella pagina Account:'))
            ->line('# '.$this->codice)
            ->line(__('Vale 30 minuti. Se non sei stato tu, ignora questa email.'))
            ->salutation(__('A presto, inm35.it'));
    }
}
