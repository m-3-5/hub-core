<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Operatore\Operatore;
use App\Models\Operatore\OperatoreApprovazione;
use App\Models\Operatore\OperatoreRegistro;
use App\Models\Operatore\OperatoreToken;
use App\Models\Tenant;
use App\Support\Operatore\Approvazioni;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Profilo attività > Collegamenti: «Collega il tuo assistente IA» (pezzo 5, controllo di Max Junior 19/12/2026).
 * Per esperti: il titolare crea una chiave solo per la sua attività, solo bozze; approva lui, vede il registro, revoca subito.
 * Niente pagamenti, prezzi, cancellazioni, messaggi ai clienti o altre attività. Max Junior resta la strada principale.
 */
class CollegamentiController extends Controller
{
    public function show(Request $request, Tenant $tenant): View
    {
        $operatore = Operatore::where('tenant_id', $tenant->id)->first();
        OperatoreApprovazione::scadiVecchie();

        return view('admin.collegamenti.show', [
            'tenant' => $tenant,
            'titolare' => $request->user()->belongsToTenant($tenant),
            // la chiave la può creare anche Max (Super Admin) per un'attività; le bozze le approva sempre il titolare (24/12/2026)
            'puoCreare' => $request->user()->belongsToTenant($tenant) || $request->user()->isSuperAdmin(),
            'chiavi' => $operatore ? $operatore->token()->get() : collect(),
            'inAttesa' => $operatore ? OperatoreApprovazione::where('operatore_id', $operatore->id)->where('stato', 'in_attesa')->oldest('id')->get() : collect(),
            'registro' => $operatore ? OperatoreRegistro::whereIn('operatore_token_id', $operatore->token()->pluck('id'))->latest('id')->limit(30)->get() : collect(),
            'scope' => OperatoreToken::SCOPE_TITOLARE,
            'oggetti' => $operatore ? OperatoreApprovazione::where('operatore_id', $operatore->id)->where('stato', 'in_attesa')->get()->mapWithKeys(fn ($a) => [$a->id => $this->anteprima($a)]) : collect(),
            'chiaveNuova' => null,
        ]);
    }

    public function crea(Request $request, Tenant $tenant): View|RedirectResponse
    {
        $this->soloTitolare($request, $tenant, true);
        $dati = $request->validate([
            'nome' => ['required', 'string', 'max:60'],
            'giorni' => ['required', 'integer', 'in:7,30,90'],
            'scope' => ['required', 'array', 'min:1'],
            'scope.*' => ['string', 'in:'.implode(',', OperatoreToken::SCOPE_TITOLARE)],
            'capito' => ['accepted'],
        ], ['capito.accepted' => __('Metti la spunta per dire che hai capito cosa può fare la chiave.')]);

        if (Operatore::where('tenant_id', $tenant->id)->first()?->token()->whereNull('revocato_il')->where('scade_il', '>', now())->count() >= 3) {
            return back()->withErrors(['nome' => __('Hai già 3 chiavi attive: revocane una prima di crearne un\'altra.')]);
        }

        $operatore = Operatore::delTitolareDi($tenant, $request->user()->id);
        $operatore->update(['attivo' => true]);
        // Le bozze passano sempre dall'approvazione del titolare: il permesso di chiederla c'è sempre.
        $scope = array_values(array_unique(array_merge($dati['scope'], ['approvazioni:richiedi', 'approvazioni:leggi'])));
        [$token, $chiaro] = OperatoreToken::emetti($operatore, trim(strip_tags($dati['nome'])), $scope, [$tenant->id], (int) $dati['giorni'], $request->user()->id);
        ActivityLog::record($tenant, 'collegamenti.chiave_creata', input: ['nome' => $token->nome, 'giorni' => (int) $dati['giorni'], 'permessi' => $token->scope]);

        // La chiave intera si mostra una volta sola, in questa pagina: non si salva da nessuna parte (solo l'impronta).
        return $this->show($request, $tenant)->with('chiaveNuova', $chiaro);
    }

    public function revoca(Request $request, Tenant $tenant, OperatoreToken $token): RedirectResponse
    {
        $this->soloTitolare($request, $tenant, true);
        abort_unless((int) $token->operatore?->tenant_id === (int) $tenant->id, 404);
        if (! $token->revocato_il) {
            $token->update(['revocato_il' => now()]);
            ActivityLog::record($tenant, 'collegamenti.chiave_revocata', input: ['nome' => $token->nome]);
        }

        return back()->with('success', __('Chiave revocata: da adesso non funziona più.'));
    }

    public function approva(Request $request, Tenant $tenant, OperatoreApprovazione $approvazione, Approvazioni $servizio): RedirectResponse
    {
        $this->soloTitolare($request, $tenant);
        $this->delSuoAssistente($tenant, $approvazione);
        $esito = $servizio->approva($approvazione, $request->user());

        return $esito['ok'] ? back()->with('success', $esito['message']) : back()->withErrors(['approva' => $esito['message']]);
    }

    public function rifiuta(Request $request, Tenant $tenant, OperatoreApprovazione $approvazione, Approvazioni $servizio): RedirectResponse
    {
        $this->soloTitolare($request, $tenant);
        $this->delSuoAssistente($tenant, $approvazione);
        $motivo = $request->validate(['motivo' => ['nullable', 'string', 'max:500']])['motivo'] ?? null;

        return $servizio->rifiuta($approvazione, $request->user(), $motivo)
            ? back()->with('success', __('Bozza rifiutata: non va online.'))
            : back()->withErrors(['approva' => __('Questa richiesta è già stata decisa.')]);
    }

    /** Approva solo chi fa parte dell'attività; creare e revocare le chiavi può anche Max. */
    private function soloTitolare(Request $request, Tenant $tenant, bool $ancheMax = false): void
    {
        abort_unless($request->user()->belongsToTenant($tenant) || ($ancheMax && $request->user()->isSuperAdmin()), 403, __('Lo fa solo il titolare dell\'attività.'));
    }

    /** Titolo e link per vedere la bozza prima di approvarla. */
    private function anteprima(OperatoreApprovazione $a): array
    {
        return match ($a->tipo) {
            'promo' => ['titolo' => (string) \App\Models\Promo::where('tenant_id', $a->tenant_id)->find($a->oggetto_id)?->title, 'link' => ($p = \App\Models\Promo::where('tenant_id', $a->tenant_id)->find($a->oggetto_id)) ? route('admin.promos.show', [$a->tenant, $p]) : null],
            'sito' => ['titolo' => __('Bozza del sito'), 'link' => route('admin.sitebuilder.show', $a->tenant)],
            'prodotto', 'servizio' => ['titolo' => \App\Support\Operatore\Approvazioni::riassunto($a), 'link' => null],
            'promo_modifica' => ['titolo' => __('Versione migliorata della promo «:titolo»', ['titolo' => (string) \App\Models\Promo::where('tenant_id', $a->tenant_id)->find($a->oggetto_id)?->title]), 'link' => null],
            'sito_modifica' => ['titolo' => __('Versione migliorata del sito'), 'link' => route('site.public.show', $a->tenant)],
            default => ['titolo' => $a->tipo, 'link' => null],
        };
    }

    private function delSuoAssistente(Tenant $tenant, OperatoreApprovazione $a): void
    {
        abort_unless((int) $a->tenant_id === (int) $tenant->id && (int) $a->operatore?->tenant_id === (int) $tenant->id, 404);
    }
}
