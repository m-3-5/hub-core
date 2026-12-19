<?php

namespace App\Http\Middleware\Operatore;

use App\Models\Operatore\OperatoreRegistro;
use App\Models\Operatore\OperatoreToken;
use App\Support\Operatore\Risposta;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * API operatore (Max Junior): chiave Bearer dedicata, limite di chiamate, errori strutturati e registro di ogni chiamata.
 * La chiave intera non si salva: si cerca la sua impronta sha256.
 */
class AutenticaOperatore
{
    public const MAX_BYTES = 262144; // 256 KB

    public const CHIAMATE_AL_MINUTO = 60;

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('operatore_request_id', 'req_'.Str::lower(Str::random(20)));

        $risposta = $this->controlla($request) ?? $next($request);
        $risposta = $this->strutturaErrore($risposta);
        $risposta->headers->set('X-Request-Id', Risposta::requestId());

        $this->registra($request, $risposta);

        return $risposta;
    }

    private function controlla(Request $request): ?Response
    {
        if (strlen((string) $request->getContent()) > self::MAX_BYTES) {
            return Risposta::errore('richiesta_troppo_grande', 'La richiesta supera 256 KB.', 413, ['max_bytes' => self::MAX_BYTES]);
        }

        $chiaro = (string) $request->bearerToken();
        $token = $chiaro !== '' ? OperatoreToken::with('operatore')->where('hash', hash('sha256', $chiaro))->first() : null;
        if (! $token) {
            return Risposta::errore('token_non_valido', 'Manca la chiave o non è valida.', 401);
        }
        if ($token->revocato_il) {
            return Risposta::errore('token_revocato', 'Questa chiave è stata revocata.', 401);
        }
        if ($token->scade_il->isPast()) {
            return Risposta::errore('token_scaduto', 'Questa chiave è scaduta: Max ne crea una nuova.', 401, ['scaduto_il' => Risposta::data($token->scade_il)]);
        }
        if (! $token->operatore?->attivo) {
            return Risposta::errore('operatore_disattivato', 'Questo operatore è stato disattivato da Max.', 403);
        }

        $request->attributes->set('operatore_token', $token);

        $chiave = 'operatore-api:'.$token->id;
        if (RateLimiter::tooManyAttempts($chiave, self::CHIAMATE_AL_MINUTO)) {
            $attesa = RateLimiter::availableIn($chiave);

            return Risposta::errore('troppe_richieste', 'Troppe chiamate: riprova tra poco.', 429, ['retry_after' => $attesa], ['Retry-After' => $attesa]);
        }
        RateLimiter::hit($chiave, 60);

        if (! $token->usato_il || $token->usato_il->lt(now()->subMinute())) {
            $token->forceFill(['usato_il' => now()])->saveQuietly();
        }

        // Senza il consenso valido del titolare l'attività non esiste per l'operatore (in memoria: la chiave non si salva più).
        // L'assistente del titolare (pezzo 5) vede solo la sua attività e solo i permessi da titolare: la chiave l'ha creata lui.
        if ($token->operatore->delTitolare()) {
            $token->tenant_ids = [(int) $token->operatore->tenant_id];
            $token->scope = array_values(array_intersect(OperatoreToken::SCOPE_TITOLARE, $token->scope ?? []));
        } elseif ($token->segueConsensi()) {
            // La chiave segue i consensi (Max 19/12/2026): ogni attività che dà il consenso compare da sola, chi revoca sparisce (404).
            $token->tenant_ids = \App\Models\Operatore\OperatoreConsenso::query()->whereNull('revocato_il')
                ->where('versione', \App\Models\Operatore\OperatoreConsenso::VERSIONE)->pluck('tenant_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        } else {
            $token->tenant_ids = \App\Models\Operatore\OperatoreConsenso::filtra($token->tenant_ids ?? []);
        }

        return null;
    }

    /** Errori di Laravel (validazione, 404, 405…) nello stesso formato degli altri. */
    private function strutturaErrore(Response $risposta): Response
    {
        if ($risposta->getStatusCode() < 400) {
            return $risposta;
        }
        $dati = json_decode((string) $risposta->getContent(), true);
        if (is_array($dati) && isset($dati['error']['code'])) {
            return $risposta;
        }

        $status = $risposta->getStatusCode();
        [$code, $message] = match (true) {
            $status === 422 => ['dati_non_validi', 'Alcuni campi non vanno bene.'],
            $status === 404 => ['non_trovato', 'Non trovato.'],
            $status === 405 => ['metodo_non_consentito', 'Metodo non consentito.'],
            $status === 403 => ['vietato', 'Non hai il permesso.'],
            $status === 429 => ['troppe_richieste', 'Troppe chiamate: riprova tra poco.'],
            $status >= 500 => ['errore_server', 'Errore del server: riprova più tardi.'],
            default => ['errore', 'Richiesta non riuscita.'],
        };
        $details = is_array($dati) && isset($dati['errors']) ? ['campi' => $dati['errors']] : [];
        $headers = array_filter(['Retry-After' => $risposta->headers->get('Retry-After')]);

        return Risposta::errore($code, $message, $status, $details, $headers);
    }

    private function registra(Request $request, Response $risposta): void
    {
        $token = $request->attributes->get('operatore_token');
        if (! $token instanceof OperatoreToken) {
            return;
        }

        try {
            OperatoreRegistro::create([
                'operatore_id' => $token->operatore_id,
                'operatore_token_id' => $token->id,
                'tenant_id' => $request->attributes->get('operatore_tenant_id'),
                'request_id' => Risposta::requestId(),
                'metodo' => $request->method(),
                'percorso' => Str::limit('/'.$request->path(), 290, ''),
                'scope' => $request->attributes->get('operatore_scope'),
                'status' => $risposta->getStatusCode(),
                'prima' => $request->attributes->get('operatore_prima'),
                'dopo' => $request->attributes->get('operatore_dopo'),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
