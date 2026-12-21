<?php

namespace App\Support\Operatore;

use App\Models\Operatore\OperatoreApprovazione;
use App\Models\Promo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use M35\HubSitebuilder\Models\GeneratedSite;
use M35\HubSitebuilder\Services\SiteContent;
use M35\HubSitebuilder\Services\SiteTranslations;

/**
 * Versione migliorata di una promo o di un sito già online (Max Junior, 20/12/2026).
 * La proposta resta a parte (dati.dopo): online non cambia niente finché il titolare non dice sì.
 * Col sì si salva la versione di prima (dati.prima) e si può tornare indietro con un tasto.
 */
class Proposte
{
    public const TIPI = ['promo_modifica', 'sito_modifica'];

    /** Disposizioni pronte della parte in alto del sito. */
    public const DISPOSIZIONI = ['bg' => 'Foto grande di sfondo', 'split' => 'Testo a sinistra, foto a destra', 'brand' => 'Colori e logo, senza foto'];

    /** Colori che una proposta può cambiare. */
    public const COLORI = ['principale' => 'Principale', 'sfondo' => 'Sfondo', 'testo' => 'Testo', 'tasto' => 'Tasto'];

    /** Contrasto tra due colori #RRGGBB (1–21): sotto 4,5 il testo si legge male. */
    public static function contrasto(string $a, string $b): float
    {
        $l = function (string $hex): float {
            $c = array_map(fn ($x) => hexdec($x) / 255, str_split(ltrim($hex, '#'), 2));
            $c = array_map(fn ($x) => $x <= 0.03928 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4, $c);

            return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
        };
        [$x, $y] = [$l($a), $l($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    /** Campi che una proposta può cambiare, con l'etichetta per il prima/dopo. */
    public static function campi(string $tipo): array
    {
        return $tipo === 'promo_modifica'
            ? ['titolo' => __('Titolo'), 'descrizione' => __('Descrizione'), 'cta' => __('Scritta del tasto'), 'scade_il' => __('Scade il'), 'immagine' => __('Foto')]
            : ['tagline' => __('Frase in alto'), 'chi_siamo' => __('Chi siamo'), 'cta' => __('Scritta del tasto'), 'servizi' => __('Servizi'), 'foto' => __('Foto'), 'logo' => __('Logo'),
                'stile' => __('Caratteri'), 'disposizione' => __('Parte in alto'), 'colori' => __('Colori')];
    }

    public static function oggetto(OperatoreApprovazione $a): Promo|GeneratedSite|null
    {
        return $a->tipo === 'promo_modifica'
            ? Promo::where('tenant_id', $a->tenant_id)->find($a->oggetto_id)
            : GeneratedSite::where('tenant_id', $a->tenant_id)->find($a->oggetto_id);
    }

    /** I valori di adesso, con gli stessi nomi della proposta. */
    public static function leggi(Promo|GeneratedSite $o): array
    {
        if ($o instanceof Promo) {
            return [
                'titolo' => $o->title,
                'descrizione' => $o->description,
                'cta' => $o->cta_label,
                'scade_il' => $o->ends_at?->toIso8601String(),
                'immagine' => $o->image_path,
            ];
        }
        $a = $o->answers ?? [];

        return [
            'tagline' => $a['tagline'] ?? null,
            'chi_siamo' => $a['extra'] ?? null,
            'cta' => $a['cta_label'] ?? null,
            'servizi' => array_values(SiteContent::servicesFor($a)),
            'foto' => array_values(array_filter((array) ($a['media']['photos'] ?? []), 'is_string')),
            'logo' => $a['media']['logo'] ?? null,
            // stile grafico (21/12/2026): caratteri pronti, disposizione della parte in alto, colori
            'stile' => $a['extras']['style'] ?? ($o->tenant ? \App\Support\BrandFonts::keyForTenant($o->tenant) : null),
            'disposizione' => $a['extras']['hero_mode'] ?? null,
            'colori' => (array) ($a['extras']['colors'] ?? []),
        ];
    }

    /** Scrive i valori dati (solo quelli presenti). */
    public static function scrivi(Promo|GeneratedSite $o, array $v): void
    {
        if ($o instanceof Promo) {
            $c = [];
            if (array_key_exists('titolo', $v)) {
                $c['title'] = (string) $v['titolo'];
                $c['seo_title'] = Str::limit($c['title'], 70, '');
            }
            if (array_key_exists('descrizione', $v)) {
                $c['description'] = $v['descrizione'];
                $c['seo_description'] = $v['descrizione'] ? Str::limit(trim(preg_replace('/\s+/', ' ', $v['descrizione'])), 155, '…') : null;
            }
            if (array_key_exists('cta', $v)) {
                $c['cta_label'] = $v['cta'];
            }
            if (array_key_exists('scade_il', $v)) {
                $c['ends_at'] = $v['scade_il'] ? Carbon::parse($v['scade_il']) : null;
                $c['always_active'] = empty($v['scade_il']);
            }
            if (array_key_exists('immagine', $v)) {
                $c['image_path'] = $v['immagine'];
                $c['image_variants'] = null;
            }
            $o->update($c);

            return;
        }

        $o->forceFill(['answers' => self::answersCon($o->answers ?? [], $v), 'last_edited_at' => now()])->save();
        try {
            app(SiteTranslations::class)->refresh($o->fresh()); // lingue già attive: si ritraducono da sole
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Le risposte del sito con i valori della proposta, senza salvare niente (serve anche per l'anteprima). */
    public static function answersCon(array $a, array $v): array
    {
        foreach (['tagline' => 'tagline', 'chi_siamo' => 'extra', 'cta' => 'cta_label'] as $campo => $chiave) {
            if (array_key_exists($campo, $v)) {
                $a[$chiave] = $v[$campo];
            }
        }
        if (array_key_exists('servizi', $v)) {
            $a = SiteContent::conServizi($a, (array) $v['servizi']);
        }
        if (array_key_exists('foto', $v)) {
            $a['media']['photos'] = array_values((array) $v['foto']);
        }
        if (array_key_exists('logo', $v)) {
            $a['media']['logo'] = $v['logo'];
        }
        if (array_key_exists('stile', $v)) {
            $a['extras']['style'] = $v['stile'];
        }
        if (array_key_exists('disposizione', $v)) {
            if ($v['disposizione']) {
                $a['extras']['hero_mode'] = $v['disposizione'];
            } else {
                unset($a['extras']['hero_mode']); // automatica
            }
        }
        if (array_key_exists('colori', $v)) {
            if ($v['colori']) {
                $a['extras']['colors'] = (array) $v['colori'];
            } else {
                unset($a['extras']['colors']); // quelli dell'attività
            }
        }

        return $a;
    }

    /**
     * Righe del prima/dopo per le pagine dove si decide. Prima = online adesso (o salvato, se già approvata).
     *
     * @return list<array{campo: string, etichetta: string, immagine: bool, prima: mixed, dopo: mixed}>
     */
    public static function differenze(OperatoreApprovazione $a): array
    {
        $o = self::oggetto($a);
        $dopo = (array) ($a->dati['dopo'] ?? []);
        $prima = $a->stato === 'approvata' ? (array) ($a->dati['prima'] ?? []) : ($o ? self::leggi($o) : []);
        $righe = [];
        foreach (self::campi($a->tipo) as $campo => $etichetta) {
            if (! array_key_exists($campo, $dopo)) {
                continue;
            }
            $immagine = in_array($campo, ['immagine', 'foto', 'logo'], true);
            $righe[] = [
                'campo' => $campo,
                'etichetta' => $etichetta,
                'immagine' => $immagine,
                'prima' => self::mostra($campo, $prima[$campo] ?? null),
                'dopo' => self::mostra($campo, $dopo[$campo]),
            ];
        }

        return $righe;
    }

    /** Valore leggibile: indirizzi per le immagini, righe per i servizi, data italiana. */
    private static function mostra(string $campo, mixed $v): mixed
    {
        $disk = Storage::disk('public');

        return match ($campo) {
            'immagine', 'logo' => filled($v) ? [$disk->url($v)] : [],
            'foto' => array_map(fn ($f) => $disk->url($f), array_filter((array) $v, 'is_string')),
            'servizi' => implode("\n", array_map(fn ($s) => is_array($s) ? trim(($s['icon'] ?? '').' '.($s['name'] ?? '').(filled($s['line'] ?? '') ? ' — '.$s['line'] : '')) : (string) $s, (array) $v)),
            'scade_il' => filled($v) ? Carbon::parse($v)->timezone('Europe/Rome')->format('d/m/Y H:i') : __('sempre attiva'),
            'stile' => filled($v) ? (\App\Support\BrandFonts::PRESETS[$v]['label'] ?? (string) $v) : __('Automatico'),
            'disposizione' => isset(self::DISPOSIZIONI[$v ?? '']) ? __(self::DISPOSIZIONI[$v]) : __('Automatica'),
            'colori' => $v ? implode("\n", array_map(fn ($k, $c) => (isset(self::COLORI[$k]) ? __(self::COLORI[$k]) : $k).': '.$c, array_keys((array) $v), (array) $v)) : __('Quelli dell\'attività'),
            default => (string) ($v ?? ''),
        };
    }

    /** Si può ancora tornare alla versione di prima? */
    public static function puoTornare(OperatoreApprovazione $a): bool
    {
        return in_array($a->tipo, self::TIPI, true) && $a->stato === 'approvata'
            && is_array($a->dati['prima'] ?? null) && empty($a->dati['ripristinata_il']);
    }
}
