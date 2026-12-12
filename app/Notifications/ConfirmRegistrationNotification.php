<?php

namespace App\Notifications;

use App\Models\PendingRegistration;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ConfirmRegistrationNotification extends Notification
{
    // Nota: niente ShouldQueue qui — il worker della coda non risulta attivo su Plesk,
    // quindi un job in coda non partirebbe mai. Invio sincrono finché non sistemiamo la coda (Fase 4).
    public function __construct(private readonly PendingRegistration $pending) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('registration.confirm', ['token' => $this->pending->token]);

        $typeLabel = match ($this->pending->type) {
            'privato' => __('Privato'),
            'ente' => __('Ente'),
            default => __('Azienda'),
        };

        return (new MailMessage)
            ->subject(__('Conferma la tua registrazione a Hub Core'))
            ->greeting(__('Ciao, :nome!', ['nome' => $this->pending->contact_name]))
            ->line(__('Hai richiesto di registrare **:nome** su Hub Core come **:tipo**.', ['nome' => $this->pending->name, 'tipo' => $typeLabel]))
            ->line(__('Clicca il pulsante qui sotto per confermare il tuo indirizzo email e completare la registrazione.'))
            ->action(__('Conferma email'), $url)
            ->line(__('Il link è valido per 48 ore.'))
            ->line(__('Se non hai richiesto tu questa registrazione, puoi ignorare questa email.'))
            ->salutation(__('A presto, il team Hub Core'));
    }
}
