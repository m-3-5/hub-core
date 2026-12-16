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
        // nella lingua in cui la persona ha cercato
        $this->locale ??= \App\Support\Lingua::perEmail($this->richiesta->lingua);

        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->richiesta;
        $sito = $r->origine === 'piramide35' ? 'piramide35.com' : 'inm35.it';

        $m = (new MailMessage)
            ->subject(__('Ora c\'è a :zona: «:testo»', ['zona' => $r->comune ?: __('zona'), 'testo' => mb_strimwidth($r->testo, 0, 50, '…')]))
            ->greeting(__('Buone notizie!'))
            ->line($r->comune
                ? __('Avevi cercato «:testo» a :comune. Adesso c\'è:', ['testo' => $r->testo, 'comune' => $r->comune])
                : __('Avevi cercato «:testo». Adesso c\'è:', ['testo' => $r->testo]));

        foreach (array_slice($this->risultati['attivita'], 0, 3) as $a) {
            $m->line('• **'.$a['nome'].'**'.($a['cosa'] ? ' — '.$a['cosa'] : '').($a['telefono'] ? ' · '.__('tel. :n', ['n' => $a['telefono']]) : ''));
        }
        foreach (array_slice($this->risultati['annunci'], 0, 3) as $a) {
            $m->line('• '.__('Annuncio: [«:titolo»](:link)', ['titolo' => $a['titolo'], 'link' => $a['url']]).($a['prezzo'] ? ' · '.$a['prezzo'] : ''));
        }

        return $m->line(__('Hai ricevuto questa email perché l\'hai chiesto tu cercando su :sito. Non te ne mandiamo altre per questa ricerca.', ['sito' => $sito]))
            ->salutation(__('A presto, M 3.5 S.R.L.'));
    }
}
