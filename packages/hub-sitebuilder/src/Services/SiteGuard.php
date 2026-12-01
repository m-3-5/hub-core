<?php

namespace M35\HubSitebuilder\Services;

use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\NewTicketNotification;
use App\Services\ContentModerator;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Filtro dei siti creati con Max: solo attività serie. Niente spam, volgarità, truffe o cose vietate.
 * Se il controllo automatico non è raggiungibile il sito NON va online (l'utente riprova tra poco).
 */
class SiteGuard
{
    public function __construct(private readonly ContentModerator $moderator) {}

    /**
     * @param  array<string, mixed>  $answers  tagline, services[], cta_label, extra, extras, info
     * @param  array<int, array{mime: string, data: string}>  $images  logo e foto del sito, già rimpicciolite
     * @return array{ok: bool, unavailable: bool, reason: string}
     */
    public function check(Tenant $tenant, array $answers, array $images = []): array
    {
        $text = trim(implode("\n", array_filter([
            'Nome attività: '.$tenant->name,
            'Frase principale: '.($answers['tagline'] ?? ''),
            'Servizi: '.implode(', ', (array) ($answers['services'] ?? [])),
            'Marchi: '.implode(', ', (array) ($answers['brands'] ?? [])),
            'Pulsante: '.($answers['cta_label'] ?? ''),
            'Altro: '.($answers['extra'] ?? ''),
            // Anche i testi in più scritti dall'IA (l'utente potrebbe averli cambiati prima di pubblicare).
            self::extrasText($answers['extras'] ?? null),
            self::infoText($answers['info'] ?? null),
        ])));

        // Regola semplice anti-spam: un sito vetrina non ha bisogno di più di un link nei testi.
        if (preg_match_all('~(?:https?://|www\.)\S+~i', $text) > 1) {
            return ['ok' => false, 'unavailable' => false, 'reason' => 'Nei testi del sito c\'è più di un link: togli i link, i contatti si mostrano da soli.'];
        }

        // Testi e foto in una sola chiamata: anche le immagini devono essere da sito serio.
        $result = $this->moderator->check($text.($images ? "\n(Le immagini allegate sono il logo e le foto del sito.)" : ''), $images ?: null);

        return [
            'ok' => $result['allowed'],
            'unavailable' => $result['unavailable'],
            'reason' => $result['reason'],
        ];
    }

    /** Tre rifiuti in 24 ore: stop fino a domani. */
    public static function locked(Tenant $tenant): bool
    {
        return RateLimiter::tooManyAttempts('site-refused:'.$tenant->id, 3);
    }

    /** Contenuto rifiutato: si conta e al terzo si avvisa Max. */
    public static function refused(Tenant $tenant, string $reason): void
    {
        if (RateLimiter::hit('site-refused:'.$tenant->id, 86400) !== 3) {
            return;
        }

        $ticket = Ticket::create([
            'tenant_id' => $tenant->id, 'user_id' => auth()->id(), 'context_type' => 'site-abuse', 'context_label' => 'Controllo contenuti',
            'message' => 'Tre tentativi rifiutati di pubblicare un sito non adatto. Ultimo motivo: '.$reason, 'status' => 'open',
        ]);
        try {
            Notification::send(User::where('is_super_admin', true)->get(), new NewTicketNotification($ticket));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private static function infoText(?array $info): string
    {
        if (! $info) {
            return '';
        }

        $reviews = collect($info['reviews'] ?? [])->map(fn ($r) => '«'.$r['text'].'» '.$r['name'])->implode("\n");

        return trim('Orari: '.($info['hours'] ?? '')."\nFrasi dei clienti: ".$reviews);
    }

    private static function extrasText(?array $extras): string
    {
        if (! $extras) {
            return '';
        }

        $lines = [];

        foreach ($extras['service_details'] ?? [] as $s) {
            $lines[] = $s['name'].': '.$s['line'];
        }
        foreach ($extras['strengths'] ?? [] as $s) {
            $lines[] = $s['title'].': '.$s['text'];
        }
        foreach ($extras['faq'] ?? [] as $f) {
            $lines[] = $f['q'].' '.$f['a'];
        }
        $lines[] = $extras['closing'] ?? '';

        return 'Altri testi: '.implode("\n", array_filter($lines));
    }
}
