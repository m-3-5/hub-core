<?php

namespace App\Support;

use App\Models\ClassifiedAd;
use App\Models\ClosedAccount;
use App\Models\CustomerTicket;
use App\Models\Promo;
use App\Models\Tenant;
use App\Models\TenantModuleCharge;
use App\Models\TenantUsageEntry;
use App\Models\User;
use App\Notifications\AccountClosedNotification;
use App\Notifications\AccountClosingCanceledNotification;
use App\Notifications\AccountClosingNotification;
use App\Services\HubBillingService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use M35\HubPayments\Models\PayableOrder;
use M35\HubPayments\Models\PayableService;
use Throwable;

/**
 * «Elimina account» chiesto dal cliente (diritto alla cancellazione, GDPR art. 17).
 *
 * 1. request(): sito, promo, annunci e prodotti vanno offline subito; il giorno dell'eliminazione è tra 30 giorni.
 * 2. cancel(): entro i 30 giorni rimette tutto com'era.
 * 3. finalize(): passati i 30 giorni cancella tutto per sempre. Restano solo fatture e ricevute (10 anni, obbligo di legge).
 *    Se c'è una chat segnalata o sospetta ancora aperta, aspetta che Max la chiuda.
 */
class AccountClosure
{
    public const GRACE_DAYS = 30;

    public const KEEP_FISCAL_YEARS = 10;

    /**
     * Cosa impedisce di eliminare l'account adesso (vuoto = si può).
     *
     * @return array<int, string>
     */
    public static function blockers(Tenant $tenant): array
    {
        $blocks = [];

        $held = PayableOrder::query()->where('tenant_id', $tenant->id)->where('flow', 'protected')
            ->whereIn('payout_status', ['held', 'frozen'])->count();
        if ($held > 0) {
            $blocks[] = __('Hai :n pagamenti protetti ancora in corso: aspetta che si chiudano.', ['n' => $held]);
        }

        $credit = PayPerUse::creditCents($tenant);
        if ($credit < 0) {
            $blocks[] = __('Hai :euro € di credito usato da pagare: fai prima una ricarica.', ['euro' => number_format(-$credit / 100, 2, ',', '.')]);
        }

        $unpaid = (int) TenantModuleCharge::query()->where('tenant_id', $tenant->id)->where('paid', false)->sum('amount_cents');
        if ($unpaid > 0) {
            $blocks[] = __('Hai :euro € di addebiti ancora da pagare.', ['euro' => number_format($unpaid / 100, 2, ',', '.')]);
        }

        $toBill = (int) TenantUsageEntry::query()->where('tenant_id', $tenant->id)->whereIn('status', ['pending', 'failed'])->sum('amount_cents');
        if ($toBill > 0) {
            $blocks[] = __('Hai :euro € di pubblicazioni ancora da pagare con la carta.', ['euro' => number_format($toBill / 100, 2, ',', '.')]);
        }

        return $blocks;
    }

    /** Il cliente chiede l'eliminazione: tutto offline, email con la data, cancellazione vera dopo 30 giorni. */
    public static function request(Tenant $tenant, ?User $by = null): void
    {
        if ($tenant->isClosing()) {
            return;
        }

        $snapshot = DB::transaction(function () use ($tenant) {
            $snapshot = [
                'promos' => Promo::query()->where('tenant_id', $tenant->id)->where('status', 'published')->pluck('id')->all(),
                'ads' => ClassifiedAd::query()->where('tenant_id', $tenant->id)->where('status', 'published')->pluck('id')->all(),
                'services' => PayableService::query()->where('tenant_id', $tenant->id)->where('status', 'active')->pluck('id')->all(),
                'site_offline' => false,
            ];

            Promo::query()->whereIn('id', $snapshot['promos'])->update(['status' => 'draft']);
            ClassifiedAd::query()->whereIn('id', $snapshot['ads'])->update(['status' => 'draft']);
            PayableService::query()->whereIn('id', $snapshot['services'])->update(['status' => 'archived']);

            $site = $tenant->generatedSite;
            if ($site && empty($site->answers['offline_at'])) {
                $answers = $site->answers ?? [];
                $answers['offline_at'] = now()->toIso8601String();
                $site->forceFill(['answers' => $answers])->save();
                $snapshot['site_offline'] = true;
            }

            $tenant->forceFill([
                'closing_requested_at' => now(),
                'delete_after' => now()->addDays(self::GRACE_DAYS),
                'closing_snapshot' => $snapshot,
            ])->save();

            return $snapshot;
        });

        self::stopSubscription($tenant);

        Log::info('Account: eliminazione chiesta', ['tenant' => $tenant->slug, 'user' => $by?->id, 'offline' => $snapshot]);
        self::notifyOwners($tenant, new AccountClosingNotification($tenant));
    }

