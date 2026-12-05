<?php

namespace M35\HubPayments\Notifications;

use App\Models\Tenant;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use M35\HubPayments\Models\PayableOrder;

/** Ricevuta per chi ha pagato con i pagamenti protetti: cosa ha comprato e come è protetto fino alla consegna. */
class BuyerOrderNotification extends Notification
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
        $order = $this->order;
        $total = number_format($order->amount_cents / 100, 2, ',', '.').' €';
        $nome = $this->tenant->name;

        $mail = (new MailMessage)
            ->from(config('mail.from.address'), 'Hub Core - '.$nome)
            ->subject(__('Pagamento ricevuto — :nome (:n)', ['nome' => $nome, 'n' => $total]))
            ->greeting(__('Grazie, il tuo pagamento è arrivato!'))
            ->line(__('**Importo pagato:** :n', ['n' => $total]));

        foreach ($order->items as $item) {
            $quantity = (int) ($item['quantity'] ?? 1);
            $mail->line('• '.($quantity > 1 ? $quantity.' × ' : '').($item['title'] ?? __('Articolo')));
        }

        $mail->line($order->release_at
                ? __('🛡️ **Sei protetto:** i soldi restano custoditi da Hub Core e :nome li riceve solo dopo la consegna. Se non ci segnali problemi, vengono consegnati al venditore il :data.', ['nome' => $nome, 'data' => $order->release_at->timezone(config('app.timezone'))->locale(app()->getLocale())->translatedFormat('d F Y')])
                : __('🛡️ **Sei protetto:** i soldi restano custoditi da Hub Core e :nome li riceve solo dopo la consegna.', ['nome' => $nome]))
            ->line(__('**Quando hai ricevuto tutto**, apri la pagina del tuo ordine e premi «Ho ricevuto tutto». **Se qualcosa non va**, premi «Segnala un problema»: il pagamento si ferma subito e, se non si risolve, ti rimborsiamo.'))
            ->action(__('Vedi il tuo ordine'), route('protected.order.show', $order->buyer_token))
            ->line(__('Hai accettato le condizioni di acquisto protetto prima di pagare: :link', ['link' => route('terms.buyer')]))
            ->salutation('Hub Core');

        return $mail;
    }
}
