<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CustomerTicket;
use App\Models\Operatore\Operatore;
use App\Models\Operatore\OperatoreApprovazione;
use App\Models\Operatore\OperatoreRegistro;
use App\Models\Operatore\OperatoreToken;
use App\Models\Promo;
use App\Models\Tenant;
use App\Support\Operatore\Approvazioni;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use M35\HubSitebuilder\Models\GeneratedSite;

/**
 * Solo Max: gli operatori (bot) come Max Junior, le loro chiavi e le approvazioni.
 * La chiave si vede una volta sola, subito dopo averla creata; poi resta solo l'impronta.
 */
class OperatoriController extends Controller
{
    public function index(Request $request): View
    {
        $this->soloMax($request);

        return view('admin.operatori.index', [
            'operatori' => Operatore::with('token')->orderBy('nome')->get(),
            'scope' => OperatoreToken::SCOPE,
            'tenantNomi' => Tenant::whereIn('id', OperatoreToken::pluck('tenant_ids')->flatten()->unique()->all())->pluck('slug', 'id'),
            'registro' => OperatoreRegistro::latest('id')->limit(50)->get(),
            'inAttesa' => OperatoreApprovazione::where('stato', 'in_attesa')->count(),
            'consensi' => \App\Models\Operatore\OperatoreConsenso::with('tenant')->latest('id')->limit(30)->get(),
            'tokenNuovo' => null,
        ]);
    }

    public function creaOperatore(Request $request): RedirectResponse
    {
        $this->soloMax($request);
        $nome = $request->validate(['nome' => ['required', 'string', 'max:80']])['nome'];
        Operatore::create(['nome' => trim(strip_tags($nome)), 'creato_da' => $request->user()->id]);

        return back()->with('success', __('Operatore creato. Ora crea la sua chiave.'));
    }

    public function attivaDisattiva(Request $request, Operatore $operatore): RedirectResponse
    {
        $this->soloMax($request);
        $operatore->update(['attivo' => ! $operatore->attivo]);
        \App\Support\JuniorPresenza::dimentica();

        return back()->with('success', $operatore->attivo ? __('Operatore riattivato.') : __('Operatore disattivato: le sue chiavi non funzionano più.'));
    }

    /** Interruttore di Max (20/12/2026): spegne o accende tutti gli operatori di Max. Spento → per tutti risponde Max automatico. */
    public function interruttore(Request $request): RedirectResponse
    {
        $this->soloMax($request);
        $accendi = \App\Support\JuniorPresenza::spentoDaMax();
        Operatore::whereNull('tenant_id')->update(['attivo' => $accendi]);
        \App\Support\JuniorPresenza::dimentica();
        \Illuminate\Support\Facades\Log::info('Interruttore Max Junior', ['acceso' => $accendi, 'da' => $request->user()->email]);

        return back()->with('success', $accendi ? __('Max Junior acceso: risponde lui quando è collegato.') : __('Max Junior spento: per tutti risponde Max automatico.'));
    }

