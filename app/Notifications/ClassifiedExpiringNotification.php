<?php

namespace App\Notifications;

use App\Models\ClassifiedAd;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A chi ha pubblicato: l'annuncio scade tra pochi giorni, un tasto lo rinnova per altri 3 mesi (senza entrare). */
class ClassifiedExpiringNotification extends Notification
{
    public function __construct(private readonly ClassifiedAd $ad) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $site = $this->ad->origin() === 'piramide35' ? 'piramide35.com' : 'inm35.it';
        $data = $this->ad->expires_at?->timezone(config('app.timezone'))->format('d/m/Y');

        return (new MailMessage)
            ->subject(__('Il tuo annuncio scade il :data: «:titolo»', ['data' => $data, 'titolo' => $this->ad->title]))
            ->greeting(__('Ciao!'))
            ->line(__('Il tuo annuncio **:titolo** (:zona) resta online fino al :data.', ['titolo' => $this->ad->title, 'zona' => $this->ad->zone, 'data' => $data]))
            ->line(__('Vuoi tenerlo? Tocca il tasto: resta online altri 3 mesi. È gratis.'))
            ->action(__('Rinnova per 3 mesi'), $this->ad->renewLink())
            ->line(__('Se non ti serve più non fare nulla: alla scadenza sparisce da solo.'))
            ->salutation(__('A presto, :sito · M 3.5 S.R.L.', ['sito' => $site]));
    }
}
