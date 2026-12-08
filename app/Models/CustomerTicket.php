<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use M35\HubPayments\Models\PayableService;

/**
 * Un contatto di un cliente (da promo, annuncio, prodotto o servizio) e la sua chat con chi vende.
 * Il cliente rientra nella chat con il link segreto `chat_token` (arriva per email), senza password.
 */
class CustomerTicket extends Model
{
    protected $fillable = [
        'tenant_id', 'promo_id', 'classified_ad_id', 'payable_service_id', 'name', 'email', 'phone', 'message', 'status',
        'chat_token', 'last_message_at', 'suspicious_at', 'suspicious_reasons', 'reported_at', 'reported_by', 'report_reason', 'review_closed_at',
        'blocked_at', 'blocked_by',
    ];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'suspicious_at' => 'datetime',
            'suspicious_reasons' => 'array',
            'reported_at' => 'datetime',
            'review_closed_at' => 'datetime',
            'blocked_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function promo(): BelongsTo
    {
        return $this->belongsTo(Promo::class);
    }

    public function classifiedAd(): BelongsTo
    {
        return $this->belongsTo(ClassifiedAd::class);
    }

    public function payableService(): BelongsTo
    {
        return $this->belongsTo(PayableService::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(CustomerTicketMessage::class)->orderBy('id');
    }

    public function accesses(): HasMany
    {
        return $this->hasMany(CustomerTicketAccess::class)->latest('id');
    }

    public function isNew(): bool
    {
        return $this->status === 'new';
    }

    /** Il cliente ha lasciato un'email: può avere la chat (il link arriva lì). */
    public function hasChat(): bool
    {
        return filled($this->email);
    }

    /** Una delle due parti ha bloccato la chat: nessuno dei due può più scrivere (solo Max). */
    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    /** Da guardare per Max: segnalata o sospetta, e non ancora chiusa. */
    public function needsReview(): bool
    {
        return ($this->reported_at || $this->suspicious_at) && ! $this->review_closed_at;
    }

    public function ensureChatToken(): string
    {
        if (! $this->chat_token) {
            $this->forceFill(['chat_token' => Str::random(48)])->save();
        }

        return $this->chat_token;
    }

    public function buyerChatUrl(): string
    {
        return route('chat.show', $this->ensureChatToken());
    }

    /** Di cosa si parla: titolo dell'annuncio, della promo o del prodotto. */
    public function subjectLabel(): ?string
    {
        return $this->classifiedAd?->title ?? $this->payableService?->title ?? $this->promo?->title;
    }

    /** I messaggi da mostrare: quelli della chat, oppure (contatti vecchi) il primo messaggio del modulo. */
    public function chatMessages()
    {
        $messages = $this->relationLoaded('messages') ? $this->messages : $this->messages()->get();
        if ($messages->isEmpty() && filled($this->message)) {
            return collect([(new CustomerTicketMessage)->forceFill(['sender' => 'cliente', 'body' => $this->message, 'created_at' => $this->created_at])]);
        }

        return $messages;
    }
}
