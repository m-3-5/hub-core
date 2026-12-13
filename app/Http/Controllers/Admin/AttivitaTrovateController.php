<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttivitaTrovata;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Scheda di Max (13/12/2026): le attività trovate dalla ricerca nel paese (mappa libera e web), per paese e per tipo.
 * Sono «offline»: non pubbliche, non iscritte, ma escono nelle ricerche. Qui Max le verifica (esiste / non esiste)
 * e le scarica in Excel (CSV). Email e telefono servono per l'invito futuro: da qui non parte nessuna email.
 */
class AttivitaTrovateController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $comuni = AttivitaTrovata::query()->selectRaw('comune, count(*) as n')->groupBy('comune')->orderByDesc('n')->pluck('n', 'comune');
        $comune = (string) $request->query('comune', (string) $comuni->keys()->first());

        return view('admin.attivita-trovate.index', [
            'comuni' => $comuni,
            'comune' => $comune,
            'q' => (string) $request->query('q', ''),
            'gruppi' => $this->query($request, $comune)->get()->groupBy(fn ($a) => $a->tipo ?: 'altro'),
        ]);
    }

    public function stato(Request $request, AttivitaTrovata $attivita): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $attivita->update(['stato' => $request->validate(['stato' => ['required', 'in:nascosta,esiste,non_esiste']])['stato']]);

        return back()->with('success', $attivita->nome.': '.['nascosta' => 'da verificare', 'esiste' => 'verificata ✅', 'non_esiste' => 'non esiste più ❌ (non esce nelle ricerche)'][$attivita->stato]);
    }

    /** Fase B: Max conferma (o toglie) una cosa che i clienti hanno detto di aver trovato lì. */
    public function prodotto(Request $request, AttivitaTrovata $attivita): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $d = $request->validate(['i' => ['required', 'integer', 'min:0'], 'azione' => ['required', 'in:conferma,togli']]);
        $prodotti = (array) $attivita->prodotti;
        abort_unless(isset($prodotti[$d['i']]), 404);
        if ($d['azione'] === 'togli') {
            array_splice($prodotti, $d['i'], 1);
        } else {
            $prodotti[$d['i']]['stato'] = 'confermato';
        }
        $attivita->update(['prodotti' => array_values($prodotti)]);

        return back()->with('success', $attivita->nome.': magazzino aggiornato.');
    }

    /** Excel (CSV con ; e BOM, si apre bene in Excel italiano) del paese scelto. */
    public function csv(Request $request): StreamedResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $comune = (string) $request->query('comune', '');
        $righe = $this->query($request, $comune)->get();

        return response()->streamDownload(function () use ($righe) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, ['Paese', 'Tipo', 'Categoria', 'Nome', 'Indirizzo', 'Telefono', 'Email', 'Sito', 'Stato', 'Volte trovata', 'Cose cercate', 'Sì', 'No', 'Prodotti detti dai clienti'], ';');
            foreach ($righe as $a) {
                fputcsv($f, [$a->comune, $a->tipo, $a->categoria, $a->nome, $a->indirizzo, $a->telefono, $a->email, $a->link(), $a->stato, $a->volte_trovata, implode(' | ', (array) $a->cose_cercate), $a->feedback_si, $a->feedback_no,
                    implode(' | ', array_map(fn ($p) => $p['cosa'].' ('.($p['stato'] === 'confermato' ? 'confermato' : 'da confermare').')', (array) $a->prodotti))], ';');
            }
            fclose($f);
        }, 'attivita-'.\Illuminate\Support\Str::slug($comune ?: 'tutte').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function query(Request $request, string $comune)
    {
        $q = trim((string) $request->query('q', ''));

        return AttivitaTrovata::query()
            ->when($comune !== '', fn ($w) => $w->where('comune', $comune))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('nome', 'like', "%{$q}%")->orWhere('categoria', 'like', "%{$q}%")))
            ->orderBy('categoria')->orderBy('nome');
    }
}
