<?php

namespace App\Models\Operatore;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/** Ogni chiamata di un operatore: chi, cosa, quando, prima e dopo. Non si modifica. Si cancella da solo dopo 12 mesi (privacy). */
class OperatoreRegistro extends Model
{
    use MassPrunable;

    public const MESI = 12;

    public const UPDATED_AT = null;

    protected $table = 'operatore_registro';

    protected $fillable = ['operatore_id', 'operatore_token_id', 'tenant_id', 'request_id', 'metodo', 'percorso', 'scope', 'status', 'prima', 'dopo'];

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subMonths(self::MESI));
    }

    protected function casts(): array
    {
        return ['prima' => 'array', 'dopo' => 'array'];
    }
}