    /** Annulla entro i 30 giorni: rimette online quello che era online. */
    public static function cancel(Tenant $tenant): void
    {
        if (! $tenant->isClosing()) {
            return;
        }

        DB::transaction(function () use ($tenant) {
            $snapshot = $tenant->closing_snapshot ?? [];

            Promo::query()->where('tenant_id', $tenant->id)->whereIn('id', $snapshot['promos'] ?? [])->where('status', 'draft')->update(['status' => 'published']);
            ClassifiedAd::query()->where('tenant_id', $tenant->id)->whereIn('id', $snapshot['ads'] ?? [])->where('status', 'draft')->update(['status' => 'published']);
            PayableService::query()->where('tenant_id', $tenant->id)->whereIn('id', $snapshot['services'] ?? [])->where('status', 'archived')->update(['status' => 'active']);

            $site = $tenant->generatedSite;
            if ($site && ($snapshot['site_offline'] ?? false)) {
                $answers = $site->answers ?? [];
                unset($answers['offline_at']);
                $site->forceFill(['answers' => $answers])->save();
            }

            $tenant->forceFill(['closing_requested_at' => null, 'delete_after' => null, 'closing_snapshot' => null])->save();
        });

        Log::info('Account: eliminazione annullata', ['tenant' => $tenant->slug]);
        self::notifyOwners($tenant, new AccountClosingCanceledNotification($tenant));
    }

    /** Chat segnalate o sospette non ancora chiuse da Max: finché ci sono, l'account non si cancella. */
    public static function openReports(Tenant $tenant): int
    {
        return CustomerTicket::query()->where('tenant_id', $tenant->id)->whereNull('review_closed_at')
            ->where(fn ($q) => $q->whereNotNull('reported_at')->orWhereNotNull('suspicious_at'))
            ->count();
    }

    /**
     * Cancella per sempre. Restituisce 'eliminato', oppure 'attesa' se una chat segnalata è ancora aperta.
     */
    public static function finalize(Tenant $tenant): string
    {
        if (self::openReports($tenant) > 0) {
            return 'attesa';
        }

        $tenant->loadMissing('users', 'generatedSite');
        $owners = self::owners($tenant);
        $emails = $owners->pluck('email')->unique()->values()->all();
        $name = $tenant->name;
        $slug = $tenant->slug;

        DB::transaction(function () use ($tenant, $owners) {
            ClosedAccount::create([
                'tenant_id' => $tenant->id,
                'tenant_name' => $tenant->name,
                'tenant_slug' => $tenant->slug,
                'owner_email' => $owners->first()?->email,
                'vat' => $tenant->generatedSite?->answers['info']['vat'] ?? ($tenant->settings['vat'] ?? null),
                'fiscal_records' => self::fiscalRecords($tenant),
                'requested_at' => $tenant->closing_requested_at,
                'closed_at' => now(),
                'keep_until' => now()->addYears(self::KEEP_FISCAL_YEARS),
            ]);

            // Chi non ha altre attività sparisce insieme all'account (mai il super admin).
            $orphanIds = $tenant->users->where('is_super_admin', false)
                ->filter(fn (User $u) => $u->tenants()->where('tenants.id', '!=', $tenant->id)->doesntExist())
                ->pluck('id');

            $tenant->generatedSite?->delete();
            $tenant->delete();
            User::whereIn('id', $orphanIds)->delete();
        });

        foreach (['sites', 'promos', 'ads', 'brand', 'magazzino'] as $dir) {
            try {
                Storage::disk('public')->deleteDirectory($dir.'/'.$slug);
            } catch (Throwable $e) {
                Log::warning('Account: cartella non cancellata', ['dir' => $dir.'/'.$slug, 'message' => $e->getMessage()]);
            }
        }

        if ($emails !== []) {
            try {
                Notification::route('mail', $emails)->notify(new AccountClosedNotification($name));
            } catch (Throwable $e) {
                Log::warning('Account: email finale non inviata', ['tenant' => $slug, 'message' => $e->getMessage()]);
            }
        }

        Log::info('Account eliminato', ['tenant' => $slug]);

        return 'eliminato';
    }

