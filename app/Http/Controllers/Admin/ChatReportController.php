<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CustomerTicket;
use App\Support\BuyerChat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Solo Max: le chat segnalate o sospette. Le altre chat non compaiono qui; ogni apertura resta scritta. */
class ChatReportController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
        $closed = $request->boolean('chiuse');

        $tickets = CustomerTicket::with('tenant', 'classifiedAd', 'promo', 'payableService')
            ->where(fn ($q) => $q->whereNotNull('reported_at')->orWhereNotNull('suspicious_at'))
            ->when($closed, fn ($q) => $q->whereNotNull('review_closed_at'), fn ($q) => $q->whereNull('review_closed_at'))
            ->orderByRaw('COALESCE(reported_at, suspicious_at) DESC')
            ->paginate(30)->withQueryString();

        return view('admin.segnalazioni.index', compact('tickets', 'closed'));
    }

    public function show(Request $request, CustomerTicket $customerTicket): View
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
        abort_unless($customerTicket->reported_at || $customerTicket->suspicious_at, 404);
        BuyerChat::logAccess($customerTicket, $request->user(), $customerTicket->reported_at ? 'segnalata' : 'sospetta');

        return view('admin.segnalazioni.show', [
            'ticket' => $customerTicket->load('tenant', 'messages', 'classifiedAd', 'promo', 'payableService', 'accesses.user'),
        ]);
    }

    public function write(Request $request, CustomerTicket $customerTicket): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
        abort_unless($customerTicket->reported_at || $customerTicket->suspicious_at, 404);
        $body = $request->validate(['body' => ['required', 'string', 'max:2000']])['body'];
        BuyerChat::write($customerTicket, 'max', $body, $request->user());

        return redirect()->to(route('admin.segnalazioni.show', $customerTicket).'#fondo');
    }

    public function close(Request $request, CustomerTicket $customerTicket): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
        $customerTicket->forceFill(['review_closed_at' => $customerTicket->review_closed_at ? null : now()])->save();

        return redirect()->route('admin.segnalazioni.index')->with('success', $customerTicket->review_closed_at ? __('Segnalazione chiusa.') : __('Segnalazione riaperta.'));
    }
}
