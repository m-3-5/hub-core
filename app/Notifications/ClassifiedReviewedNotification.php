<?php

namespace App\Notifications;

use App\Models\ClassifiedAd;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Al privato: il suo annuncio è online (per 3 mesi) oppure non è stato approvato. */
class ClassifiedReviewedNotification extends Notification
{
    public function __construct(private readonly ClassifiedAd $ad, private readonly bool $approved, private readonly ?string $reason = null) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if ($this->approved) {
            return (new MailMessage)
                ->subject(__('Il tuo annuncio è online: «:titolo»', ['titolo' => $this->ad->title]))
                ->greeting(__('Fatto!'))
                ->line(__('Il tuo annuncio è online fino al :data.', ['data' => $this->ad->expires_at?->timezone(config('app.timezone'))->format('d/m/Y')]))
                ->line(__('Chi è interessato ti scrive dal modulo dell\'annuncio: ti arriva qui per email.'))
                ->action(__('Vedi l\'annuncio'), $this->ad->publicUrl())
                ->salutation(__('A presto, Hub Core · inm35.it'));
        }

        return (new MailMessage)
            ->subject(__('Annuncio non approvato: «:titolo»', ['titolo' => $this->ad->title]))
            ->greeting(__('Ciao!'))
            ->line($this->reason ? __('Il tuo annuncio non è stato pubblicato. Motivo: :motivo', ['motivo' => $this->reason]) : __('Il tuo annuncio non è stato pubblicato.'))
            ->line(__('Puoi scriverne uno nuovo quando vuoi.'))
            ->action(__('Nuovo annuncio'), route('classifieds.private.create'))
            ->salutation(__('A presto, Hub Core · inm35.it'));
    }
}
