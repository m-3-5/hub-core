<?php

namespace App\Notifications;

use App\Models\Tenant;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Fase 7 (14/12/2026): una volta a settimana all'azienda o all'ente, solo se è successo qualcosa:
 * «Questa settimana ti hanno trovato X volte», le domande ancora senza risposta e l'invito a completare la scheda.
 */
class SettimanaAziendaNotification extends Notification
{
    /** @param  array{trovata: int, domande: int, aperte: int}  $numeri */
    public function __construct(private readonly Tenant $tenant, private readonly array $numeri, private readonly string $link) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $n = $this->numeri;
        $m = (new MailMessage)
            ->subject(__('Questa settimana ti hanno trovato :n volte', ['n' => $n['trovata']]))
            ->greeting(__('Ciao :nome!', ['nome' => $this->tenant->name]))
            ->line(__('Negli ultimi 7 giorni su piramide35.com e inm35.it:'))
            ->line(__('🔎 ti hanno trovato **:n volte** nelle ricerche', ['n' => $n['trovata']]));
        if ($n['domande']) {
            $m->line(__('❓ ti hanno chiesto **:n cose** che nel tuo paese non trovavano', ['n' => $n['domande']]));
        }
        if ($n['aperte']) {
            $m->line(__('Ne restano **:n senza risposta**: rispondi con un tocco, la prossima volta la ricerca trova te.', ['n' => $n['aperte']]));
        }

        return $m->line(__('Più la tua scheda è completa (cosa fai, cosa vendi, orari), più volte ti trovano.'))
            ->action(__('Apri la mia scheda'), $this->link)
            ->line(__('Questa email arriva solo nelle settimane in cui ti hanno cercato. Se non la vuoi più, rispondi «basta».'))
            ->salutation(__('inm35.it e piramide35.com · M 3.5 S.R.L.'));
    }
}
