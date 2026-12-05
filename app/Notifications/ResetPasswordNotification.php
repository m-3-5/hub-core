<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class ResetPasswordNotification extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $url = url(route('admin.password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));

        return (new MailMessage)
            ->subject(__('Accedi a Hub Core — imposta o reimposta password'))
            ->greeting(__('Ciao, :nome!', ['nome' => $notifiable->name]))
            ->line(__('Hai richiesto le istruzioni per accedere a **Hub Core**.'))
            ->line(__('Clicca il pulsante qui sotto per impostare la tua password e accedere alla piattaforma.'))
            ->action(__('Imposta password e accedi'), $url)
            ->line(__('Il link è valido per **:n minuti**.', ['n' => config('auth.passwords.users.expire')]))
            ->line(__('Se non hai richiesto tu questa email, puoi ignorarla in sicurezza.'))
            ->salutation(__('A presto, il team Hub Core'));
    }
}
