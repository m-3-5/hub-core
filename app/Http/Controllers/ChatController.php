<?php

namespace App\Http\Controllers;

use App\Models\ClassifiedAd;
use App\Models\CustomerTicket;
use App\Models\Promo;
use App\Models\Tenant;
use App\Support\BuyerChat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use M35\HubPayments\Models\PayableService;

/**
 * Lato cliente della chat con chi vende: si apre una chat da prodotti, servizi, annunci o promo,
 * e si rientra con il link segreto arrivato per email (senza password).
 */
class ChatController extends Controller
{
    public function create(Request $request, Tenant $tenant): View
    {
        return view('chat.start', ['tenant' => $tenant, 'context' => $this->context($request, $tenant)]);
    }

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        if ($request->filled('website')) {
            return redirect()->route('chat.create', $tenant);
        }

        $context = $this->context($request, $tenant);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30'],
            'message' => ['required', 'string', 'max:2000'],
        ]);

        $ticket = BuyerChat::start($tenant, $data, $context['ids']);
        $ticket->load('tenant.users', 'classifiedAd');
        // Il primo messaggio a chi vende (con l'avviso giallo se serve).
        foreach (BuyerChat::sellerRecipients($ticket) as $email) {
            try {
                \Illuminate\Support\Facades\Notification::route('mail', $email)
                    ->notify(new \App\Notifications\ChatMessageNotification($ticket, $ticket->messages()->first(), forBuyer: false));
            } catch (\Throwable) {
                // Il messaggio è salvato nei «Messaggi clienti».
            }
        }

        return redirect()->route('chat.show', $ticket->ensureChatToken())->with('ok', __('Messaggio inviato! Ti abbiamo mandato il link della chat per email.'));
    }

    public function show(string $token): View
    {
        $ticket = $this->ticket($token);

        return view('chat.show', ['ticket' => $ticket->load('tenant', 'messages', 'classifiedAd', 'promo', 'payableService')]);
    }

    public function write(Request $request, string $token): RedirectResponse
    {
        $ticket = $this->ticket($token);
        $body = $request->validate(['body' => ['required', 'string', 'max:2000']])['body'];
        BuyerChat::write($ticket, 'cliente', $body);

        return redirect()->to(route('chat.show', $token).'#fondo');
    }

    public function report(Request $request, string $token): RedirectResponse
    {
        $ticket = $this->ticket($token);
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:1000']])['reason'] ?? null;
        BuyerChat::report($ticket, 'cliente', $reason);

        return back()->with('ok', __('Grazie. La segnalazione è arrivata a noi: controlliamo questa chat.'));
    }

    public function block(string $token): RedirectResponse
    {
        $ticket = $this->ticket($token);
        $wasBlocked = $ticket->isBlocked();

        if (! BuyerChat::toggleBlock($ticket, 'cliente')) {
            return back()->withErrors(['body' => __('Questa chat l\'ha bloccata chi vende.')]);
        }

        return back()->with('ok', $wasBlocked ? __('Chat sbloccata: potete scrivervi di nuovo.') : __('Chat bloccata: non riceverai più messaggi da qui.'));
    }

    private function ticket(string $token): CustomerTicket
    {
        abort_unless(strlen($token) >= 32, 404);

        return CustomerTicket::where('chat_token', $token)->firstOrFail();
    }

    /** @return array{ids: array<string, int>, title: ?string} */
    private function context(Request $request, Tenant $tenant): array
    {
        if ($id = $request->integer('servizio')) {
            $s = PayableService::where('tenant_id', $tenant->id)->whereKey($id)->where('status', 'active')->first();
            if ($s) {
                return ['ids' => ['payable_service_id' => $s->id], 'title' => $s->title];
            }
        }
        if ($id = $request->integer('annuncio')) {
            $ad = ClassifiedAd::where('tenant_id', $tenant->id)->whereKey($id)->first();
            if ($ad && $ad->isPublished()) {
                return ['ids' => ['classified_ad_id' => $ad->id], 'title' => $ad->title];
            }
        }
        if ($id = $request->integer('promo')) {
            $p = Promo::where('tenant_id', $tenant->id)->whereKey($id)->where('status', 'published')->first();
            if ($p) {
                return ['ids' => ['promo_id' => $p->id], 'title' => $p->title];
            }
        }

        return ['ids' => [], 'title' => null];
    }
}
