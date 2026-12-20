<?php

namespace App\Http\Controllers;

use App\Models\AttivitaTrovata;
use App\Notifications\AvvisoPrenotazioneNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Le schede pubbliche delle attività trovate (Max 19/12/2026), come gli elenchi delle attività sul web:
 * solo dati di lavoro, fonte e data, «Da verificare», «Sei il titolare? Prendila» (crea il sito) e «Toglila» (subito).
 * Solo i paesi in config hub.schede_pubbliche.comuni; su Google solo se HUB_SCHEDE_INDICIZZA è acceso.
 */
class SchedePubblicheController extends Controller
{
    public function comune(string $comune): View
    {
        // Dall'indirizzo al nome vero del paese: «santarcangelo» → «Sant'Arcangelo», «san-giorgio-lucano» → «San Giorgio Lucano»
        $nome = collect((array) config('hub.schede_pubbliche.comuni'))->first(fn ($c) => Str::slug($c) === $comune) ?? str_replace('-', ' ', $comune);
        $schede = AttivitaTrovata::pubbliche($nome)->orderBy('categoria')->orderBy('nome')->get();
        abort_if($schede->isEmpty(), 404);

        return view('schede.comune', [
            'comune' => $schede->first()->comune,
            'gruppi' => $schede->groupBy(fn (AttivitaTrovata $a) => $a->categoria ?: __('Altre attività')),
            'totale' => $schede->count(),
            'indicizza' => (bool) config('hub.schede_pubbliche.indicizza'),
        ]);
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
