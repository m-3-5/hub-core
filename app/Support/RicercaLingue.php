<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Ricerca tra lingue senza IA (Max 16/12/2026): dizionari in config/ricerca_lingue/{lingua}.php (parola straniera => parola italiana).
 * «pharmacie de garde» → anche «farmacia de garde»; «farmacia» → anche «pharmacie», «pharmacy», «apotheke»...
 * RicercaLocale prova queste varianti solo se la frase scritta non trova niente: costa poco e non cambia le ricerche che già funzionano.
 */
class RicercaLingue
{
    /** @var array<string, array<string, string>>|null lingua => [parola straniera normalizzata => italiano] */
    private static ?array $dizionari = null;

    /** @return array<string, array<string, string>> */
    public static function dizionari(): array
    {
        if (self::$dizionari !== null) {
            return self::$dizionari;
        }
        $tutti = [];
        foreach ((array) config('ricerca_lingue', []) as $lingua => $voci) {
            foreach ((array) $voci as $straniera => $italiana) {
                $k = self::normale((string) $straniera);
                if ($k === '') {
                    continue;
                }
                $tutti[$lingua][$k] = self::normale((string) $italiana);
                // tedesco scritto senza dieresi: «baeckerei» e «backerei» (Str::ascii toglie i puntini)
                $senza = str_replace(['ae', 'oe', 'ue'], ['a', 'o', 'u'], $k);
                if ($lingua === 'de' && $senza !== $k) {
                    $tutti[$lingua][$senza] = $tutti[$lingua][$k];
                }
            }
            // prima le frasi lunghe («agence immobiliere» prima di «agence»)
            uksort($tutti[$lingua], fn ($a, $b) => strlen($b) <=> strlen($a));
        }

        return self::$dizionari = $tutti;
    }

    public static function svuota(): void
    {
        self::$dizionari = null;
    }

    /** Minuscole, senza accenti, solo lettere e numeri separati da uno spazio. */
    public static function normale(string $testo): string
    {
        return trim((string) preg_replace('/[^a-z0-9&]+/', ' ', Str::lower(Str::ascii($testo))));
    }

    /**
     * Le altre forme della frase: in italiano e nelle altre lingue dei dizionari. Senza la frase di partenza.
     *
     * @return list<string>
     */
    public static function varianti(string $testo): array
    {
        $originale = self::normale($testo);
        if ($originale === '') {
            return [];
        }

        // 1) in italiano: le parole straniere diventano italiane
        $italiano = $originale;
        foreach (self::dizionari() as $voci) {
            $italiano = self::sostituisci($italiano, $voci);
        }

        // 2) dall'italiano nelle altre lingue (per le attività che scrivono in francese, inglese...)
        $varianti = [$italiano];
        foreach (self::dizionari() as $voci) {
            $inversa = [];
            foreach ($voci as $straniera => $italiana) {
                $inversa[$italiana] ??= $straniera;
            }
            uksort($inversa, fn ($a, $b) => strlen($b) <=> strlen($a));
            $varianti[] = self::sostituisci($italiano, $inversa);
        }

        return array_values(array_filter(array_unique($varianti), fn ($v) => $v !== $originale && $v !== ''));
    }

    /** La frase in italiano («pizza takeaway» → «pizzeria asporto»), o null se era già italiana. Le schede sono scritte in italiano. */
    public static function inItaliano(string $testo): ?string
    {
        $originale = self::normale($testo);
        $italiano = $originale;
        foreach (self::dizionari() as $voci) {
            $italiano = self::sostituisci($italiano, $voci);
        }

        return $italiano !== $originale && $italiano !== '' ? $italiano : null;
    }

    /** Sostituisce parole intere (anche al plurale con -s) usando segnaposto, così una parola tradotta non si ritraduce. */
    private static function sostituisci(string $testo, array $voci): string
    {
        $segnaposti = [];
        foreach ($voci as $da => $a) {
            $testo = (string) preg_replace_callback('/(?<![a-z0-9])'.preg_quote($da, '/').'s?(?![a-z0-9])/', function () use ($a, &$segnaposti) {
                $segnaposti[] = $a;

                return '#'.(count($segnaposti) - 1).'#';
            }, $testo);
        }

        return (string) preg_replace_callback('/#(\d+)#/', fn ($m) => $segnaposti[(int) $m[1]], $testo);
    }
}
