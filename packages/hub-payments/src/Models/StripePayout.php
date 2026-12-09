<?php

namespace M35\HubPayments\Models;

use Illuminate\Database\Eloquent\Model;

/** Bonifico di Stripe verso il conto in banca dell'attività. */
class StripePayout extends Model
{
    public const STATUSES = [
        'paid' => 'Arrivato in banca',
        'in_transit' => 'In viaggio',
        'pending' => 'In preparazione',
        'failed' => 'Non riuscito',
        'canceled' => 'Annullato',
    ];

    protected $fillable = ['tenant_id', 'stripe_payout_id', 'amount_cents', 'currency', 'status', 'arrival_date', 'description', 'failure_message', 'stripe_created_at'];

    protected function casts(): array
    {
        return ['arrival_date' => 'date', 'stripe_created_at' => 'datetime'];
    }
}
