<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A Max, una volta al giorno: tutte le ricerche dei cittadini in una sola email (ricerca:riassunto). */
class RiassuntoRicercheMaxNotification extends Notification
{
    /** Quante righe per elenco: il resto è nella pagina «Schede per la ricerca». */
    private const RIGHE = 25;

    /** @param  array{totale: int, trovate: int, non_trovate: array<int, string>, trovate_elenco: array<int, string>, dopo: array<int, string>, si: array<int, string>}  $r */
    public function __construct(private readonly array $r) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        $this->locale = 'it';

        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->r;
        $no = $r['totale'] - $r['trovate'];
        $m = (new MailMessage)
            ->subject('Ricerche di oggi: '.$r['totale'].' ('.$r['trovate'].' trovate, '.$no.' no)')
            ->greeting('Le ricerche di oggi')
            ->line('Ultime 24 ore: **'.$r['totale'].'** ricerche, **'.$r['trovate'].'** trovate, **'.$no.'** senza risultato. Le tue prove (con la tua email) non contano.');

        $this->elenco($m, '🔎 Annunci da controllare', $r['da_controllare'] ?? []);
        $this->elenco($m, '🚩 Contenuti segnalati ancora aperti', $r['segnalati'] ?? []);
        $this->elenco($m, 'Senza risultato (occasioni: aziende da cercare o tag da aggiungere)', $r['non_trovate']);
        $this->elenco($m, 'Trovate', $r['trovate_elenco']);
        $this->elenco($m, 'Trovate dopo (prima non c\'erano)', $r['dopo']);
        $this->elenco($m, 'Aziende che hanno risposto «sì»', $r['si']);

        return $m->action('Vedi tutte le ricerche', route('admin.schede-ricerca.index'))
            ->salutation('inm35.it · riassunto della sera');
    }

    /** @param  array<int, string>  $righe */
    private function elenco(MailMessage $m, string $titolo, array $righe): void
    {
        if (! $righe) {
            return;
        }
        $m->line('**'.$titolo.'**');
        foreach (array_slice($righe, 0, self::RIGHE) as $riga) {
            $m->line('· '.$riga);
        }
        if (count($righe) > self::RIGHE) {
            $m->line('· … e altre '.(count($righe) - self::RIGHE).'.');
        }
    }
}
