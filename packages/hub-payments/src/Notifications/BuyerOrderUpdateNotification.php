<?php

namespace M35\HubPayments\Notifications;

use App\Models\Tenant;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use M35\HubPayments\Models\PayableOrder;

/** Al compratore: cosa è successo al suo ordine protetto (consegnato al venditore, segnalazione ricevuta, rimborso). */
class BuyerOrderUpdateNotification extends Notification
{
    public function __construct(
        private readonly Tenant $tenant,
        private readonly PayableOrder $order,
        private readonly string $kind, // released | problem | refunded
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $total = number_format($this->order->amount_cents / 100, 2, ',', '.').' €';
        $v = ['nome' => $this->tenant->name, 'n' => $total];
        $mail = (new MailMessage)->from(config('mail.from.address'), 'Hub Core - '.$this->tenant->name);

        [$subject, $greeting, $lines] = match ($this->kind) {
            'problem' => [
                __('Abbiamo ricevuto la tua segnalazione — :nome', $v),
                __('Segnalazione ricevuta'),
                [__('Il pagamento di :n resta **fermo**: :nome non lo riceve finché il problema non è risolto.', $v), __('Ti contatteremo noi o il venditore. Se non si risolve, ti rimborsiamo.')],
            ],
            'refunded' => [
                __('Rimborso effettuato — :nome', $v),
                __('Ti abbiamo rimborsato'),
                [__('Abbiamo rimborsato :n sulla carta con cui hai pagato.', $v), __('I tempi di accredito dipendono dalla tua banca (di solito qualche giorno lavorativo).')],
            ],
            default => [
                __('Pagamento consegnato al venditore — :nome', $v),
                __('Ordine concluso'),
                [__('Il pagamento di :n è stato consegnato a :nome.', $v).' '.($this->order->confirmed_at ? __('Grazie per aver confermato.') : __('Non ci sono state segnalazioni nei giorni di attesa.')), __('Se hai ancora un problema, scrivici.')],
            ],
        };

        $mail->subject($subject)->greeting($greeting);
        foreach ($lines as $line) {
            $mail->line($line);
        }

        return $mail
            ->action(__('Vedi il tuo ordine'), route('protected.order.show', $this->order->buyer_token))
            ->line(__('Condizioni di acquisto: :link', ['link' => route('terms.buyer')]))
            ->salutation('Hub Core');
    }
}
