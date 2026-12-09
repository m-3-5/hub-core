<?php

namespace M35\HubPayments\Models;

use Illuminate\Database\Eloquent\Model;

/** Cliente presente nel conto Stripe dell'attività (anche senza pagamenti passati dall'hub). */
class StripeCustomer extends Model
{
    protected $fillable = ['tenant_id', 'stripe_customer_id', 'email', 'name', 'phone', 'stripe_created_at'];

    protected function casts(): array
    {
        return ['stripe_created_at' => 'datetime'];
    }
}
