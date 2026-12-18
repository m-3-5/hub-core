<?php

namespace App\Models\Operatore;

use Illuminate\Database\Eloquent\Model;

/** Ogni chiamata di un operatore: chi, cosa, quando, prima e dopo. Non si modifica. */
class OperatoreRegistro extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'operatore_registro';

    protected $fillable = ['operatore_id', 'operatore_token_id', 'tenant_id', 'request_id', 'metodo', 'percorso', 'scope', 'status', 'prima', 'dopo'];

    protected function casts(): array
    {
        return ['prima' => 'array', 'dopo' => 'array'];
    }
}
