<?php

namespace App\Support;

use App\Models\Tenant;
use Illuminate\Support\Str;

/**
 * Fase 8 (Max 16/12/2026): il ponte con il gestionale del negozio.
 * Il negozio crea una chiave personale nel magazzino; il suo gestionale (o il tecnico) manda l'elenco dei prodotti
 * a POST /api/v1/{slug}/magazzino/ponte con «Authorization: Bearer <chiave>». Resta tutto sotto il controllo del negozio:
 * la chiave si spegne o si cambia con un tasto. Salviamo solo l'impronta (sha256) della chiave, mai la chiave.
 * In tenant->settings['magazzino_ponte']: hash, creata, ultimo, esito.
 */
class PonteMagazzino
{
    /** Colonne del formato, nell'ordine (sono anche le colonne del CSV, con la prima riga di titoli). */
    public const CAMPI = ['codice', 'nome', 'prezzo', 'quantita', 'categoria', 'descrizione', 'scorta'];

    public static function crea(Tenant $tenant): string
    {
        $chiave = 'm35_'.Str::random(40);
        self::ricorda($tenant, ['hash' => hash('sha256', $chiave), 'creata' => now()->toIso8601String(), 'ultimo' => null, 'esito' => null]);

        return $chiave;
    }

    public static function spegni(Tenant $tenant): void
    {
        $s = $tenant->settings ?? [];
        unset($s['magazzino_ponte']);
        $tenant->settings = $s;
        $tenant->save();
    }

    public static function valida(Tenant $tenant, ?string $chiave): bool
    {
        $hash = $tenant->settings['magazzino_ponte']['hash'] ?? null;

        return $hash && $chiave && hash_equals($hash, hash('sha256', $chiave));
    }

    /** JSON {"prodotti":[{codice,nome,prezzo,quantita,...}]} → righe e mappa per ListinoFile::salva. */
    public static function righeDaJson(array $prodotti): array
    {
        return array_values(array_map(fn ($p) => array_map(fn ($c) => is_scalar($p[$c] ?? null) ? (string) $p[$c] : '', self::CAMPI),
            array_filter($prodotti, 'is_array')));
    }

    public static function mappa(): array
    {
        return array_flip(self::CAMPI);
    }

    public static function ricorda(Tenant $tenant, array $dati): void
    {
        $s = $tenant->settings ?? [];
        $s['magazzino_ponte'] = array_merge($s['magazzino_ponte'] ?? [], $dati);
        $tenant->settings = $s;
        $tenant->save();
    }
}
