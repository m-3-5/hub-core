<?php

namespace App\Notifications;

use App\Models\RichiestaRicerca;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Al cittadino che aveva lasciato l'email: quello che cercavi adesso c'è nel tuo paese (azienda nuova o annuncio nuovo). */
class RichiestaTrovataDopoNotification extends Notification
{
    /** @param  array{attivita: array<int, array>, annunci: array<int, array>}  $risultati */
    public function __construct(private readonly RichiestaRicerca $richiesta, private readonly array $risultati) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->richiesta;
        $m = (new MailMessage)
            ->subject('Ora c\'è a '.($r->comune ?: 'zona').': «'.mb_strimwidth($r->testo, 0, 50, '…').'»')
            ->greeting('Buone notizie!')
            ->line('Avevi cercato «'.$r->testo.'»'.($r->comune ? ' a '.$r->comune : '').'. Adesso c\'è:');

        foreach (array_slice($this->risultati['attivita'], 0, 3) as $a) {
            $m->line('• **'.$a['nome'].'**'.($a['cosa'] ? ' — '.$a['cosa'] : '').($a['telefono'] ? ' · tel. '.$a['telefono'] : ''));
        }
        foreach (array_slice($this->risultati['annunci'], 0, 3) as $a) {
            $m->line('• Annuncio: [«'.$a['titolo'].'»]('.$a['url'].')'.($a['prezzo'] ? ' · '.$a['prezzo'] : ''));
        }

        return $m->line('Hai ricevuto questa email perché l\'hai chiesto tu cercando su '.($r->origine === 'piramide35' ? 'piramide35.com' : 'inm35.it').'. Non te ne mandiamo altre per questa ricerca.')
            ->salutation('A presto, M 3.5 S.R.L.');
    }
}
