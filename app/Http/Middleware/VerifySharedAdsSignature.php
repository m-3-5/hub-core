<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chiamate di piramide35.com sugli annunci condivisi (pubblica, i miei annunci, rinnova, togli, contatta).
 *
 * X-Hub-Timestamp: <unix time>
 * X-Hub-Signature: sha256=HMAC_SHA256(timestamp + "." + corpo_grezzo, ANNUNCI_CONDIVISI_SEGRETO)
 *
 * La chiave è diversa da HUB_BRIDGE_SECRET (che hanno anche i siti dei clienti): solo piramide35.com la conosce.
 */
class VerifySharedAdsSignature
{
    private const MAX_AGE_SECONDS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        $secret = (string) config('hub.annunci_condivisi.secret');
        if ($secret === '') {
            return response()->json(['message' => 'Annunci condivisi non configurati sul server.'], 503);
        }

        $timestamp = (string) $request->header('X-Hub-Timestamp', '');
        $signature = (string) $request->header('X-Hub-Signature', '');

        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > self::MAX_AGE_SECONDS) {
            return response()->json(['message' => 'Timestamp mancante o scaduto.'], 401);
        }

        $expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);
        if (! hash_equals($expected, $signature)) {
            return response()->json(['message' => 'Firma non valida.'], 401);
        }

        return $next($request);
    }
}
