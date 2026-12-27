<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

/**
 * Messaggi WhatsApp (Max 27/12/2026).
 * - aMax(): avviso al telefono di Max con CallMeBot (gratis, solo al suo numero). Mai dati personali: solo la scheda e il link.
 * - codice(): codice di verifica al numero di una scheda, con WhatsApp ufficiale di Meta (Cloud API, modello «authentication»).
 * Se manca la configurazione non parte niente e si risponde false: chi chiama ha sempre un'altra strada (email a Max).
 */
class WhatsApp
{
    public static function maxAttivo(): bool
    {
        return filled(config('services.callmebot.phone')) && filled(config('services.callmebot.apikey'));
    }

    public static function codiceAttivo(): bool
    {
        return filled(config('services.whatsapp_cloud.token')) && filled(config('services.whatsapp_cloud.phone_id'));
    }

    public static function aMax(string $testo): bool
    {
        if (! self::maxAttivo()) {
            return false;
        }

        try {
            return Http::timeout(15)->get('https://api.callmebot.com/whatsapp.php', [
                'phone' => preg_replace('/\D+/', '', (string) config('services.callmebot.phone')),
                'text' => $testo,
                'apikey' => config('services.callmebot.apikey'),
            ])->successful();
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** $numero in formato internazionale senza «+» (es. 393401234567). */
    public static function codice(string $numero, string $codice): bool
    {
        if (! self::codiceAttivo()) {
            return false;
        }

        try {
            return Http::timeout(15)->withToken((string) config('services.whatsapp_cloud.token'))
                ->post('https://graph.facebook.com/v21.0/'.config('services.whatsapp_cloud.phone_id').'/messages', [
                    'messaging_product' => 'whatsapp',
                    'to' => $numero,
                    'type' => 'template',
                    'template' => [
                        'name' => config('services.whatsapp_cloud.template'),
                        'language' => ['code' => config('services.whatsapp_cloud.lingua')],
                        'components' => [
                            ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $codice]]],
                            ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $codice]]],
                        ],
                    ],
                ])->successful();
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Un cellulare italiano in formato internazionale («0973 …» fisso → null): solo ai cellulari si manda il codice. */
    public static function cellulare(?string $telefono): ?string
    {
        $n = preg_replace('/\D+/', '', (string) $telefono);
        $n = preg_replace('/^(0039|39)(?=3\d{8,9}$)/', '', $n);

        return preg_match('/^3\d{8,9}$/', $n) ? '39'.$n : null;
    }
}
