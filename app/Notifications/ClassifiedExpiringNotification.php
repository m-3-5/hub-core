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

        return (new MailMessage)
            ->subject('Il tuo annuncio scade il '.$this->ad->expires_at?->timezone(config('app.timezone'))->format('d/m/Y').': «'.$this->ad->title.'»')
            ->greeting('Ciao!')
            ->line('Il tuo annuncio **'.$this->ad->title.'** ('.$this->ad->zone.') resta online fino al '.$this->ad->expires_at?->timezone(config('app.timezone'))->format('d/m/Y').'.')
            ->line('Vuoi tenerlo? Tocca il tasto: resta online altri 3 mesi. È gratis.')
            ->action('Rinnova per 3 mesi', $this->ad->renewLink())
            ->line('Se non ti serve più non fare nulla: alla scadenza sparisce da solo.')
            ->salutation('A presto, '.$site.' · M 3.5 S.R.L.');
    }
}
