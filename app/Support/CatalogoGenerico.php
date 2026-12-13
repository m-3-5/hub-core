<?php

namespace App\Support;

/** Il magazzino generico per tipo di attività (config/catalogo_generico.php): parole per la ricerca, reparto trovato, tipo. */
class CatalogoGenerico
{
    public static function voce(?string $chiave): ?array
    {
        return $chiave ? config('catalogo_generico.'.$chiave) : null;
    }

    /** Tutte le parole dei prodotti di quel tipo di attività. */
    public static function parole(?string $chiave): string
    {
        return implode(' ', (array) (self::voce($chiave)['reparti'] ?? []));
    }

    /** Il reparto che contiene la cosa cercata («tachipirina» → «Farmaci da banco»), se c'è. */
    public static function reparto(?string $chiave, array $radici): ?string
    {
        foreach ((array) (self::voce($chiave)['reparti'] ?? []) as $nome => $parole) {
            foreach ($radici as $r) {
                if (strlen($r) >= 3 && str_contains($parole, $r)) {
                    return $nome;
                }
            }
        }

        return null;
    }

    /** negozio | servizio | cibo | salute | altro: dal catalogo, altrimenti dal tipo della mappa (shop = negozio, craft/office = servizio…). */
    public static function tipo(?string $chiave, ?string $gruppoMappa = null): string
    {
        return self::voce($chiave)['tipo'] ?? match ($gruppoMappa) {
            'shop' => 'negozio',
            'craft', 'office' => 'servizio',
            'healthcare' => 'salute',
            default => 'altro',
        };
    }

    public const TIPI = ['negozio' => '🛍️ Negozi', 'cibo' => '🍝 Cibo e locali', 'salute' => '🩺 Salute', 'servizio' => '🔧 Servizi', 'altro' => '📌 Altro'];
}
