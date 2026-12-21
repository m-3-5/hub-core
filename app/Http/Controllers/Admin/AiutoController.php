<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Operatore\OperatoreApprovazione;
use App\Models\Promo;
use App\Models\RichiestaMaxJunior;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\NewTicketNotification;
use App\Support\MaxJuniorStato;
use App\Support\Operatore\Approvazioni;
use App\Support\Operatore\BozzaAnteprima;
use App\Support\PayPerUse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\View\View;

/**
 * «Aiuto e assistenza» e «Crea con Max Junior» (Max 19/12/2026).
 * Con consenso e token: chiedi a Max Junior, lui prepara la bozza, tu approvi. Token finiti o niente consenso:
 * Max automatico (creazione guidata) e i messaggi arrivano a Max.
 */
class AiutoController extends Controller
{
    /** Bozze di Max Junior che il titolare decide qui (anche le versioni migliorate di quello che è online). */
    private const TIPI = ['promo', 'sito', 'prodotto', 'servizio', 'promo_modifica', 'sito_modifica'];

    public function show(Request $request, Tenant $tenant): View
    {
        OperatoreApprovazione::scadiVecchie();
        $daApprovare = OperatoreApprovazione::where('tenant_id', $tenant->id)->where('stato', 'in_attesa')
            ->whereIn('tipo', self::TIPI)->whereHas('operatore', fn ($q) => $q->whereNull('tenant_id'))->oldest('id')->get();

        return view('admin.aiuto.show', [
            'tenant' => $tenant,
            'mj' => MaxJuniorStato::per($tenant),
            'titolare' => $request->user()->lavoraPer($tenant),
            'richieste' => RichiestaMaxJunior::where('tenant_id', $tenant->id)->latest('id')->limit(10)->get(),
            'daApprovare' => $daApprovare,
            'anteprime' => $daApprovare->mapWithKeys(fn ($a) => [$a->id => $this->anteprima($tenant, $a)]),
            // Cambiate da Junior negli ultimi 30 giorni: si può tornare alla versione di prima
            'cambiate' => OperatoreApprovazione::where('tenant_id', $tenant->id)->where('stato', 'approvata')
                ->whereIn('tipo', \App\Support\Operatore\Proposte::TIPI)->where('deciso_il', '>', now()->subDays(30))->latest('deciso_il')->limit(10)->get(),
        ]);
    }

    /** Il titolare chiede a Max Junior. Se Max Junior non può (niente consenso o token finiti) il messaggio va a Max. */
    public function richiesta(Request $request, Tenant $tenant): RedirectResponse
    {
        abort_unless($request->user()->lavoraPer($tenant), 403, __('Lo fa solo il titolare dell\'attività.'));
        $dati = $request->validate([
            'tipo' => ['required', 'in:'.implode(',', RichiestaMaxJunior::TIPI)],
            'testo' => ['required', 'string', 'min:5', 'max:2000'],
        ], ['testo.min' => __('Scrivi qualche parola in più: cosa vuoi che prepari?')]);
        $testo = trim(strip_tags($dati['testo']));
        $mj = MaxJuniorStato::per($tenant);

        if ($mj['stato'] !== 'attivo') {
            $this->messaggioAMax($request, $tenant, match ($mj['stato']) {
                'finiti' => __('Richiesta per Max (token di Max Junior finiti) — :tipo: :testo', ['tipo' => $dati['tipo'], 'testo' => $testo]),
                'assente' => __('Richiesta per Max (Max Junior non collegato) — :tipo: :testo', ['tipo' => $dati['tipo'], 'testo' => $testo]),
                default => __('Richiesta per Max (Max Junior non attivo) — :tipo: :testo', ['tipo' => $dati['tipo'], 'testo' => $testo]),
            });

            return back()->with('success', __('Messaggio inviato a Max: ti rispondiamo entro 24 ore.'));
        }

        $r = RichiestaMaxJunior::create(['tenant_id' => $tenant->id, 'user_id' => $request->user()->id, 'tipo' => $dati['tipo'], 'testo' => $testo, 'stato' => 'nuova']);
        ActivityLog::record($tenant, 'max_junior.richiesta', input: ['tipo' => $r->tipo], subject: $r);

        return back()->with('success', __('Fatto: Max Junior ha ricevuto la richiesta. Quando la bozza è pronta la trovi qui e la approvi tu.'));
    }

