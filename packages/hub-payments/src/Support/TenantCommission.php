<?php

namespace M35\HubPayments\Support;

use App\Models\Tenant;

/**
 * Commissione di M 3.5 sulle vendite fatte dalle pagine pubbliche di inm35.it (canale "hub").
 * Per tenant, in tenants.settings.commission: percentuale e/o importo fisso per ordine. Default 0 = nessuna commissione.
 * Non cambia i prezzi pagati dal cliente: si registra sull'ordine e si addebita al tenant a fine mese.
 */
class TenantCommission
{
    public const CHANNEL = 'hub';

    public static function percent(Tenant $tenant): float
    {
        return max(0.0, min(100.0, (float) ($tenant->settings['commission']['percent'] ?? 0)));
    }

    public static function fixedCents(Tenant $tenant): int
    {
        return max(0, (int) ($tenant->settings['commission']['fixed_cents'] ?? 0));
    }

    public static function isActive(Tenant $tenant): bool
    {
        return self::percent($tenant) > 0 || self::fixedCents($tenant) > 0;
    }

    /** C'è una commissione impostata a mano da Max per questo cliente (anche zero)? */
    public static function isCustom(Tenant $tenant): bool
    {
        return isset($tenant->settings['commission']);
    }

    /**
     * Commissione dovuta su un ordine: zero fuori dal canale hub, mai oltre l'importo dell'ordine.
     * Pagamenti protetti senza commissione impostata a mano: la trattenuta standard (3% + 0,30 €),
     * solo per chi ha accettato le condizioni che la prevedono. Le vendite dirette (conto Stripe del cliente) no.
     */
    public static function compute(Tenant $tenant, string $channel, int $amountCents, bool $protected = false): int
    {
        if ($channel !== self::CHANNEL || $amountCents <= 0) {
            return 0;
        }

        if ($protected && ! self::isCustom($tenant)) {
            if (! SellerTerms::acceptedCurrent($tenant)) {
                return 0;
            }

            return self::protectedCents($amountCents);
        }

        $commission = (int) round($amountCents * self::percent($tenant) / 100) + self::fixedCents($tenant);

        return min($commission, $amountCents);
    }

    /** Trattenuta standard sui pagamenti protetti: [percentuale, centesimi fissi]. @return array{0: float, 1: int} */
    public static function protectedRate(): array
    {
        return [
            max(0.0, min(100.0, (float) config('hub-payments.protected.commission_percent', 3))),
            max(0, (int) config('hub-payments.protected.commission_fixed_cents', 30)),
        ];
    }

    /** Trattenuta standard su una vendita protetta di $amountCents (mai oltre l'importo). */
    public static function protectedCents(int $amountCents): int
    {
        [$percent, $fixed] = self::protectedRate();

        return min((int) round($amountCents * $percent / 100) + $fixed, $amountCents);
    }

    /** «3% + 0,30 €» */
    public static function protectedRateLabel(): string
    {
        [$percent, $fixed] = self::protectedRate();
        $p = rtrim(rtrim(number_format($percent, 2, ',', ''), '0'), ',');

        return $p.'% + '.number_format($fixed / 100, 2, ',', '.').' €';
    }

    public static function store(Tenant $tenant, float $percent, int $fixedCents): void
    {
        $settings = $tenant->settings ?? [];
        $settings['commission'] = [
            'percent' => max(0.0, min(100.0, $percent)),
            'fixed_cents' => max(0, $fixedCents),
        ];

        $tenant->forceFill(['settings' => $settings])->save();
    }
}
