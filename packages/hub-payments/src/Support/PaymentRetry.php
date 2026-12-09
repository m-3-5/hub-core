<?php

namespace M35\HubPayments\Support;

use App\Models\Tenant;
use M35\HubPayments\Http\Controllers\Api\CheckoutApiController;
use M35\HubPayments\Models\PayableOrder;
use M35\HubPayments\Services\StripePaymentLinkService;
use RuntimeException;

/**
 * Nuova cassa di Stripe con gli stessi articoli e lo stesso importo di un ordine non pagato (anche importato da Stripe):
 * il titolare manda il link al cliente. È un ordine nuovo dell'hub, quindi l'esito arriva con email e storico come gli altri.
 */
class PaymentRetry
{
    public static function freshCheckout(Tenant $tenant, PayableOrder $from, string $successUrl, string $cancelUrl): PayableOrder
    {
        $key = TenantStripeConfig::secretKey($tenant) ?? throw new RuntimeException('Pagamenti non attivi per questa attività.');

        $items = array_values(array_filter((array) $from->items, fn ($i) => (int) ($i['unit_amount_cents'] ?? 0) > 0));
        $sum = array_sum(array_map(fn ($i) => (int) $i['unit_amount_cents'] * max(1, (int) ($i['quantity'] ?? 1)), $items));

        // Sconti o voci senza prezzo: una sola voce con l'importo dell'ordine.
        if (! $items || $sum !== (int) $from->amount_cents) {
            $title = implode(', ', array_map(fn ($i) => $i['title'] ?? 'Voce', (array) $from->items)) ?: 'Pagamento';
            $items = [['title' => mb_substr($title, 0, 250), 'quantity' => 1, 'unit_amount_cents' => (int) $from->amount_cents]];
        }

        $order = PayableOrder::create([
            'tenant_id' => $tenant->id,
            'channel' => 'site',
            'source' => 'hub',
            'status' => 'pending',
            'items' => $items,
            'currency' => $from->currency ?: 'eur',
            'amount_cents' => (int) $from->amount_cents,
            'customer_email' => $from->customer_email,
            'customer_name' => $from->customer_name,
            'customer_phone' => $from->customer_phone,
            'staff_note' => 'Nuovo link per l\'ordine n. '.$from->id,
        ]);

        $fields = [
            'mode' => 'payment',
            'success_url' => CheckoutApiController::withSessionId($successUrl),
            'cancel_url' => $cancelUrl,
            'phone_number_collection[enabled]' => 'true',
            'client_reference_id' => (string) $order->id,
            'metadata[hub_order_id]' => (string) $order->id,
            'metadata[hub_tenant]' => $tenant->slug,
            'metadata[hub_retry_of]' => (string) $from->id,
            'payment_intent_data[metadata][hub_order_id]' => (string) $order->id,
        ];

        foreach ($items as $i => $item) {
            $fields["line_items[$i][price_data][currency]"] = $order->currency;
            $fields["line_items[$i][price_data][unit_amount]"] = (int) $item['unit_amount_cents'];
            $fields["line_items[$i][price_data][product_data][name]"] = mb_substr((string) ($item['title'] ?? 'Voce'), 0, 250);
            $fields["line_items[$i][quantity]"] = max(1, (int) ($item['quantity'] ?? 1));
        }

        if ($order->customer_email) {
            $fields['customer_email'] = $order->customer_email;
        }

        try {
            $session = (new StripePaymentLinkService($key))->createCheckoutSession($fields);
        } catch (RuntimeException $e) {
            $order->delete();

            throw $e;
        }

        $host = strtolower((string) parse_url($session['url'] ?? '', PHP_URL_HOST));

        if ($host !== 'stripe.com' && ! str_ends_with($host, '.stripe.com')) {
            $order->delete();

            throw new RuntimeException('Risposta di pagamento non valida.');
        }

        $order->update(['stripe_session_id' => $session['id'], 'checkout_url' => $session['url']]);

        $note = trim(($from->staff_note ? $from->staff_note."\n" : '').'Mandato un nuovo link di pagamento il '.now()->format('d/m/Y H:i').' (ordine n. '.$order->id.').');
        $from->forceFill(['staff_note' => mb_substr($note, 0, 2000)])->save();

        return $order;
    }
}
