<?php

namespace App\Http\Middleware;

use App\Support\Lingua;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/** Sceglie la lingua della pagina (it/en/fr...) e ricorda la scelta fatta col selettore o con ?lingua=. */
class ImpostaLingua
{
    public function handle(Request $request, Closure $next): Response
    {
        $lingua = Lingua::perRichiesta($request);
        app()->setLocale($lingua);
        Carbon::setLocale($lingua);

        $scelta = Lingua::valida($request->query(config('lingue.parametro', 'lingua')));
        if ($scelta) {
            Cookie::queue(config('lingue.cookie', 'inm35_lingua'), $scelta, 60 * 24 * 365);
            $user = $request->user();
            if ($user && $user->lingua !== $scelta) {
                $user->forceFill(['lingua' => $scelta])->saveQuietly();
            }
        }

        $response = $next($request);
        $response->headers->set('Content-Language', $lingua);

        return $response;
    }
}
