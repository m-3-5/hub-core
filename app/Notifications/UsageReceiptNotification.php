<?php

namespace App\Notifications;

use App\Models\Tenant;
use App\Models\TenantUsageEntry;
use App\Support\PayPerUse;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Ricevuta (non fiscale) di un acquisto o di una ricarica del credito: al cliente e a Max. */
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
        return ['mail'];
    }

    public static function number(TenantUsageEntry $entry): string
    {
        return $entry->created_at->format('Y').'/'.str_pad((string) $entry->id, 6, '0', STR_PAD_LEFT);
    }

    public static function paidWith(TenantUsageEntry $entry): string
    {
        return match (true) {
            $entry->reason === 'gift' => __('Regalo di Hub Core'),
            $entry->reason === 'topup' => str_replace(['Ricarica del credito (', ')'], '', $entry->description),
            $entry->status === 'credit' => __('Credito prepagato'),
            $entry->status === 'owed' => __('Fido: da saldare con una ricarica'),
            in_array($entry->status, ['pending', 'failed'], true) => __('Carta salvata, addebito il :data', ['data' => $entry->bill_after?->timezone(config('app.timezone'))->format('d/m/Y')]),
            $entry->status === 'billed' => __('Carta salvata'),
            default => '—',
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        $co = config('company');
        $isTopUp = $this->entry->reason === 'topup';
        $date = $this->entry->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i');
        $name = $notifiable->name ?? null;
        $numero = self::number($this->entry);

        return (new MailMessage)
            ->subject($isTopUp
                ? __('Ricevuta n. :numero — ricarica del credito — :nome', ['numero' => $numero, 'nome' => $this->tenant->name])
                : __('Ricevuta n. :numero — acquisto — :nome', ['numero' => $numero, 'nome' => $this->tenant->name]))
            ->greeting($name ? __('Ciao, :nome!', ['nome' => $name]) : __('Ciao!'))
            ->line($isTopUp ? __('Grazie, la ricarica è arrivata.') : __('Ecco la ricevuta di quello che hai appena attivato su Hub Core.'))
            ->line(__('**Ricevuta n. :numero** del :data', ['numero' => $numero, 'data' => $date]))
            ->line(__('Attività: **:nome**', ['nome' => $this->tenant->name]))
            ->line(__('Descrizione: :testo', ['testo' => $this->entry->description]))
            ->line(__('Importo: **:n**', ['n' => PayPerUse::euro((int) $this->entry->amount_cents)]))
            ->line(__('Pagato con: :modo', ['modo' => self::paidWith($this->entry)]))
            ->line($this->creditCents < 0
                ? __('Credito rimasto: **:n** (stai usando il fido)', ['n' => PayPerUse::euro($this->creditCents)])
                : __('Credito rimasto: **:n**', ['n' => PayPerUse::euro($this->creditCents)]))
            ->action(__('Vedi credito e movimenti'), route('admin.credit.show', $this->tenant))
            ->line(__('Emessa da :ditta · P.IVA :piva · :indirizzo.', ['ditta' => $co['name'], 'piva' => $co['vat'], 'indirizzo' => $co['seat']['street'].', '.$co['seat']['zip'].' '.$co['seat']['city'].' ('.$co['seat']['province'].')']))
            ->line(__('_Documento non fiscale. Se ti serve la fattura, scrivi a :email._', ['email' => $co['email']]))
            ->salutation(__('Il team Hub Core'));
    }
}
