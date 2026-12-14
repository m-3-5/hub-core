<?php

namespace App\Support;

use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SitoNoiClienteNotification;
use App\Notifications\SitoNoiPagatoNotification;
use App\Services\HubBillingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Throwable;

/**
 * «Sito fatto da noi» su inm35.it (regole di Max del 14/12/2026, valgono solo per questo pagamento):
 *  - 50 € + IVA una volta, poi 50 € + IVA ogni anno (rinnovo a fine anno);
 *  - al primo pagamento 50 € di credito in regalo (in più dei 15 € di benvenuto) e 3 mesi con tutti i servizi gratis;
 *  - dopo i 3 mesi il sito resta online; i servizi si pagano col credito, come per tutti.
 * Lo stato sta in settings.sito_noi: primo_at, gratis_fino, scade_at, sessioni pagate, avvisi di rinnovo mandati.
 */
class SitoFattoDaNoi
{
    /** Prezzo senza IVA (centesimi). */
    public static function nettoCents(): int
    {
        return max(0, (int) config('services.sito_noi.cents', 5000));
    }

    public static function ivaPercent(): int
    {
        return max(0, (int) config('services.sito_noi.iva', 22));
    }

    /** Quello che si paga davvero, IVA compresa: 50 € + 22% = 61 €. */
    public static function totaleCents(): int
    {
        return (int) round(self::nettoCents() * (100 + self::ivaPercent()) / 100);
    }

    public static function regaloCents(): int
    {
        return max(0, (int) config('services.sito_noi.regalo_cents', 5000));
    }

    public static function mesiGratis(): int
    {
        return max(0, (int) config('services.sito_noi.mesi_gratis', 3));
    }

    /** @return array<string, mixed> */
    public static function stato(Tenant $tenant): array
    {
        return (array) ($tenant->settings['sito_noi'] ?? []);
    }

    public static function preso(Tenant $tenant): bool
    {
        return ! empty(self::stato($tenant)['primo_at']);
    }

    /** I primi mesi dopo il primo pagamento: tutti i servizi gratis. */
    public static function gratis(Tenant $tenant): bool
    {
        $fino = self::gratisFino($tenant);

        return $fino !== null && $fino->isFuture();
    }

    public static function gratisFino(Tenant $tenant): ?Carbon
    {
        $fino = self::stato($tenant)['gratis_fino'] ?? null;

        return $fino ? Carbon::parse($fino) : null;
    }

    public static function scade(Tenant $tenant): ?Carbon
    {
        $scade = self::stato($tenant)['scade_at'] ?? null;

        return $scade ? Carbon::parse($scade) : null;
    }

    /** Il rinnovo si può pagare nell'ultimo mese prima della scadenza o dopo. */
    public static function rinnovoAperto(Tenant $tenant): bool
    {
        $scade = self::scade($tenant);

        return $scade !== null && now()->addDays(30)->gte($scade);
    }

    /** Pagamento verificato con Stripe: dal ritorno della pagina e dal webhook (vale una volta sola). */
    public static function fromStripe(string $sessionId, ?Tenant $expected = null): ?Tenant
    {
        $secretKey = config('services.hub_billing.secret_key');
        if ($sessionId === '' || ! $secretKey) {
            return null;
        }

        try {
            $paid = (new HubBillingService($secretKey))->finishSitoNoi($sessionId);
        } catch (RuntimeException $e) {
            report($e);

            return null;
        }

        if (! $paid || ! ctype_digit($paid['tenant_id'])) {
            return null;
        }

        $tenant = Tenant::find((int) $paid['tenant_id']);
        if (! $tenant || ($expected && $expected->id !== $tenant->id)) {
            return null;
        }

        self::registra($tenant, $paid['amount'], $paid['session']);

        return $tenant->fresh();
    }

