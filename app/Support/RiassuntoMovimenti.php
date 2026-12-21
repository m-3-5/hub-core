<?php

namespace App\Support;

use App\Models\TenantUsageEntry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Il riassunto della sera (Max 21/12/2026): i movimenti del credito di un giorno, una sola email per cliente
 * e una per Max. Il «giorno» va dalle 20:30 di ieri alle 20:30 di oggi, così niente resta fuori.
 */
class RiassuntoMovimenti
{
    public const ORA = '20:30';

    /** @return array{0: Carbon, 1: Carbon} da (escluso) … a (compreso), in UTC come nel database */
    public static function finestra(?Carbon $giorno = null): array
    {
        $tz = config('app.timezone');
        [$h, $m] = array_map('intval', explode(':', self::ORA));
        $a = ($giorno ?? now())->copy()->timezone($tz)->setTime($h, $m);

        return [$a->copy()->subDay()->utc(), $a->copy()->utc()];
    }

    /** @return Collection<int, Collection<int, TenantUsageEntry>> movimenti per attività, dal più vecchio */
    public static function perAttivita(Carbon $da, Carbon $a): Collection
    {
        return TenantUsageEntry::query()->with('tenant.users')
            ->where('created_at', '>', $da)->where('created_at', '<=', $a)
            ->orderBy('id')->get()
            ->filter(fn (TenantUsageEntry $e) => $e->tenant !== null)
            ->groupBy('tenant_id');
    }

    /** L'importo come nella pagina «Credito e movimenti»: + entra, − esce. */
    public static function importo(TenantUsageEntry $e): string
    {
        $eur = PayPerUse::euro((int) $e->amount_cents);

        return match (true) {
            $e->reason === 'included' => __('Incluso'),
            $e->reason === 'premium' => 'Premium',
            in_array($e->reason, ['topup', 'gift', 'voucher', 'premium_refund'], true) => '+ '.$eur,
            in_array($e->status, ['credit', 'owed'], true) => '− '.$eur,
            default => $eur,
        };
    }

    /** «14:32 · Promo «Sconto trapani» · − 1 €» */
    public static function riga(TenantUsageEntry $e): string
    {
        return $e->created_at->copy()->timezone(config('app.timezone'))->format('H:i').' · '.$e->description.' · '.self::importo($e);
    }
}
