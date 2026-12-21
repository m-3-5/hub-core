<?php

namespace App\Console\Commands;

use App\Notifications\RiassuntoMovimentiMaxNotification;
use App\Notifications\RiassuntoMovimentiNotification;
use App\Support\CreditNotices;
use App\Support\PayPerUse;
use App\Support\RiassuntoMovimenti;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * La sera (Max 21/12/2026): UNA sola email per cliente con i movimenti del credito del giorno,
 * solo a chi ne ha avuti, e una sola a Max con tutti i clienti. Le ricevute restano nell'app.
 * --prova: mostra chi la riceverebbe senza inviare. --giorno=AAAA-MM-GG: rifà un giorno passato.
 */
class RiassuntoMovimentiCommand extends Command
{
    protected $signature = 'hub:riassunto-movimenti {--giorno= : AAAA-MM-GG, di default oggi} {--prova : non invia, mostra soltanto}';

    protected $description = 'Manda la sera una sola email di riassunto dei movimenti a ogni cliente e a Max';

    public function handle(): int
    {
        $giorno = $this->option('giorno') ? Carbon::parse((string) $this->option('giorno'), config('app.timezone')) : null;
        [$da, $a] = RiassuntoMovimenti::finestra($giorno);
        $perAttivita = RiassuntoMovimenti::perAttivita($da, $a);

        if ($perAttivita->isEmpty()) {
            $this->info('Nessun movimento: nessuna email.');

            return self::SUCCESS;
        }

        foreach ($perAttivita as $movimenti) {
            $tenant = $movimenti->first()->tenant;
            $titolari = CreditNotices::owners($tenant);
            $this->line($tenant->name.': '.$movimenti->count().' movimenti → '.($titolari->pluck('email')->implode(', ') ?: 'nessuna email'));
            if ($this->option('prova') || $titolari->isEmpty()) {
                continue;
            }
            try {
                Notification::send($titolari, new RiassuntoMovimentiNotification($tenant, $movimenti, PayPerUse::creditCents($tenant)));
            } catch (Throwable $e) {
                Log::warning('Riassunto movimenti non inviato', ['tenant' => $tenant->slug, 'message' => $e->getMessage()]);
            }
        }

        if (! $this->option('prova') && ($max = CreditNotices::maxEmail())) {
            try {
                Notification::route('mail', $max)->notify(new RiassuntoMovimentiMaxNotification($perAttivita));
            } catch (Throwable $e) {
                Log::warning('Riassunto movimenti a Max non inviato', ['message' => $e->getMessage()]);
            }
        }

        return self::SUCCESS;
    }
}
