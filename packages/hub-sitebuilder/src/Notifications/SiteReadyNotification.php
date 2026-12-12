<?php

namespace M35\HubSitebuilder\Notifications;

use App\Models\Tenant;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Al titolare: Max ha finito le modifiche chieste, ora il sito si può guardare e mettere online. */
class SiteReadyNotification extends Notification
{
    public function __construct(private readonly Tenant $tenant) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Il sito di :nome è pronto da guardare', ['nome' => $this->tenant->name]))
            ->greeting(__('Abbiamo fatto le modifiche!'))
            ->line(__('Max ha sistemato il tuo sito come hai chiesto. Guardalo: se ti piace lo metti online con un tocco, altrimenti ci scrivi di nuovo.'))
            ->action(__('Guarda il sito'), route('admin.sitebuilder.show', $this->tenant))
            ->salutation('Hub Core');
    }
}
