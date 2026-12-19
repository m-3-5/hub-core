<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * «throttle:N,M» con un contatore per ogni indirizzo (collaudo 19/12/2026).
 *
 * Il limite standard di Laravel usa un solo contatore per utente (o per IP) per TUTTI gli indirizzi con «throttle:N,M»:
 * dopo qualche messaggio in chat o un file del magazzino, la ricarica del credito o la vetrina davano «429 Too Many Requests»
 * al primo tentativo. Qui ogni indirizzo (metodo + percorso della rotta) ha il suo contatore; i limiti restano quelli scritti nelle rotte.
 */
class LimitePerIndirizzo extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $route = $request->route();
        $dove = $route ? implode('|', $route->methods()).'|'.$route->uri() : $request->path();

        return sha1(parent::resolveRequestSignature($request).'|'.$dove);
    }
}
