<?php

namespace App\Http\Controllers;

use App\Models\Appuntamento;
use App\Support\Agenda;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use RuntimeException;

/** Agenda di M 3.5: pagina pubblica per chiedere un appuntamento, pagina di Max per rispondere, calendario .ics. */
class AppuntamentoController extends Controller
{
    public function show(): View
    {
        return view('appuntamento.show', ['giorni' => Agenda::liberi()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'ora' => ['required', 'date_format:Y-m-d H:i'],
            'nome' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'telefono' => ['nullable', 'string', 'max:40'],
            'attivita' => ['nullable', 'string', 'max:160'],
            'messaggio' => ['nullable', 'string', 'max:2000'],
            'sito' => ['prohibited'],   // campo nascosto: i robot lo riempiono
        ]);
        $inizio = Carbon::createFromFormat('Y-m-d H:i', $d['ora'], config('agenda.fuso'));

        try {
            Agenda::chiedi($inizio, $d, app()->getLocale());
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['ora' => $e->getMessage() === 'troppe'
                ? __('Hai già delle richieste in attesa: aspetta la nostra risposta.')
                : __('Questo orario è appena stato preso: scegline un altro.')]);
        }

        return redirect()->route('appuntamento.inviato');
    }

    public function inviato(): View
    {
        return view('appuntamento.inviato');
    }

    /** Max apre la richiesta dal link dell'email (firmato) o dal suo account. */
    public function gestisci(Request $request, Appuntamento $appuntamento): View
    {
        if ($request->hasValidSignature()) {
            $request->session()->put('agenda.max', true);
        }
        $this->soloMax($request);

        return view('appuntamento.gestisci', [
            'a' => $appuntamento,
            'quando' => Agenda::quando($appuntamento, 'it'),
            'prossimi' => Appuntamento::occupa()->where('inizio', '>=', now()->startOfDay())->orderBy('inizio')->limit(20)->get(),
            'ics' => filled(config('agenda.ics_token')) ? route('agenda.ics', config('agenda.ics_token')) : null,
        ]);
    }

    public function rispondi(Request $request, Appuntamento $appuntamento): RedirectResponse
    {
        $this->soloMax($request);
        $d = $request->validate(['stato' => ['required', 'in:confermato,rifiutato'], 'testo' => ['nullable', 'string', 'max:2000']]);
        abort_unless($appuntamento->stato === 'richiesta', 422, 'Hai già risposto a questa richiesta.');
        Agenda::rispondi($appuntamento, $d['stato'], $d['testo'] ?? null);

        return back()->with('ok', $d['stato'] === 'confermato' ? 'Confermato: il cliente ha ricevuto l\'email.' : 'Rifiutato: il cliente ha ricevuto l\'email.');
    }

    /** Calendario da abbonare in Google Calendar, iPhone o Outlook (link segreto). */
    public function ics(string $token): Response
    {
        $giusto = (string) config('agenda.ics_token');
        abort_unless($giusto !== '' && hash_equals($giusto, $token), 404);

        return response(Agenda::ics(), 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Cache-Control' => 'no-store']);
    }

    private function soloMax(Request $request): void
    {
        abort_unless($request->user()?->isSuperAdmin() || $request->session()->get('agenda.max') === true, 403, 'Apri la richiesta dal link dell\'email.');
    }
}
