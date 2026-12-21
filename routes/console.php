<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Richiede il toggle "Scheduled Tasks" attivo su Plesk (Laravel Toolkit) —
// altrimenti il cron di sistema non chiama mai "php artisan schedule:run".
Schedule::command('hub:charge-pending-module-charges')->daily();
// Paghi quello che pubblichi: addebito dopo un mese, tutto insieme.
Schedule::command('hub:bill-usage')->dailyAt('09:00')->withoutOverlapping();
// Premium: rinnovo mensile dal credito (Max 28/11/2026).
Schedule::command('hub:renew-premium')->dailyAt('08:30')->withoutOverlapping();
// Sito fatto da noi: avvisi di rinnovo annuale (30 e 7 giorni prima, poi alla scadenza)
Schedule::command('hub:sito-noi-rinnovi')->dailyAt('09:30');

// Finita la prima settimana gratuita: una email che chiede l'euro dell'offerta di lancio.
Schedule::command('hub:launch-offer-reminders')->dailyAt('10:00');

// Pagamenti protetti: gira ai venditori i soldi il cui compratore ha confermato o la cui attesa è finita.
Schedule::command('hub:release-protected-payments')->hourly()->withoutOverlapping();

// Ogni notte: recupera da Stripe pagamenti, rifiutati, scaduti e rimborsi degli ultimi 3 giorni (avvisi persi), clienti e bonifici.
Schedule::command('pagamenti:sincronizza-stripe --giorni=3')->dailyAt('03:40')->withoutOverlapping();

// Siti creati con Max: avviso e poi archivio per chi non paga o non li usa. Resta spento finché HUB_SITE_LIFECYCLE=true.
Schedule::command('hub:sites-lifecycle --apply')->dailyAt('04:30')->when(fn () => (bool) config('hub.site_lifecycle.enabled'))->withoutOverlapping();

// Commissioni del mese scorso sulle vendite del canale hub → registro addebiti (con commissione 0 non scrive nulla).
Schedule::command('hub:charge-commissions')->monthlyOn(1, '03:00');
// Un'idea a settimana ai clienti, a ciclo su tutte le funzioni (con link per disiscriversi). HUB_MARKETING_EMAILS=false per spegnerle.
Schedule::command('hub:weekly-tips')->weeklyOn(2, '10:00')->when(fn () => (bool) config('hub.marketing.enabled'))->withoutOverlapping();

// Voci scelte di piramide35.com (pagine paese, tipi di attività) → promo pubblicate su inm35.it.
Schedule::command('piramide:sync')->dailyAt('05:15')->withoutOverlapping();
// Fase 7: rilegge i file dei magazzini collegati e mette le foto dal codice a barre (Open Food Facts)
Schedule::command('magazzino:notte')->dailyAt('03:20')->withoutOverlapping();
// Traduzioni chieste gratis dai clienti («chiedi a Max»): le fa l'IA di notte, senza addebito
Schedule::command('traduzioni:richieste')->dailyAt('03:40')->withoutOverlapping();

// Annunci (anche quelli pubblicati da piramide35.com): 7 giorni prima della scadenza, email con «Rinnova per 3 mesi».
// Ricerca nel comune: le ricerche senza risposta si riprovano ogni ora; se ora c'è, avviso a chi cercava e a Max.
Schedule::command('ricerca:abbina')->hourly()->withoutOverlapping();
Schedule::command('annunci:avvisa-scadenza')->dailyAt('09:15')->withoutOverlapping();
// A Max: un solo riassunto delle ricerche del giorno (al posto di un'email per ricerca). Niente ricerche = niente email.
Schedule::command('ricerca:riassunto')->dailyAt('20:00')->withoutOverlapping();
// Max 21/12/2026: ricevute e avvisi del credito restano nell'app; la sera una sola email per cliente e una per Max
Schedule::command('hub:riassunto-movimenti')->dailyAt(\App\Support\RiassuntoMovimenti::ORA)->withoutOverlapping();
// Fase 7: lunedì alle 9:30 alle aziende trovate in settimana (parte solo con HUB_SETTIMANA_AZIENDE=true)
Schedule::command('ricerca:settimana')->weeklyOn(1, '09:30')->when(fn () => (bool) config('hub.ricerca.settimana_aziende'))->withoutOverlapping();
// Fase 4, sistema misto: le regioni nuove o cambiate (database/data/osm) diventano un file per comune, poco dopo ogni deploy.
Schedule::command('ricerca:importa')->everyTenMinutes()->withoutOverlapping();

// Privacy: chat tra chi compra e chi vende ferme da 12 mesi (tranne le segnalazioni aperte).
Schedule::command('hub:pulisci-chat')->dailyAt('04:10')->withoutOverlapping();

// «Elimina account»: passati i 30 giorni si cancella tutto (tranne fatture e ricevute, 10 anni). Aspetta se c'è una chat segnalata aperta.
Schedule::command('hub:chiudi-account')->dailyAt('04:30')->withoutOverlapping();

// Registro di Max Junior (operatori): dopo 12 mesi si cancella, come scritto nella privacy.
Schedule::command('model:prune', ['--model' => [\App\Models\Operatore\OperatoreRegistro::class]])->dailyAt('03:20');