    /** Mostra la chiave in questa pagina e basta: non passa dalla sessione e non si salva in chiaro. */
    public function creaToken(Request $request, Operatore $operatore): View|RedirectResponse
    {
        $this->soloMax($request);
        $dati = $request->validate([
            'nome' => ['required', 'string', 'max:80'],
            'attivita' => ['required', 'string', 'max:2000'],
            'scope' => ['required', 'array', 'min:1'],
            'scope.*' => ['string', 'in:'.implode(',', OperatoreToken::SCOPE)],
            'giorni' => ['required', 'integer', 'min:1', 'max:365'],
        ]);

        $slugs = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $dati['attivita']))));
        $tenants = Tenant::whereIn('slug', $slugs)->pluck('id', 'slug');
        $mancanti = array_diff($slugs, $tenants->keys()->all());
        if ($tenants->isEmpty() || $mancanti) {
            return back()->withInput()->withErrors(['attivita' => __('Attività non trovate: :elenco', ['elenco' => implode(', ', $mancanti ?: $slugs)])]);
        }

        [$token, $chiaro] = OperatoreToken::emetti($operatore, trim(strip_tags($dati['nome'])), $dati['scope'], $tenants->values()->all(), (int) $dati['giorni'], $request->user()->id);

        return view('admin.operatori.index', [
            'operatori' => Operatore::with('token')->orderBy('nome')->get(),
            'scope' => OperatoreToken::SCOPE,
            'tenantNomi' => Tenant::whereIn('id', OperatoreToken::pluck('tenant_ids')->flatten()->unique()->all())->pluck('slug', 'id'),
            'registro' => OperatoreRegistro::latest('id')->limit(50)->get(),
            'inAttesa' => OperatoreApprovazione::where('stato', 'in_attesa')->count(),
            'consensi' => \App\Models\Operatore\OperatoreConsenso::with('tenant')->latest('id')->limit(30)->get(),
            'tokenNuovo' => ['chiaro' => $chiaro, 'token' => $token, 'operatore' => $operatore],
        ]);
    }

    /** La chiave segue i consensi: vale per ogni attività che dà il consenso, e può leggere le richieste «Crea con Max Junior». */
    public function segueConsensi(Request $request, OperatoreToken $token): RedirectResponse
    {
        $this->soloMax($request);
        abort_if($token->revocato_il || $token->operatore?->delTitolare(), 404);
        $token->update([
            'tenant_ids' => [OperatoreToken::TUTTE_COL_CONSENSO],
            'scope' => array_values(array_unique(array_merge($token->scope ?? [], OperatoreToken::SCOPE_SEGUE_CONSENSI))),
        ]);

        return back()->with('success', __('Fatto: la chiave segue i consensi e ha tutti i permessi di Max Junior. Ogni attività che attiva Max Junior compare da sola.'));
    }

    public function revocaToken(Request $request, OperatoreToken $token): RedirectResponse
    {
        $this->soloMax($request);
        if (! $token->revocato_il) {
            $token->update(['revocato_il' => now()]);
        }

        return back()->with('success', __('Chiave revocata: da adesso non funziona più.'));
    }

    public function approvazioni(Request $request): View
    {
        $this->soloMax($request);
        OperatoreApprovazione::scadiVecchie();

        $inAttesa = OperatoreApprovazione::with('tenant', 'operatore')->where('stato', 'in_attesa')->oldest('id')->get();

        return view('admin.operatori.approvazioni', [
            'inAttesa' => $inAttesa,
            'oggetti' => $inAttesa->mapWithKeys(fn (OperatoreApprovazione $a) => [$a->id => $this->oggetto($a)]),
            'decise' => OperatoreApprovazione::with('tenant', 'operatore', 'decisoDa')->where('stato', '!=', 'in_attesa')->latest('updated_at')->limit(30)->get(),
        ]);
    }

    public function approva(Request $request, OperatoreApprovazione $approvazione, Approvazioni $servizio): RedirectResponse
    {
        $this->soloMax($request);
        if (! $approvazione->operatore?->delTitolare() && ! \App\Models\Operatore\OperatoreConsenso::attivo((int) $approvazione->tenant_id)) {
            return back()->withErrors(['approva' => __('Il titolare non ha dato il consenso a Max Junior (o l\'ha revocato): non si può approvare.')]);
        }
        $esito = $servizio->approva($approvazione, $request->user());

        return $esito['ok'] ? back()->with('success', $esito['message']) : back()->withErrors(['approva' => $esito['message']]);
    }

    public function rifiuta(Request $request, OperatoreApprovazione $approvazione, Approvazioni $servizio): RedirectResponse
    {
        $this->soloMax($request);
        $motivo = $request->validate(['motivo' => ['nullable', 'string', 'max:1000']])['motivo'] ?? null;

        return $servizio->rifiuta($approvazione, $request->user(), $motivo)
            ? back()->with('success', __('Rifiutata. L\'operatore lo vede alla prossima lettura.'))
            : back()->withErrors(['approva' => __('Questa richiesta è già stata decisa.')]);
    }

    public function ripristina(Request $request, OperatoreApprovazione $approvazione, Approvazioni $servizio): RedirectResponse
    {
        $this->soloMax($request);
        $esito = $servizio->ripristina($approvazione, $request->user());

        return $esito['ok'] ? back()->with('success', $esito['message']) : back()->withErrors(['approva' => $esito['message']]);
    }

    private function soloMax(Request $request): void
    {
        abort_unless((bool) $request->user()?->isSuperAdmin(), 403);
    }

    /** Cosa c'è da approvare, per l'anteprima nella pagina. */
    private function oggetto(OperatoreApprovazione $a): ?array
    {
        return match ($a->tipo) {
            'sito' => ($s = GeneratedSite::where('tenant_id', $a->tenant_id)->find($a->oggetto_id)) ? [
                'titolo' => $s->answers['tagline'] ?? '',
                'testo' => $s->answers['extra'] ?? '',
                'righe' => collect($s->answers['services'] ?? [])->map(fn ($x) => is_array($x) ? trim(($x['icon'] ?? '').' '.($x['name'] ?? '').' — '.($x['line'] ?? '')) : (string) $x)->all(),
                'lingua' => $s->answers['lingua'] ?? 'it',
                'link' => route('admin.sitebuilder.show', $a->tenant),
            ] : null,
            'promo' => ($p = Promo::where('tenant_id', $a->tenant_id)->find($a->oggetto_id)) ? [
                'titolo' => $p->title,
                'testo' => (string) $p->description,
                'righe' => array_filter([$p->cta_label]),
                'lingua' => null,
                'link' => route('admin.promos.show', [$a->tenant, $p]),
            ] : null,
            'risposta_ticket' => ($t = CustomerTicket::where('tenant_id', $a->tenant_id)->with('messages')->find($a->oggetto_id)) ? [
                'titolo' => __('Risposta a :nome', ['nome' => $t->name]),
                'testo' => (string) ($a->dati['testo'] ?? ''),
                'righe' => $t->messages->take(-3)->map(fn ($m) => $m->sender.': '.Str::limit($m->body, 200))->all(),
                'lingua' => $a->dati['lingua'] ?? null,
                'link' => route('admin.customer-tickets.show', [$a->tenant, $t]),
            ] : null,
            'promo_modifica', 'sito_modifica' => ($x = \App\Support\Operatore\Proposte::oggetto($a)) ? [
                'titolo' => $a->tipo === 'promo_modifica' ? __('Versione migliorata della promo «:titolo»', ['titolo' => $x->title]) : __('Versione migliorata del sito'),
                'testo' => '',
                'righe' => [],
                'lingua' => null,
                'link' => $a->tipo === 'promo_modifica' ? route('admin.promos.show', [$a->tenant, $x]) : route('site.public.show', $a->tenant),
            ] : null,
            'prodotto', 'servizio' => [
                'titolo' => (string) ($a->dati['titolo'] ?? ''),
                'testo' => (string) ($a->dati['descrizione'] ?? ''),
                'righe' => [__('Prezzo proposto: :euro €', ['euro' => number_format(((int) ($a->dati['prezzo_cents'] ?? 0)) / 100, 2, ',', '.')])],
                'lingua' => null,
                'link' => route('admin.products.index', $a->tenant),
            ],
            default => null,
        };
    }
}
