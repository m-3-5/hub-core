<?php

namespace App\Support;

use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

/**
 * «Chi è aperto adesso?» (Senise, dati Google 14-15/12/2026): «aperto», «di turno», «adesso», «orari» escono in quasi tutti i settori.
 * Legge gli orari della mappa libera (opening_hours di OpenStreetMap, solo ~1 attività su 10 li ha) e quelli delle attività iscritte
 * (orario del sito: SiteContent::weekly) e dice, con l'ora italiana, «Aperto ora» o «Chiuso ora». Chi non ha orari resta: «Orari non indicati».
 *
 * Settimana = [1 (lunedì) … 7 (domenica) => [[inizio, fine], …]] in minuti dalla mezzanotte; fine > 1440 = oltre la mezzanotte.
 * 'festivi' = fasce dei giorni festivi (null = la mappa non dice niente: vale il giorno della settimana).
 */
class Orari
{
    /** Parole che chiedono «chi è aperto adesso» (non sono tipi di attività: la ricerca le ignora come parole). */
    public const PAROLE_APERTO = ['aperto', 'aperta', 'aperti', 'aperte', 'adesso', 'ora', 'ore', 'orari', 'orario', 'turno', 'h24', '24h',
        'ouvert', 'ouverte', 'garde', 'open', 'now', 'abierto', 'abierta', 'ahora', 'geoffnet', 'offen', 'jetzt'];

    private const GIORNI = ['mo' => 1, 'tu' => 2, 'we' => 3, 'th' => 4, 'fr' => 5, 'sa' => 6, 'su' => 7];

