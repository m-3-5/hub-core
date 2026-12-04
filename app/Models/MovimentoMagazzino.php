<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Carico o scarico di un prodotto del Magazzino 35 (storico). */
class MovimentoMagazzino extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'movimenti_magazzino';

    protected $fillable = ['prodotto_id', 'tenant_id', 'variazione', 'quantita_dopo', 'nota', 'chi'];

    protected function casts(): array
    {
        return ['variazione' => 'integer', 'quantita_dopo' => 'integer', 'created_at' => 'datetime'];
    }
}
