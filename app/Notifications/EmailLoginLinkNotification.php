<?php

namespace App\Notifications;

use App\Support\EmailLogin;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Link per entrare senza password (vale un'ora). Invio sincrono: su Plesk la coda non gira. */
class EmailLoginLinkNotification extends Notification
{
    public function __construct(private readonly string $url, private readonly string $what) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $cosa = __($this->what);

        return (new MailMessage)
            ->subject(__('Il tuo link per :cosa', ['cosa' => $cosa]))
            ->greeting(__('Ciao!'))
            ->line(__('Tocca il pulsante per :cosa. Niente password.', ['cosa' => $cosa]))
            ->action(__('Entra'), $this->url)
            ->line(__('Il link vale :n minuti. Se non sei stato tu, ignora questa email.', ['n' => EmailLogin::MINUTES]))
            ->salutation(__('A presto, Hub Core · inm35.it'));
    }
}
