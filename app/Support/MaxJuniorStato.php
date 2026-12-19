<?php

namespace App\Support;

use App\Models\Operatore\OperatoreConsenso;
use App\Models\Tenant;

/**
 * Chi aiuta il titolare adesso (Max 19/12/2026):
 * - consenso dato e token > 0 → solo Max Junior;
 * - token finiti → torna Max automatico (creazione guidata, sito IA) e i messaggi vanno a Max;
 * - senza consenso → si propone di attivare Max Junior (con la spunta), intanto c'è Max automatico.
 */
class MaxJuniorStato
{
    /** @return array{stato: 'attivo'|'finiti'|'spento', consenso: bool, token: int} */
    public static function per(Tenant $tenant): array
    {
        $consenso = OperatoreConsenso::attivo($tenant->id);
        $token = 0;
        try {
            if (! $tenant->isGuestPending()) {
                TokenMaxJunior::assicuraRegalo($tenant);
            }
            $token = (int) TokenMaxJunior::saldo($tenant)['totale'];
        } catch (\Throwable) {
            // tabella dei token mancante (ambiente vecchio): Max Junior risulta senza token
        }

        return [
            'stato' => ! $consenso ? 'spento' : ($token > 0 ? 'attivo' : 'finiti'),
            'consenso' => $consenso,
            'token' => $token,
        ];
    }
}
