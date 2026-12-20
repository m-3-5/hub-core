<?php

namespace App\Support;

use App\Models\Operatore\OperatoreToken;
use App\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * C'è qualcuno che lavora davvero? (Max 20/12/2026: «se Max Junior non c'è, Max automatico»)
 * Max Junior (o l'assistente del titolare) è «presente» se ha letto le richieste negli ultimi minuti.
 * Max lo spegne dal suo pannello (Operatori): spento o assente → risponde Max automatico come prima.
 */
class JuniorPresenza
{
    /** Senza letture da tanto tempo Max Junior risulta assente. Lui controlla ogni 5 minuti. */
    public const MINUTI = 15;

    /** Ultima lettura di Max Junior (chiavi di Max, non dei titolari), o null se spento / senza chiavi valide. */
    public static function ultimaLetturaMaxJunior(): ?Carbon
    {
        $v = Cache::remember('junior-presenza:max', 60, function () {
            $t = OperatoreToken::query()
                ->whereNull('revocato_il')->where('scade_il', '>', now())->whereNotNull('usato_il')
                ->whereHas('operatore', fn ($q) => $q->whereNull('tenant_id')->where('attivo', true))
                ->get()->filter(fn (OperatoreToken $k) => $k->puo('richieste:leggi'))
                ->max('usato_il');

            return $t ? $t->toIso8601String() : '';
        });

        return $v ? Carbon::parse($v) : null;
    }

    public static function maxJuniorPresente(): bool
    {
        if (! config('hub.junior_presenza', true)) {
            return true; // controllo spento (prove automatiche)
        }
        $u = self::ultimaLetturaMaxJunior();

        return $u !== null && $u->gt(now()->subMinutes(self::MINUTI));
    }

    /** Max ha spento Max Junior dal pannello? (tutti gli operatori di Max disattivati) */
    public static function spentoDaMax(): bool
    {
        $ops = \App\Models\Operatore\Operatore::whereNull('tenant_id')->get(['attivo']);

        return $ops->isNotEmpty() && $ops->every(fn ($o) => ! $o->attivo);
    }

    /** La chiave dell'assistente del titolare che legge le richieste ed è collegata adesso (il suo Muse). */
    public static function assistenteDelTitolare(Tenant $tenant): ?OperatoreToken
    {
        return OperatoreToken::query()
            ->whereNull('revocato_il')->where('scade_il', '>', now())
            ->where('usato_il', '>', now()->subMinutes(self::MINUTI))
            ->whereHas('operatore', fn ($q) => $q->where('tenant_id', $tenant->id)->where('attivo', true))
            ->get()->first(fn (OperatoreToken $k) => $k->puo('richieste:leggi'));
    }

    public static function dimentica(): void
    {
        Cache::forget('junior-presenza:max');
    }
}
