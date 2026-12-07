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
            ->subject(__('Il tuo codice: :codice', ['codice' => $this->code]))
            ->greeting(__('Ecco il tuo codice'))
            ->line(__('Per mettere online il sito di **:nome** scrivi questo codice nella pagina che hai aperto:', ['nome' => $this->siteName]))
            ->line('# '.$this->code)
            ->line(__('Vale 30 minuti. Se non sei stato tu, ignora questa email.'))
            ->line(__('Serve aiuto? Scrivici su WhatsApp al :numero.', ['numero' => '348 756 4418']))
            ->salutation(__('A presto, inm35.it'));
    }
}
