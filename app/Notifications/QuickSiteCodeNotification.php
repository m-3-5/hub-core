<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Codice di 6 cifre per pubblicare il sito creato dal QR del manifesto (niente password, niente link da aprire). */
class QuickSiteCodeNotification extends Notification
{
    // Invio sincrono: su Plesk il worker della coda non è attivo.
    public function __construct(private readonly string $code, private readonly string $siteName) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Il tuo codice: '.$this->code)
            ->greeting('Ecco il tuo codice')
            ->line('Per mettere online il sito di **'.$this->siteName.'** scrivi questo codice nella pagina che hai aperto:')
            ->line('# '.$this->code)
            ->line('Vale 30 minuti. Se non sei stato tu, ignora questa email.')
            ->line('Serve aiuto? Scrivici su WhatsApp al 348 756 4418.')
            ->salutation('A presto, inm35.it');
    }
}
