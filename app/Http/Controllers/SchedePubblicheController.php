<?php

namespace App\Http\Controllers;

use App\Models\AttivitaTrovata;
use App\Notifications\AvvisoPrenotazioneNotification;
use App\Support\RicercaLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Le schede pubbliche delle attività trovate (Max 19/12/2026), come gli elenchi delle attività sul web:
 * solo dati di lavoro, fonte e data, «Da verificare», «Sei il titolare? Prendila» (crea il sito) e «Toglila» (subito).
 * Solo i paesi in config hub.schede_pubbliche.comuni; su Google (una per una, mai in elenco) solo se HUB_SCHEDE_INDICIZZA è acceso.
 */
class SchedePubblicheController extends Controller
{
    /**
     * La pagina del paese (Max 20/12/2026): niente elenco completo, solo «Cosa cerchi a …?» con i risultati.
     * Le schede si vedono quando qualcuno le cerca; Google le trova una per una dalla sitemap. Questa pagina è noindex.
     */
    public function comune(Request $request, string $comune): View
    {
        // Dall'indirizzo al nome vero del paese: «santarcangelo» → «Sant'Arcangelo», «san-giorgio-lucano» → «San Giorgio Lucano»
        $nome = collect((array) config('hub.schede_pubbliche.comuni'))->first(fn ($c) => Str::slug($c) === $comune) ?? str_replace('-', ' ', $comune);
        $schede = AttivitaTrovata::pubbliche($nome)->get();
        abort_if($schede->isEmpty(), 404);

        $q = Str::limit(trim(strip_tags((string) $request->query('q', ''))), 80, '');

        return view('schede.comune', [
            'comune' => $schede->first()->comune,
            'q' => $q,
            'trovate' => $q === '' ? collect() : self::cerca($schede, $q),
        ]);
    }

    /** Le schede che contengono la parola più precisa cercata e almeno metà delle altre, le più vicine prima (al massimo 20). */
    private static function cerca(Collection $schede, string $q): Collection
    {
        $radici = RicercaLocale::radici($q);
        if ($radici === []) {
            return collect();
        }
        $principale = collect($radici)->sortByDesc(fn ($r) => strlen($r))->first();

        return $schede->map(function (AttivitaTrovata $a) use ($radici, $principale) {
            $testo = Str::lower(Str::ascii($a->nome.' '.$a->categoria.' '.$a->paroleProdotti()));
            $dentro = count(array_filter($radici, fn ($r) => str_contains($testo, $r)));

            return str_contains($testo, $principale) && $dentro >= max(1, (int) ceil(count($radici) / 2)) ? ['a' => $a, 'punti' => $dentro] : null;
        })->filter()->sortByDesc('punti')->take(20)->pluck('a')->values();
    }

    public function show(string $comune, string $scheda): View|RedirectResponse
    {
        $a = $this->trova($scheda);
        if ($scheda !== $a->id.'-'.Str::slug($a->nome) || $comune !== Str::slug($a->comune)) {
            return redirect()->to($a->urlPubblico(), 301);
        }

        return view('schede.show', [
            'a' => $a,
            'fonti' => $a->fontiLeggibili(),
            'indicizza' => (bool) config('hub.schede_pubbliche.indicizza'),
        ]);
    }

    /** «Sei il titolare? Prendila»: il sito veloce già compilato con i dati della scheda; Max riceve un avviso. */
    public function prendi(Request $request, int $id): RedirectResponse
    {
        $a = $this->trova((string) $id);
        $this->avvisaMax('[Schede] Qualcuno vuole prendere la scheda: '.$a->nome, [
            'Scheda: '.$a->nome.' ('.$a->comune.')',
            'Ha premuto «Sei il titolare? Prendila»: ora sta creando il sito. Quando è registrato, controlla che sia davvero il titolare e collega la scheda.',
        ], $a);
        $request->session()->put('scheda_presa', $a->id);

        return redirect()->route('site.start', ['ref' => 'campagna-scheda'])->withInput(array_filter([
            'name' => $a->nome,
            'comune' => $a->comune,
            'address' => $a->indirizzo,
            'phone' => $a->telefono,
        ]));
    }

    /** «Toglila»: esce subito da schede e ricerche, senza domande. Max riceve un avviso (e può rimetterla se era uno scherzo). */
    public function togli(Request $request, int $id): RedirectResponse
    {
        $a = $this->trova((string) $id);
        $dati = $request->validate([
            'motivo' => ['nullable', 'string', 'max:1000'],
            'email' => ['nullable', 'email', 'max:190'],
            'sito' => ['prohibited'], // campo nascosto contro i robot
        ]);
        $a->update(['stato' => 'rimossa']);
        $this->avvisaMax('[Schede] Scheda tolta su richiesta: '.$a->nome, array_filter([
            'Scheda: '.$a->nome.' ('.$a->comune.') — tolta subito da schede e ricerche.',
            filled($dati['motivo'] ?? null) ? 'Motivo: '.strip_tags($dati['motivo']) : null,
            filled($dati['email'] ?? null) ? 'Email lasciata: '.$dati['email'] : null,
            'Se era uno scherzo, rimettila da «Attività trovate».',
        ]), $a);

        return redirect()->route('schede.comune', Str::slug($a->comune))->with('tolta', $a->nome);
    }

    private function trova(string $scheda): AttivitaTrovata
    {
        $a = AttivitaTrovata::find((int) Str::before($scheda, '-'));
        abort_unless($a && $a->pubblica(), 404);

        return $a;
    }

    private function avvisaMax(string $oggetto, array $righe, AttivitaTrovata $a): void
    {
        $to = config('mail.leads_monitor_email');
        if ($to) {
            Notification::route('mail', $to)->notify((new AvvisoPrenotazioneNotification($oggetto, $righe, 'Apri Attività trovate',
                route('admin.attivita-trovate.index', ['comune' => $a->comune])))->locale('it'));
        }
    }
}
