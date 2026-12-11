<?php

namespace App\Support;

use App\Models\Tenant;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Chiave del «ponte» tra il sito del cliente e l'hub: firma le chiamate riservate
 * (cassa, preventivi, staff, bozze promo) e il link d'ingresso dei titolari (/auth/wp-bridge).
 *
 * Ogni tenant può avere la sua chiave (tenants.settings.bridge.secret, cifrata).
 * Se ce l'ha, vale SOLO quella: la chiave globale HUB_BRIDGE_SECRET non apre più quel tenant
 * e la chiave del tenant non apre gli altri.
 * Senza chiave propria vale ancora HUB_BRIDGE_SECRET (Beauty of Image, finché non passa alla sua).
 */
class TenantBridge
{
    public static function ownSecret(Tenant $tenant): ?string
    {
        $encrypted = $tenant->settings['bridge']['secret'] ?? null;

        if (! is_string($encrypted) || $encrypted === '') {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (\Throwable) {
            return null;
        }
    }

    /** La chiave che firma le chiamate di questo tenant: la sua, altrimenti quella globale. */
    public static function secret(Tenant $tenant): ?string
    {
        return self::ownSecret($tenant) ?? (config('hub.bridge_secret') ?: null);
    }

    public static function hasOwnSecret(Tenant $tenant): bool
    {
        return self::ownSecret($tenant) !== null;
    }

    /** Salva una chiave nuova (generata se non indicata) e la restituisce. */
    public static function set(Tenant $tenant, ?string $secret = null): string
    {
        $secret = $secret ?: Str::random(48);
        $settings = $tenant->settings ?? [];
        $settings['bridge'] = array_merge((array) ($settings['bridge'] ?? []), ['secret' => Crypt::encryptString($secret)]);
        $tenant->forceFill(['settings' => $settings])->save();

        return $secret;
    }

    public static function clear(Tenant $tenant): void
    {
        $settings = $tenant->settings ?? [];
        unset($settings['bridge']);
        $tenant->forceFill(['settings' => $settings])->save();
    }
}
