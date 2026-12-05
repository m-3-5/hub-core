<?php

namespace App\Notifications;

use App\Models\Promo;
use App\Models\Tenant;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ConfirmGuestPublishNotification extends Notification
{
    public function __construct(
        private readonly Tenant $tenant,
        private readonly Promo $promo,
        private readonly string $token,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = url(route('guest.confirm-publish', ['token' => $this->token], false));

        return (new MailMessage)
            ->subject(__('Conferma per pubblicare «:titolo»', ['titolo' => $this->promo->title]))
            ->greeting(__('Ci siamo quasi!'))
            ->line(__('Hai creato **:titolo** per **:nome** su Hub Core.', ['titolo' => $this->promo->title, 'nome' => $this->tenant->name]))
            ->line(__('Clicca qui sotto per confermare la tua email e pubblicarla davvero.'))
            ->action(__('Conferma e pubblica'), $url)
            ->line(__('Il link è valido per 48 ore. Se non hai richiesto tu questa promo, ignora pure questa email.'))
            ->salutation(__('A presto, il team Hub Core'));
    }
}
