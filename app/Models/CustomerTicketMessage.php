<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un messaggio della chat tra chi compra e chi vende (sender: cliente, venditore, max). */
class CustomerTicketMessage extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['customer_ticket_id', 'sender', 'user_id', 'body', 'warnings'];

    protected function casts(): array
    {
        return ['warnings' => 'array', 'created_at' => 'datetime'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(CustomerTicket::class, 'customer_ticket_id');
    }
}
