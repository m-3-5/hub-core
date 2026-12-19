<?php

namespace App\Http\Controllers;

use App\Models\MovimentoMagazzino;
use App\Models\ProdottoMagazzino;
use App\Models\Tenant;
use App\Support\ListinoFile;
use App\Support\Magazzino;
use App\Support\PayPerUse;
use App\Support\XlsxScrittore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Magazzino 35: il negozio tiene i suoi prodotti dal telefono (scansione del codice a barre, carico e scarico,
 * scorta minima), decide cosa si trova nella ricerca del paese e cosa va in vetrina, e vede quante volte l'hanno cercato.
 * Niente fatture né cassa: restano al gestionale del negozio (si importa ed esporta in Excel/CSV).
 *
 * Entra chi ha l'account dell'attività (o Max) e chi ha aperto la scheda dal suo link personale firmato.
 */
class MagazzinoController extends Controller
{
    public function index(Request $request, Tenant $tenant): View
    {
        $this->consenti($request, $tenant);
        $q = trim((string) $request->query('q', ''));
        $categoria = (string) $request->query('categoria', '');
        $filtro = (string) $request->query('filtro', '');

        $base = ProdottoMagazzino::query()->where('tenant_id', $tenant->id);
        $prodotti = (clone $base)
            ->when($q !== '', function ($w) use ($q) {
                foreach (preg_split('/\s+/', Str::lower(Str::ascii($q))) as $parola) {
                    $w->where('testo', 'like', '%'.str_replace(['%', '_'], '', $parola).'%');
                }
            })
            ->when($categoria !== '', fn ($w) => $w->where('categoria', $categoria))
            ->when($filtro === 'riordinare', fn ($w) => $w->daRiordinare())
            ->when($filtro === 'vetrina', fn ($w) => $w->where('in_vetrina', true))
            ->when($filtro === 'nascosti', fn ($w) => $w->where('trovabile', false))
            ->orderBy('nome')->paginate(40)->withQueryString();

        $da = now()->subDays(30);

        return view('magazzino.index', [
            't' => $tenant,
            'prodotti' => $prodotti,
            'q' => $q,
            'categoria' => $categoria,
            'filtro' => $filtro,
            'totale' => (clone $base)->count(),
            'riordinare' => (clone $base)->daRiordinare()->count(),
            'categorie' => (clone $base)->whereNotNull('categoria')->distinct()->orderBy('categoria')->limit(40)->pluck('categoria'),
            'limite' => Magazzino::limite($tenant),
            'vetrina' => Magazzino::vetrinaAttiva($tenant),
            'attivo' => Magazzino::attivo($tenant),
            'prezzi' => ['accendi' => Magazzino::prezzo($tenant, 'attiva'), 'piu' => Magazzino::prezzo($tenant, 'piu'), 'vetrina' => Magazzino::prezzo($tenant, 'vetrina')],
            'cercati' => DB::table('prodotti_cercati')->where('tenant_id', $tenant->id)->where('created_at', '>=', $da)->count(),
            'piuCercati' => DB::table('prodotti_cercati')->join('prodotti_ricerca', 'prodotti_ricerca.id', '=', 'prodotti_cercati.prodotto_id')
                ->where('prodotti_cercati.tenant_id', $tenant->id)->where('prodotti_cercati.created_at', '>=', $da)
                ->selectRaw('prodotti_ricerca.nome, count(*) as n')->groupBy('prodotti_ricerca.nome')->orderByDesc('n')->limit(5)->get(),
            'max' => (bool) $request->user()?->isSuperAdmin(),
            'domanda' => (clone $base)->daConfermare(ProdottoMagazzino::GIORNI_DOMANDA)->orderByRaw('confermato_il is not null')->orderBy('confermato_il')->limit(8)->get(),
            'scesi' => (clone $base)->daConfermare()->count(),
            'file' => $tenant->settings['magazzino_file'] ?? null,
            'ponte' => $tenant->settings['magazzino_ponte'] ?? null,
            'daRispondere' => \App\Models\Prenotazione::where('tenant_id', $tenant->id)->where('stato', 'in_attesa')->count(),
        ]);
    }

    /** Guida completa (pubblica), nella lingua scelta. */
    public function guida(Request $request): View
    {
        return view('magazzino.guida', ['lingua' => \App\Support\AiutoMagazzino::lingua($request)]);
    }

