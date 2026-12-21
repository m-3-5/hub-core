<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Il tasto che porta fuori da inm35.it (Max 21/12/2026): dice dove va.
 * «🌐 Sito ufficiale ↗» per un sito, «Facebook ↗» col pallino blu per Facebook, e così via.
 */
class LinkEsterno
{
    /** dominio => [nome, colore del pallino] */
    private const SOCIAL = [
        'facebook.com' => ['Facebook', '#1877f2'],
        'fb.com' => ['Facebook', '#1877f2'],
        'fb.me' => ['Facebook', '#1877f2'],
        'instagram.com' => ['Instagram', '#e1306c'],
        'tiktok.com' => ['TikTok', '#111111'],
        'youtube.com' => ['YouTube', '#ff0000'],
        'youtu.be' => ['YouTube', '#ff0000'],
        'linkedin.com' => ['LinkedIn', '#0a66c2'],
        'x.com' => ['X', '#111111'],
        'twitter.com' => ['X', '#111111'],
        'wa.me' => ['WhatsApp', '#25d366'],
        'whatsapp.com' => ['WhatsApp', '#25d366'],
        'google.com' => ['Google', '#4285f4'],
        'g.page' => ['Google', '#4285f4'],
        'goo.gl' => ['Google', '#4285f4'],
    ];

    /** @return array{tipo: string, nome: string, colore: ?string}|null tipo «sito» o «social»; null se il link non è http/https */
    public static function tipo(?string $url): ?array
    {
        if (! is_string($url) || ! preg_match('#^https?://#i', $url)) {
            return null;
        }
        $host = Str::lower((string) parse_url($url, PHP_URL_HOST));
        // Un indirizzo di inm35.it stesso non è «esterno»
        $nostro = Str::lower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        if ($host === '' || ($nostro !== '' && ($host === $nostro || $host === 'www.'.$nostro))) {
            return null;
        }
        foreach (self::SOCIAL as $dominio => [$nome, $colore]) {
            if ($host === $dominio || str_ends_with($host, '.'.$dominio)) {
                return ['tipo' => 'social', 'nome' => $nome, 'colore' => $colore];
            }
        }

        return ['tipo' => 'sito', 'nome' => __('Sito ufficiale'), 'colore' => null];
    }

    /** La scritta del tasto, in HTML sicuro: «🌐 Sito ufficiale ↗» oppure «● Facebook ↗» col pallino colorato. */
    public static function etichetta(?string $url): string
    {
        $t = self::tipo($url);
        if (! $t) {
            return '';
        }
        $inizio = $t['tipo'] === 'social'
            ? '<span aria-hidden="true" style="display:inline-block;width:.65em;height:.65em;border-radius:50%;background:'.$t['colore'].';margin-right:.3em;vertical-align:.05em"></span>'
            : '🌐 ';

        return $inizio.e($t['nome']).' ↗';
    }

    /** Il tasto intero: si apre in una nuova scheda, senza passare credito di link. */
    public static function tasto(?string $url, string $classe = ''): string
    {
        if (! self::tipo($url)) {
            return '';
        }

        return '<a'.($classe !== '' ? ' class="'.e($classe).'"' : '').' href="'.e($url).'" target="_blank" rel="noopener nofollow">'.self::etichetta($url).'</a>';
    }
}
