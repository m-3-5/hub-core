<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\RicercaLocaleController;
use App\Models\RichiestaRicerca;
use App\Notifications\RichiestaTrovataDopoNotification;
use App\Support\RicercaLocale;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Abbinamento «dopo»: ogni ora riprova le ricerche rimaste senza risposta negli ultimi 60 giorni.
 * Se nel frattempo è arrivata un'azienda (scheda, prodotto, promo) o un annuncio giusto, avvisa una volta sola
 * il cittadino (se aveva lasciato l'email) e Max. --prova: mostra cosa troverebbe senza inviare né salvare.
 */
class AbbinaRicerche extends Command
{
    protected $signature = 'ricerca:abbina {--prova : solo elenco, nessuna email}';

    protected $description = 'Riprova le ricerche senza risposta e avvisa chi cercava quando la cosa arriva';

    public function handle(): int
    {
        $aperte = RichiestaRicerca::query()->where('stato', 'aperta')->where('created_at', '>=', now()->subDays(60))
            ->orderBy('id')->limit(300)->get();

        $trovate = 0;
        foreach ($aperte as $r) {
            $risultati = RicercaLocale::cerca($r->testo, $r->comune);
            $n = count($risultati['attivita']) + count($risultati['annunci']);
            if ($n === 0) {
                continue;
            }
            $trovate++;
            $this->line("#{$r->id} «{$r->testo}» ({$r->comune}): {$n} risultati".($r->email ? ' → avviso a '.$r->email : ''));
            if ($this->option('prova')) {
                continue;
            }

            $r->update(['stato' => 'trovata_dopo', 'trovati' => $n]);
            try {
                if ($r->email) {
                    Notification::route('mail', $r->email)->notify(new RichiestaTrovataDopoNotification($r, $risultati));
                }
            } catch (Throwable $e) {
                Log::warning('Abbinamento: email al cittadino non inviata', ['richiesta' => $r->id, 'message' => $e->getMessage()]);
            }
            RicercaLocaleController::avvisaMax($r, 'trovata_dopo', array_merge(
                array_column($risultati['attivita'], 'nome'),
                array_map(fn ($a) => 'annuncio «'.$a['titolo'].'»', $risultati['annunci'])
            ));
        }

        $this->info("Ricerche aperte: {$aperte->count()}, trovate ora: {$trovate}".($this->option('prova') ? ' (prova: nessuna email)' : '').'.');

        return self::SUCCESS;
    }
}