    public function nuovo(Request $request, Tenant $tenant): View
    {
        $this->consenti($request, $tenant);

        return view('magazzino.prodotto', ['t' => $tenant, 'p' => new ProdottoMagazzino(['codice' => Str::limit((string) $request->query('codice', ''), 80, '') ?: null, 'nome' => Str::limit((string) $request->query('nome', ''), 250, '') ?: null, 'trovabile' => true]), 'movimenti' => collect(), 'cercato' => 0, 'vetrina' => Magazzino::vetrinaAttiva($tenant)]);
    }

    public function salva(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->consenti($request, $tenant);
        if (! Magazzino::accendi($tenant)) {
            return $this->creditoFinito($tenant);
        }
        if (ProdottoMagazzino::query()->where('tenant_id', $tenant->id)->count() >= Magazzino::limite($tenant)) {
            return back()->withInput()->withErrors(['nome' => __('Hai raggiunto i :n prodotti che puoi caricare. Altri :blocco prodotti costano :prezzo, una volta sola: tasto «＋ :blocco prodotti» nel magazzino.', ['n' => number_format(Magazzino::limite($tenant), 0, ',', '.'), 'blocco' => Magazzino::BLOCCO, 'prezzo' => PayPerUse::euro(Magazzino::prezzo($tenant, 'piu'))])]);
        }
        $d = $this->dati($request, $tenant);
        $quantita = $d['quantita'] ?? null;
        $p = ProdottoMagazzino::create(['tenant_id' => $tenant->id, 'quantita' => $quantita] + $d);
        if ($quantita) {
            MovimentoMagazzino::create(['prodotto_id' => $p->id, 'tenant_id' => $tenant->id, 'variazione' => $quantita, 'quantita_dopo' => $quantita, 'nota' => 'Primo carico', 'chi' => $this->chi($request)]);
        }
        $this->foto($request, $tenant, $p);

        return redirect()->route('magazzino.modifica', [$tenant, $p])->with('ok', __('Prodotto salvato.'));
    }

    public function modifica(Request $request, Tenant $tenant, ProdottoMagazzino $prodotto): View
    {
        $this->consenti($request, $tenant, $prodotto);

        return view('magazzino.prodotto', [
            't' => $tenant,
            'p' => $prodotto,
            'movimenti' => $prodotto->movimenti()->limit(30)->get(),
            'cercato' => DB::table('prodotti_cercati')->where('prodotto_id', $prodotto->id)->where('created_at', '>=', now()->subDays(30))->count(),
            'vetrina' => Magazzino::vetrinaAttiva($tenant),
        ]);
    }

    public function aggiorna(Request $request, Tenant $tenant, ProdottoMagazzino $prodotto): RedirectResponse
    {
        $this->consenti($request, $tenant, $prodotto);
        $d = $this->dati($request, $tenant, $prodotto);
        $quantita = array_key_exists('quantita', $d) ? $d['quantita'] : $prodotto->quantita;
        unset($d['quantita']);
        $prodotto->fill($d)->save();
        if ($quantita !== null && $quantita !== $prodotto->quantita) {
            $prodotto->muovi($quantita - (int) $prodotto->quantita, 'Correzione', $this->chi($request));
        }
        if ($request->boolean('togli_foto') && $prodotto->foto) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($prodotto->foto);
            $prodotto->update(['foto' => null, 'foto_fonte' => '-']);   // tolta dal negozio: la notte non la rimette
        }
        $this->foto($request, $tenant, $prodotto);

