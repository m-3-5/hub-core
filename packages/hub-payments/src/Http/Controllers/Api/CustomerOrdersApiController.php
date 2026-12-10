<?php

namespace M35\HubPayments\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use M35\HubPayments\Models\PayableOrder;
use M35\HubPayments\Models\PayableService;
use M35\HubPayments\Services\StripePaymentLinkService;
use M35\HubPayments\Support\TenantReturnHosts;
use M35\HubPayments\Support\TenantStripeConfig;
use RuntimeException;

/**
 * Storico dei pagamenti di un cliente presso un'attività (per il suo profilo sul sito dell'attività):
 * pagati con ricevuta di Stripe, rifiutati o non completati con il modo per pagare di nuovo.
 * Il sito chiede per l'email del cliente che ha verificato lui stesso (accesso al suo profilo).
 */
class CustomerOrdersApiController extends Controller
{
    public function index(Request $request, string $tenantSlug): JsonResponse
    {
        $tenant = Tenant::where('slug', $tenantSlug)->firstOrFail();
        $email = $request->validate(['email' => ['required', 'email', 'max:190']])['email'];

        $orders = $this->orders($tenant, $email)->latest('id')->limit(100)->get();
        $stripe = ($key = TenantStripeConfig::secretKey($tenant)) ? new StripePaymentLinkService($key) : null;

        return response()->json(['orders' => $orders->map(fn (PayableOrder $order) => $this->present($tenant, $order, $stripe))->values()]);
    }

    /** Paga di nuovo: riapre la cassa se è ancora valida, altrimenti ne apre una nuova con gli stessi articoli. */
    public function retry(Request $request, string $tenantSlug, int $orderId): JsonResponse
    {
        $tenant = Tenant::where('slug', $tenantSlug)->firstOrFail();
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'success_url' => ['required', 'url', 'max:2000'],
            'cancel_url' => ['required', 'url', 'max:2000'],
        ]);

        $order = $this->orders($tenant, $data['email'])->whereKey($orderId)->firstOrFail();

        if ($order->outcome() === 'paid' || $order->outcome() === 'refunded') {
            return response()->json(['message' => 'Questo ordine è già pagato.'], 409);
        }

        if ($order->checkoutStillOpen()) {
            return response()->json(['url' => $order->checkout_url]);
        }

        $quantities = [];
        foreach ((array) $order->items as $item) {
            if (in_array($item['type'] ?? null, ['quote', 'service', 'product'], true) && isset($item['id'])) {
                $quantities[(int) $item['id']] = (int) ($item['quantity'] ?? 1);
            }
        }

        // Preventivo o voce pagata con il suo link: si riparte dal link, se è ancora attivo.
        $link = count($quantities) === 1 ? PayableService::query()
            ->where('tenant_id', $tenant->id)->whereKey(array_key_first($quantities))
            ->where('status', 'active')->whereNotNull('payment_url')->first() : null;

        if ($link && ($link->type === 'quote' || ! $link->published_to_site)) {
            return response()->json(['url' => $link->payment_url]);
        }

        foreach (['success_url', 'cancel_url'] as $field) {
            if (! TenantReturnHosts::allows($tenant, $data[$field])) {
                return response()->json(['message' => 'Indirizzo di ritorno non consentito per questa attività.'], 422);
            }
        }

        $response = $quantities
            ? CheckoutApiController::open($tenant, $quantities, $data['success_url'], $data['cancel_url'], mb_strtolower(trim($data['email'])))
            : null;

        if ($response && $response->getStatusCode() !== 422) {
            return $response;
        }

        // Ordine importato da Stripe o voce non più nel catalogo del sito: nuova cassa con le stesse voci e lo stesso importo.
        try {
            $new = \M35\HubPayments\Support\PaymentRetry::freshCheckout($tenant, $order, $data['success_url'], $data['cancel_url']);
        } catch (RuntimeException $e) {
            Log::warning('Paga di nuovo non riuscito', ['tenant' => $tenant->slug, 'order' => $order->id, 'message' => $e->getMessage()]);

            return response()->json(['message' => 'Non riesco ad aprire la cassa in questo momento. Riprova.'], 502);
        }

        return response()->json(['id' => $new->stripe_session_id, 'url' => $new->checkout_url], 201);
    }

    private function orders(Tenant $tenant, string $email)
    {
        return PayableOrder::query()
            ->where('tenant_id', $tenant->id)
            ->where(fn ($query) => $query->whereNull('flow')->orWhere('flow', '!=', 'protected'))
            ->whereRaw('lower(customer_email) = ?', [mb_strtolower(trim($email))]);
    }

    private function present(Tenant $tenant, PayableOrder $order, ?StripePaymentLinkService $stripe): array
    {
        $outcome = $order->outcome();

        if ($outcome === 'paid' && ! $order->receipt_url && $order->stripe_payment_intent_id && $stripe) {
            try {
                if ($url = $stripe->receiptUrl($order->stripe_payment_intent_id)) {
                    $order->forceFill(['receipt_url' => $url])->save();
                }
            } catch (RuntimeException $e) {
                Log::info('Ricevuta Stripe non disponibile', ['tenant' => $tenant->slug, 'order' => $order->id, 'message' => $e->getMessage()]);
            }
        }

        return [
            'id' => $order->id,
            'status' => $outcome,
            'status_label' => PayableOrder::OUTCOMES[$outcome],
            'items' => array_map(fn ($item) => [
                'title' => $item['title'] ?? 'Voce',
                'quantity' => (int) ($item['quantity'] ?? 1),
                'unit_amount_cents' => (int) ($item['unit_amount_cents'] ?? 0),
            ], (array) $order->items),
            'amount_cents' => $order->amount_cents,
            'currency' => $order->currency,
            'created_at' => $order->created_at?->toIso8601String(),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'refunded_at' => $order->refunded_at?->toIso8601String(),
            'payment_method_type' => $order->payment_method_type,
            'failure_reason' => $outcome === 'failed' ? $order->failure_reason : null,
            'receipt_url' => $outcome === 'paid' ? $order->receipt_url : null,
            'can_retry' => in_array($outcome, ['pending', 'failed', 'expired'], true),
            'retry_starts_over' => ! $order->checkoutStillOpen(),
        ];
    }
}
