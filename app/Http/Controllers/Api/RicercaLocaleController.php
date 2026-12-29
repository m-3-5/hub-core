<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RichiestaDomanda;
use App\Models\RichiestaRicerca;
use App\Models\Tenant;
use App\Notifications\DomandaAziendaNotification;
use App\Notifications\RichiestaRicercaMaxNotification;
use App\Support\CreditNotices;
use App\Support\Impostazioni;
use App\Support\RicercaLocale;
use App\Support\RicercaWeb;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * POST /api/annunci-condivisi/cerca (firmata): «c'è questo nel mio comune?».
 * Risponde con le aziende/enti che ce l'hanno (prima) e gli annunci dei privati (poi). Salva la richiesta;
 * se non c'è niente, manda la domanda alle aziende del comune che l'hanno chiesto (HUB_DOMANDE_AZIENDE) e avvisa Max.
 */
class RicercaLocaleController extends Controller
{
    public function cerca(Request $request): JsonResponse
    {
        $d = $request->validate([
            'q' => ['required', 'string', 'min:3', 'max:300'],
            'comune' => ['nullable', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:190'],
            'origine' => ['nullable', 'regex:/^[a-z0-9_-]{1,40}$/i'],
            'lingua' => ['nullable', \Illuminate\Validation\Rule::in(\App\Support\Lingua::accettate())],
            'salva' => ['nullable', 'boolean'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lon' => ['nullable', 'numeric', 'between:-180,180'],
            'km' => ['nullable', 'numeric', 'min:0.5', 'max:50'],
        ]);
        $testo = trim(strip_tags($d['q']));
        $comune = isset($d['comune']) ? trim((string) preg_replace('/\s*\(.*$/', '', $d['comune'])) ?: null : null;

        $risultati = RicercaLocale::cerca($testo, $comune, (bool) ($d['salva'] ?? true));
        $trovati = count($risultati['attivita']) + count($risultati['annunci']);
        $risposta = $risultati + ['trovato' => $trovati > 0, 'chiesto_a' => 0, 'richiesta_id' => null, 'trovate' => [], 'google' => null,
            // «aperto ora», «di turno», «orari»: i risultati sono in ordine «prima chi è aperto» e ognuno ha aperto/orario
            'aperto_ora' => \App\Support\Orari::vuoleAperto($testo),
            // Errore di battitura corretto («farmaca» → «farmacia»): piramide35 può dire «Forse cercavi…» (20/12/2026)
            'corretta' => RicercaLocale::$corretta];

        // Niente nell'app: la mappa libera e poi Gemini sul web (RicercaWeb). Le attività trovate sono profili nascosti, «da verificare».
        if (! $risultati['attivita'] && $comune) {
            $risposta = array_merge($risposta, RicercaWeb::trova(RicercaLocale::$corretta ?? $testo, $comune,
                isset($d['lat'], $d['lon']) ? (float) $d['lat'] : null, isset($d['lat'], $d['lon']) ? (float) $d['lon'] : null, isset($d['km']) ? (float) $d['km'] : null));
        }

        // Risposta onesta per «farmacia di turno» e «aperto ora» senza orari (28/12/2026)
        $risposta['avviso'] = ($risposta['attivita'] || $risposta['trovate'])
            ? \App\Support\Orari::avviso($testo, [...$risposta['attivita'], ...$risposta['trovate']], $d['lingua'] ?? null) : null;

        // Grande città senza raggio: si chiede prima «cerco entro X km da te?». Ricerca non ancora fatta, niente da salvare.
        if (! ($d['salva'] ?? true) || ! empty($risposta['zona_ampia'])) {
            return response()->json($risposta);
        }

        $richiesta = RichiestaRicerca::create([
            'testo' => Str::limit($testo, 300, ''),
            'comune' => $comune,
            'email' => isset($d['email']) ? Str::lower(trim($d['email'])) : null,
            'origine' => $d['origine'] ?? 'piramide35',
            'lingua' => $d['lingua'] ?? 'it',
            'trovati' => $trovati,
            'trovate' => array_column($risposta['trovate'], 'id') ?: null,
            'aziende' => array_values(array_unique(array_column($risultati['attivita'], 'id'))) ?: null,
            'stato' => $trovati ? 'trovata' : 'aperta',
        ]);
        $risposta['richiesta_id'] = $richiesta->id;

        $nomi = [];
        if ($trovati) {
            $nomi = array_column($risultati['attivita'], 'nome');
        } elseif (Impostazioni::domandeAziende()) {
            $nomi = $this->chiediAlleAziende($richiesta);
            $risposta['chiesto_a'] = count($nomi);
        }

        $this->avvisaMax($richiesta, $trovati ? 'trovata' : 'non_trovata', $nomi);

        return response()->json($risposta);
    }

    /**
     * POST /api/annunci-condivisi/avvisami (firmata): «🔔 Avvisami quando arriva» dopo una ricerca senza risultati su piramide35.
     * Attacca l'email alla richiesta (solo se ancora vuota e fatta nelle ultime 24 ore): quando un'azienda risponde «ce l'ho»
     * parte l'email di sempre al cittadino. piramide35 controlla che la ricerca sia stata fatta da quel telefono.
     */
    public function avvisami(Request $request): JsonResponse
    {
        $d = $request->validate([
            'richiesta_id' => ['required', 'integer', 'min:1'],
            'email' => ['required', 'email', 'max:190'],
            'lingua' => ['nullable', \Illuminate\Validation\Rule::in(\App\Support\Lingua::accettate())],
        ]);
        $richiesta = RichiestaRicerca::whereKey($d['richiesta_id'])->where('created_at', '>=', now()->subDay())->first();
        if (! $richiesta) {
            return response()->json(['ok' => false], 404);
        }
        $email = Str::lower(trim($d['email']));
        if ($richiesta->email && $richiesta->email !== $email) {
            return response()->json(['ok' => false], 422);
        }
        $richiesta->update(['email' => $email] + (isset($d['lingua']) ? ['lingua' => $d['lingua']] : []));

        return response()->json(['ok' => true]);
    }

    /**
     * POST /api/annunci-condivisi/feedback (firmata), Fase B: dopo la ricerca il cliente dice «L'hai trovata?» e «Aveva quello che cercavi?».
     * Solo per le attività uscite in quella ricerca (ultimi 7 giorni), una risposta per domanda.
     * Sì → feedback_si e, se l'aveva, la cosa cercata entra nel magazzino leggero «da confermare».
     * No → feedback_no; con 3 no e nessun sì l'attività non esce più nelle ricerche (Max la può rimettere).
     */
    public function feedback(Request $request): JsonResponse
    {
        $d = $request->validate([
            'richiesta_id' => ['required', 'integer', 'min:1'],
            'attivita_id' => ['required', 'integer', 'min:1'],
            'trovata' => ['nullable', 'boolean'],
            'aveva' => ['nullable', 'boolean'],
        ]);
        $richiesta = RichiestaRicerca::whereKey($d['richiesta_id'])->where('created_at', '>=', now()->subDays(7))->first();
        if (! $richiesta || ! in_array((int) $d['attivita_id'], array_map('intval', (array) $richiesta->trovate), true)) {
            return response()->json(['ok' => false], 404);
        }
        $a = \App\Models\AttivitaTrovata::find($d['attivita_id']);
        if (! $a) {
            return response()->json(['ok' => false], 404);
        }
        $una = fn (string $domanda) => \Illuminate\Support\Facades\Cache::add("ricerca-feedback:{$richiesta->id}:{$a->id}:{$domanda}", 1, now()->addDays(8));

        if (array_key_exists('trovata', $d) && $d['trovata'] !== null && $una('trovata')) {
            if ($d['trovata']) {
                $a->increment('feedback_si');
            } else {
                $a->increment('feedback_no');
                if ($a->feedback_no >= 3 && $a->feedback_si === 0 && $a->stato === 'nascosta') {
                    $a->update(['stato' => 'non_esiste']);
                }
            }
        }
        if (array_key_exists('aveva', $d) && $d['aveva'] !== null && $una('aveva') && $d['aveva']) {
            $a->aggiungiProdotto($richiesta->testo);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * POST /api/annunci-condivisi/azienda (firmata): chi vuole offrire da piramide35 è già un'azienda iscritta?
     * piramide35 manda solo l'email verificata di chi è entrato. Se sì, il link personale alla sua scheda (60 giorni).
     */
    public function azienda(Request $request): JsonResponse
    {
        $email = Str::lower(trim((string) $request->validate(['email' => ['required', 'email', 'max:190']])['email']));
        $utente = \App\Models\User::whereRaw('LOWER(email) = ?', [$email])->first();
        $tenant = $utente?->tenants()->where('type', '!=', 'privato')->orderBy('tenants.id')->first();

        return response()->json($tenant
            ? ['trovata' => true, 'nome' => $tenant->name, 'link' => \App\Http\Controllers\SchedaAziendaController::link($tenant)]
                + self::numeriAzienda($tenant)
            : ['trovata' => false, 'registrati' => route('registration.create', ['ref' => 'piramide35'])]);
    }

    /**
     * Fase 6: la dashboard dell'azienda o dell'ente su piramide35 («La mia area»).
     * Quante volte è uscita nelle ricerche, le ultime domande «ce l'hai?» (con i tasti Sì/No), le prenotazioni da guardare.
     *
     * @return array<string, mixed>
     */
    public static function numeriAzienda(Tenant $tenant): array
    {
        $trovataDal = fn (int $giorni) => RichiestaRicerca::query()->whereJsonContains('aziende', $tenant->id)
            ->where('created_at', '>=', now()->subDays($giorni))->count();

        return [
            'tipo' => $tenant->type === 'ente' ? 'ente' : 'azienda',
            'comune' => $tenant->comune,
            'settore' => $tenant->settore,
            'gestisci' => route('app.home', $tenant),
            'numeri' => [
                'trovata_7' => $trovataDal(7),
                'trovata_30' => $trovataDal(30),
                'prodotti_30' => DB::table('prodotti_cercati')->where('tenant_id', $tenant->id)->where('created_at', '>=', now()->subDays(30))->count(),
                'domande_30' => RichiestaDomanda::where('tenant_id', $tenant->id)->where('created_at', '>=', now()->subDays(30))->count(),
                'prenotazioni_attesa' => \App\Models\Prenotazione::where('tenant_id', $tenant->id)->where('stato', 'in_attesa')->count(),
            ],
            'domande' => RichiestaDomanda::with('richiesta')->where('tenant_id', $tenant->id)->latest('id')->limit(8)->get()
                ->filter(fn (RichiestaDomanda $d) => $d->richiesta !== null)
                ->map(fn (RichiestaDomanda $d) => [
                    'testo' => $d->richiesta->testo,
                    'comune' => $d->richiesta->comune,
                    'quando' => $d->created_at?->toIso8601String(),
                    'risposta' => $d->risposta,
                    'si' => $d->risposta ? null : $d->link('si'),
                    'no' => $d->risposta ? null : $d->link('no'),
                ])->values()->all(),
        ];
    }

    /**
     * POST /api/annunci-condivisi/cruscotto (firmata), fase 6: la dashboard di Max su piramide35.
     * Ricerche di oggi e della settimana, cosa non si trova (= tag nuovi da proporre), aziende e annunci nuovi, i «sì».
     */
    public function cruscotto(): JsonResponse
    {
        $max = CreditNotices::maxEmail();
        $diMax = fn ($q) => $max ? $q->where(fn ($w) => $w->whereNull('email')->orWhereRaw('LOWER(email) != ?', [Str::lower($max)])) : $q;
        $settimana = RichiestaRicerca::query()->where('created_at', '>=', now()->subDays(7))->tap($diMax)->get(['id', 'testo', 'comune', 'trovati', 'created_at']);
        $oggi = $settimana->where('created_at', '>=', now()->subDay());
        $gruppi = fn ($ricerche) => $ricerche->groupBy(fn ($r) => Str::lower(trim($r->testo)).'|'.Str::lower((string) $r->comune))
            ->map(fn ($g) => ['testo' => $g->first()->testo, 'comune' => $g->first()->comune, 'volte' => $g->count()])
            ->sortByDesc('volte')->values();

        return response()->json([
            'oggi' => ['totale' => $oggi->count(), 'trovate' => $oggi->where('trovati', '>', 0)->count(), 'elenco' => $gruppi($oggi)->take(30)->all()],
            'settimana' => ['totale' => $settimana->count(), 'trovate' => $settimana->where('trovati', '>', 0)->count()],
            // Cercate e non trovate nella settimana: le più chieste sono i tag nuovi da proporre
            'non_trovate' => $gruppi($settimana->where('trovati', 0))->take(30)->all(),
            'aziende_nuove' => Tenant::query()->where('type', '!=', 'privato')->where('created_at', '>=', now()->subDays(7))
                ->latest('id')->limit(20)->get(['id', 'name', 'type', 'comune', 'settore', 'created_at'])
                ->map(fn (Tenant $t) => ['nome' => $t->name, 'tipo' => $t->type, 'comune' => $t->comune, 'settore' => $t->settore, 'quando' => $t->created_at?->toIso8601String()])->all(),
            'annunci_nuovi' => \App\Models\ClassifiedAd::query()->where('created_at', '>=', now()->subDays(7))->latest('id')->limit(20)
                ->get(['id', 'title', 'zone', 'status', 'created_at'])
                ->map(fn ($a) => ['titolo' => $a->title, 'zona' => $a->zone, 'stato' => $a->status, 'quando' => $a->created_at?->toIso8601String()])->all(),
            'si' => RichiestaDomanda::with('richiesta', 'tenant')->where('risposta', 'si')->where('risposto_il', '>=', now()->subDays(7))->latest('id')->limit(20)->get()
                ->map(fn ($d) => ['azienda' => $d->tenant?->name, 'testo' => $d->richiesta?->testo, 'comune' => $d->richiesta?->comune])->all(),
            'prenotazioni_7' => \App\Models\Prenotazione::where('created_at', '>=', now()->subDays(7))->count(),
        ]);
    }

    /** @return array<int, string> nomi delle aziende a cui è partita la domanda */
    private function chiediAlleAziende(RichiestaRicerca $richiesta): array
    {
        // La stessa ricerca nello stesso paese negli ultimi 7 giorni ha già fatto partire domande: non si ripete.
        $giaChiesta = RichiestaRicerca::query()->where('id', '!=', $richiesta->id)
            ->whereRaw('LOWER(testo) = ?', [Str::lower($richiesta->testo)])->where('comune', $richiesta->comune)
            ->where('created_at', '>=', now()->subDays(7))->whereHas('domande')->exists();
        if ($giaChiesta) {
            return [];
        }

        $max = (int) config('hub.ricerca.domande_al_giorno', 5);
        $nomi = [];
        foreach (RicercaLocale::daInterpellare($richiesta->testo, $richiesta->comune)->take(10) as $tenant) {
            if (RichiestaDomanda::where('tenant_id', $tenant->id)->where('created_at', '>=', now()->subDay())->count() >= $max) {
                continue;
            }
            // Ha già risposto «no» a questa stessa cosa: non si richiede
            $giaNo = RichiestaDomanda::where('tenant_id', $tenant->id)->where('risposta', 'no')
                ->whereHas('richiesta', fn ($q) => $q->whereRaw('LOWER(testo) = ?', [Str::lower($richiesta->testo)]))->exists();
            if ($giaNo) {
                continue;
            }
            $destinatari = CreditNotices::owners($tenant->loadMissing('users'));
            if ($destinatari->isEmpty()) {
                continue;
            }
            $domanda = RichiestaDomanda::create(['richiesta_id' => $richiesta->id, 'tenant_id' => $tenant->id]);
            try {
                Notification::send($destinatari, new DomandaAziendaNotification($domanda->load('richiesta', 'tenant')));
                $nomi[] = $tenant->name;
            } catch (Throwable $e) {
                Log::warning('Domanda all\'azienda non inviata', ['tenant' => $tenant->id, 'message' => $e->getMessage()]);
            }
        }

        return $nomi;
    }

    /** @param  array<int, string>  $nomi */
    public static function avvisaMax(RichiestaRicerca $richiesta, string $evento, array $nomi): void
    {
        // Da 14/12/2026 le ricerche vanno nel riassunto della sera (ricerca:riassunto): una per una solo se acceso apposta
        if (! config('hub.ricerca.avvisa_max', true) || ! config('hub.ricerca.avvisa_max_subito', false)) {
            return;
        }
        try {
            if ($max = CreditNotices::maxEmail()) {
                Notification::route('mail', $max)->notify(new RichiestaRicercaMaxNotification($richiesta, $evento, $nomi));
            }
        } catch (Throwable $e) {
            Log::warning('Ricerca: email a Max non inviata', ['richiesta' => $richiesta->id, 'message' => $e->getMessage()]);
        }
    }
}
