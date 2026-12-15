<?php

namespace App\Http\Middleware;

use App\Support\Invito;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Chi arriva da un link d'invito (?invito=CODICE) viene ricordato fino alla registrazione. */
class RicordaInvito
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->query->has('invito')) {
            Invito::ricorda($request);
        }

        return $next($request);
    }
}
