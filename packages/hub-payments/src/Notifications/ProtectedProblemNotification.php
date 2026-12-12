<?php

namespace M35\HubPayments\Notifications;

use App\Models\Tenant;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use M35\HubPayments\Models\PayableOrder;

/** Al venditore: il compratore ha segnalato un problema, il pagamento resta fermo finché non è risolto. */
class ProtectedProblemNotification extends Notification
{
    public function __construct(
        private readonly Tenant $tenant,
        private readonly PayableOrder $order,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $o = $this->order;
        $total = number_format($o->amount_cents / 100, 2, ',', '.').' €';

        $mail = (new MailMessage)
            ->from(config('mail.from.address'), 'Hub Core - '.$this->tenant->name)
            ->subject(__('Segnalazione su un ordine pagato — #:id (:n)', ['id' => $o->id, 'n' => $total]))
            ->greeting(__('Un cliente ha segnalato un problema'))
            ->line(__('Ordine #:id · :n', ['id' => $o->id, 'n' => $total]))
            ->line(__('**Cosa dice il cliente:**'))
            ->line('«'.$o->problem_message.'»');

        $mail->line($o->isFrozen()
            ? __('Il pagamento è **fermo**: non verrà girato finché il problema non è risolto.')
            : __('I soldi erano già stati girati: il team Hub Core ti contatterà per chiarire.'));

        if ($o->customer_email) {
            $mail->line(__('Puoi rispondere direttamente al cliente: :contatti', ['contatti' => $o->customer_email.($o->customer_phone ? ' · '.$o->customer_phone : '')]));
            $mail->replyTo($o->customer_email, $o->customer_name ?: null);
        }

        $mail->line(__('Risolvere in fretta (consegna, sostituzione, accordo con il cliente) sblocca il pagamento. Se la segnalazione è fondata e non viene risolta, il cliente viene rimborsato e il costo è a tuo carico, come da condizioni economiche.'))
            ->action(__('Condizioni economiche'), route('terms.economic'))
            ->salutation('Hub Core');

        if ($monitor = config('mail.leads_monitor_email')) {
            $mail->bcc($monitor);
        }

        return $mail;
    }
}
