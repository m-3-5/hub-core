<?php

namespace App\Http\Middleware;

use App\Support\Misure;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Il banner dei cookie e i codici di Google Ads / Pixel (Max 29/12/2026), in fondo a ogni pagina di inm35.it.
 * Solo se i codici sono configurati. Mai sui siti, le promo e gli annunci dei clienti (/site, /p, /a): sono loro.
 */
class InjectConsenso
{
    private const SKIP_PREFIXES = ['api', 'storage', 'embed', 'up', 'site', 'p', 'a', 'stripe'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! Misure::attive() || ! $request->isMethod('GET') || $request->ajax() || $response->getStatusCode() !== 200
            || in_array(strtolower((string) $request->segment(1)), self::SKIP_PREFIXES, true)
            || ! str_contains((string) $response->headers->get('Content-Type', ''), 'text/html')) {
            return $response;
        }
        $html = (string) $response->getContent();
        $pos = strripos($html, '</body>');
        if ($pos === false || str_contains($html, 'id="consenso-cookie"')) {
            return $response;
        }

        $pezzo = view('layouts.partials.consenso', [
            'googleAds' => Misure::googleAdsId(),
            'pixel' => Misure::pixelId(),
            'conversioni' => collect(Misure::daMandare())->map(fn ($t) => ['tipo' => $t, 'google' => Misure::invioGoogle($t)])->values()->all(),
        ])->render();
        $response->setContent(substr($html, 0, $pos).$pezzo."\n".substr($html, $pos));

        return $response;
    }
}
