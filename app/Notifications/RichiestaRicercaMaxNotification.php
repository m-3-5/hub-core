<?php

namespace App\Notifications;

use App\Models\RichiestaRicerca;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A Max: ogni ricerca dei cittadini (trovata o no), con le aziende a cui è partita la domanda o che hanno risposto «sì». */
class RichiestaRicercaMaxNotification extends Notification
{
    /** @param  array<int, string>  $aziende */
    public function __construct(private readonly RichiestaRicerca $richiesta, private readonly string $evento, private readonly array $aziende = []) {}

    /** @return array<int, string> */
    /** Email per Max: sempre in italiano. */
    public function via(object $notifiable): array
    {
        $this->locale = 'it';

        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->richiesta;
        $titolo = match ($this->evento) {
            'trovata' => 'Ricerca trovata',
            'risposta' => 'Un\'azienda ha risposto «sì»',
            'trovata_dopo' => 'Ricerca trovata DOPO',
            default => 'Ricerca NON trovata',
        };
        $m = (new MailMessage)
            ->subject($titolo.': «'.mb_strimwidth($r->testo, 0, 50, '…').'» a '.($r->comune ?: '?'))
            ->greeting($titolo)
            ->line('«'.$r->testo.'» · '.($r->comune ?: 'paese non indicato').' · da '.($r->origine ?: '?'))
            ->line($r->email ? 'Il cittadino vuole la risposta: '.$r->email : 'Il cittadino non ha lasciato l\'email.');

        if ($this->evento === 'trovata') {
            $m->line('Trovati: '.$r->trovati.' ('.implode(', ', $this->aziende ?: ['solo annunci']).').');
        } elseif ($this->evento === 'trovata_dopo') {
            $m->line('Prima non c\'era, adesso sì: '.implode(', ', $this->aziende).'.'.($r->email ? ' Il cittadino è stato avvisato.' : ''));
        } elseif ($this->evento === 'risposta') {
            $m->line('Ha risposto «sì»: '.implode(', ', $this->aziende).'.');
        } else {
            $m->line($this->aziende
                ? 'Domanda mandata a: '.implode(', ', $this->aziende).'.'
                : 'Nessuna azienda del paese da interpellare (o domande spente): è un\'occasione per cercarne una.');
        }

        return $m->salutation('inm35.it · ricerca nel comune');
    }
}
