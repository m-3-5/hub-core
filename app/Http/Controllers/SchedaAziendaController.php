<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Support\ListinoFile;
use App\Support\Mestieri;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

/**
 * La scheda che l'azienda compila da sola con il suo link personale (firmato, 60 giorni, senza password):
 * mestiere, servizi da spuntare, «Altro», comuni dove lavora, contatti, avviso «un cliente cerca…» e prodotti da Excel/CSV.
 * Max la apre dallo stesso link (pannello «Schede per la ricerca»).
 */
class SchedaAziendaController extends Controller
{
    public static function link(Tenant $tenant): string
    {
        return URL::temporarySignedRoute('scheda.mostra', now()->addDays(60), ['tenant' => $tenant]);
    }

    public function mostra(Request $request, Tenant $tenant): View
    {
        abort_if($tenant->type === 'privato', 404);
        // Chi apre la scheda dal suo link personale può usare anche il Magazzino 35 (per questa sessione)
        $request->session()->put('magazzino.'.$tenant->id, true);

        return view('scheda.mostra', [
            't' => $tenant,
            'mestieri' => Mestieri::tutti(true),
            'prodotti' => DB::table('prodotti_ricerca')->where('tenant_id', $tenant->id)->count(),
            'azione' => $request->fullUrl(),
        ]);
    }

    public function salva(Request $request, Tenant $tenant): RedirectResponse
    {
        abort_if($tenant->type === 'privato', 404);
        $mestieri = Mestieri::tutti(true);
        $d = $request->validate([
            'mestiere' => ['nullable', 'in:'.implode(',', array_keys($mestieri))],
            'servizi' => ['nullable', 'array'],
            'servizi.*' => ['string', 'max:60'],
            'servizi_altro' => ['nullable', 'string', 'max:500'],
            'comune' => ['required', 'string', 'max:80'],
            'comuni_serviti' => ['nullable', 'string', 'max:1500'],
            'phone' => ['nullable', 'string', 'max:60'],
            'website' => ['nullable', 'url', 'max:255'],
            'riceve_domande' => ['nullable', 'boolean'],
        ], ['comune.required' => 'Scrivi il comune dove avete la sede.']);

        $mestiere = $d['mestiere'] ?? null;
        $validi = $mestiere ? array_keys($mestieri[$mestiere][2]) : [];
        $comune = trim((string) preg_replace('/\s*\(.*$/', '', $d['comune']));

        $tenant->update([
            'mestiere' => $mestiere,
            'settore' => $tenant->settore ?: ($mestiere ? $mestieri[$mestiere][1] : null),
            'servizi' => array_values(array_intersect((array) ($d['servizi'] ?? []), $validi)),
            'servizi_altro' => trim((string) ($d['servizi_altro'] ?? '')) ?: null,
            'comune' => $comune,
            // Il comune della sede vale sempre anche come comune dove lavora
            'comuni_serviti' => Mestieri::comuniDaTesto($comune.','.($d['comuni_serviti'] ?? '')),
            'phone' => trim((string) ($d['phone'] ?? '')) ?: $tenant->phone,
            'website' => trim((string) ($d['website'] ?? '')) ?: $tenant->website,
            'riceve_domande' => $request->boolean('riceve_domande'),
        ]);

        return back()->with('ok', __('Scheda salvata: da adesso chi cerca nei vostri comuni vi trova.'));
    }

    /** Mestiere non in elenco: l'IA prepara la lista dei servizi (resta da approvare per Max) e la scheda la usa subito. */
    public function mestiereNuovo(Request $request, Tenant $tenant): RedirectResponse
    {
        abort_if($tenant->type === 'privato', 404);
        $nome = (string) $request->validate(['nome' => ['required', 'string', 'min:3', 'max:60']])['nome'];
        $chiave = Mestieri::proponi($nome, $tenant);
        if (! $chiave) {
            return back()->withErrors(['nome' => __('Ora non riesco a preparare la lista: scegli il mestiere più vicino e scrivi il resto in «Altro».')]);
        }
        $tenant->update(['mestiere' => $chiave, 'servizi' => []]);

        return back()->with('ok', __('Ecco i servizi tipici di «:nome»: spunta quelli che fate e salva.', ['nome' => $nome]));
    }

    /** Primo passo del file prodotti: legge, riconosce le colonne e mostra l'anteprima. */
    public function prodotti(Request $request, Tenant $tenant): View|RedirectResponse
    {
        abort_if($tenant->type === 'privato', 404);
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
            'azione' => URL::temporarySignedRoute('scheda.prodotti.conferma', now()->addMinutes(30), ['tenant' => $tenant]),
            'indietro' => self::link($tenant),
        ]);
    }

    public function confermaProdotti(Request $request, Tenant $tenant): RedirectResponse
    {
        abort_if($tenant->type === 'privato', 404);
        $d = $request->validate(['token' => ['required', 'alpha_num', 'size:32'], 'mappa' => ['array'], 'intestazione' => ['nullable', 'boolean']]);
        $righe = Cache::pull('listino:'.$tenant->id.':'.$d['token']);
        if (! $righe) {
            return redirect()->to(self::link($tenant))->withErrors(['file' => __('Il caricamento è scaduto: carica di nuovo il file.')]);
        }
        $mappa = [];
        foreach (array_keys(ListinoFile::CAMPI) as $c) {
            $v = $d['mappa'][$c] ?? '';
            $mappa[$c] = $v === '' || $v === null ? null : (int) $v;
        }
        if ($mappa['nome'] === null) {
            return redirect()->to(self::link($tenant))->withErrors(['file' => __('Scegli quale colonna è il nome del prodotto.')]);
        }
        if (! \App\Support\Magazzino::accendi($tenant)) {
            return redirect()->to(self::link($tenant))->withErrors(['file' => __('Per caricare i prodotti serve 1 € di credito: scrivi a Max e te lo sistemiamo.')]);
        }
        $e = ListinoFile::salva($tenant, $request->boolean('intestazione') ? array_slice($righe, 1) : $righe, $mappa, 'File dalla scheda');

        return redirect()->to(self::link($tenant))->with('ok', \App\Support\Magazzino::esito($e));
    }

    public function togliProdotti(Tenant $tenant): RedirectResponse
    {
        abort_if($tenant->type === 'privato', 404);
        DB::table('prodotti_ricerca')->where('tenant_id', $tenant->id)->delete();

        return back()->with('ok', __('Prodotti tolti.'));
    }
}
