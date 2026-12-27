<?php

namespace App\Support;

use App\Models\AttivitaTrovata;
use App\Models\RichiestaTitolare;
use App\Models\Tenant;
use App\Notifications\AvvisoPrenotazioneNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use M35\HubSitebuilder\Services\SiteOwners;

/**
 * «Sei il titolare?» verificato da solo (Max 27/12/2026).
 * 1. Chi preme «Prendila» e finisce la registrazione apre una richiesta (la scheda resta pubblica e di nessuno).
 * 2. Se la scheda ha un cellulare e WhatsApp di Meta è collegato, a quel numero (quello dell'elenco, non uno scritto
 *    da chi si registra) parte un codice di 6 cifre: chi lo scrive giusto prende la scheda.
 * 3. Sempre: a Max arriva l'avviso (email e, se c'è CallMeBot, WhatsApp) con il link per «Approva» o «Rifiuta».
 */
class VerificaTitolare
{
    public const MINUTI_CODICE = 30;

    public const TENTATIVI = 5;

    /** Dopo la registrazione col sito veloce: se in sessione c'è una scheda presa, apre la richiesta. */
    public static function daSessione(Request $request, Tenant $tenant): ?RichiestaTitolare
    {
        $id = $request->session()->pull('scheda_presa');
        $scheda = $id ? AttivitaTrovata::find($id) : null;
        if (! $scheda || ! $scheda->pubblica()) {
            return null;
        }

        $r = self::apri($scheda, $tenant, $request->user()?->id);
        $request->session()->put('richiesta_titolare', $r->id);

        return $r;
    }

    public static function apri(AttivitaTrovata $scheda, Tenant $tenant, ?int $userId): RichiestaTitolare
    {
        $r = RichiestaTitolare::firstOrCreate(
            ['attivita_trovata_id' => $scheda->id, 'tenant_id' => $tenant->id, 'stato' => 'in_attesa'],
            ['user_id' => $userId],
        );

        if ($r->wasRecentlyCreated) {
            self::mandaCodice($r);
            self::avvisaMax($r);
        }

        return $r;
    }

    public static function puoCodice(RichiestaTitolare $r): bool
    {
        return WhatsApp::codiceAttivo() && WhatsApp::cellulare($r->scheda?->telefono) !== null;
    }

    public static function mandaCodice(RichiestaTitolare $r): bool
    {
        $numero = WhatsApp::cellulare($r->scheda?->telefono);
        if (! $r->aperta() || $numero === null || ! WhatsApp::codiceAttivo()) {
            return false;
        }
        if ($r->codice_inviato_at && $r->codice_inviato_at->gt(now()->subMinutes(2))) {
            return false; // al massimo uno ogni 2 minuti
        }

        $codice = (string) random_int(100000, 999999);
        if (! WhatsApp::codice($numero, $codice)) {
            return false;
        }
        $r->update(['codice_hash' => Hash::make($codice), 'codice_tentativi' => 0, 'codice_inviato_at' => now()]);

        return true;
    }

    /** true = codice giusto e scheda collegata; altrimenti il motivo da mostrare. */
    public static function controlla(RichiestaTitolare $r, string $codice): true|string
    {
        if (! $r->aperta() || ! $r->codice_hash) {
            return __('Per questa richiesta non c\'è un codice da controllare.');
        }
        if ($r->codice_inviato_at->lt(now()->subMinutes(self::MINUTI_CODICE)) || $r->codice_tentativi >= self::TENTATIVI) {
            return __('Il codice è scaduto: chiedine uno nuovo.');
        }
        if (! Hash::check(preg_replace('/\D/', '', $codice), $r->codice_hash)) {
            $r->increment('codice_tentativi');

            return __('Codice sbagliato: controlla le 6 cifre arrivate su WhatsApp.');
        }

        self::approva($r, 'codice');

        return true;
    }

    public static function approva(RichiestaTitolare $r, string $come = 'max'): void
    {
        if ($r->stato === 'approvata') {
            return;
        }
        $r->update(['stato' => 'approvata', 'come' => $come, 'deciso_at' => now(), 'codice_hash' => null]);
        $r->scheda->update(['tenant_id' => $r->tenant_id, 'stato' => 'esiste']);
        // Le altre richieste per la stessa scheda non valgono più.
        RichiestaTitolare::where('attivita_trovata_id', $r->attivita_trovata_id)->where('stato', 'in_attesa')
            ->update(['stato' => 'rifiutata', 'come' => 'altra', 'deciso_at' => now()]);

        $owners = SiteOwners::for($r->tenant);
        if ($owners->isNotEmpty()) {
            try {
                Notification::send($owners, new AvvisoPrenotazioneNotification(
                    __('La scheda di :nome ora è tua', ['nome' => $r->scheda->nome]),
                    [__('Abbiamo verificato che sei il titolare: il tuo sito ora è online e chi cerca :nome su inm35.it e piramide35.com lo trova.', ['nome' => $r->scheda->nome])],
                    __('Vai alla tua app'),
                    route('app.home', $r->tenant),
                ));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        if ($come === 'codice') {
            self::scriviAMax('✅ Scheda presa col codice WhatsApp: '.$r->scheda->nome.' ('.$r->scheda->comune.')', $r);
        }
    }

    public static function rifiuta(RichiestaTitolare $r): void
    {
        if ($r->aperta()) {
            $r->update(['stato' => 'rifiutata', 'come' => 'max', 'deciso_at' => now(), 'codice_hash' => null]);
        }
    }

    private static function avvisaMax(RichiestaTitolare $r): void
    {
        $s = $r->scheda;
        $codice = $r->codice_inviato_at ? 'Codice WhatsApp mandato al numero della scheda.' : 'Nessun codice (numero fisso o WhatsApp di Meta non collegato): chiamali al '.($s->telefono ?: 'numero che non c\'è').'.';
        self::scriviAMax('🔑 Qualcuno dice di essere il titolare di '.$s->nome.' ('.$s->comune.'). '.$codice, $r);
    }

    private static function scriviAMax(string $testo, RichiestaTitolare $r): void
    {
        $url = route('admin.titolari.show', $r);
        WhatsApp::aMax($testo."\nApprova o rifiuta: ".$url);

        $to = config('mail.leads_monitor_email');
        if ($to) {
            try {
                Notification::route('mail', $to)->notify((new AvvisoPrenotazioneNotification('[Schede] '.$testo, [
                    $testo,
                    'Attività registrata: '.$r->tenant->name.' · chi si è registrato: '.($r->user?->email ?: '—'),
                ], 'Approva o rifiuta', $url))->locale('it'));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
