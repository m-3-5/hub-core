<?php

namespace App\Notifications;

use App\Models\Tenant;
use App\Support\PayPerUse;
use App\Support\SitoFattoDaNoi;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email del «sito fatto da noi»: benvenuto, rinnovo fatto, promemoria a 30 e 7 giorni, scaduto.
 * «scaduto_max» va a Max (sempre in italiano).
 */
class SitoNoiClienteNotification extends Notification
{
    public function __construct(private readonly Tenant $tenant, private readonly string $tipo) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        if ($this->tipo === 'scaduto_max') {
            $this->locale = 'it';
        }

        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $t = $this->tenant;
        $data = fn ($d) => $d?->timezone(config('app.timezone'))->format('d/m/Y');
        $prezzo = PayPerUse::euro(SitoFattoDaNoi::nettoCents());
        $link = route('admin.sito-noi.show', $t);
        $mail = (new MailMessage)->from(config('mail.from.address'), 'inm35.it')->salutation('inm35.it');

        return match ($this->tipo) {
            'benvenuto' => $mail->subject(__('Il tuo sito lo facciamo noi: :nome', ['nome' => $t->name]))
                ->line(__('Grazie! Abbiamo ricevuto il pagamento del sito fatto da noi.'))
                ->line(__('Ti scriviamo noi per foto, testi e logo: il sito lo prepariamo noi su inm35.it.'))
                ->line(__('Fino al :data tutti i servizi sono gratis.', ['data' => $data(SitoFattoDaNoi::gratisFino($t))]))
                ->line(__('Ti abbiamo regalato :credito di credito per dopo.', ['credito' => PayPerUse::euro(SitoFattoDaNoi::regaloCents())]))
                ->line(__('Il sito si rinnova a :prezzo + IVA all\'anno: il :data.', ['prezzo' => $prezzo, 'data' => $data(SitoFattoDaNoi::scade($t))]))
                ->action(__('Apri l\'app'), $link),
            'rinnovato' => $mail->subject(__('Sito rinnovato: :nome', ['nome' => $t->name]))
                ->line(__('Grazie! Il sito fatto da noi è rinnovato fino al :data.', ['data' => $data(SitoFattoDaNoi::scade($t))]))
                ->action(__('Apri l\'app'), $link),
            'rinnovo_30', 'rinnovo_7' => $mail->subject(__('Il tuo sito si rinnova il :data', ['data' => $data(SitoFattoDaNoi::scade($t))]))
                ->line(__('Il sito fatto da noi di :nome si rinnova il :data: :prezzo + IVA per un altro anno.', ['nome' => $t->name, 'data' => $data(SitoFattoDaNoi::scade($t)), 'prezzo' => $prezzo]))
                ->line(__('Puoi pagare anche a rate con Klarna o Scalapay.'))
                ->action(__('Rinnova il sito'), $link),
            'scaduto' => $mail->subject(__('Rinnova il tuo sito: :nome', ['nome' => $t->name]))
                ->line(__('L\'anno del sito fatto da noi di :nome è finito. Il sito per ora resta online.', ['nome' => $t->name]))
                ->line(__('Rinnovalo a :prezzo + IVA per un altro anno, anche a rate.', ['prezzo' => $prezzo]))
                ->action(__('Rinnova il sito'), $link),
            default => $mail->subject('Sito fatto da noi scaduto: '.$t->name)
                ->line('L\'anno del sito fatto da noi di '.$t->name.' è finito il '.$data(SitoFattoDaNoi::scade($t)).' e non è ancora rinnovato.')
                ->line('Il sito resta online: decidi tu se scrivergli.')
                ->action('Apri l\'attività', $link),
        };
    }
}
