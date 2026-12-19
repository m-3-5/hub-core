<?php

namespace App\Notifications;

use App\Models\Tenant;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TenantWelcomeNotification extends Notification
{
    public function __construct(
        private readonly Tenant $tenant,
        private readonly string $token,
        private readonly bool $viaLaunchOffer = false,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = url(route('admin.password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));

        $included = config('hub-payments.services_included_quota', 20);
        $monthlyPrice = config('services.hub_billing.monthly_price_eur', 9);
        $annualPrice = config('services.hub_billing.annual_price_eur', 79);
        $trialDays = config('services.hub_billing.trial_days', 90);
        $trialEnds = $this->tenant->trial_ends_at?->format('d/m/Y');
        $nome = ['nome' => $this->tenant->name];

        $mail = (new MailMessage)->greeting(__('Ciao, :nome!', ['nome' => $notifiable->name]));

        if ($this->viaLaunchOffer) {
            $mail->subject(__('Attivazione ricevuta — benvenuto su Hub Core'))
                ->line(__('Grazie per aver attivato **:nome** su Hub Core con l\'offerta di lancio.', $nome))
                ->line(__('Il tuo abbonamento è già attivo con :n servizi a pagamento inclusi (link Stripe per i tuoi trattamenti/prodotti, pubblicabili sul tuo sito in automatico), e l\'attivazione del tuo primo modulo è coperta dall\'offerta.', ['n' => $included]))
                ->line(__('Il primo addebito pieno (**€:mese/mese**) partirà tra **:giorni giorni** — fino ad allora usi tutto normalmente.', ['mese' => $monthlyPrice, 'giorni' => $trialDays]));
        } elseif (\App\Support\PayPerUse::enabled()) {
            $mail->subject(__('Benvenuto su Hub Core'))
                ->line(__('Grazie per aver registrato **:nome** su Hub Core.', $nome))
                ->line(__('Nessun canone mensile obbligatorio: paghi solo quello che pubblichi. Gli annunci sono gratis; promo, prodotti e servizi costano **1 €** l\'uno, e meno se ne pubblichi di più.'))
                ->line(__('Ti regaliamo **15 € di credito**: quello che pubblichi si scala da lì. Poi ricarichi da 5 € (carta, bonifico o contanti) o vinci credito ai giochi di piramide35.com.'));
        } else {
            $launch = config('services.hub_billing.launch_offer_price_eur', 1);
            $freeDays = config('services.hub_billing.free_days', 30);

            $mail->subject(__('Benvenuto su Hub Core — la tua prova gratuita è partita'))
                ->line(__('Grazie per aver registrato **:nome** su Hub Core.', $nome))
                ->line(($trialEnds
                    ? __('Hai subito a disposizione **:giorni giorni gratis** (fino al **:data**), con :n servizi a pagamento inclusi (link Stripe per i tuoi trattamenti/prodotti, pubblicabili sul tuo sito in automatico). Non paghi nulla ora e non serve la carta.', ['giorni' => $freeDays, 'data' => $trialEnds, 'n' => $included])
                    : __('Hai subito a disposizione **:giorni giorni gratis**, con :n servizi a pagamento inclusi (link Stripe per i tuoi trattamenti/prodotti, pubblicabili sul tuo sito in automatico). Non paghi nulla ora e non serve la carta.', ['giorni' => $freeDays, 'n' => $included])))
                ->line(__('Finita la prova gratuita, per continuare, ti chiediamo solo l\'offerta di lancio da **€:lancio** (tutti i moduli inclusi, nessuna attivazione da sommare). Poi altri :giorni giorni di prova e solo dopo il canone: **€:mese/mese** oppure **€:anno/anno**. Disdici quando vuoi.', ['lancio' => $launch, 'giorni' => $trialDays, 'mese' => $monthlyPrice, 'anno' => $annualPrice]));
        }

        return $mail
            ->action(__('Imposta password e inizia'), $url)
            ->line(__('Il link è valido per **:n minuti**.', ['n' => config('auth.passwords.users.expire')]))
            ->line(__('Domande? Rispondi pure a questa email.'))
            ->salutation(__('A presto, il team Hub Core'));
    }
}
