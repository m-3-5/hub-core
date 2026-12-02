<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Interruttori del pannello (tabella impostazioni). Se una chiave non c'è vale il default (di solito dal .env). */
class Impostazioni
{
    public static function get(string $chiave, mixed $default = null): mixed
    {
        try {
            $valore = Cache::remember('impostazione:'.$chiave, 300, fn () => DB::table('impostazioni')->where('chiave', $chiave)->value('valore') ?? '__nessuna__');
        } catch (Throwable) {
            return $default;
        }

        return $valore === '__nessuna__' ? $default : $valore;
    }

    public static function set(string $chiave, ?string $valore): void
    {
        DB::table('impostazioni')->updateOrInsert(['chiave' => $chiave], ['valore' => $valore, 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget('impostazione:'.$chiave);
    }

    /** Domande alle aziende quando una ricerca non trova niente: l'interruttore del pannello vince sul .env. */
    public static function domandeAziende(): bool
    {
        $v = self::get('ricerca.domande_aziende');

        return $v === null ? (bool) config('hub.ricerca.domande_aziende') : $v === '1';
    }
}
