<?php

namespace App\Notifications;

use App\Models\Tenant;
use App\Models\TenantUsageEntry;
use Illuminate\Notifications\Notification;

/**
 * Ricevuta (non fiscale) di un acquisto o di una ricarica del credito.
 * Max 21/12/2026: resta nell'app (campanella e «Credito e movimenti»); niente email una per una,
 * la sera parte un solo riassunto (hub:riassunto-movimenti).
 */
class UsageReceiptNotification extends Notification
{
    public function __construct(
        private readonly Tenant $tenant,
        private readonly TenantUsageEntry $entry,
        private readonly int $creditCents,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public static function number(TenantUsageEntry $entry): string
    {
        return $entry->created_at->format('Y').'/'.str_pad((string) $entry->id, 6, '0', STR_PAD_LEFT);
    }

    public static function paidWith(TenantUsageEntry $entry): string
    {
        return match (true) {
            $entry->reason === 'gift' => __('Regalo di Hub Core'),
            $entry->reason === 'topup' => str_replace(['Ricarica del credito (', ')'], '', (string) $entry->description),
            $entry->status === 'credit' => __('Credito prepagato'),
            $entry->status === 'owed' => __('Fido: da saldare con una ricarica'),
            in_array($entry->status, ['pending', 'failed'], true) => __('Carta salvata, addebito il :data', ['data' => $entry->bill_after?->timezone(config('app.timezone'))->format('d/m/Y')]),
            $entry->status === 'billed' => __('Carta salvata'),
            default => '—',
        };
    }

    /** Quello che serve alla campanella: i testi si scrivono quando si guarda, nella lingua di chi guarda. */
    public function toArray(object $notifiable): array
    {
        return [
            'tipo' => $this->entry->reason === 'topup' ? 'ricarica' : 'ricevuta',
            'tenant_id' => $this->tenant->id,
            'tenant_nome' => $this->tenant->name,
            'entry_id' => $this->entry->id,
            'numero' => self::number($this->entry),
            'descrizione' => (string) $this->entry->description,
            'importo_cents' => (int) $this->entry->amount_cents,
            'credito_cents' => $this->creditCents,
        ];
    }
}
