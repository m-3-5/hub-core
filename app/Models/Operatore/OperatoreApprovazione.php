<?php

namespace App\Models\Operatore;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una cosa che il bot ha preparato e che solo Max può far uscire: un sito, una promo, una risposta a un cliente. */
class OperatoreApprovazione extends Model
{
    protected $table = 'operatore_approvazioni';

    public const TIPI = ['sito', 'promo', 'risposta_ticket', 'prodotto', 'servizio', 'promo_modifica', 'sito_modifica'];

    public const STATI = ['in_attesa', 'approvata', 'rifiutata', 'scaduta'];

    /** Dopo tanti giorni senza decisione la richiesta scade (il bot ne fa un'altra se serve). */
    public const GIORNI_SCADENZA = 14;

    protected $fillable = ['tenant_id', 'operatore_id', 'tipo', 'oggetto_id', 'dati', 'nota', 'stato', 'motivo', 'deciso_da', 'deciso_il', 'url_pubblicato'];

    protected function casts(): array
    {
        return ['dati' => 'array', 'deciso_il' => 'datetime'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function operatore(): BelongsTo
    {
        return $this->belongsTo(Operatore::class);
    }

    public function decisoDa(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deciso_da');
    }

    public function inAttesa(): bool
    {
        return $this->stato === 'in_attesa';
    }

    /** Le richieste vecchie senza decisione passano a «scaduta». */
    public static function scadiVecchie(): void
    {
        self::where('stato', 'in_attesa')->where('created_at', '<', now()->subDays(self::GIORNI_SCADENZA))
            ->update(['stato' => 'scaduta', 'updated_at' => now()]);
    }
}
