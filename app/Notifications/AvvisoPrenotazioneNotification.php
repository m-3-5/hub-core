<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Email delle prenotazioni (al negozio, al cliente, a Max): oggetto, righe, un tasto. */
class AvvisoPrenotazioneNotification extends Notification
{
    /** @param  array<int, string>  $righe */
    public function __construct(private readonly string $oggetto, private readonly array $righe, private readonly string $tasto, private readonly string $url) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = (new MailMessage)->subject($this->oggetto);
        foreach ($this->righe as $r) {
            $m->line($r);
        }

        return $m->action($this->tasto, $this->url)->salutation(__('inm35.it e piramide35.com · M 3.5 S.R.L.'));
    }
}
