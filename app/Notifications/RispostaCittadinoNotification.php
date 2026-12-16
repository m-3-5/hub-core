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
        // nella lingua in cui la persona ha cercato
        $this->locale ??= \App\Support\Lingua::perEmail($this->domanda->richiesta->lingua);

        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->domanda->richiesta;
        $t = $this->domanda->tenant;
        $sito = $r->origine === 'piramide35' ? 'piramide35.com' : 'inm35.it';

        $m = (new MailMessage)
            ->subject(__('Trovato a :zona: «:testo»', ['zona' => $r->comune ?: __('zona'), 'testo' => mb_strimwidth($r->testo, 0, 50, '…')]))
            ->greeting(__('Buone notizie!'))
            ->line(__('Avevi cercato «:testo». **:nome**:dove ci ha detto che ce l\'ha o lo fa.', ['testo' => $r->testo, 'nome' => $t->name, 'dove' => $t->comune ? ' ('.$t->comune.')' : '']));

        if ($t->phone) {
            $m->line(__('Telefono: :n', ['n' => $t->phone]));
        }
        if ($t->website) {
            $m->action(__('Vai al sito'), $t->website);
        }

        return $m->line(__('Hai ricevuto questa email perché l\'hai chiesto tu cercando su :sito.', ['sito' => $sito]))
            ->salutation(__('A presto, M 3.5 S.R.L.'));
    }
}
