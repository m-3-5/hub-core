<?php

namespace App\Notifications;

use App\Models\Tenant;
use App\Models\TenantUsageEntry;
use App\Support\PayPerUse;
use App\Support\RiassuntoMovimenti;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/** La sola email della sera al cliente (Max 21/12/2026): tutti i movimenti del giorno insieme. Parte solo se ce ne sono. */
class RiassuntoMovimentiNotification extends Notification
{
    /** @param  Collection<int, TenantUsageEntry>  $movimenti */
    public function __construct(
        private readonly Tenant $tenant,
        private readonly Collection $movimenti,
        private readonly int $creditCents,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $co = config('company');
        $name = $notifiable->name ?? null;
        $n = $this->movimenti->count();

        $mail = (new MailMessage)
            ->subject(__('I movimenti di oggi — :nome', ['nome' => $this->tenant->name]))
            ->greeting($name ? __('Ciao, :nome!', ['nome' => $name]) : __('Ciao!'))
            ->line($n === 1 ? __('Oggi su **:nome** c\'è stato 1 movimento:', ['nome' => $this->tenant->name]) : __('Oggi su **:nome** ci sono stati :n movimenti:', ['nome' => $this->tenant->name, 'n' => $n]));

        foreach ($this->movimenti as $e) {
            $mail->line('• '.RiassuntoMovimenti::riga($e));
        }

        $mail->line($this->creditCents < 0
            ? __('Credito rimasto: **:n** (stai usando il fido)', ['n' => PayPerUse::euro($this->creditCents)])
            : __('Credito rimasto: **:n**', ['n' => PayPerUse::euro($this->creditCents)]));
        if ($this->creditCents < 0) {
            $mail->line(__('Il credito è finito: ricarica per continuare a pubblicare.'));
        }

        return $mail
            ->action(__('Vedi credito e movimenti'), route('admin.credit.show', $this->tenant))
            ->line(__('Le ricevute di ogni movimento sono nell\'app, nella campanella in alto.'))
            ->line(__('Emessa da :ditta · P.IVA :piva · :indirizzo.', ['ditta' => $co['name'], 'piva' => $co['vat'], 'indirizzo' => $co['seat']['street'].', '.$co['seat']['zip'].' '.$co['seat']['city'].' ('.$co['seat']['province'].')']))
            ->line(__('_Documento non fiscale. Se ti serve la fattura, scrivi a :email._', ['email' => $co['email']]))
            ->salutation(__('Il team Hub Core'));
    }
}
