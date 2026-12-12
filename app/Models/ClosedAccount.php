<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Account eliminato: restano solo i dati di fatture e ricevute per 10 anni (obbligo di legge), poi si cancella anche questo. */
class ClosedAccount extends Model
{
    protected $fillable = [
        'tenant_id', 'tenant_name', 'tenant_slug', 'owner_email', 'vat', 'fiscal_records', 'requested_at', 'closed_at', 'keep_until',
    ];

    protected function casts(): array
    {
        return [
            'fiscal_records' => 'array',
            'requested_at' => 'datetime',
            'closed_at' => 'datetime',
            'keep_until' => 'datetime',
        ];
    }
}
