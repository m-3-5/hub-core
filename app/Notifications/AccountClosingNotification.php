<?php

namespace App\Notifications;

use App\Models\Tenant;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Al cliente: hai chiesto di eliminare l'account. Tutto è offline, il giorno X si cancella; fino ad allora puoi annullare. */
class AccountClosingNotification extends Notification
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
            ->subject(__('Eliminazione dell\'account: :nome', ['nome' => $this->tenant->name]))
            ->line(__('Hai chiesto di eliminare l\'account di :nome.', ['nome' => $this->tenant->name]))
            ->line(__('Sito, promo, annunci e prodotti sono già offline.'))
            ->line(__('Il :data cancelliamo tutto per sempre. Restano solo fatture e ricevute, come chiede la legge.', ['data' => $this->tenant->delete_after?->format('d/m/Y')]))
            ->line(__('Hai cambiato idea? Puoi annullare fino a quel giorno.'))
            ->action(__('Annulla l\'eliminazione'), route('admin.account.show', $this->tenant))
            ->salutation('inm35.it');
    }
}
