<?php

namespace App\Http\Middleware\Operatore;

use App\Models\Operatore\OperatoreToken;
use App\Support\Operatore\Risposta;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Creazioni e modifiche vogliono l'intestazione Idempotency-Key: la stessa richiesta ripetuta
 * riceve la stessa risposta (niente doppioni); la stessa chiave con dati diversi è un errore.
 */
class IdempotenzaOperatore
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->attributes->get('operatore_token');
        $chiave = trim((string) $request->header('Idempotency-Key'));

        if (! $token instanceof OperatoreToken) {
            return $next($request);
        }
        if ($chiave === '' || strlen($chiave) > 120) {
            return Risposta::errore('idempotency_key_mancante', 'Serve l\'intestazione Idempotency-Key (da 1 a 120 caratteri).', 400);
        }

        $impronta = hash('sha256', $request->method().'|'.$request->path().'|'.$request->getContent());
        $gia = DB::table('operatore_idempotenza')->where('operatore_token_id', $token->id)->where('chiave', $chiave)->first();
        if ($gia) {
            if ($gia->impronta !== $impronta) {
                return Risposta::errore('idempotency_conflitto', 'Questa Idempotency-Key è già stata usata per una richiesta diversa.', 422);
            }

            return response($gia->risposta, $gia->status, ['Content-Type' => 'application/json', 'Idempotent-Replayed' => 'true']);
        }

        $risposta = $next($request);

        if ($risposta->getStatusCode() < 500) {
            try {
                DB::table('operatore_idempotenza')->insert([
                    'operatore_token_id' => $token->id,
                    'chiave' => $chiave,
                    'impronta' => $impronta,
                    'status' => $risposta->getStatusCode(),
                    'risposta' => (string) $risposta->getContent(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (QueryException) {
                // Due richieste uguali nello stesso istante: tiene la prima.
            }
        }

        return $risposta;
    }
}