    /** Segna il pagamento (primo anno o rinnovo). Ritorna false se questa sessione era già stata contata. */
    public static function registra(Tenant $tenant, int $cents, string $sessione): bool
    {
        $primo = false;

        $nuovo = DB::transaction(function () use ($tenant, $cents, $sessione, &$primo) {
            $tenant = Tenant::whereKey($tenant->id)->lockForUpdate()->first();
            $s = self::stato($tenant);

            if (in_array($sessione, (array) ($s['sessioni'] ?? []), true)) {
                return false;
            }

            $primo = empty($s['primo_at']);
            if ($primo) {
                $s['primo_at'] = now()->toIso8601String();
                $s['gratis_fino'] = now()->addMonthsNoOverflow(self::mesiGratis())->toIso8601String();
                $s['scade_at'] = now()->addYear()->toIso8601String();
            } else {
                // Rinnovo: un anno in più dalla scadenza (o da oggi, se è già scaduto).
                $da = self::scade($tenant);
                $s['scade_at'] = (($da && $da->isFuture()) ? $da : now())->copy()->addYear()->toIso8601String();
            }

            $s['sessioni'] = [...(array) ($s['sessioni'] ?? []), $sessione];
            $s['pagamenti'] = [...(array) ($s['pagamenti'] ?? []), ['at' => now()->toIso8601String(), 'cents' => $cents, 'rinnovo' => ! $primo]];
            $s['avvisi'] = []; // gli avvisi di rinnovo ripartono per il nuovo anno

            $settings = $tenant->settings ?? [];
            $settings['sito_noi'] = $s;
            $tenant->forceFill(['settings' => $settings])->save();

            return true;
        });

        if (! $nuovo) {
            return false;
        }

        $tenant = $tenant->fresh();

        // Il regalo arriva solo col primo pagamento (non coi rinnovi).
        if ($primo && self::regaloCents() > 0) {
            PayPerUse::topUp($tenant, self::regaloCents(), 'regalo', 'sito-noi-'.$sessione);
        }

        if ($to = config('mail.leads_monitor_email')) {
            try {
                Notification::route('mail', $to)->notify(new SitoNoiPagatoNotification($tenant->fresh(), $cents, ! $primo));
            } catch (Throwable $e) {
                report($e);
            }
        }

        self::avvisaTitolari($tenant->fresh(), $primo ? 'benvenuto' : 'rinnovato');

        return true;
    }

    /**
     * Avvisi di rinnovo (comando giornaliero): 30 e 7 giorni prima, poi il giorno della scadenza.
     * Il sito resta online lo stesso: Max decide cosa fare con chi non rinnova.
     */
    public static function avvisiRinnovo(): int
    {
        $mandati = 0;

        Tenant::query()->where('settings', 'like', '%sito_noi%')->get()->each(function (Tenant $tenant) use (&$mandati) {
            $scade = self::scade($tenant);
            if (! $scade) {
                return;
            }

            $giorni = now()->diffInDays($scade, false);
            $tipo = match (true) {
                $giorni <= 0 => 'scaduto',
                $giorni <= 7 => 'rinnovo_7',
                $giorni <= 30 => 'rinnovo_30',
                default => null,
            };

            $s = self::stato($tenant);
            if (! $tipo || in_array($tipo, (array) ($s['avvisi'] ?? []), true)) {
                return;
            }

            $s['avvisi'] = [...(array) ($s['avvisi'] ?? []), $tipo];
            $settings = $tenant->settings ?? [];
            $settings['sito_noi'] = $s;
            $tenant->forceFill(['settings' => $settings])->save();

            self::avvisaTitolari($tenant, $tipo);
            if ($tipo === 'scaduto' && ($to = config('mail.leads_monitor_email'))) {
                try {
                    Notification::route('mail', $to)->notify(new SitoNoiClienteNotification($tenant, 'scaduto_max'));
                } catch (Throwable $e) {
                    report($e);
                }
            }
            $mandati++;
        });

        return $mandati;
    }

    private static function avvisaTitolari(Tenant $tenant, string $tipo): void
    {
        $titolari = self::titolari($tenant);
        if ($titolari->isEmpty()) {
            return;
        }

        try {
            Notification::send($titolari, new SitoNoiClienteNotification($tenant, $tipo));
        } catch (Throwable $e) {
            Log::warning('Sito fatto da noi: email non inviata', ['tenant' => $tenant->slug, 'tipo' => $tipo, 'message' => $e->getMessage()]);
        }
    }

    /** @return Collection<int, User> */
    private static function titolari(Tenant $tenant): Collection
    {
        return $tenant->load('users')->users
            ->filter(fn (User $u) => ! $u->isSuperAdmin() && $u->email && ! str_ends_with(strtolower($u->email), '@guest.hub-core.local'))
            ->values();
    }
}
