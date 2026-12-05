<?php

namespace App\Notifications;

use App\Models\RichiestaDomanda;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** All'azienda che l'ha chiesto: un cliente del tuo paese cerca questo. Ce l'hai o lo fai? Due tasti, senza entrare. */
class DomandaAziendaNotification extends Notification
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
        $zona = $r->comune ?: __('zona');

        return (new MailMessage)
            ->subject(__('Un cliente di :zona cerca: «:testo»', ['zona' => $zona, 'testo' => mb_strimwidth($r->testo, 0, 60, '…')]))
            ->greeting(__('Ciao :nome!', ['nome' => $this->domanda->tenant->name]))
            ->line(__('Una persona di **:zona** ha cercato:', ['zona' => $zona]))
            ->line('«'.$r->testo.'»')
            ->line(__('Nel tuo paese non l\'abbiamo trovato. Ce l\'hai o lo fai? Basta un tocco.'))
            ->action(__('Sì, ce l\'ho / lo faccio'), $this->domanda->link('si'))
            ->line(__('Se non ti interessa: [No, grazie](:link).', ['link' => $this->domanda->link('no')]))
            ->line(__('Con «Sì» la prossima volta la ricerca trova te. Queste email si spengono dal tuo Profilo su inm35.it.'))
            ->salutation(__('inm35.it e piramide35.com · M 3.5 S.R.L.'));
    }
}