    /** Solo i dati delle fatture e delle ricevute (importi, date, numeri Stripe): niente testi, foto o chat. */
    private static function fiscalRecords(Tenant $tenant): array
    {
        return [
            'vendite' => PayableOrder::query()->where('tenant_id', $tenant->id)->whereNotNull('paid_at')->get()
                ->map(fn ($o) => $o->only(['id', 'channel', 'flow', 'status', 'payout_status', 'currency', 'amount_cents', 'commission_cents', 'stripe_fee_cents', 'payout_cents', 'stripe_payment_intent_id', 'stripe_charge_id', 'stripe_transfer_id', 'stripe_refund_id', 'customer_name', 'customer_email']) + ['paid_at' => $o->paid_at?->toIso8601String(), 'refunded_at' => $o->refunded_at?->toIso8601String()])
                ->all(),
            'addebiti' => TenantModuleCharge::query()->where('tenant_id', $tenant->id)->get()
                ->map(fn ($c) => $c->only(['id', 'module', 'charge_type', 'period', 'description', 'amount_cents', 'paid']) + ['paid_at' => $c->paid_at?->toIso8601String()])
                ->all(),
            'credito' => TenantUsageEntry::query()->where('tenant_id', $tenant->id)->whereIn('status', ['topup', 'billed'])->get()
                ->map(fn ($e) => $e->only(['id', 'amount_cents', 'reason', 'status', 'description', 'payment_intent_id']) + ['created_at' => $e->created_at?->toIso8601String(), 'billed_at' => $e->billed_at?->toIso8601String()])
                ->all(),
            'abbonamento' => array_filter(['stripe_customer_id' => $tenant->stripe_customer_id, 'stripe_subscription_id' => $tenant->stripe_subscription_id]),
        ];
    }

    /** L'abbonamento si ferma alla fine del periodo già pagato: niente nuovi addebiti. */
    private static function stopSubscription(Tenant $tenant): void
    {
        $secret = (string) config('services.hub_billing.secret_key');
        if (! $tenant->stripe_subscription_id || $secret === '' || $tenant->subscription_status !== 'active') {
            return;
        }

        try {
            (new HubBillingService($secret))->cancelSubscription($tenant->stripe_subscription_id);
        } catch (Throwable $e) {
            Log::warning('Account: abbonamento non fermato', ['tenant' => $tenant->slug, 'message' => $e->getMessage()]);
        }
    }

    /** @return Collection<int, User> */
    private static function owners(Tenant $tenant): Collection
    {
        return $tenant->users->filter(fn (User $u) => ! $u->isSuperAdmin() && $u->email && ! str_ends_with(strtolower($u->email), '@guest.hub-core.local'))->values();
    }

    private static function notifyOwners(Tenant $tenant, object $notification): void
    {
        $owners = self::owners($tenant->load('users'));
        if ($owners->isEmpty()) {
            return;
        }

        try {
            Notification::send($owners, $notification);
        } catch (Throwable $e) {
            Log::warning('Account: email non inviata', ['tenant' => $tenant->slug, 'message' => $e->getMessage()]);
        }
    }
}
