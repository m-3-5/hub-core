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

        return (new MailMessage)
            ->subject('Un cliente di '.($r->comune ?: 'zona').' cerca: «'.mb_strimwidth($r->testo, 0, 60, '…').'»')
            ->greeting('Ciao '.$this->domanda->tenant->name.'!')
            ->line('Una persona di **'.($r->comune ?: 'zona').'** ha cercato:')
            ->line('«'.$r->testo.'»')
            ->line('Nel tuo paese non l\'abbiamo trovato. Ce l\'hai o lo fai? Basta un tocco.')
            ->action('Sì, ce l\'ho / lo faccio', $this->domanda->link('si'))
            ->line('Se non ti interessa: [No, grazie]('.$this->domanda->link('no').').')
            ->line('Con «Sì» la prossima volta la ricerca trova te. Queste email si spengono dal tuo Profilo su inm35.it.')
            ->salutation('inm35.it e piramide35.com · M 3.5 S.R.L.');
    }
}
