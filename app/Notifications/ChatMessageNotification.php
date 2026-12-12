<?php

namespace App\Notifications;

use App\Models\CustomerTicket;
use App\Models\CustomerTicketMessage;
use App\Support\ScamCheck;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Nuovo messaggio nella chat: al cliente (con il suo link segreto) o a chi vende (con il link all'app). */
class ChatMessageNotification extends Notification
{
    public function __construct(
        private readonly CustomerTicket $ticket,
        private readonly CustomerTicketMessage $message,
        private readonly bool $forBuyer,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $tenant = $this->ticket->tenant;
        $from = match ($this->message->sender) {
            'venditore' => $tenant->name,
            'max' => 'M 3.5 (Max)',
            default => $this->ticket->name,
        };
        $url = $this->forBuyer
            ? $this->ticket->buyerChatUrl()
            : route('admin.customer-tickets.show', [$tenant, $this->ticket]);

        $mail = (new MailMessage)
            ->from(config('mail.from.address'), 'inm35.it')
            ->subject(__('Nuovo messaggio da :nome', ['nome' => $from]))
            ->greeting(__('Nuovo messaggio da :nome', ['nome' => $from]))
            ->line('«'.Str::limit($this->message->body, 300).'»');

        foreach ($this->message->warnings ?? [] as $key) {
            $mail->line('⚠️ '.ScamCheck::label($key));
        }

        return $mail
            ->action(__('💬 Rispondi in chat'), $url)
            ->line(__('Se qualcosa non va, nella chat c\'è il tasto «Segnala un problema».'))
            ->salutation('inm35.it');
    }
}
