<?php

namespace M35\HubPayments\Notifications;

use App\Models\Tenant;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use M35\HubPayments\Models\PayableOrder;

/** Al venditore: i soldi di un pagamento protetto sono stati girati, con il dettaglio di commissioni e importo ricevuto. */
class ProtectedReleasedNotification extends Notification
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
        $eur = fn (?int $cents) => number_format(((int) $cents) / 100, 2, ',', '.').' €';
        $items = collect($o->items)->map(fn ($i) => ($i['title'] ?? __('Articolo')))->implode(', ');

        $mail = (new MailMessage)
            ->from(config('mail.from.address'), 'Hub Core - '.$this->tenant->name)
            ->subject(__('Soldi in arrivo: :n per l\'ordine #:id', ['n' => $eur($o->payout_cents), 'id' => $o->id]))
            ->greeting(__('Pagamento protetto liberato!'))
            ->line(__('Ordine #:id: :articoli', ['id' => $o->id, 'articoli' => $items]))
            ->line(__('**Pagato dal cliente:** :n', ['n' => $eur($o->amount_cents)]))
            ->line(__('**Commissione Stripe:** − :n', ['n' => $eur($o->stripe_fee_cents)]));

        if ((int) $o->commission_cents > 0) {
            $mail->line(__('**Commissione Hub Core:** − :n', ['n' => $eur($o->commission_cents)]));
        }

        $mail->line(__('**Ti viene accreditato: :n**', ['n' => $eur($o->payout_cents)]))
            ->line($o->confirmed_at
                ? __('Il cliente ha confermato di aver ricevuto quanto acquistato.')
                : __('Sono passati i giorni di attesa senza segnalazioni del cliente.'))
            ->line(__('I soldi arrivano sul tuo conto Stripe e poi, con i bonifici di Stripe, sul tuo IBAN (di solito entro pochi giorni lavorativi).'))
            ->salutation('Hub Core');

        if ($monitor = config('mail.leads_monitor_email')) {
            $mail->bcc($monitor);
        }

        return $mail;
    }
}
