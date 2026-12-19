<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un movimento dei token Max Junior (vedi App\Support\TokenMaxJunior). */
class TokenMaxJunior extends Model
{
    protected $table = 'token_max_junior';

    protected $fillable = ['tenant_id', 'tipo', 'token', 'da_regalo', 'scade_il', 'descrizione', 'riferimento'];

    protected function casts(): array
    {
        return ['scade_il' => 'datetime', 'token' => 'integer', 'da_regalo' => 'integer'];
    }
}