        return redirect()->route('magazzino.modifica', [$tenant, $prodotto])->with('ok', __('Modifiche salvate.'));
    }

    /** +1 / −1 (o un numero) con una nota facoltativa: carico o scarico. */
    public function muovi(Request $request, Tenant $tenant, ProdottoMagazzino $prodotto): RedirectResponse
    {
        $this->consenti($request, $tenant, $prodotto);
        $d = $request->validate(['variazione' => ['required', 'integer', 'between:-100000,100000', 'not_in:0'], 'nota' => ['nullable', 'string', 'max:120']]);
        $prodotto->muovi((int) $d['variazione'], $d['nota'] ?? null, $this->chi($request));
        $msg = $prodotto->daRiordinare() ? 'Fatto. Attenzione: è sotto la scorta minima, da riordinare.' : 'Fatto: ora ne avete '.$prodotto->quantita.'.';

        return back()->with('ok', $msg);
    }

    public function interruttore(Request $request, Tenant $tenant, ProdottoMagazzino $prodotto, string $quale): RedirectResponse
    {
        $this->consenti($request, $tenant, $prodotto);
        if ($quale === 'in_vetrina' && ! $prodotto->in_vetrina && ! Magazzino::vetrinaAttiva($tenant)) {
            return back()->withErrors(['vetrina' => __('La vetrina pubblica non è ancora attiva: accendetela dal magazzino (:prezzo una volta sola).', ['prezzo' => PayPerUse::euro(Magazzino::prezzo($tenant, 'vetrina'))])]);
        }
        $prodotto->update([$quale => ! $prodotto->{$quale}]);

        return back()->with('ok', match ($quale) {
            'trovabile' => $prodotto->trovabile ? 'Ora chi lo cerca nel paese vi trova.' : 'Nascosto: la ricerca non lo trova più.',
            default => $prodotto->in_vetrina ? 'Messo in vetrina.' : 'Tolto dalla vetrina.',
        });
    }

    public function togli(Request $request, Tenant $tenant, ProdottoMagazzino $prodotto): RedirectResponse
    {
        $this->consenti($request, $tenant, $prodotto);
        $prodotto->delete();

        return redirect()->route('magazzino.index', $tenant)->with('ok', __('Prodotto tolto dal magazzino.'));
    }

    public function scansiona(Request $request, Tenant $tenant): View
    {
        $this->consenti($request, $tenant);

        return view('magazzino.scansiona', ['t' => $tenant]);
    }

    /** Dopo la scansione (o il codice scritto a mano): il prodotto se c'è, altrimenti «nuovo» col codice già scritto. */
    public function codice(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->consenti($request, $tenant);
        $codice = Str::limit(trim((string) $request->query('c', '')), 80, '');
        if ($codice === '') {
            return redirect()->route('magazzino.scansiona', $tenant);
        }
        $p = ProdottoMagazzino::query()->where('tenant_id', $tenant->id)->where('codice', $codice)->first();

        return $p ? redirect()->route('magazzino.modifica', [$tenant, $p])
            : (($trovato = \App\Support\FotoProdotti::cerca($codice)['nome'] ?? null)
                ? redirect()->route('magazzino.nuovo', [$tenant, 'codice' => $codice, 'nome' => $trovato])->with('ok', __('Codice nuovo: abbiamo scritto il nome da Open Food Facts, controllatelo e salvate.'))
                : redirect()->route('magazzino.nuovo', [$tenant, 'codice' => $codice])->with('ok', __('Codice nuovo: scrivi il nome e salva.')));
    }

    public function esporta(Request $request, Tenant $tenant, string $formato): StreamedResponse|BinaryFileResponse
    {
        $this->consenti($request, $tenant);
        $righe = [Magazzino::INTESTAZIONI];
        ProdottoMagazzino::query()->where('tenant_id', $tenant->id)->orderBy('nome')->each(function (ProdottoMagazzino $p) use (&$righe) {
            $righe[] = [$p->codice, $p->nome, $p->categoria, $p->prezzo_centesimi === null ? null : round($p->prezzo_centesimi / 100, 2), $p->quantita, $p->scorta_minima, $p->descrizione];
        });

        return $this->scarica($righe, 'magazzino-'.$tenant->slug.'-'.now()->format('Y-m-d'), $formato);
    }

    /** Modello Excel vuoto per settore: le colonne giuste e una riga d'esempio da cancellare. */
    public function modello(Request $request, Tenant $tenant, string $settore): StreamedResponse|BinaryFileResponse
    {
        $this->consenti($request, $tenant);
        [$nome, $categorie] = Magazzino::MODELLI[$settore] ?? abort(404);
        $righe = [Magazzino::INTESTAZIONI, ['ESEMPIO-1', 'Esempio: scrivete qui il nome del prodotto (cancellate questa riga)', $categorie[0], null, null, null, null]];

        return $this->scarica($righe, 'modello-magazzino-'.$settore, 'xlsx');
    }

    public function importa(Request $request, Tenant $tenant): View|RedirectResponse
    {
        $this->consenti($request, $tenant);
        $request->validate(['file' => ['required', 'file', 'max:10240']], ['file.max' => 'Il file è troppo grande (massimo 10 MB).']);
        $file = $request->file('file');
        try {
            $righe = ListinoFile::leggi($file->getRealPath(), $file->getClientOriginalName());
        } catch (RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }
        if (count($righe) < 2) {
            return back()->withErrors(['file' => __('Il file sembra vuoto.')]);
        }
        $token = Str::random(32);
        Cache::put('listino:'.$tenant->id.':'.$token, $righe, now()->addMinutes(30));

        return view('scheda.prodotti', [
            't' => $tenant,
            'righe' => $righe,
            'mappa' => ListinoFile::indovinaColonne($righe[0]),
            'token' => $token,
            'azione' => route('magazzino.importa.conferma', $tenant),
            'indietro' => route('magazzino.index', $tenant),
            'indietroTesto' => 'Torna al magazzino',
        ]);
    }

    public function confermaImporta(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->consenti($request, $tenant);
        $d = $request->validate(['token' => ['required', 'alpha_num', 'size:32'], 'mappa' => ['array'], 'intestazione' => ['nullable', 'boolean']]);
        $righe = Cache::pull('listino:'.$tenant->id.':'.$d['token']);
        if (! $righe) {
            return redirect()->route('magazzino.index', $tenant)->withErrors(['file' => __('Il caricamento è scaduto: carica di nuovo il file.')]);
        }
        $mappa = [];
        foreach (array_keys(ListinoFile::CAMPI) as $c) {
            $v = $d['mappa'][$c] ?? '';
            $mappa[$c] = $v === '' || $v === null ? null : (int) $v;
        }
        if ($mappa['nome'] === null) {
            return redirect()->route('magazzino.index', $tenant)->withErrors(['file' => __('Scegli quale colonna è il nome del prodotto.')]);
        }
        if (! Magazzino::accendi($tenant)) {
            return $this->creditoFinito($tenant);
        }
        $e = ListinoFile::salva($tenant, $request->boolean('intestazione') ? array_slice($righe, 1) : $righe, $mappa, $this->chi($request));

        return redirect()->route('magazzino.index', $tenant)->with('ok', Magazzino::esito($e));
    }

    /** Fase 7, «Hai ancora questi?»: sì (uno o tutti quelli mostrati) oppure «finito» (pezzi a zero). */
    public function conferma(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->consenti($request, $tenant);
        $d = $request->validate(['azione' => ['required', 'in:si,finito,tutti'], 'prodotti' => ['required', 'array', 'max:50'], 'prodotti.*' => ['integer']]);
        $prodotti = ProdottoMagazzino::query()->where('tenant_id', $tenant->id)->whereIn('id', $d['prodotti'])->get();
        foreach ($prodotti as $p) {
            if ($d['azione'] === 'finito' && $p->quantita) {
                $p->muovi(-$p->quantita, 'Finito', $this->chi($request));
            }
            $p->update(['confermato_il' => now()]);
        }

        return redirect()->to(route('magazzino.index', $tenant).'#ancora')->with('ok', $d['azione'] === 'finito' ? __('Segnato come finito.') : __('Grazie: confermati.'));
    }

    /** Fase 7, file sempre aggiornato: il negozio incolla il link del suo Excel/CSV; lo leggiamo subito e poi ogni notte. */
    public function collegaFile(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->consenti($request, $tenant);
        $url = \App\Support\MagazzinoFile::normalizza((string) $request->validate(['url' => ['required', 'string', 'max:500']])['url']);
        try {
            $righe = \App\Support\MagazzinoFile::leggi($url);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['url' => $e->getMessage()]);
        }
        $mappa = count($righe) >= 2 ? ListinoFile::indovinaColonne($righe[0]) : ['nome' => null];
        if (($mappa['nome'] ?? null) === null) {
            return back()->withInput()->withErrors(['url' => __('Nel file serve una prima riga con i titoli delle colonne, almeno «Nome» (poi Codice, Prezzo, Quantità…).')]);
        }
        if (! Magazzino::accendi($tenant)) {
            return $this->creditoFinito($tenant);
        }
        \App\Support\MagazzinoFile::ricorda($tenant, ['url' => $url, 'mappa' => $mappa, 'collegato' => now()->toIso8601String()]);
        try {
            $esito = \App\Support\MagazzinoFile::rileggi($tenant->fresh());
        } catch (RuntimeException $e) {
            return back()->withErrors(['url' => $e->getMessage()]);
        }

        return redirect()->route('magazzino.index', $tenant)->with('ok', $esito.' '.__('Lo rileggiamo ogni notte.'));
    }

    public function scollegaFile(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->consenti($request, $tenant);
        \App\Support\MagazzinoFile::ricorda($tenant, null);

        return redirect()->route('magazzino.index', $tenant)->with('ok', __('File scollegato: i prodotti restano.'));
    }

    /** Fase 8: una chiave nuova per il gestionale (la vecchia smette di funzionare). Si vede una volta sola. */
    public function chiavePonte(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->consenti($request, $tenant);

        return redirect()->to(route('magazzino.index', $tenant).'#ponte')->with('chiave_ponte', \App\Support\PonteMagazzino::crea($tenant));
    }

    public function spegniPonte(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->consenti($request, $tenant);
        \App\Support\PonteMagazzino::spegni($tenant);

        return redirect()->to(route('magazzino.index', $tenant).'#ponte')->with('ok', __('Ponte spento: il gestionale non può più mandare prodotti.'));
    }

    /** Il titolare accende il magazzino: 1 € una volta sola, fino a 300 prodotti. */
    public function accendi(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->consenti($request, $tenant);
        if (! Magazzino::accendi($tenant)) {
            return $this->creditoFinito($tenant);
        }

        return back()->with('ok', __('Magazzino acceso: puoi caricare fino a :n prodotti.', ['n' => number_format(Magazzino::limite($tenant->fresh()), 0, ',', '.')]));
    }

    /** 500 prodotti in più: 1 € una volta sola. */
    public function posti(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->consenti($request, $tenant);
        if (! Magazzino::accendi($tenant) || ! Magazzino::aggiungiPosti($tenant)) {
            return $this->creditoFinito($tenant);
        }

        return back()->with('ok', __('Fatto: ora puoi caricare fino a :n prodotti.', ['n' => number_format(Magazzino::limite($tenant->fresh()), 0, ',', '.')]));
    }

    /** Il titolare accende la vetrina pubblica: 1 € una volta sola. */
    public function compraVetrina(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->consenti($request, $tenant);
        if (! Magazzino::compraVetrina($tenant)) {
            return $this->creditoFinito($tenant);
        }
        // Collaudo 19/12/2026: la vetrina pagata restava vuota (404) finché non si sceglievano i prodotti uno per uno.
        // Se non c'è ancora niente in vetrina, ci vanno subito tutti quelli che si trovano: poi si tolgono quelli che non si vogliono.
        $prodotti = ProdottoMagazzino::where('tenant_id', $tenant->id);
        if (! (clone $prodotti)->where('in_vetrina', true)->exists()) {
            $n = (clone $prodotti)->where('trovabile', true)->update(['in_vetrina' => true]);
            if ($n > 0) {
                return back()->with('ok', __('Vetrina accesa con i tuoi :n prodotti. Togli quelli che non vuoi mostrare.', ['n' => $n]));
            }
        }

        return back()->with('ok', __('Vetrina accesa: ora scegli i prodotti «in vetrina».'));
    }

    /** «Metti tutti in vetrina» / «Togli tutti dalla vetrina» (collaudo 19/12/2026). */
    public function vetrinaTutti(Request $request, Tenant $tenant, string $azione): RedirectResponse
    {
        $this->consenti($request, $tenant);
        if ($azione === 'metti' && ! Magazzino::vetrinaAttiva($tenant)) {
            return back()->withErrors(['vetrina' => __('La vetrina pubblica non è ancora attiva: accendetela dal magazzino (:prezzo una volta sola).', ['prezzo' => PayPerUse::euro(Magazzino::prezzo($tenant, 'vetrina'))])]);
        }
        $q = ProdottoMagazzino::where('tenant_id', $tenant->id);
        $n = $azione === 'metti'
            ? $q->where('trovabile', true)->where('in_vetrina', false)->update(['in_vetrina' => true])
            : $q->where('in_vetrina', true)->update(['in_vetrina' => false]);

        return back()->with('ok', $azione === 'metti'
            ? __('Messi in vetrina: :n prodotti.', ['n' => $n])
            : __('Tolti dalla vetrina: :n prodotti.', ['n' => $n]));
    }

    private function creditoFinito(Tenant $tenant): RedirectResponse
    {
        return redirect()->route('admin.credit.show', $tenant)->withErrors(['credito' => __('Credito finito: ricaricate da 5 € e poi tornate al magazzino.')]);
    }

    /** Solo Max: accende o spegne la vetrina pubblica a chi non ha un pacchetto che la comprende. */
    public function attivaVetrina(Request $request, Tenant $tenant): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
        $settings = $tenant->settings ?? [];
        $settings['vetrina'] = ! ($settings['vetrina'] ?? false);
        $tenant->forceFill(['settings' => $settings])->save();

        return back()->with('ok', $settings['vetrina'] ? __('Vetrina accesa.') : __('Vetrina spenta.'));
    }

    private function consenti(Request $request, Tenant $tenant, ?ProdottoMagazzino $prodotto = null): void
    {
        abort_if($tenant->type === 'privato', 404);
        abort_if($prodotto && $prodotto->tenant_id !== $tenant->id, 404);
        $user = $request->user();
        $ok = ($user && ($user->isSuperAdmin() || $user->belongsToTenant($tenant))) || $request->session()->get('magazzino.'.$tenant->id) === true;
        abort_unless($ok, 403, 'Aprite il magazzino dalla vostra app inm35.it o dal link personale della scheda.');
    }

    private function chi(Request $request): string
    {
        return $request->user()?->name ?? 'Link della scheda';
    }

    private function dati(Request $request, Tenant $tenant, ?ProdottoMagazzino $p = null): array
    {
        $d = $request->validate([
            'nome' => ['required', 'string', 'min:2', 'max:250'],
            'codice' => ['nullable', 'string', 'max:80'],
            'categoria' => ['nullable', 'string', 'max:120'],
            'prezzo' => ['nullable', 'string', 'max:20'],
            'quantita' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'scorta_minima' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'descrizione' => ['nullable', 'string', 'max:2000'],
            'foto' => ['nullable', 'image', 'max:6144'],
        ], ['foto.image' => 'La foto deve essere un\'immagine (JPG, PNG, WebP).', 'foto.max' => 'La foto è troppo grande (massimo 6 MB).']);

        $codice = isset($d['codice']) ? trim($d['codice']) : null;
        if ($codice && ProdottoMagazzino::query()->where('tenant_id', $tenant->id)->where('codice', $codice)->when($p, fn ($q) => $q->where('id', '!=', $p->id))->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['codice' => __('C\'è già un prodotto con questo codice.')]);
        }

        $out = [
            'nome' => trim($d['nome']),
            'codice' => $codice ?: null,
            'categoria' => isset($d['categoria']) ? (trim($d['categoria']) ?: null) : null,
            'prezzo_centesimi' => isset($d['prezzo']) && $d['prezzo'] !== '' ? ListinoFile::centesimi($d['prezzo']) : null,
            'scorta_minima' => $d['scorta_minima'] ?? null,
            'descrizione' => $d['descrizione'] ?? null,
        ];
        if ($request->filled('quantita')) {
            $out['quantita'] = (int) $d['quantita'];
        }

        return $out;
    }

    private function foto(Request $request, Tenant $tenant, ProdottoMagazzino $p): void
    {
        if (! $request->hasFile('foto')) {
            return;
        }
        $vecchia = $p->foto;
        $p->update(['foto' => $request->file('foto')->store('magazzino/'.$tenant->slug, 'public'), 'foto_fonte' => null]);
        if ($vecchia) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($vecchia);
        }
    }

    private function scarica(array $righe, string $nome, string $formato): StreamedResponse|BinaryFileResponse
    {
        if ($formato === 'xlsx') {
            $percorso = tempnam(sys_get_temp_dir(), 'mag').'.xlsx';
            XlsxScrittore::scrivi($percorso, $righe);

            return response()->download($percorso, $nome.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
        }

        // CSV con «;» e BOM: Excel italiano lo apre già in colonne
        return response()->streamDownload(function () use ($righe) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            foreach ($righe as $r) {
                fputcsv($f, array_map(fn ($v) => is_float($v) ? str_replace('.', ',', (string) $v) : $v, $r), ';', '"', '\\');
            }
            fclose($f);
        }, $nome.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
