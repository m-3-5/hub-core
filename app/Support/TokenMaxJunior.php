<?php

namespace App\Support;

use App\Models\Tenant;
use App\Models\TokenMaxJunior as Movimento;
use Illuminate\Support\Facades\DB;

/**
 * Token Max Junior (Max 19/12/2026): «Token Max Junior per farti aiutare», separati dal «Credito € per pubblicare».
 *  - 100 token in regalo una volta per attività verificata, scadono dopo 90 giorni;
 *  - token pagati senza scadenza (le ricariche non sono ancora in vendita: prima IVA e fatturazione col commercialista);
 *  - prima di ogni lavoro stima e tetto; si scala solo quando la bozza è consegnata; mai saldo negativo;
 *  - se i token finiscono si fermano i lavori nuovi, quello che è online resta online.
 * Si usa prima il regalo (scade), poi i token pagati.
 */
class TokenMaxJunior
{
    public static function regaloToken(): int
    {
        return max(0, (int) config('services.token_max_junior.regalo', 100));
    }

    public static function regaloGiorni(): int
    {
        return max(1, (int) config('services.token_max_junior.regalo_giorni', 90));
    }

    /** Pacchetti di ricarica previsti (non ancora in vendita). [euro => token] */
    public static function pacchetti(): array
    {
        return config('services.token_max_junior.pacchetti', [10 => 100, 20 => 220, 50 => 600]);
    }

    public static function ricaricheAttive(): bool
    {
        return (bool) config('services.token_max_junior.ricariche', false);
    }

    /** Il regalo di benvenuto: una volta per attività, solo se verificata (email confermata / non più ospite). */
    public static function assicuraRegalo(Tenant $tenant): void
    {
        if ($tenant->isGuestPending() || self::regaloToken() === 0) {
            return;
        }
        if (Movimento::where('tenant_id', $tenant->id)->where('tipo', 'regalo')->exists()) {
            return;
        }
        Movimento::create([
            'tenant_id' => $tenant->id, 'tipo' => 'regalo', 'token' => self::regaloToken(),
            'scade_il' => now()->addDays(self::regaloGiorni()), 'descrizione' => 'Token di benvenuto',
        ]);
    }

    /** ['regalo' => token del regalo ancora usabili, 'scade_il' => data, 'pagati' => token pagati, 'totale' => somma] */
    public static function saldo(Tenant $tenant): array
    {
        $righe = Movimento::where('tenant_id', $tenant->id)->get();
        $regalo = $righe->where('tipo', 'regalo');
        $lavori = $righe->where('tipo', 'lavoro');
        $scade = $regalo->max('scade_il');

        $regaloResto = max(0, (int) $regalo->sum('token') - (int) $lavori->sum('da_regalo'));
        if ($scade === null || $scade->isPast()) {
            $regaloResto = 0;
        }
        $pagati = max(0, (int) $righe->where('tipo', 'ricarica')->sum('token') - (int) $lavori->sum(fn ($r) => -$r->token - $r->da_regalo));

        return ['regalo' => $regaloResto, 'scade_il' => $regaloResto > 0 ? $scade : null, 'pagati' => $pagati, 'totale' => $regaloResto + $pagati];
    }

    public static function basta(Tenant $tenant, int $token): bool
    {
        return self::saldo($tenant)['totale'] >= max(0, $token);
    }

    /** Scala i token di un lavoro consegnato. false (e niente scalato) se non bastano: mai sotto zero. */
    public static function scala(Tenant $tenant, int $token, string $descrizione, ?string $riferimento = null): bool
    {
        $token = max(0, $token);
        if ($token === 0) {
            return true;
        }

        $ok = DB::transaction(function () use ($tenant, $token, $descrizione, $riferimento) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->first();
            $saldo = self::saldo($tenant);
            if ($saldo['totale'] < $token) {
                return false;
            }
            Movimento::create([
                'tenant_id' => $tenant->id, 'tipo' => 'lavoro', 'token' => -$token,
                'da_regalo' => min($token, $saldo['regalo']), 'descrizione' => mb_substr($descrizione, 0, 190), 'riferimento' => $riferimento,
            ]);

            return true;
        });

        if ($ok && self::saldo($tenant)['totale'] === 0) {
            self::avvisaMaxFiniti($tenant);
        }

        return $ok;
    }

    /**
     * Token finiti: torna Max automatico per il titolare e arriva un messaggio a Max (Max 19/12/2026).
     * Uno solo ogni 30 giorni per attività.
     */
    public static function avvisaMaxFiniti(Tenant $tenant): void
    {
        $gia = \App\Models\Ticket::where('tenant_id', $tenant->id)->where('context_type', 'max-junior-token')->where('created_at', '>=', now()->subDays(30))->exists();
        if ($gia) {
            return;
        }
        $ticket = $tenant->tickets()->create([
            'user_id' => null, 'context_type' => 'max-junior-token', 'context_label' => 'Max Junior',
            'message' => 'Token di Max Junior finiti per «'.$tenant->name.'»: ora vede Max automatico. Contattalo se serve aiuto o una ricarica.',
            'status' => 'open',
        ]);
        \Illuminate\Support\Facades\Notification::send(\App\Models\User::where('is_super_admin', true)->get(), new \App\Notifications\NewTicketNotification($ticket));
    }

    /**
     * Il cerchio intorno all'avatar (Max 21/12/2026), come l'indicatore di Claude: quanti token c'erano
     * da usare (regalo ancora valido + ricariche) e quanti ne restano. null se l'attività non ha token.
     *
     * @return array{capienza: int, restano: int, usati_pct: int, regalo: int, pagati: int, scade_il: ?\Illuminate\Support\Carbon}|null
     */
    public static function cerchio(Tenant $tenant): ?array
    {
        try {
            if (! $tenant->isGuestPending()) {
                self::assicuraRegalo($tenant);
            }
            $righe = Movimento::where('tenant_id', $tenant->id)->get();
        } catch (\Throwable) {
            return null; // tabella dei token mancante (ambiente vecchio)
        }
        if ($righe->isEmpty()) {
            return null;
        }

        $saldo = self::saldo($tenant);
        $regalo = $righe->where('tipo', 'regalo');
        $regaloValido = $regalo->max('scade_il')?->isFuture() ? (int) $regalo->sum('token') : 0;
        $capienza = max($saldo['totale'], $regaloValido + (int) $righe->where('tipo', 'ricarica')->sum('token'));

        return [
            'capienza' => $capienza,
            'restano' => $saldo['totale'],
            'usati_pct' => $capienza > 0 ? (int) round(100 * ($capienza - $saldo['totale']) / $capienza) : 100,
            'regalo' => $saldo['regalo'],
            'pagati' => $saldo['pagati'],
            'scade_il' => $saldo['scade_il'],
        ];
    }

    /** Ultimi movimenti, per la pagina «Pagamenti». */
    public static function movimenti(Tenant $tenant, int $quanti = 10)
    {
        return Movimento::where('tenant_id', $tenant->id)->latest('id')->limit($quanti)->get();
    }
}
