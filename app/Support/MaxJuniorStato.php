<?php

namespace App\Support;

use App\Models\Operatore\OperatoreConsenso;
use App\Models\Tenant;

/**
 * Chi aiuta il titolare adesso (Max 19/12/2026):
 * - consenso dato e token > 0 → solo Max Junior;
 * - token finiti → torna Max automatico (creazione guidata, sito IA) e i messaggi vanno a Max;
 * - senza consenso → si propone di attivare Max Junior (con la spunta), intanto c'è Max automatico;
 * - (20/12) Max Junior non collegato da 15 minuti o spento da Max → «assente»: Max automatico come con i token finiti;
 * - (20/12) il titolare ha collegato il suo assistente (il suo Muse) e lavora adesso → Junior è lui, senza token.
 */
class MaxJuniorStato
{
    /** @return array{stato: 'attivo'|'finiti'|'spento'|'assente', consenso: bool, token: int, suo: bool} */
    public static function per(Tenant $tenant): array
    {
        try {
            if (JuniorPresenza::assistenteDelTitolare($tenant)) {
                return ['stato' => 'attivo', 'consenso' => OperatoreConsenso::attivo($tenant->id), 'token' => 0, 'suo' => true];
            }
        } catch (\Throwable) {
            // tabelle degli operatori mancanti (ambiente vecchio)
        }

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

        $stato = ! $consenso ? 'spento' : ($token > 0 ? 'attivo' : 'finiti');
        if ($stato === 'attivo' && ! JuniorPresenza::maxJuniorPresente()) {
            $stato = 'assente';
        }

        return ['stato' => $stato, 'consenso' => $consenso, 'token' => $token, 'suo' => false];
    }
}
