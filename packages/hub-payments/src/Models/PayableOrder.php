<?php

namespace M35\HubPayments\Models;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayableOrder extends Model
{
    protected $fillable = [
        'tenant_id', 'channel', 'flow', 'status', 'payout_status', 'connect_account_id',
        'stripe_session_id', 'stripe_payment_intent_id', 'stripe_charge_id', 'stripe_transfer_id', 'stripe_refund_id',
        'items', 'currency', 'amount_cents', 'commission_cents', 'commission_charge_id', 'stripe_fee_cents', 'payout_cents',
        'customer_email', 'customer_name', 'customer_phone', 'paid_at', 'release_at', 'confirmed_at', 'released_at',
        'problem_reported_at', 'problem_message', 'refunded_at', 'buyer_token',
        'buyer_terms_version', 'buyer_terms_accepted_at', 'buyer_terms_ip',
        'checkout_url', 'receipt_url', 'payment_method_type', 'failure_reason', 'failed_attempts', 'failed_at', 'expired_at', 'problem_notified_at',
        'source', 'refunded_cents', 'stripe_customer_id', 'resolved_at', 'staff_note',
    ];

    /** Metodi di pagamento di Stripe con il loro nome comune. */
    public const METHODS = [
        'card' => 'Carta', 'klarna' => 'Klarna', 'scalapay' => 'Scalapay', 'paypal' => 'PayPal', 'satispay' => 'Satispay',
        'link' => 'Link', 'sepa_debit' => 'Addebito SEPA', 'bancontact' => 'Bancontact', 'ideal' => 'iDEAL', 'eps' => 'EPS',
        'giropay' => 'Giropay', 'sofort' => 'Sofort', 'customer_balance' => 'Bonifico', 'alma' => 'Alma', 'billie' => 'Billie',
        'revolut_pay' => 'Revolut Pay', 'amazon_pay' => 'Amazon Pay', 'mobilepay' => 'MobilePay',
    ];

    /** Esiti visti dal cliente e dal titolare. */
    public const OUTCOMES = [
        'paid' => 'Pagato',
        'pending' => 'In attesa di pagamento',
        'failed' => 'Pagamento rifiutato',
        'expired' => 'Non completato',
        'refunded' => 'Rimborsato',
    ];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'paid_at' => 'datetime',
            'release_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'released_at' => 'datetime',
            'problem_reported_at' => 'datetime',
            'refunded_at' => 'datetime',
            'buyer_terms_accepted_at' => 'datetime',
            'failed_at' => 'datetime',
            'expired_at' => 'datetime',
            'problem_notified_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function isProtected(): bool
    {
        return $this->flow === 'protected';
    }

    /** Pagato ma i soldi sono ancora trattenuti da Hub Core (non ancora girati al venditore). */
    public function isHeld(): bool
    {
        return $this->isProtected() && $this->payout_status === 'held';
    }

    public function isFrozen(): bool
    {
        return $this->isProtected() && $this->payout_status === 'frozen';
    }

    /**
     * Esito ad oggi. Un tentativo rifiutato resta «rifiutato»; una cassa di Stripe dura 24 ore,
     * quindi un ordine rimasto aperto più a lungo è comunque non completato anche se l'avviso di Stripe non è arrivato.
     */
    public function outcome(): string
    {
        if ($this->refunded_at) {
            return 'refunded';
        }

        if ($this->status === 'paid') {
            return 'paid';
        }

        if ($this->status === 'failed') {
            return 'failed';
        }

        if ($this->status === 'expired' || $this->created_at?->lt(now()->subDay())) {
            return 'expired';
        }

        return 'pending';
    }

    /** La cassa di Stripe di questo ordine si può ancora riaprire (dura 24 ore). */
    public function checkoutStillOpen(): bool
    {
        return $this->checkout_url
            && in_array($this->outcome(), ['pending', 'failed'], true)
            && ! $this->created_at?->lt(now()->subHours(23));
    }

    public function methodLabel(): ?string
    {
        return $this->payment_method_type ? (self::METHODS[$this->payment_method_type] ?? ucfirst(str_replace('_', ' ', $this->payment_method_type))) : null;
    }

    /** Pagamento rifiutato o non completato che nessuno ha ancora segnato come risolto. */
    public function needsAttention(): bool
    {
        return in_array($this->outcome(), ['failed', 'expired'], true) && ! $this->resolved_at;
    }

    /** Filtra per esito con le stesse regole di outcome(). */
    public function scopeOutcome($query, ?string $outcome)
    {
        $dayAgo = now()->subDay();

        return match ($outcome) {
            'paid' => $query->where('status', 'paid')->whereNull('refunded_at'),
            'refunded' => $query->where(fn ($q) => $q->whereNotNull('refunded_at')->orWhere('refunded_cents', '>', 0)),
            'failed' => $query->where('status', 'failed')->whereNull('refunded_at'),
            'expired' => $query->whereNull('refunded_at')->where(fn ($q) => $q->where('status', 'expired')
                ->orWhere(fn ($q) => $q->where('status', 'pending')->where('created_at', '<', $dayAgo))),
            'pending' => $query->where('status', 'pending')->where('created_at', '>=', $dayAgo),
            'problems' => $query->whereNull('resolved_at')->whereNull('refunded_at')->where(fn ($q) => $q->whereIn('status', ['failed', 'expired'])
                ->orWhere(fn ($q) => $q->where('status', 'pending')->where('created_at', '<', $dayAgo))),
            default => $query,
        };
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
