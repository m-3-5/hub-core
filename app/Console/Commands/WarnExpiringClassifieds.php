<?php

namespace App\Console\Commands;

use App\Models\ClassifiedAd;
use App\Notifications\ClassifiedExpiringNotification;
use App\Support\CreditNotices;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Ogni giorno: agli annunci online che scadono entro 7 giorni parte una email con «Rinnova per 3 mesi» (una volta sola per scadenza).
 * --prova: mostra a chi partirebbe, senza inviare nulla.
 */
class WarnExpiringClassifieds extends Command
{
    protected $signature = 'annunci:avvisa-scadenza {--prova : solo elenco, nessuna email}';

    protected $description = 'Avvisa chi ha un annuncio in scadenza (7 giorni prima) con il link per rinnovarlo';

    public function handle(): int
    {
        $ads = ClassifiedAd::with('tenant')
            ->where('status', 'published')
            ->whereNull('expiry_warned_at')
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', now())
            ->where('expires_at', '<=', now()->addDays(ClassifiedAd::WARN_DAYS))
            ->orderBy('expires_at')
            ->limit(500)
            ->get();

        $sent = 0;
        foreach ($ads as $ad) {
            $email = $ad->contact_email ?: ($ad->tenant ? CreditNotices::owners($ad->tenant)->first()?->email : null);
            $email = $email ? strtolower(trim($email)) : null;

            if (! $email || ! filter_var($email, FILTER_VALIDATE_EMAIL) || str_ends_with($email, '@guest.hub-core.local')) {
                $this->line("#{$ad->id} senza email valida: salto");

                continue;
            }

            if ($this->option('prova')) {
                $this->line("#{$ad->id} «{$ad->title}» scade il {$ad->expires_at->format('d/m/Y')} → {$email}");

                continue;
            }

            try {
                Notification::route('mail', $email)->notify(new ClassifiedExpiringNotification($ad));
                $ad->update(['expiry_warned_at' => now()]);
                $sent++;
            } catch (Throwable $e) {
                Log::warning('Avviso scadenza annuncio non inviato', ['ad' => $ad->id, 'message' => $e->getMessage()]);
            }
        }

        $this->info($this->option('prova') ? $ads->count().' annunci in scadenza (prova: nessuna email).' : "Avvisi inviati: {$sent}.");

        return self::SUCCESS;
    }
}
