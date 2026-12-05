<?php

namespace App\Http\Controllers;

use App\Models\Prenotazione;
use App\Models\Tenant;
use App\Support\Impostazioni;
use App\Support\Prenotazioni;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Lato negozio (e Max): la proposta d'acquisto con la chat. Si apre dal link dell'email (firmato, senza password),
 * dall'app inm35.it (account dell'attività) o dal pannello di Max.
 */
class PrenotazioneController extends Controller
{
    public function elenco(Request $request, Tenant $tenant): View
    {
        $this->consentiTenant($request, $tenant);

        return view('prenotazioni.elenco', [
            't' => $tenant,
            'prenotazioni' => Prenotazione::where('tenant_id', $tenant->id)->latest('updated_at')->paginate(30),
        ]);
    }

    public function mostra(Request $request, Prenotazione $prenotazione): View
    {
        if ($request->hasValidSignature()) {
            // Dal link dell'email: per questa sessione apre anche il magazzino e le altre prenotazioni del negozio
            $request->session()->put('magazzino.'.$prenotazione->tenant_id, true);
        }
        $this->consentiTenant($request, $prenotazione->tenant);

        return view('prenotazioni.mostra', ['p' => $prenotazione->load('tenant', 'messaggi', 'prodotto'), 't' => $prenotazione->tenant, 'max' => (bool) $request->user()?->isSuperAdmin()]);
    }

    public function rispondi(Request $request, Prenotazione $prenotazione): RedirectResponse
    {
        $this->consentiTenant($request, $prenotazione->tenant);
        $d = $request->validate(['stato' => ['required', 'in:confermata,non_disponibile,proposta'], 'testo' => ['nullable', 'string', 'max:2000', 'required_if:stato,proposta']],
            ['testo.required_if' => 'Scrivete cosa proponete (prezzo, data, un prodotto simile…).']);
        abort_unless($prenotazione->aperta(), 422, 'Questa prenotazione è chiusa.');
        Prenotazioni::rispondi($prenotazione, $d['stato'], $d['testo'] ?? null, $this->da($request));

        return back()->with('ok', __('Risposta inviata al cliente.'));
    }

    public function scrivi(Request $request, Prenotazione $prenotazione): RedirectResponse
    {
        $this->consentiTenant($request, $prenotazione->tenant);
        $testo = $request->validate(['testo' => ['required', 'string', 'max:2000']])['testo'];
        abort_if($prenotazione->stato === 'annullata', 422, 'Il cliente ha annullato questa prenotazione.');
        Prenotazioni::scrivi($prenotazione, $this->da($request), $testo);

        return back()->with('ok', __('Messaggio inviato.'));
    }

    /** Pannello di Max: tutte le prenotazioni e l'interruttore delle email ai negozi. */
    public function admin(Request $request): View
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);

        return view('prenotazioni.admin', [
            'prenotazioni' => Prenotazione::with('tenant')->withCount('messaggi')->latest('updated_at')->paginate(50),
            'emailAccese' => Prenotazioni::emailAziende(),
        ]);
    }

    public function interruttore(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
        $accese = $request->boolean('accese');
        Impostazioni::set('prenotazioni.email_aziende', $accese ? '1' : '0');

        return back()->with('success', $accese ? __('Email ai negozi ACCESE.') : __('Email ai negozi spente: arrivano solo a te.'));
    }

    private function da(Request $request): string
    {
        $u = $request->user();

        return $u && $u->isSuperAdmin() && ! $u->belongsToTenant(request()->route('prenotazione')?->tenant ?? new Tenant) ? 'max' : 'azienda';
    }

    private function consentiTenant(Request $request, Tenant $tenant): void
    {
        $user = $request->user();
        $ok = ($user && ($user->isSuperAdmin() || $user->belongsToTenant($tenant))) || $request->session()->get('magazzino.'.$tenant->id) === true;
        abort_unless($ok, 403, 'Aprite la prenotazione dal link dell\'email o dalla vostra app inm35.it.');
    }
}