    /** La ricerca chiede chi è aperto («farmacia di turno», «gommista aperto ora», «orari supermercato»)? */
    public static function vuoleAperto(string $testo): bool
    {
        // anche tradotta: «pharmacy on duty» → «farmacia di turno» (28/12/2026)
        $parole = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($testo.' '.RicercaLingue::inItaliano($testo))), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return (bool) array_intersect($parole, self::PAROLE_APERTO) || str_contains(Str::lower($testo), '24/7');
    }

    /** Parole del turno («di turno», «de garde», «on duty», «de guardia», «Notdienst»). */
    private const PAROLE_TURNO = ['turno', 'garde', 'duty', 'guardia', 'notdienst', 'notapotheke'];

    /**
     * Una risposta onesta quando non possiamo promettere niente (Junior 28/12/2026): il turno delle farmacie non lo conosciamo,
     * e se nessun risultato ha gli orari non diciamo «aperto». null = niente da dire.
     *
     * @param  iterable<array{aperto?: ?bool}>  $risultati
     */
    public static function avviso(string $testo, iterable $risultati, ?string $lingua = null): ?string
    {
        if (! self::vuoleAperto($testo)) {
            return null;
        }
        $parole = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($testo.' '.RicercaLingue::inItaliano($testo))), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $farmacia = str_contains(Str::lower(Str::ascii((string) (RicercaLingue::inItaliano($testo) ?? $testo))), 'farmac');
        if ($farmacia && array_intersect($parole, self::PAROLE_TURNO)) {
            return __('Il turno delle farmacie di oggi non lo conosciamo: chiama una di queste farmacie, ti dicono loro chi è di turno.', [], $lingua);
        }
        foreach ($risultati as $r) {
            if (($r['aperto'] ?? null) !== null) {
                return null;
            }
        }

        return __('Non conosciamo gli orari di queste attività: chiama prima di andare.', [], $lingua);
    }

    /**
     * Gli orari delle schede, scritti in italiano negli elenchi di Max (29/12/2026): «Lun-Ven 9:00-13:00, 15:30-19:00; Sab 9:00-13:00;
     * Dom chiuso», «Tutti i giorni 7:00-21:00», «h24»; vanno bene anche quelli della mappa. Se una parte non si capisce
     * («Autoscuola (via…): Lun…», «su appuntamento») null: un orario a metà direbbe «chiuso» a chi è aperto.
     *
     * @return array{settimana: array<int, array<int, array{0: int, 1: int}>>, festivi: ?array}|null
     */
    public static function leggi(?string $testo): ?array
    {
        $t = trim((string) preg_replace('/\s+/', ' ', Str::lower(Str::ascii(trim((string) $testo)))));
        if ($t === '' || mb_strlen($t) > 255) {
            return null;
        }
        $t = trim((string) preg_replace('/\s*\bcirca\b\s*/', ' ', $t), ' .');
        if (preg_match('/^(h ?24|24 ?h|24\/7|(aperto )?24 ore su 24)$/', $t)) {
            return self::daOsm('24/7');
        }
        $giorni = ['lunedi' => 'mo', 'martedi' => 'tu', 'mercoledi' => 'we', 'giovedi' => 'th', 'venerdi' => 'fr', 'sabato' => 'sa', 'domenica' => 'su',
            'lun' => 'mo', 'mar' => 'tu', 'mer' => 'we', 'gio' => 'th', 'ven' => 'fr', 'sab' => 'sa', 'dom' => 'su', 'festivi' => 'ph'];
        $t = (string) preg_replace('/\btutti i giorni\b/', 'mo-su', $t);
        $t = (string) preg_replace_callback('/\b('.implode('|', array_keys($giorni)).')\b\.?/', fn ($m) => $giorni[$m[1]], $t);
        $t = (string) preg_replace(['/\bchius[oa]\b/', '/\b(\d{1,2})\.(\d{2})\b/'], ['off', '$1:$2'], $t);
        $g = '(?:mo|tu|we|th|fr|sa|su|ph)(?:\s*-\s*(?:mo|tu|we|th|fr|sa|su))?';
        $ore = '\d{1,2}:\d{2}\s*-\s*\d{1,2}:\d{2}';
        $regola = "(?:{$g}(?:\s*,\s*{$g})*\s+)?(?:off|{$ore}(?:\s*,\s*{$ore})*)";
        if (! preg_match("/^{$regola}(?:\s*;\s*{$regola})*$/", $t)) {
            return null;
        }
        // nel formato della mappa le regole si separano col «;»: la virgola resta solo tra le fasce e tra i giorni
        return self::daOsm($t);
    }

    /**
     * Gli orari della mappa (opening_hours) letti nei casi comuni: «24/7», «Mo-Fr 08:00-13:00,16:00-20:00; Sa 08:00-13:00», «PH off»,
     * «Su off», fasce oltre la mezzanotte. Se una regola non si capisce (mesi, settimane, «su appuntamento»…) si salta;
     * se non resta niente, null: meglio «orari non indicati» che un orario sbagliato.
     *
     * @return array{settimana: array<int, array<int, array{0: int, 1: int}>>, festivi: ?array}|null
     */
    public static function daOsm(?string $testo): ?array
    {
        $testo = trim((string) $testo);
        if ($testo === '' || mb_strlen($testo) > 255) {
            return null;
        }
        $settimana = array_fill(1, 7, []);
        $festivi = null;
        $capite = 0;
        // regole: «;» e anche «, Sa 09:00-12:00» (virgola seguita da un giorno)
        $regole = preg_split('/\s*;\s*|\s*\|\|\s*|,\s*(?=(?:Mo|Tu|We|Th|Fr|Sa|Su|PH)\b)/', $testo, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($regole as $regola) {
            $regola = trim((string) preg_replace('/"[^"]*"/', '', $regola));   // i commenti tra virgolette non sono orari
            if ($regola === '') {
                continue;
            }
            if (Str::lower($regola) === '24/7') {
                $settimana = array_fill(1, 7, [[0, 1440]]);
                $capite++;

                continue;
            }
            if (! preg_match('/^((?:(?:Mo|Tu|We|Th|Fr|Sa|Su|PH)(?:\s*-\s*(?:Mo|Tu|We|Th|Fr|Sa|Su))?\s*,?\s*)*)\s*(.*)$/i', $regola, $m)) {
                continue;
            }
            [$giorni, $festivo] = self::giorni(trim($m[1]));
            $ore = trim($m[2]);
            if ($ore === '') {
                continue;   // «Mo-Fr» senza ore: troppo vago
            }
            if (preg_match('/^(off|closed|chiuso)$/i', $ore)) {
                foreach ($giorni as $g) {
                    $settimana[$g] = [];
                }
                if ($festivo) {
                    $festivi = [];
                }
                $capite++;

                continue;
            }
            $fasce = self::fasce($ore);
            if ($fasce === null) {
                continue;
            }
            if (! $giorni && ! $festivo) {
                $giorni = range(1, 7);   // «10:00-19:00» = tutti i giorni
            }
            // le fasce si sommano («Mo-Fr 08:30-13:00; Tu-Th 15:30-18:00»): chi scrive la mappa le intende così quasi sempre
            foreach ($giorni as $g) {
                $settimana[$g] = array_merge($settimana[$g], $fasce);
            }
            if ($festivo) {
                $festivi = array_merge($festivi ?? [], $fasce);
            }
            $capite++;
        }

        return $capite ? ['settimana' => $settimana, 'festivi' => $festivi] : null;
    }

    /** Gli orari di un'attività iscritta (l'orario del suo sito, giorno per giorno), o null. */
    public static function daTenant(Tenant $t): ?array
    {
        if (! class_exists(\M35\HubSitebuilder\Services\SiteContent::class) || ! class_exists(\M35\HubSitebuilder\Models\GeneratedSite::class)) {
            return null;
        }
        try {
            $schedule = $t->generatedSite?->answers['info']['schedule'] ?? null;
        } catch (Throwable) {
            return null;
        }
        $settimana = array_fill(1, 7, []);
        $qualcosa = false;
        foreach (\M35\HubSitebuilder\Services\SiteContent::weekly(is_array($schedule) ? $schedule : null) as $g => $fasce) {
            foreach ((array) $fasce as $f) {
                $i = self::minuti((string) ($f[0] ?? ''));
                $e = self::minuti((string) ($f[1] ?? ''));
                if ($i !== null && $e !== null && $g >= 1 && $g <= 7) {
                    $settimana[(int) $g][] = [$i, $e <= $i ? $e + 1440 : $e];
                    $qualcosa = true;
                }
            }
        }

        return $qualcosa ? ['settimana' => $settimana, 'festivi' => null] : null;
    }

    /**
     * Aperto adesso? Con l'ora italiana.
     *
     * @return array{aperto: ?bool, orario: string}
     */
    public static function stato(?array $orari, ?CarbonImmutable $adesso = null): array
    {
        if (! $orari) {
            return ['aperto' => null, 'orario' => 'Orari non indicati'];
        }
        $adesso = ($adesso ?? CarbonImmutable::now())->setTimezone('Europe/Rome');
        $oggi = $adesso->dayOfWeekIso;
        $min = $adesso->hour * 60 + $adesso->minute;
        $fasceDi = fn (CarbonImmutable $giorno) => self::festivo($giorno) && $orari['festivi'] !== null ? $orari['festivi'] : ($orari['settimana'][$giorno->dayOfWeekIso] ?? []);
        $oggiFasce = $fasceDi($adesso);
        $ieriFasce = $fasceDi($adesso->subDay());

        if (collect($orari['settimana'])->every(fn ($f) => $f === [[0, 1440]]) && $orari['festivi'] === null) {
            return ['aperto' => true, 'orario' => 'Aperto ora · 24 ore su 24'];
        }
        foreach ($oggiFasce as [$i, $e]) {
            if ($min >= $i && $min < $e) {
                return ['aperto' => true, 'orario' => 'Aperto ora · chiude alle '.self::ora($e)];
            }
        }
        foreach ($ieriFasce as [$i, $e]) {
            if ($e > 1440 && $min < $e - 1440) {
                return ['aperto' => true, 'orario' => 'Aperto ora · chiude alle '.self::ora($e)];
            }
        }
        $dopo = collect($oggiFasce)->map(fn ($f) => $f[0])->filter(fn ($i) => $i > $min)->min();
        if ($dopo !== null) {
            return ['aperto' => false, 'orario' => 'Chiuso ora · apre alle '.self::ora($dopo)];
        }
        $domani = collect($fasceDi($adesso->addDay()))->map(fn ($f) => $f[0])->min();

        return ['aperto' => false, 'orario' => $domani !== null ? 'Chiuso ora · apre domani alle '.self::ora($domani) : 'Chiuso ora'];
    }

    /**
     * Ordina i risultati: prima chi è aperto, poi chi non ha orari, in fondo chi è chiuso. Nessuno si toglie.
     * A parità, il più vicino prima (se sappiamo i metri). L'ordine di partenza resta per il resto.
     */
    public static function ordina(array $risultati, bool $aperti = true): array
    {
        $rango = fn ($x) => $aperti ? match ($x['aperto'] ?? null) { true => 0, null => 1, default => 2 } : 0;
        $i = 0;
        $conPosto = array_map(function ($x) use (&$i) {
            return [$x, $i++];
        }, $risultati);
        usort($conPosto, fn ($a, $b) => [$rango($a[0]), $a[0]['metri'] ?? PHP_INT_MAX, $a[1]] <=> [$rango($b[0]), $b[0]['metri'] ?? PHP_INT_MAX, $b[1]]);

        return array_map(fn ($x) => $x[0], $conPosto);
    }

    /** Feste nazionali italiane (più il lunedì di Pasqua): per «PH off» della mappa. */
    public static function festivo(CarbonImmutable $giorno): bool
    {
        $fisse = ['01-01', '01-06', '04-25', '05-01', '06-02', '08-15', '11-01', '12-08', '12-25', '12-26'];
        if (in_array($giorno->format('m-d'), $fisse, true)) {
            return true;
        }
        // Pasqua (calcolo gregoriano) + 1 giorno
        $a = $giorno->year;
        $b = intdiv($a, 100);
        $c = $a % 100;
        $h = (19 * ($a % 19) + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $m = intdiv($a % 19 + 11 * $h + 22 * $l, 451);
        $mese = intdiv($h + $l - 7 * $m + 114, 31);
        $giornoPasqua = ($h + $l - 7 * $m + 114) % 31 + 1;
        $pasquetta = CarbonImmutable::create($a, $mese, $giornoPasqua, 0, 0, 0, 'Europe/Rome')->addDay();

        return $giorno->format('Y-m-d') === $pasquetta->format('Y-m-d');
    }

    /** «Mo-Fr, Su, PH» → [[1,2,3,4,5,7], true] */
    private static function giorni(string $testo): array
    {
        $giorni = [];
        $festivo = false;
        foreach (preg_split('/\s*,\s*/', $testo, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $pezzo) {
            $pezzo = Str::lower(str_replace(' ', '', $pezzo));
            if ($pezzo === 'ph') {
                $festivo = true;

                continue;
            }
            [$da, $a] = array_pad(explode('-', $pezzo, 2), 2, null);
            $i = self::GIORNI[$da] ?? null;
            $f = $a !== null ? (self::GIORNI[$a] ?? null) : $i;
            if ($i === null || $f === null) {
                continue;
            }
            // «Fr-Mo» gira sulla domenica
            for ($g = $i, $n = 0; $n < 7; $g = $g % 7 + 1, $n++) {
                $giorni[] = $g;
                if ($g === $f) {
                    break;
                }
            }
        }

        return [array_values(array_unique($giorni)), $festivo];
    }

    /** «08:00-13:00, 16:00-20:00» → [[480, 780], [960, 1200]]; null se non si capisce. */
    private static function fasce(string $testo): ?array
    {
        $fasce = [];
        foreach (preg_split('/\s*,\s*/', $testo, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $pezzo) {
            if (preg_match('/^(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})\+?$/', $pezzo, $m)) {
                $i = self::minuti($m[1]);
                $e = self::minuti($m[2]);
            } elseif (preg_match('/^(\d{1,2}:\d{2})\+$/', $pezzo, $m)) {
                $i = self::minuti($m[1]);
                $e = 1440;   // «dalle 19:00 in poi»: fino a mezzanotte
            } else {
                return null;
            }
            if ($i === null || $e === null) {
                return null;
            }
            $fasce[] = [$i, $e <= $i ? $e + 1440 : $e];   // «18:30-01:00» va oltre la mezzanotte; «07:00-00:00» chiude a mezzanotte
        }

        return $fasce ?: null;
    }

    private static function minuti(string $hhmm): ?int
    {
        if (! preg_match('/^(\d{1,2}):(\d{2})$/', $hhmm, $m) || (int) $m[1] > 24 || (int) $m[2] > 59) {
            return null;
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }

    /** 1260 → «21:00», 1500 → «01:00» */
    private static function ora(int $minuti): string
    {
        $minuti %= 1440;

        return sprintf('%02d:%02d', intdiv($minuti, 60), $minuti % 60);
    }
}