    public function approva(Request $request, Tenant $tenant, OperatoreApprovazione $approvazione, Approvazioni $servizio): RedirectResponse
    {
        $this->suaBozza($request, $tenant, $approvazione);
        if (! \App\Models\Operatore\OperatoreConsenso::attivo($tenant->id)) {
            return back()->withErrors(['approva' => __('Max Junior non è attivo per la tua attività: riattivalo per approvare le sue bozze.')]);
        }
        $esito = $servizio->approva($approvazione, $request->user());
        if ($esito['ok']) {
            RichiestaMaxJunior::where('approvazione_id', $approvazione->id)->update(['stato' => 'pronta']);
        }

        return $esito['ok'] ? back()->with('success', $esito['message']) : back()->withErrors(['approva' => $esito['message']]);
    }

    /** «Torna a prima»: rimette la versione di prima di una modifica approvata. */
    public function ripristina(Request $request, Tenant $tenant, OperatoreApprovazione $approvazione, Approvazioni $servizio): RedirectResponse
    {
        $this->suaBozza($request, $tenant, $approvazione);
        $esito = $servizio->ripristina($approvazione, $request->user());

        return $esito['ok'] ? back()->with('success', $esito['message']) : back()->withErrors(['approva' => $esito['message']]);
    }

    public function rifiuta(Request $request, Tenant $tenant, OperatoreApprovazione $approvazione, Approvazioni $servizio): RedirectResponse
    {
        $this->suaBozza($request, $tenant, $approvazione);
        $motivo = $request->validate(['motivo' => ['nullable', 'string', 'max:500']])['motivo'] ?? null;

        return $servizio->rifiuta($approvazione, $request->user(), $motivo)
            ? back()->with('success', __('Bozza rifiutata: non va online.'))
            : back()->withErrors(['approva' => __('Questa richiesta è già stata decisa.')]);
    }

    /** Anteprima grande di una bozza, aperta dalla scheda in chat: video/immagine, sito com'è con la bozza, prima/dopo, i tasti. */
    public function bozza(Request $request, Tenant $tenant, OperatoreApprovazione $approvazione): View
    {
        abort_unless((int) $approvazione->tenant_id === (int) $tenant->id && in_array($approvazione->tipo, self::TIPI, true), 404);
        OperatoreApprovazione::scadiVecchie();
        $approvazione->refresh();
        $o = BozzaAnteprima::oggetto($approvazione);

        return view('admin.aiuto.bozza', [
            'tenant' => $tenant,
            'a' => $approvazione,
            'scheda' => BozzaAnteprima::scheda($approvazione),
            'oggetto' => $o ?: null,
            'info' => $o === false ? null : $this->anteprima($tenant, $approvazione),
            'titolare' => $request->user()->lavoraPer($tenant),
            'proposta' => in_array($approvazione->tipo, \App\Support\Operatore\Proposte::TIPI, true),
        ]);
    }

