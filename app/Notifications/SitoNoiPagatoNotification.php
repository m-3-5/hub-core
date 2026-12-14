<?php

namespace App\Notifications;

use App\Models\Tenant;
use App\Support\PayPerUse;
use App\Support\SitoFattoDaNoi;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A Max: un cliente ha pagato il «sito fatto da noi» (primo anno: c'è un sito da fare; rinnovo: solo per la fattura). */
class SitoNoiPagatoNotification extends Notification
{
    public function __construct(private readonly Tenant $tenant, private readonly int $cents, private readonly bool $rinnovo) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        $this->locale = 'it';

        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $t = $this->tenant;
        $owner = $t->users()->first();

        $mail = (new MailMessage)
            ->from(config('mail.from.address'), 'Hub Core — sito fatto da noi')
            ->subject(($this->rinnovo ? 'Rinnovo sito fatto da noi: ' : 'Nuovo sito da fare: ').$t->name.' ha pagato '.PayPerUse::euro($this->cents))
            ->greeting($this->rinnovo ? 'Rinnovo pagato' : 'C\'è un sito da fare!')
            ->line('**Attività:** '.$t->name)
            ->line('**Pagato:** '.PayPerUse::euro($this->cents).' (IVA '.SitoFattoDaNoi::ivaPercent().'% inclusa) — ricordati la fattura.')
            ->line('**Scade:** '.SitoFattoDaNoi::scade($t)?->timezone(config('app.timezone'))->format('d/m/Y'));

        if (! $this->rinnovo) {
            $mail->line('**Servizi gratis fino al:** '.SitoFattoDaNoi::gratisFino($t)?->timezone(config('app.timezone'))->format('d/m/Y'))
                ->line('Credito regalato: '.PayPerUse::euro(SitoFattoDaNoi::regaloCents()).'.');
        }
        if ($t->phone) {
            $mail->line('**Telefono:** '.$t->phone);
        }
        if ($owner?->email) {
            $mail->line('**Email:** '.$owner->email)->replyTo($owner->email, $t->name);
        }

        return $mail->action('Apri l\'attività', route('admin.credit.show', $t))->salutation('Hub Core');
    }
}
