<?php

namespace App\Http\Middleware;

use App\Support\PontePiramide;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Max 16/12/2026: «tutti devono essere riconosciuti da inm35.it a piramide e viceversa».
 * Chi apre l'app o una pagina di accesso senza essere dentro passa un attimo da piramide35.com:
 * se lì è già dentro torna qui già dentro (biglietto del ponte, vedi PontePiramideController), altrimenti torna sulla stessa pagina e basta.
 * Una prova al giorno per telefono (cookie «inm_ponte»), mai per i motori di ricerca, mai per POST o richieste in JSON.
 */
class ProvaPontePiramide
{
    public const COOKIE = 'inm_ponte';

    private const ACCESSI = ['entra', 'admin/login'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->daProvare($request)) {
            return $next($request);
        }
        Cookie::queue(Cookie::make(self::COOKIE, '1', 24 * 60, '/', null, null, true, false, 'lax'));

        return redirect()->away(rtrim((string) config('hub.annunci_condivisi.piramide_url'), '/').'/app/inm35?'.http_build_query(['vai' => $this->ritorno($request)]));
    }

    private function daProvare(Request $request): bool
    {
        if (! $request->isMethod('GET') || $request->expectsJson() || $request->ajax() || ! PontePiramide::attivo()
            || ! $request->hasSession() || $request->hasCookie(self::COOKIE) || $request->user()) {
            return false;
        }
        $percorso = $request->path();
        if (! in_array($percorso, self::ACCESSI, true) && ! preg_match('#^app(/|$)#', $percorso)) {
            return false;
        }
        $agente = (string) $request->userAgent();
        $anteprima = $request->headers->get('Purpose') === 'prefetch' || str_contains((string) $request->headers->get('Sec-Purpose'), 'prefetch');

        // Solo i browser veri (tutti dicono «Mozilla/»): né i programmi né i test automatici
        return str_contains($agente, 'Mozilla/') && ! $anteprima && ! preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|lighthouse|headless/i', $agente);
    }

    /** Dove tornare: la stessa pagina; da una pagina di accesso, la pagina che voleva aprire (o l'app). */
    private function ritorno(Request $request): string
    {
        if (! in_array($request->path(), self::ACCESSI, true)) {
            return PontePiramide::percorso($request->getRequestUri());
        }
        $voleva = (string) ($request->query('next') ?: $request->session()->get('url.intended', ''));
        $parti = parse_url($voleva);
        if ($voleva !== '' && (! isset($parti['host']) || $parti['host'] === $request->getHost())) {
            return PontePiramide::percorso(($parti['path'] ?? '/app').(isset($parti['query']) ? '?'.$parti['query'] : ''));
        }

        return '/app';
    }
}
