<?php

namespace App\Models\Operatore;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** La chiave di un operatore: si vede una volta sola, scade, si revoca. Si salva solo l'impronta (sha256). */
class OperatoreToken extends Model
{
    protected $table = 'operatore_token';

    /** Tutti i permessi possibili. Mai: pagamenti, rimborsi, prezzi, cancellazioni, invii a molti clienti. */
    public const SCOPE = [
        'attivita:leggi', 'sito:leggi', 'sito:bozza', 'promo:leggi', 'promo:bozza',
        'ticket:leggi', 'ticket:rispondi', 'ticket:passa', 'approvazioni:richiedi', 'approvazioni:leggi',
        'richieste:leggi', 'richieste:aggiorna', 'prodotti:bozza',
    ];

    /** In tenant_ids, 0 vuol dire «tutte le attività che hanno dato il consenso» (la chiave segue i consensi). */
    public const TUTTE_COL_CONSENSO = 0;

    public function segueConsensi(): bool
    {
        return in_array(self::TUTTE_COL_CONSENSO, array_map('intval', $this->getOriginal('tenant_ids') ?? $this->tenant_ids ?? []), true);
    }

    /** Permessi che il titolare può dare al suo assistente IA: solo leggere e preparare bozze. Mai messaggi ai clienti. */
    public const SCOPE_TITOLARE = ['attivita:leggi', 'sito:leggi', 'sito:bozza', 'promo:leggi', 'promo:bozza', 'prodotti:bozza', 'richieste:leggi', 'richieste:aggiorna', 'approvazioni:richiedi', 'approvazioni:leggi'];

    /** Permessi che una chiave riceve quando segue i consensi (Max Junior per i clienti): richieste e bozze di prodotti/servizi (20/12/2026). */
    public const SCOPE_SEGUE_CONSENSI = ['richieste:leggi', 'richieste:aggiorna', 'prodotti:bozza'];

    /** La chiave segue i consensi ma le manca qualche permesso nuovo: Max preme «Dai i nuovi permessi». */
    public function mancanoPermessiNuovi(): bool
    {
        return (bool) array_diff(self::SCOPE_SEGUE_CONSENSI, $this->scope ?? []);
    }

    public const PREFISSO = 'inm35op_';

    protected $fillable = ['operatore_id', 'nome', 'prefisso', 'hash', 'scope', 'tenant_ids', 'scade_il', 'usato_il', 'revocato_il', 'creato_da'];

    protected $hidden = ['hash'];

    protected function casts(): array
    {
        return [
            'scope' => 'array',
            'tenant_ids' => 'array',
            'scade_il' => 'datetime',
            'usato_il' => 'datetime',
            'revocato_il' => 'datetime',
        ];
    }

    public function operatore(): BelongsTo
    {
        return $this->belongsTo(Operatore::class);
    }

    /**
     * Crea una chiave nuova e restituisce il testo intero: è l'unica volta che esiste in chiaro.
     *
     * @param  list<string>  $scope
     * @param  list<int>  $tenantIds
     * @return array{0: self, 1: string}
     */
    public static function emetti(Operatore $operatore, string $nome, array $scope, array $tenantIds, int $giorni, ?int $creatoDa = null): array
    {
        $chiaro = self::PREFISSO.Str::random(48);
        $token = self::create([
            'operatore_id' => $operatore->id,
            'nome' => $nome,
            'prefisso' => substr($chiaro, 0, 12),
            'hash' => hash('sha256', $chiaro),
            'scope' => array_values(array_intersect(self::SCOPE, $scope)),
            'tenant_ids' => array_values(array_map('intval', $tenantIds)),
            'scade_il' => now()->addDays(max(1, min(365, $giorni))),
            'creato_da' => $creatoDa,
        ]);

        return [$token, $chiaro];
    }

    public static function trova(string $chiaro): ?self
    {
        return self::where('hash', hash('sha256', $chiaro))->first();
    }

    public function valido(): bool
    {
        return ! $this->revocato_il && $this->scade_il->isFuture() && $this->operatore?->attivo;
    }

    public function puo(string $scope): bool
    {
        return in_array($scope, $this->scope ?? [], true);
    }

    public function vedeTenant(int $tenantId): bool
    {
        return in_array($tenantId, $this->tenant_ids ?? [], true);
    }
}
