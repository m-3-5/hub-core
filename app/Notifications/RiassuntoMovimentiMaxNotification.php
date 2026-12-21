<?php

namespace App\Notifications;

use App\Models\TenantUsageEntry;
use App\Support\PayPerUse;
use App\Support\RiassuntoMovimenti;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/**
 * A Max, la sera (Max 21/12/2026): al posto di una copia per ogni ricevuta, una sola email con
 * i movimenti del giorno di tutti i clienti. In italiano.
 */
class RiassuntoMovimentiMaxNotification extends Notification
{
    /** @param  Collection<int, Collection<int, TenantUsageEntry>>  $perAttivita */
    public function __construct(private readonly Collection $perAttivita) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $totale = $this->perAttivita->sum(fn ($m) => $m->count());
        $mail = (new MailMessage)
            ->subject('Movimenti di oggi: '.$totale.' su '.$this->perAttivita->count().' attività')
            ->greeting('Ciao Max!')
            ->line('Ecco i movimenti del credito di oggi, tutti insieme. Le ricevute sono nell\'app di ogni cliente.');

        foreach ($this->perAttivita as $movimenti) {
            $tenant = $movimenti->first()->tenant;
            $mail->line('**'.$tenant->name.'** — credito ora '.PayPerUse::euro(PayPerUse::creditCents($tenant)));
            foreach ($movimenti as $e) {
                $mail->line('• '.RiassuntoMovimenti::riga($e));
            }
        }

        return $mail->action('Apri il pannello', route('admin.dashboard'))->salutation('Hub Core');
    }
}
