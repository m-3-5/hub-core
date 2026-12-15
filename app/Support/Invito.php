<?php

namespace App\Support;

use App\Models\Tenant;
use App\Models\TenantUsageEntry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Invito amico (Max, 14/12/2026): ogni attività ha un codice e un link da mandare.
 * Chi si registra dal link resta legato a chi l'ha invitato; quando il nuovo arrivato
 * ha pagato il sito (1 €) e ha fatto almeno una ricarica vera, chi ha invitato riceve
 * 5 € di credito. Niente premi per account finti: il regalo di benvenuto, i buoni dei giochi
 * e i «regali» non bastano, e lo stesso titolare (account o telefono) non si premia da solo.
 */
class Invito
{
    public const SESSIONE = 'invito_codice';

    public static function premioCents(): int
    {
        return max(0, (int) config('services.hub_billing.pay_per_use.invite_cents', 500));
    }

    /** Il codice dell'attività (creato la prima volta che serve). */
    public static function codice(Tenant $tenant): string
    {
        $settings = $tenant->settings ?? [];
        if (! empty($settings['invito']['codice'])) {
            return $settings['invito']['codice'];
        }

        do {
            $codice = strtoupper(Str::random(6));
            $codice = strtr($codice, ['0' => 'X', 'O' => 'Y', '1' => 'Z', 'I' => 'K', 'L' => 'M']); // niente lettere che si confondono
        } while (self::chiHaIlCodice($codice));

        $settings['invito']['codice'] = $codice;
        $tenant->forceFill(['settings' => $settings])->save();

        return $codice;
    }

    public static function link(Tenant $tenant): string
    {
        return route('site.start', ['invito' => self::codice($tenant)]);
    }

    public static function testoWhatsApp(Tenant $tenant): string
    {
        return __('Ciao! Su inm35.it ti fai il sito della tua attività con l\'IA in pochi minuti, e ti regalano 15 € di credito per cominciare. Prova da qui: :link', ['link' => self::link($tenant)]);
    }

    public static function chiHaIlCodice(string $codice): ?Tenant
    {
        $codice = strtoupper(trim($codice));
        if (! preg_match('/^[A-Z0-9]{6}$/', $codice)) {
            return null;
        }

        return Tenant::query()->where('settings', 'like', '%"codice":"'.$codice.'"%')->get()
            ->first(fn (Tenant $t) => ($t->settings['invito']['codice'] ?? null) === $codice);
    }

    /** Arriva qualcuno con ?invito=CODICE: lo ricordiamo (sessione + cookie per 30 giorni). */
    public static function ricorda(Request $request): void
    {
        $codice = strtoupper(trim((string) $request->query('invito', '')));
        if ($codice === '' || ! self::chiHaIlCodice($codice)) {
            return;
        }

        $request->session()->put(self::SESSIONE, $codice);
        Cookie::queue(self::SESSIONE, $codice, 60 * 24 * 30);
    }

    /** Un'attività nuova: se è arrivata da un invito, segniamo chi l'ha invitata. */
    public static function collega(Tenant $nuova): void
    {
        $request = request();
        if (! $request || app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }
        if (auth()->user()?->isSuperAdmin()) {
            return; // le schede create da Max non sono inviti
        }

        $codice = ($request->hasSession() ? $request->session()->get(self::SESSIONE) : null) ?: $request->cookie(self::SESSIONE);
        $chi = $codice ? self::chiHaIlCodice((string) $codice) : null;
        if (! $chi || $chi->is($nuova) || ! empty($nuova->settings['invito']['da'])) {
            return;
        }

        $settings = $nuova->settings ?? [];
        $settings['invito']['da'] = $chi->id;
        $settings['invito']['il'] = now()->toIso8601String();
        $nuova->forceFill(['settings' => $settings])->save();

        if ($request->hasSession()) {
            $request->session()->forget(self::SESSIONE);
        }
        Cookie::queue(Cookie::forget(self::SESSIONE));
    }

    /** L'invitato ha pagato il sito con soldi veri? */
    public static function amicoHaPagato(Tenant $amico): bool
    {
        $sitoPagato = TenantUsageEntry::where('tenant_id', $amico->id)->where('item_type', PayPerUse::SITE)
            ->where('reason', 'use')->where('amount_cents', '>', 0)->exists();

        return $sitoPagato && PayPerUse::hasRealTopUp($amico);
    }

    /** Se è il momento, dà i 5 € a chi ha invitato. Si chiama dopo il pagamento del sito e dopo ogni ricarica. */
    public static function forsePremia(Tenant $amico): void
    {
        $amico = $amico->fresh();
        $info = $amico?->settings['invito'] ?? [];
        if (! $amico || empty($info['da']) || ! empty($info['premiato_il']) || self::premioCents() === 0) {
            return;
        }

        $chi = Tenant::find($info['da']);
        if (! $chi || $chi->isClosing() || self::stessoTitolare($chi, $amico) || ! self::amicoHaPagato($amico)) {
            return;
        }

        $voce = DB::transaction(function () use ($amico, $chi) {
            Tenant::whereKey($amico->id)->lockForUpdate()->first();
            $amico = $amico->fresh();
            if (! empty($amico->settings['invito']['premiato_il'])) {
                return null;
            }

            $settings = $amico->settings ?? [];
            $settings['invito']['premiato_il'] = now()->toIso8601String();
            $amico->forceFill(['settings' => $settings])->save();

            PayPerUse::creditCents($chi); // il benvenuto prima, se non l'aveva ancora
            PayPerUse::moveCredit($chi, self::premioCents());

            return TenantUsageEntry::create([
                'tenant_id' => $chi->id,
                'amount_cents' => self::premioCents(),
                'reason' => 'gift',
                'status' => 'topup',
                'billed_at' => now(),
                'description' => 'Invito amico: '.mb_strimwidth($amico->name, 0, 80, '…').' (regalo)',
            ]);
        });

        if ($voce) {
            CreditNotices::receipt($chi->fresh(), $voce);
        }
    }

    /** Quanti amici ha invitato e quanti hanno già fatto arrivare il premio. */
    public static function conteggio(Tenant $tenant): array
    {
        $amici = Tenant::query()->where('settings', 'like', '%"da":'.$tenant->id.'%')->get()
            ->filter(fn (Tenant $t) => (int) ($t->settings['invito']['da'] ?? 0) === $tenant->id);

        return ['invitati' => $amici->count(), 'premiati' => $amici->filter(fn ($t) => ! empty($t->settings['invito']['premiato_il']))->count()];
    }

    /** Stesso account o stesso telefono: non si premia da solo. */
    private static function stessoTitolare(Tenant $a, Tenant $b): bool
    {
        $tel = fn (?string $p) => ($d = preg_replace('/\D+/', '', (string) $p)) !== '' && strlen($d) >= 9 ? substr($d, -9) : null;
        $ua = $a->users()->where('is_super_admin', false)->get();
        $ub = $b->users()->where('is_super_admin', false)->get();

        if ($ua->pluck('id')->intersect($ub->pluck('id'))->isNotEmpty()) {
            return true;
        }
        $emailA = $ua->pluck('email')->map(fn ($e) => strtolower((string) $e))->filter();
        if ($emailA->intersect($ub->pluck('email')->map(fn ($e) => strtolower((string) $e))->filter())->isNotEmpty()) {
            return true;
        }

        $telA = $ua->pluck('phone')->push($a->phone)->map($tel)->filter();
        $telB = $ub->pluck('phone')->push($b->phone)->map($tel)->filter();

        return $telA->intersect($telB)->isNotEmpty();
    }
}
