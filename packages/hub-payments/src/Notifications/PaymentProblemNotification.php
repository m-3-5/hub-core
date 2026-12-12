<?php

namespace M35\HubPayments\Notifications;

use App\Models\Tenant;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use M35\HubPayments\Models\PayableOrder;

/** Email al titolare (e in copia a M 3.5) quando un pagamento è rifiutato o la cassa scade senza pagamento. */
class PaymentProblemNotification extends Notification
{
    private const METHODS = [
        'card' => 'carta', 'klarna' => 'Klarna', 'scalapay' => 'Scalapay', 'paypal' => 'PayPal',
        'sepa_debit' => 'addebito SEPA', 'link' => 'Link', 'satispay' => 'Satispay',
    ];

    public function __construct(
        private readonly Tenant $tenant,
        private readonly PayableOrder $order,
        private readonly string $kind,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $order = $this->order;
        $total = number_format($order->amount_cents / 100, 2, ',', '.').' '.(strtolower($order->currency) === 'eur' ? '€' : strtoupper($order->currency));
        $failed = $this->kind === 'failed';
        $method = $order->payment_method_type ? (self::METHODS[$order->payment_method_type] ?? $order->payment_method_type) : null;

        $mail = (new MailMessage)
            ->from(config('mail.from.address'), 'Hub Core - '.$this->tenant->name)
            ->subject($failed ? __('Pagamento rifiutato — :n', ['n' => $total]) : __('Pagamento non completato — :n', ['n' => $total]))
            ->greeting($failed ? __('Un pagamento è stato rifiutato') : __('Un pagamento non è stato completato'))
            ->line($failed
                ? __('Il cliente ha provato a pagare ma il pagamento non è andato a buon fine. Non è stato addebitato nulla: può riprovare dalla stessa cassa o con un altro metodo.')
                : __('La cassa di Stripe è scaduta senza pagamento: al cliente non è stato addebitato nulla. Per pagare deve rifare il pagamento da capo.'))
            ->line(__('**Importo:** :n', ['n' => $total]))
            ->line(__('**Articoli:**'));

        foreach ((array) $order->items as $item) {
            $quantity = (int) ($item['quantity'] ?? 1);
            $mail->line('• '.($quantity > 1 ? $quantity.' × ' : '').($item['title'] ?? __('Voce')));
        }

        if ($method) {
            $mail->line(__('**Metodo scelto:** :m', ['m' => $method]));
        }
        if ($order->failure_reason) {
            $mail->line(__('**Motivo indicato da Stripe:** :m', ['m' => $order->failure_reason]));
        }
        if ($order->failed_attempts > 1) {
            $mail->line(__('**Tentativi rifiutati:** :n', ['n' => $order->failed_attempts]));
        }

        $mail->line(__('**Dati del cliente:**'))
            ->line(__('Nome: :n', ['n' => $order->customer_name ?: __('non indicato')]))
            ->line(__('Email: :n', ['n' => $order->customer_email ?: __('non indicata')]))
            ->line(__('Telefono: :n', ['n' => $order->customer_phone ?: __('non indicato')]))
            ->line(__('Ordine n. :id del :data', ['id' => $order->id, 'data' => $order->created_at?->timezone(config('app.timezone'))->format('d/m/Y H:i')]))
            ->line(__('Se il cliente ha un account sul sito, vede questo tentativo nei suoi acquisti con il pulsante per pagare di nuovo.'))
            ->salutation('Hub Core');

        if ($order->customer_email) {
            $mail->replyTo($order->customer_email, $order->customer_name ?: null);
        }
        if ($monitor = config('mail.leads_monitor_email')) {
            $mail->bcc($monitor);
        }

        return $mail;
    }
}
