<?php

namespace App\Http\Middleware;

use App\Support\Campagne;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Chi arriva da un link di campagna (?ref=google-senise, utm_…) viene contato e ricordato fino alla registrazione. */
class RicordaCampagna
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && ($request->query->has('ref') || $request->query->has('utm_source')) && $request->hasSession()) {
            Campagne::ricorda($request);
        }

        return $next($request);
    }
}
