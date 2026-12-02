<?php

namespace App\Notifications;

use App\Models\RichiestaDomanda;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Al cittadino che ha lasciato l'email: un'azienda del tuo paese ha quello che cercavi. */
class RispostaCittadinoNotification extends Notification
{
    public function __construct(private readonly RichiestaDomanda $domanda) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->domanda->richiesta;
        $t = $this->domanda->tenant;
        $m = (new MailMessage)
            ->subject('Trovato a '.($r->comune ?: 'zona').': «'.mb_strimwidth($r->testo, 0, 50, '…').'»')
            ->greeting('Buone notizie!')
            ->line('Avevi cercato «'.$r->testo.'». **'.$t->name.'**'.($t->comune ? ' ('.$t->comune.')' : '').' ci ha detto che ce l\'ha o lo fa.');
        if ($t->phone) {
            $m->line('Telefono: '.$t->phone);
        }
        if ($t->website) {
            $m->action('Vai al sito', $t->website);
        }

        return $m->line('Hai ricevuto questa email perché l\'hai chiesto tu cercando su '.($r->origine === 'piramide35' ? 'piramide35.com' : 'inm35.it').'.')
            ->salutation('A presto, M 3.5 S.R.L.');
    }
}
