<?php

namespace App\Http\Controllers;

use App\Models\AttivitaTrovata;
use App\Notifications\AvvisoPrenotazioneNotification;
use App\Support\RicercaWeb;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $prima = AttivitaTrovata::pubbliche($nome)->first();
        abort_unless($prima, 404);

        $q = Str::limit(trim(strip_tags((string) $request->query('q', ''))), 80, '');
        // La stessa ricerca di piramide35 e di /cerca: sinonimi («pane» → panificio) ed errori di battitura (20/12/2026)
        $trovate = $q === '' ? ['schede' => collect(), 'corretta' => null] : RicercaWeb::schedePubbliche($q, $prima->comune);
        // Gli orari delle schede (29/12/2026): «Aperto ora · chiude alle 13:00»; per «aperto ora» prima chi è aperto, poi chi non si sa
        $stati = $trovate['schede']->mapWithKeys(fn ($a) => [$a->id => \App\Support\Orari::stato(\App\Support\Orari::leggi($a->orari))]);
        if ($q !== '' && \App\Support\Orari::vuoleAperto($q)) {
            $trovate['schede'] = $trovate['schede']->sortBy(fn ($a) => match ($stati[$a->id]['aperto']) { true => 0, null => 1, false => 2 })->values();
        }

        return view('schede.comune', [
            'comune' => $prima->comune,
            'q' => $q,
            'trovate' => $trovate['schede'],
            'corretta' => $trovate['corretta'],
            'stati' => $stati,
            // per «aperto ora» e «di turno» senza orari lo diciamo invece di promettere
            'avviso' => $trovate['schede']->isNotEmpty() ? \App\Support\Orari::avviso($q, $stati->values()) : null,
        ]);
    }

    public function show(string $comune, string $scheda): View|RedirectResponse
    {
        // Scheda presa dal titolare (VerificaTitolare): chi la apre da Google va al suo sito.
        $presa = AttivitaTrovata::find((int) Str::before($scheda, '-'));
        if ($presa?->tenant_id && $presa->tenant?->generatedSite?->isLive()) {
            return redirect()->route('site.public.show', $presa->tenant, 301);
        }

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

    /** I tasti del riquadro «Sei il titolare?» della scheda. */
    private const VUOLE = ['sito', 'promo', 'prodotti', 'servizi', 'magazzino', 'annunci', 'google'];

    /**
     * «Sei il titolare?»: chi preme lascia nome, cellulare e il permesso di essere contattato (Max 27/12/2026).
     * A Max arriva subito la richiesta (email, WhatsApp con CallMeBot, e il tasto per scrivergli su WhatsApp); poi si crea il sito.
     */
    public function prendi(Request $request, int $id): RedirectResponse
    {
        $a = $this->trova((string) $id);
        $dati = $request->validate([
            'nome' => ['required', 'string', 'min:3', 'max:120'],
            'telefono' => ['required', 'string', 'max:40', 'regex:/^\+?[\d\s.\/-]{6,}$/'],
            'consenso' => ['accepted'],
        ], ['consenso.accepted' => __('Serve il tuo permesso per contattarti: è l\'unico modo per verificare che sei il titolare.')]);
        // Quale tasto ha premuto (Max 21/12/2026): il sito o un servizio da usare con i 15 € in regalo. Si parte sempre dal sito.
        $vuole = in_array($request->input('vuole'), self::VUOLE, true) ? $request->input('vuole') : 'sito';
        $request->session()->put('scheda_presa', $a->id);
        $request->session()->put('scheda_vuole', array_values(array_unique([...((array) $request->session()->get('scheda_vuole', [])), $vuole])));
        $utente = $request->user() && ! \App\Services\GuestAccount::isGuestUser($request->user()) && ! $request->user()->isSuperAdmin() ? $request->user() : null;

        [$richiesta, $nuova] = \App\Support\VerificaTitolare::alTocco($request, $a, $vuole, ['nome' => trim($dati['nome']), 'telefono' => trim($dati['telefono'])], $utente?->id);

        // Già dentro con la sua attività: la richiesta parte subito, senza rifare il sito.
        $tenant = $utente?->accessibleTenants()->first(fn ($t) => in_array($t->type ?: 'azienda', ['azienda', 'ente'], true));
        if ($tenant) {
            \App\Support\VerificaTitolare::daSessione($request, $tenant);

            return redirect()->route('app.home', $tenant)->with('success', __('Abbiamo ricevuto la richiesta per la scheda di :nome: la controlliamo e ti avvisiamo per email.', ['nome' => $a->nome]));
        }
        if ($nuova) {
            \App\Support\VerificaTitolare::avvisaMaxTocco($richiesta);
        }

        return redirect()->route('schede.richiesta', $a->id);
    }

    /** Dopo il tasto: «Richiesta inviata», scrivi a Max su WhatsApp, poi crea il sito. */
    public function richiesta(Request $request, int $id): View|RedirectResponse
    {
        $a = $this->trova((string) $id);
        $r = \App\Models\RichiestaTitolare::find($request->session()->get('richiesta_tocco'));
        if (! $r || $r->attivita_trovata_id !== $a->id) {
            return redirect($a->urlPubblico());
        }

        return view('schede.richiesta', ['a' => $a, 'r' => $r, 'whatsapp' => \App\Support\VerificaTitolare::linkWhatsAppMax($r)]);
    }

    /** «Crea il sito»: il sito veloce già compilato con i dati della scheda. */
    public function continua(int $id): RedirectResponse
    {
        $a = $this->trova((string) $id);

        // la campagna da cui è arrivato resta (si conta con i suoi iscritti); senza, «campagna-scheda»
        return redirect()->route('site.start', ['ref' => \App\Support\Campagne::attuale() ?? 'campagna-scheda'])->withInput(array_filter([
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

    /** «Non è la sua attività» (strada C): solo per una scheda già presa da qualcuno. */
    public function segnalaTitolare(int $id): View
    {
        $a = $this->presa($id);

        return view('schede.segnala-titolare', ['a' => $a]);
    }

    public function inviaSegnalazione(Request $request, int $id): RedirectResponse
    {
        $a = $this->presa($id);
        $dati = $request->validate([
            'nome' => ['required', 'string', 'min:3', 'max:120'],
            'telefono' => ['required', 'string', 'max:40', 'regex:/^\+?[\d\s.\/-]{6,}$/'],
            'messaggio' => ['nullable', 'string', 'max:1000'],
            'consenso' => ['accepted'],
        ], ['consenso.accepted' => __('Serve il tuo permesso per contattarti: è l\'unico modo per verificare chi è il titolare.')]);
        \App\Support\ModificheTitolare::segnala($a, ['nome' => trim($dati['nome']), 'telefono' => trim($dati['telefono']), 'messaggio' => trim((string) ($dati['messaggio'] ?? '')) ?: null]);

        return redirect()->route('schede.segnala-titolare', $a->id)->with('inviata', true);
    }

    private function presa(int $id): AttivitaTrovata
    {
        $a = AttivitaTrovata::find($id);
        abort_unless($a && $a->tenant_id !== null && ! in_array($a->stato, AttivitaTrovata::FUORI, true), 404);

        return $a;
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
