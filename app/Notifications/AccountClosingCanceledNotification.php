<?php

namespace App\Notifications;

use App\Models\Tenant;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Al cliente: l'eliminazione è annullata, tutto è di nuovo come prima. */
class AccountClosingCanceledNotification extends Notification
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
            ->from(config('mail.from.address'), 'inm35.it')
            ->subject(__('Eliminazione annullata: :nome', ['nome' => $this->tenant->name]))
            ->line(__('Hai annullato l\'eliminazione dell\'account di :nome.', ['nome' => $this->tenant->name]))
            ->line(__('Quello che era online è di nuovo online.'))
            ->action(__('Apri inm35.it'), route('admin.account.show', $this->tenant))
            ->salutation('inm35.it');
    }
}
