<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Tenant extends Model
{
    /** @var array<string, mixed> */
    protected $attributes = [
        'primary_color' => '#4f46e5',
    ];

    protected $fillable = [
        'name',
        'type',
        'slug',
        'domain',
        'website',
        'phone',
        'address',
        'comune',
        'settore',
        'cosa_facciamo',
        'mestiere',
        'servizi',
        'servizi_altro',
        'comuni_serviti',
        'parole_imparate',
        'riceve_domande',
        'primary_color',
        'plan',
        'workspace_database',
        'workspace_url',
        'settings',
        'trial_ends_at',
        'subscription_status',
        'billing_interval',
        'stripe_customer_id',
        'stripe_subscription_id',
        'guest_verified_at',
        'guest_email_token',
        'guest_email_token_expires_at',
    ];

    protected static function booted(): void
    {
        // Arrivata da un link d'invito? Segniamo chi l'ha invitata (App\Support\Invito).
        static::created(fn (Tenant $tenant) => \App\Support\Invito::collega($tenant));
        // Fase 4: il titolare ha preso la bozza preparata da Max → l'attività trovata è sua (non esce più due volte nella ricerca)
        static::updated(function (Tenant $tenant) {
            if ($tenant->wasChanged('guest_verified_at') && $tenant->guest_verified_at && filled($id = $tenant->settings['bozza_da'] ?? null)) {
                \App\Models\AttivitaTrovata::whereKey($id)->whereNull('tenant_id')->update(['tenant_id' => $tenant->id]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'riceve_domande' => 'boolean',
            'servizi' => 'array',
            'trial_ends_at' => 'datetime',
            'guest_verified_at' => 'datetime',
            'guest_email_token_expires_at' => 'datetime',
            'closing_requested_at' => 'datetime',
            'delete_after' => 'datetime',
            'closing_snapshot' => 'array',
        ];
    }

    /** Ha chiesto «Elimina account»: tutto è offline e verrà cancellato il giorno delete_after (si può ancora annullare). */
    public function isClosing(): bool
    {
        return $this->closing_requested_at !== null;
    }

    public function isGuestPending(): bool
    {
        return $this->guest_verified_at === null;
    }

    /** @var bool|null risposta già calcolata per questa richiesta */
    private ?bool $attesaTitolare = null;

    /**
     * «Sei il titolare?» non ancora confermato (Max 27/12/2026): il sito si può fare e cambiare, ma nessuno lo vede
     * finché Max non approva o il titolare non scrive il codice. Anche una richiesta rifiutata (o tolta dopo una segnalazione) lo tiene nascosto.
     */
    public function isWaitingOwnerCheck(): bool
    {
        return $this->attesaTitolare ??= \App\Models\RichiestaTitolare::where('tenant_id', $this->id)->whereIn('stato', ['in_attesa', 'rifiutata', 'revocata'])->exists()
            && ! \App\Models\RichiestaTitolare::where('tenant_id', $this->id)->where('stato', 'approvata')->exists();
    }

    public function onTrial(): bool
    {
        return $this->subscription_status === 'trialing'
            && $this->trial_ends_at
            && $this->trial_ends_at->isFuture();
    }

    public function hasActiveSubscription(): bool
    {
        return $this->subscription_status === 'active';
    }

    public function isFreeTier(): bool
    {
        return $this->subscription_status === 'free';
    }

    /** Livello dell'abbonamento pagato: silver (predefinito) o premium. */
    public function tier(): string
    {
        $tier = $this->settings['tier'] ?? 'silver';

        return in_array($tier, ['silver', 'premium'], true) ? $tier : 'silver';
    }

    /** Funzioni Premium (es. sito web con Max): chi paga Premium, e chiunque sia ancora in prova o seguito da noi. */
    public function hasPremiumFeatures(): bool
    {
        // «Paghi quello che pubblichi»: niente livelli, il sito c'è per tutti.
        return \App\Support\PayPerUse::enabled()
            || $this->tier() === 'premium'
            || in_array($this->subscription_status, ['trialing', 'pending_payment', 'free'], true);
    }

    public function trialExpired(): bool
    {
        return $this->subscription_status === 'trialing'
            && $this->trial_ends_at
            && $this->trial_ends_at->isPast();
    }

    public function trialDaysRemaining(): int
    {
        if (! $this->trial_ends_at || $this->trial_ends_at->isPast()) {
            return 0;
        }

        return (int) ceil(now()->diffInDays($this->trial_ends_at, absolute: true));
    }

    public function needsBilling(): bool
    {
        return ! $this->hasActiveSubscription() && ! $this->onTrial() && ! $this->isFreeTier();
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function promos(): HasMany
    {
        return $this->hasMany(Promo::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function customerTickets(): HasMany
    {
        return $this->hasMany(CustomerTicket::class);
    }

    public function classifiedAds(): HasMany
    {
        return $this->hasMany(ClassifiedAd::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function feedbackResponses(): HasMany
    {
        return $this->hasMany(FeedbackResponse::class);
    }

    public function payableServices(): HasMany
    {
        return $this->hasMany(\M35\HubPayments\Models\PayableService::class);
    }

    /** Novità e lavori da Facebook per chi ha un sito esterno (senza sito IA). */
    public function feedItems(): HasMany
    {
        return $this->hasMany(TenantFeedItem::class);
    }

    public function generatedSite(): HasOne
    {
        return $this->hasOne(\M35\HubSitebuilder\Models\GeneratedSite::class);
    }

    public function moduleCharges(): HasMany
    {
        return $this->hasMany(TenantModuleCharge::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    public function activePromo(): ?Promo
    {
        return $this->promos()->active()->latest('published_at')->first();
    }

    public function isDedicated(): bool
    {
        return $this->plan === 'dedicated';
    }

    public function hasAutoSiteSync(): bool
    {
        return (bool) ($this->settings['auto_site_sync'] ?? false);
    }

    public function workspaceConnectionName(): ?string
    {
        if (! $this->isDedicated() || ! $this->workspace_database) {
            return null;
        }

        return 'tenant_workspace_'.$this->slug;
    }
}
