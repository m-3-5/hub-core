<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Quando il team M 3.5 apre una chat tra compratore e venditore: chi, quando e perché (segnalata, sospetta, pannello). */
class CustomerTicketAccess extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['customer_ticket_id', 'user_id', 'reason'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
