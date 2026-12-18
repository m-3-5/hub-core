<?php

namespace App\Http\Middleware\Operatore;

use App\Models\Operatore\OperatoreToken;
use App\Support\Operatore\Risposta;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Ogni indirizzo chiede un permesso (scope): se la chiave non ce l'ha, 403. */
class ScopeOperatore
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $request->attributes->set('operatore_scope', $scope);
        $token = $request->attributes->get('operatore_token');

        if (! $token instanceof OperatoreToken || ! $token->puo($scope)) {
            return Risposta::errore('scope_mancante', 'Questa chiave non ha il permesso «'.$scope.'».', 403, ['scope' => $scope]);
        }

        return $next($request);
    }
}
