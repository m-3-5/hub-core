<?php

namespace App\Support\Operatore;

use App\Models\Operatore\OperatoreApprovazione;
use App\Models\Promo;
use Illuminate\Support\Facades\Storage;
use M35\HubSitebuilder\Models\GeneratedSite;

/**
 * La scheda di una bozza di Junior in chat e la sua anteprima grande (Max 21/12/2026):
 * miniatura (video o immagine), titolo, tipo e stato; un tocco apre l'anteprima con play, prima/dopo e i tasti.
 * Se la bozza o il file non c'è più lo dice chiaro, mai un tasto che non mostra niente.
 */
class BozzaAnteprima
{
    /** Bozze che il titolare può vedere e decidere dall'app. */
    public const TIPI = ['promo', 'sito', 'prodotto', 'servizio', 'promo_modifica', 'sito_modifica'];

    /** @return array{id: int, titolo: string, tipo: string, tipo_testo: string, stato: string, stato_testo: string, media: ?array{tipo: string, url: string}, url: string, errore: ?string} */
    public static function scheda(OperatoreApprovazione $a): array
    {
        $o = self::oggetto($a);

        return [
            'id' => $a->id,
            'titolo' => self::titolo($a, $o),
            'tipo' => $a->tipo,
            'tipo_testo' => self::tipoTesto($a->tipo),
            'stato' => $a->stato,
            'stato_testo' => self::statoTesto($a->stato),
            'media' => $o === false ? null : self::media($a),
            'url' => route('admin.aiuto.bozza', [$a->tenant, $a->id]),
            'errore' => $o === false ? self::mancante($a->tipo) : null,
        ];
    }

    /** L'oggetto della bozza; false se doveva esserci e non c'è più. */
    public static function oggetto(OperatoreApprovazione $a): Promo|GeneratedSite|false|null
    {
        return match ($a->tipo) {
            'promo', 'promo_modifica' => Promo::where('tenant_id', $a->tenant_id)->find($a->oggetto_id) ?? false,
            'sito', 'sito_modifica' => GeneratedSite::where('tenant_id', $a->tenant_id)->find($a->oggetto_id) ?? false,
            default => null, // prodotto o servizio: la bozza sta tutta nella richiesta
        };
    }

    public static function titolo(OperatoreApprovazione $a, Promo|GeneratedSite|false|null $o = null): string
    {
        $dopo = (array) ($a->dati['dopo'] ?? []);

        return (string) match ($a->tipo) {
            'promo' => $o instanceof Promo ? $o->title : __('Promo'),
            'promo_modifica' => $dopo['titolo'] ?? ($o instanceof Promo ? $o->title : __('Promo')),
            'prodotto', 'servizio' => $a->dati['titolo'] ?? __('Bozza'),
            'sito' => __('Il tuo sito'),
            'sito_modifica' => $dopo['tagline'] ?? __('Sito migliorato'),
            default => __('Bozza'),
        };
    }

    public static function tipoTesto(string $tipo): string
    {
        return match ($tipo) {
            'promo' => '📣 '.__('Promo nuova'),
            'promo_modifica' => '📣 '.__('Promo migliorata'),
            'sito' => '🌐 '.__('Sito nuovo'),
            'sito_modifica' => '🌐 '.__('Sito migliorato'),
            'prodotto' => '📦 '.__('Prodotto'),
            'servizio' => '🛠️ '.__('Servizio'),
            default => __('Bozza'),
        };
    }

    public static function statoTesto(string $stato): string
    {
        return match ($stato) {
            'in_attesa' => __('Da decidere'),
            'approvata' => __('Approvata'),
            'rifiutata' => __('Rifiutata'),
            'scaduta' => __('Scaduta'),
            default => $stato,
        };
    }

    public static function mancante(string $tipo): string
    {
        return in_array($tipo, ['sito', 'sito_modifica'], true)
            ? __('Non trovo più il sito di questa bozza.')
            : __('Non trovo più la promo di questa bozza.');
    }

    /**
     * Il video o l'immagine da mostrare: per la proposta quella nuova, per il sito il video in alto se c'è.
     *
     * @return array{tipo: string, url: string}|null
     */
    public static function media(OperatoreApprovazione $a): ?array
    {
        $disk = Storage::disk('public');
        $video = $a->dati['video_path'] ?? $a->dati['dopo']['video'] ?? null;
        if (! filled($video) && $a->tipo === 'sito') {
            $video = GeneratedSite::where('tenant_id', $a->tenant_id)->find($a->oggetto_id)?->hero_video_path;
        }
        if (filled($video) && is_string($video)) {
            return ['tipo' => 'video', 'url' => $disk->url($video)];
        }
        $img = Approvazioni::immagineUrl($a);

        return $img ? ['tipo' => 'immagine', 'url' => $img] : null;
    }

    /** Il sito come sarà con la bozza: per la proposta le modifiche applicate solo in memoria (online non cambia niente). */
    public static function sitoInAnteprima(OperatoreApprovazione $a): ?GeneratedSite
    {
        $site = GeneratedSite::where('tenant_id', $a->tenant_id)->find($a->oggetto_id);
        if (! $site) {
            return null;
        }
        if ($a->tipo === 'sito_modifica' && $a->stato !== 'approvata') {
            $copia = clone $site;
            $copia->setAttribute('answers', Proposte::answersCon($site->answers ?? [], (array) ($a->dati['dopo'] ?? [])));

            return $copia;
        }

        return $site;
    }
}
