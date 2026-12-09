<?php

namespace M35\HubPayments\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use M35\HubPayments\Models\PayableOrder;
use M35\HubPayments\Models\StripePayout;
use M35\HubPayments\Support\OrderSummary;
use M35\HubPayments\Support\PaymentRetry;
use M35\HubPayments\Support\PaymentsAccess;
use M35\HubPayments\Support\PaymentsBrowser;
use M35\HubPayments\Support\StripeHistory;
use M35\HubPayments\Support\TenantCommission;
use Throwable;

/**
 * Ordini e pagamenti del tenant: tutti gli esiti (pagati, rifiutati, non completati, rimborsati), anche quelli importati
 * da Stripe, con clienti, bonifici e i comandi per sistemare. Le sezioni visibili le sceglie il super admin.
 */
class OrderController extends Controller
{
    public function index(Request $request, Tenant $tenant): View
    {
        $user = $request->user();
        $all = PaymentsAccess::allows($tenant, 'pagamenti', $user);
        $filter = $all ? $request->query('esito') : 'paid';
        $orders = PaymentsBrowser::orders($tenant, $filter, $request->query('q'))->paginate(50)->withQueryString();

        return view('hub-payments::admin.orders.index', [
            'tenant' => $tenant,
            'orders' => $orders,
            'filter' => $filter,
            'search' => (string) $request->query('q'),
            'counts' => $all ? PaymentsBrowser::counts($tenant) : null,
            'summary' => OrderSummary::byChannel($tenant),
            'thisMonth' => OrderSummary::byChannel($tenant, now()->format('Y-m')),
            'overview' => PaymentsAccess::allows($tenant, 'riepilogo', $user) ? PaymentsBrowser::summary($tenant) : null,
            'commissionActive' => TenantCommission::isActive($tenant) || collect($orders->items())->sum('commission_cents') > 0,
            'can' => fn (string $section) => PaymentsAccess::allows($tenant, $section, $user),
            'sections' => PaymentsAccess::sections($tenant),
            'superAdmin' => (bool) $user?->isSuperAdmin(),
        ]);
    }

    public function customers(Request $request, Tenant $tenant): View
    {
        abort_unless(PaymentsAccess::allows($tenant, 'clienti', $request->user()), 403);
        $list = PaymentsBrowser::customers($tenant, $request->query('q'));
        $page = max(1, (int) $request->query('page', 1));

        return view('hub-payments::admin.orders.customers', [
            'tenant' => $tenant,
            'customers' => $list->forPage($page, 50)->values(),
            'total' => $list->count(),
            'page' => $page,
            'lastPage' => max(1, (int) ceil($list->count() / 50)),
            'search' => (string) $request->query('q'),
        ]);
    }

    public function payouts(Request $request, Tenant $tenant): View
    {
        abort_unless(PaymentsAccess::allows($tenant, 'bonifici', $request->user()), 403);

        return view('hub-payments::admin.orders.payouts', [
            'tenant' => $tenant,
            'payouts' => StripePayout::query()->where('tenant_id', $tenant->id)->orderByDesc('stripe_created_at')->limit(200)->get(),
        ]);
    }

    public function sync(Request $request, Tenant $tenant, int $order): RedirectResponse
    {
        abort_unless(PaymentsAccess::allows($tenant, 'azioni', $request->user()), 403);
        $model = $this->find($tenant, $order);

        try {
            $model = StripeHistory::for($tenant)?->order($model) ?? $model;
        } catch (Throwable $e) {
            return back()->with('warning', __('Stripe non risponde: :m', ['m' => $e->getMessage()]));
        }

        return back()->with('success', __('Ordine n. :id controllato su Stripe: :esito.', ['id' => $model->id, 'esito' => __(PayableOrder::OUTCOMES[$model->outcome()])]));
    }

    public function link(Request $request, Tenant $tenant, int $order): RedirectResponse
    {
        abort_unless(PaymentsAccess::allows($tenant, 'azioni', $request->user()), 403);
        $model = $this->find($tenant, $order);

        if (! PaymentsBrowser::present($model)['can_send_link']) {
            return back()->with('warning', __('Questo ordine è già pagato o non si può ripagare.'));
        }

        $site = $tenant->website ?: url('/');

        try {
            $new = PaymentRetry::freshCheckout($tenant, $model, $site, $site);
        } catch (Throwable $e) {
            return back()->with('warning', __('Stripe non ha creato il link: :m', ['m' => $e->getMessage()]));
        }

        return back()->with('success', __('Nuovo link di pagamento (valido 24 ore), da mandare al cliente: :url', ['url' => $new->checkout_url]));
    }

    public function note(Request $request, Tenant $tenant, int $order): RedirectResponse
    {
        abort_unless(PaymentsAccess::allows($tenant, 'azioni', $request->user()), 403);
        $model = $this->find($tenant, $order);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000'], 'resolved' => ['nullable', 'boolean']]);

        $model->staff_note = $data['note'] ?? $model->staff_note;
        $model->resolved_at = ($data['resolved'] ?? false) ? ($model->resolved_at ?? now()) : null;
        $model->save();

        return back()->with('success', __('Ordine n. :id aggiornato.', ['id' => $model->id]));
    }

    public function refresh(Request $request, Tenant $tenant): RedirectResponse
    {
        abort_unless(PaymentsAccess::allows($tenant, 'azioni', $request->user()), 403);
        $history = StripeHistory::for($tenant);

        if (! $history) {
            return back()->with('warning', __('Stripe non è collegato a questa attività.'));
        }

        try {
            $stats = $history->run(now()->subDays(30));
        } catch (Throwable $e) {
            return back()->with('warning', __('Stripe non risponde: :m', ['m' => $e->getMessage()]));
        }

        return back()->with('success', __('Aggiornato da Stripe (ultimi 30 giorni): :n nuovi, :m aggiornati.', ['n' => $stats['nuovi'], 'm' => $stats['aggiornati']]));
    }

    /** Solo il super admin sceglie cosa vede l'attività. */
    public function sections(Request $request, Tenant $tenant): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
        PaymentsAccess::store($tenant, (array) $request->input('sections', []));

        return back()->with('success', __('Sezioni visibili all\'attività aggiornate.'));
    }

    private function find(Tenant $tenant, int $order): PayableOrder
    {
        return PayableOrder::query()->where('tenant_id', $tenant->id)->whereKey($order)->firstOrFail();
    }
}