    /** Il sito come sarà con la bozza di Junior (per la proposta: le modifiche solo in memoria, online non cambia niente). */
    public function bozzaSito(Request $request, Tenant $tenant, OperatoreApprovazione $approvazione): \Illuminate\Http\Response
    {
        abort_unless((int) $approvazione->tenant_id === (int) $tenant->id && in_array($approvazione->tipo, ['sito', 'sito_modifica'], true), 404);
        $site = BozzaAnteprima::sitoInAnteprima($approvazione);
        abort_unless($site && filled($site->answers['tagline'] ?? null), 404);
        $base = \M35\HubSitebuilder\Services\SiteTranslations::base($site);

        return response()->view('hub-sitebuilder::public.show', [
            'tenant' => $tenant,
            'site' => $site,
            'lang' => $base,
            'base' => $base,
            'langs' => \M35\HubSitebuilder\Services\SiteTranslations::active($site),
            'localAnswers' => $site->answers ?? [],
            'anteprimaJunior' => true,
        ])->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /** «Modifica»: il titolare dice a Junior cosa cambiare nella bozza; la bozza resta lì finché non arriva quella nuova. */
    public function modifica(Request $request, Tenant $tenant, OperatoreApprovazione $approvazione): RedirectResponse
    {
        $this->suaBozza($request, $tenant, $approvazione);
        $testo = trim(strip_tags($request->validate(['testo' => ['required', 'string', 'min:3', 'max:1000']], [
            'testo.min' => __('Scrivi qualche parola in più: cosa vuoi cambiare?'),
        ])['testo']));
        if (! $approvazione->inAttesa()) {
            return back()->withErrors(['approva' => __('Questa richiesta è già stata decisa.')]);
        }
        $tipo = ['promo_modifica' => 'promo', 'sito_modifica' => 'sito'][$approvazione->tipo] ?? $approvazione->tipo;
        $richiesta = __('Cambia la bozza n. :id (:tipo): :testo', ['id' => $approvazione->id, 'tipo' => $approvazione->tipo, 'testo' => $testo]);

        if (MaxJuniorStato::per($tenant)['stato'] !== 'attivo') {
            $this->messaggioAMax($request, $tenant, __('Richiesta per Max (Max Junior non disponibile) — :tipo: :testo', ['tipo' => $tipo, 'testo' => $richiesta]));

            return back()->with('success', __('Messaggio inviato a Max: ti rispondiamo entro 24 ore.'));
        }

        $r = RichiestaMaxJunior::create(['tenant_id' => $tenant->id, 'user_id' => $request->user()->id, 'tipo' => $tipo, 'testo' => $richiesta, 'stato' => 'nuova', 'approvazione_id' => $approvazione->id]);
        ActivityLog::record($tenant, 'max_junior.richiesta', input: ['tipo' => $r->tipo, 'da' => 'modifica', 'approvazione_id' => $approvazione->id], subject: $r);
        \App\Models\ChatJuniorMessaggio::create(['tenant_id' => $tenant->id, 'ruolo' => 'sistema', 'richiesta_id' => $r->id,
            'testo' => __('Junior ha ricevuto la modifica: «:testo». La bozza nuova arriva qui.', ['testo' => \Illuminate\Support\Str::limit($testo, 200)])]);

        return back()->with('success', __('Fatto: Junior cambia la bozza. Quando è pronta la trovi nella chat.'));
    }

    private function suaBozza(Request $request, Tenant $tenant, OperatoreApprovazione $a): void
    {
        abort_unless($request->user()->lavoraPer($tenant), 403, __('Lo fa solo il titolare dell\'attività.'));
        abort_unless((int) $a->tenant_id === (int) $tenant->id && in_array($a->tipo, self::TIPI, true), 404);
    }

    private function messaggioAMax(Request $request, Tenant $tenant, string $testo): void
    {
        $ticket = $tenant->tickets()->create([
            'user_id' => $request->user()->id, 'context_type' => 'max-junior', 'context_label' => 'Max Junior',
            'message' => \Illuminate\Support\Str::limit($testo, 2000, ''), 'status' => 'open',
        ]);
        Notification::send(User::where('is_super_admin', true)->get(), new NewTicketNotification($ticket));
    }

    /** @return array{titolo: string, link: ?string, conferma: ?string} */
    private function anteprima(Tenant $tenant, OperatoreApprovazione $a): array
    {
        if ($a->tipo === 'promo_modifica') {
            $p = Promo::where('tenant_id', $tenant->id)->find($a->oggetto_id);

            return ['titolo' => __('Versione migliorata della promo «:titolo»', ['titolo' => (string) $p?->title]), 'link' => $p?->isPublished() ? $p->publicUrl() : null, 'conferma' => null];
        }
        if ($a->tipo === 'sito_modifica') {
            // il sito con le modifiche di Junior, non quello online adesso (Max 21/12/2026)
            return ['titolo' => __('Versione migliorata del sito'), 'link' => route('admin.aiuto.bozza.sito', [$tenant, $a->id]), 'conferma' => null];
        }
        if ($a->tipo === 'promo') {
            $p = Promo::where('tenant_id', $tenant->id)->find($a->oggetto_id);

            return ['titolo' => (string) $p?->title, 'link' => $p ? route('admin.promos.show', [$tenant, $p]) : null, 'conferma' => $p ? PayPerUse::conferma($tenant, 'promo', $p->id) : null];
        }

        if (in_array($a->tipo, ['prodotto', 'servizio'], true)) {
            return ['titolo' => \App\Support\Operatore\Approvazioni::riassunto($a), 'link' => null, 'conferma' => PayPerUse::conferma($tenant, $a->tipo === 'prodotto' ? 'product' : 'service')];
        }

        return ['titolo' => __('Bozza del sito'), 'link' => route('admin.aiuto.bozza.sito', [$tenant, $a->id]), 'conferma' => PayPerUse::conferma($tenant, PayPerUse::SITE, $a->oggetto_id, __('Mettere online il sito'))];
    }
}
