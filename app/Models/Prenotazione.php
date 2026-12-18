<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\URL;

/** Proposta d'acquisto di un cittadino a un negozio (dalla ricerca nel paese) con la sua chat. */
class Prenotazione extends Model
{
    protected $table = 'prenotazioni';

    protected $fillable = ['tenant_id', 'prodotto_id', 'prodotto_nome', 'quantita', 'stato', 'cliente_email', 'cliente_nome', 'cliente_rif', 'origine', 'lingua', 'comune', 'scaricata', 'risposta_at'];

    public const STATI = [
        'in_attesa' => ['⏳', 'In attesa di risposta', 'Waiting for an answer', 'En attente de réponse', 'Esperando respuesta', 'Wartet auf Antwort'],
        'confermata' => ['✅', 'Confermata: è tua', 'Confirmed: it is yours', 'Confirmée : c\'est à vous', 'Confirmada: es tuya', 'Bestätigt: Es gehört dir'],
        'proposta' => ['💬', 'Il negozio propone altro', 'The shop suggests something else', 'Le magasin propose autre chose', 'La tienda propone otra cosa', 'Das Geschäft schlägt etwas anderes vor'],
        'non_disponibile' => ['❌', 'Non disponibile', 'Not available', 'Pas disponible', 'No disponible', 'Nicht verfügbar'],
        'annullata' => ['🚫', 'Annullata', 'Cancelled', 'Annulée', 'Cancelada', 'Storniert'],
    ];

    protected function casts(): array
    {
        return ['quantita' => 'integer', 'scaricata' => 'boolean', 'risposta_at' => 'datetime'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function prodotto(): BelongsTo
    {
        return $this->belongsTo(ProdottoMagazzino::class, 'prodotto_id');
    }

    public function messaggi(): HasMany
    {
        return $this->hasMany(PrenotazioneMessaggio::class)->orderBy('id');
    }

    public function aperta(): bool
    {
        return in_array($this->stato, ['in_attesa', 'proposta'], true);
    }

    public function statoTesto(string $lingua = 'it'): string
    {
        $s = self::STATI[$this->stato] ?? self::STATI['in_attesa'];

        return $s[0].' '.$s[match ($lingua) { 'en' => 2, 'fr' => 3, 'es' => 4, 'de' => 5, default => 1 }];
    }

    /** Link per il negozio, senza password (30 giorni). */
    public function linkAzienda(): string
    {
        return URL::temporarySignedRoute('prenotazione.mostra', now()->addDays(30), ['prenotazione' => $this->id]);
    }

    /** Dove il cittadino vede la prenotazione e la chat (sull'app da cui ha prenotato). */
    public function linkCliente(): string
    {
        $base = config('hub.annunci_condivisi.piramide_url');
        $lingua = $this->lingua === 'it' ? '' : '/'.$this->lingua;

        return $this->origine === 'piramide35' ? $base.$lingua.'/app/prenotazioni/'.$this->id : route('prenotazione.mostra', $this);
    }

    /** @return array<string, mixed> per l'app del cittadino */
    public function perCliente(bool $conMessaggi = false): array
    {
        $t = $this->tenant;

        return array_filter([
            'id' => $this->id,
            'azienda' => $t?->name,
            'comune' => $t?->comune,
            'telefono' => $t?->phone,
            'prodotto' => $this->prodotto_nome,
            'quantita' => $this->quantita,
            'stato' => $this->stato,
            'aperta' => $this->aperta(),
            'creata' => $this->created_at?->toIso8601String(),
            'aggiornata' => $this->updated_at?->toIso8601String(),
            'messaggi' => $conMessaggi ? $this->messaggi->map(fn (PrenotazioneMessaggio $m) => ['da' => $m->da, 'testo' => $m->testo, 'quando' => $m->created_at?->toIso8601String()])->all() : null,
        ], fn ($v) => $v !== null);
    }
}
