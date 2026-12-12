<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CustomerTicket;
use App\Models\Tenant;
use App\Support\BuyerChat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** «Messaggi clienti» di un'attività: elenco e chat con chi compra. */
class CustomerTicketController extends Controller
{
    public function index(Tenant $tenant): View
    {
        $customerTickets = $tenant->customerTickets()->with(['promo', 'classifiedAd', 'payableService'])->withCount('messages')
            ->orderByRaw('COALESCE(last_message_at, created_at) DESC')->get();

        return view('admin.customer-tickets.index', compact('tenant', 'customerTickets'));
    }

    public function show(Request $request, Tenant $tenant, CustomerTicket $customerTicket): View
    {
        abort_unless($customerTicket->tenant_id === $tenant->id, 404);
        $user = $request->user();
        // Il team M 3.5 che entra dal pannello dell'attività: la lettura resta scritta.
        if ($user?->isSuperAdmin() && ! $user->belongsToTenant($tenant)) {
            BuyerChat::logAccess($customerTicket, $user, 'pannello_attivita');
        }

        return view('admin.customer-tickets.show', [
            'tenant' => $tenant,
            'ticket' => $customerTicket->load('messages', 'promo', 'classifiedAd', 'payableService'),
        ]);
    }

    public function write(Request $request, Tenant $tenant, CustomerTicket $customerTicket): RedirectResponse
    {
        abort_unless($customerTicket->tenant_id === $tenant->id, 404);
        abort_unless($customerTicket->hasChat(), 422, __('Questa persona non ha lasciato l\'email: chiamala.'));
        $body = $request->validate(['body' => ['required', 'string', 'max:2000']])['body'];
        $user = $request->user();
        $sender = $user?->isSuperAdmin() && ! $user->belongsToTenant($tenant) ? 'max' : 'venditore';
        BuyerChat::write($customerTicket, $sender, $body, $user);

        return redirect()->to(route('admin.customer-tickets.show', [$tenant, $customerTicket]).'#fondo');
    }

    public function report(Request $request, Tenant $tenant, CustomerTicket $customerTicket): RedirectResponse
    {
        abort_unless($customerTicket->tenant_id === $tenant->id, 404);
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:1000']])['reason'] ?? null;
        BuyerChat::report($customerTicket, 'venditore', $reason);

        return back()->with('success', __('Grazie. La segnalazione è arrivata a noi: controlliamo questa chat.'));
    }

    public function block(Tenant $tenant, CustomerTicket $customerTicket): RedirectResponse
    {
        abort_unless($customerTicket->tenant_id === $tenant->id, 404);
        $wasBlocked = $customerTicket->isBlocked();

        if (! BuyerChat::toggleBlock($customerTicket, 'venditore')) {
            return back()->withErrors(['body' => __('Questa chat l\'ha bloccata il cliente.')]);
        }

        return back()->with('success', $wasBlocked ? __('Chat sbloccata: potete scrivervi di nuovo.') : __('Chat bloccata: non riceverai più messaggi da qui.'));
    }

    public function toggleStatus(Tenant $tenant, CustomerTicket $customerTicket): RedirectResponse
    {
        abort_unless($customerTicket->tenant_id === $tenant->id, 404);

        $customerTicket->update([
            'status' => $customerTicket->isNew() ? 'handled' : 'new',
        ]);

        return back();
    }
}
