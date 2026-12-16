<?php

namespace App\Http\Controllers;

use App\Models\Promo;
use App\Models\Tenant;
use App\Notifications\PromoContactRequestNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class PromoPublicController extends Controller
{
    public function show(Tenant $tenant, Promo $promo): View
    {
        abort_unless($promo->tenant_id === $tenant->id, 404);
        abort_unless($promo->status === 'published', 404);
        // Promo tradotta col tasto «Traduci» nella lingua del visitatore (solo in memoria)
        if (app()->getLocale() !== \App\Support\TraduzioniContenuti::linguaDi($tenant)
            && ($tr = \App\Support\TraduzioniContenuti::per($tenant->id, 'promo', (string) $promo->id, app()->getLocale()))) {
            $promo->forceFill(array_intersect_key($tr, array_flip(['title', 'description', 'cta_label'])));
        }

        return view($promo->templateView(), [
            'tenant' => $tenant,
            'promo' => $promo,
            'decorImages' => $promo->decorImages(),
            'shareLinks' => \App\Support\PromoShareLinks::for($promo),
            'isExpiredPromo' => $promo->isExpired(),
        ]);
    }

    public function contact(Request $request, Tenant $tenant, Promo $promo): RedirectResponse
    {
        abort_unless($promo->tenant_id === $tenant->id, 404);
        abort_unless($promo->status === 'published', 404);

        if ($request->filled('website')) {
            return back()->with('contact_success', true);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:190', 'required_without:phone'],
            'phone' => ['nullable', 'string', 'max:30', 'required_without:email'],
            'message' => ['required', 'string', 'max:2000'],
        ]);

        // Il contatto diventa una chat in app (link per email al cliente); i contatti restano liberi.
        $ticket = \App\Support\BuyerChat::start($tenant, $validated, ['promo_id' => $promo->id]);

        $recipients = $tenant->users;

        if ($recipients->isNotEmpty()) {
            try {
                \Illuminate\Support\Facades\Notification::send(
                    $recipients,
                    new PromoContactRequestNotification(
                        $promo,
                        $validated['name'],
                        $validated['email'] ?? null,
                        $validated['phone'] ?? null,
                        $validated['message'],
                        $ticket,
                    ),
                );
            } catch (Throwable $e) {
                // Il messaggio è comunque salvato tra i "Messaggi clienti" del tenant — non far
                // fallire la richiesta solo perché l'email di notifica non è partita.
            }
        }

        return back()->with('contact_success', true);
    }
}
