<?php

namespace App\Models\Operatore;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Il consenso del titolare all'assistente IA Max Junior. Vale solo l'ultimo, non revocato, della versione di oggi:
 * se il testo cambia (nuova VERSIONE) il titolare deve riaccettarlo.
 */
class OperatoreConsenso extends Model
{
    public const VERSIONE = '2026-12-20b'; // 20/12: prodotti e servizi, approvazione del titolare in app; poi (b) foto, immagini, video e logo

    protected $table = 'operatore_consensi';

    protected $fillable = ['tenant_id', 'user_id', 'nome_titolare', 'versione', 'lingua', 'testo', 'ip', 'prova', 'accettato_il', 'revocato_il', 'revocato_da'];

    protected function casts(): array
    {
        return ['prova' => 'boolean', 'accettato_il' => 'datetime', 'revocato_il' => 'datetime'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function valido(int $tenantId): ?self
    {
        return self::where('tenant_id', $tenantId)->whereNull('revocato_il')->where('versione', self::VERSIONE)->latest('id')->first();
    }

    public static function attivo(int $tenantId): bool
    {
        return self::valido($tenantId) !== null;
    }

    /**
     * Delle attività di una chiave, solo quelle con il consenso valido del titolare.
     *
     * @param  list<int>  $tenantIds
     * @return list<int>
     */
    public static function filtra(array $tenantIds): array
    {
        if ($tenantIds === []) {
            return [];
        }

        $con = self::whereIn('tenant_id', $tenantIds)->whereNull('revocato_il')->where('versione', self::VERSIONE)
            ->pluck('tenant_id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_filter(array_map('intval', $tenantIds), fn (int $id) => in_array($id, $con, true)));
    }

    /** Revoca ogni consenso aperto dell'attività. */
    public static function revoca(int $tenantId, ?int $userId): int
    {
        return self::where('tenant_id', $tenantId)->whereNull('revocato_il')->update(['revocato_il' => now(), 'revocato_da' => $userId]);
    }
}
