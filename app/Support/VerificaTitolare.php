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

    /**
     * Al tocco di «Sei il titolare?» (anche senza essere registrati): la richiesta si salva subito con la scheda e il tasto.
     * Due tocchi dalla stessa persona (stessa sessione, stessa scheda) restano una sola richiesta.
     *
     * @return array{0: RichiestaTitolare, 1: bool} la richiesta e se è nuova
     */
    public static function alTocco(Request $request, AttivitaTrovata $scheda, string $vuole, ?int $userId): array
    {
        $prima = RichiestaTitolare::find($request->session()->get('richiesta_anonima'));
        $nuova = ! ($prima && $prima->attivita_trovata_id === $scheda->id && ! $prima->registrata() && $prima->aperta());
        $r = $nuova ? RichiestaTitolare::create(['attivita_trovata_id' => $scheda->id, 'user_id' => $userId, 'stato' => 'in_attesa']) : $prima;
        $r->update(['vuole' => implode(',', array_unique([...$r->tasti(), $vuole])), 'user_id' => $r->user_id ?? $userId]);
        $request->session()->put('richiesta_anonima', $r->id);

        return [$r, $nuova];
    }

    /** Dopo la registrazione col sito veloce: se in sessione c'è una scheda presa, apre la richiesta. */
    public static function daSessione(Request $request, Tenant $tenant): ?RichiestaTitolare
    {
        $id = $request->session()->pull('scheda_presa');
        $scheda = $id ? AttivitaTrovata::find($id) : null;
        $anonima = $request->session()->pull('richiesta_anonima');
        if (! $scheda || ! $scheda->pubblica()) {
            return null;
        }

        $r = self::apri($scheda, $tenant, $request->user()?->id, $anonima ? (int) $anonima : null);
        $request->session()->put('richiesta_titolare', $r->id);

        return $r;
    }

    /** $anonima: la richiesta salvata al tocco, che ora diventa di questa attività (così Max vede un'unica riga). */
    public static function apri(AttivitaTrovata $scheda, Tenant $tenant, ?int $userId, ?int $anonima = null): RichiestaTitolare
    {
        $tocco = $anonima ? RichiestaTitolare::find($anonima) : null;
        $tocco = $tocco && $tocco->attivita_trovata_id === $scheda->id && ! $tocco->registrata() && $tocco->aperta() ? $tocco : null;

        $r = RichiestaTitolare::where(['attivita_trovata_id' => $scheda->id, 'tenant_id' => $tenant->id, 'stato' => 'in_attesa'])->first();
        if ($r) {
            if ($tocco) {
                $r->update(['vuole' => implode(',', array_unique([...$r->tasti(), ...$tocco->tasti()]))]);
                $tocco->delete();
            }

            return $r;
        }

        if ($tocco) {
            $tocco->update(['tenant_id' => $tenant->id, 'user_id' => $userId ?? $tocco->user_id]);
            $r = $tocco;
        } else {
            $r = RichiestaTitolare::create(['attivita_trovata_id' => $scheda->id, 'tenant_id' => $tenant->id, 'user_id' => $userId, 'stato' => 'in_attesa']);
        }
        self::mandaCodice($r);
        self::avvisaMax($r);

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
        if ($r->stato === 'approvata' || ! $r->registrata()) {
            return; // senza registrazione non c'è a chi dare la scheda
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

    /**
     * Le righe «chi è» dell'email a Max (solo email, mai su WhatsApp).
     *
     * @return list<string>
     */
    public static function chi(RichiestaTitolare $r): array
    {
        return [
            'Quando: '.$r->created_at->timezone('Europe/Rome')->format('d/m/Y H:i'),
            'Scheda: '.$r->scheda->nome.' ('.$r->scheda->comune.')'.($r->scheda->telefono ? ' · tel. della scheda '.$r->scheda->telefono : ''),
            'Tasti premuti: '.(implode(', ', $r->tasti()) ?: 'sito'),
            $r->registrata()
                ? 'Attività registrata: '.$r->tenant->name.' · email: '.($r->user?->email ?: '—')
                : ($r->user ? 'Non ha ancora finito la registrazione del sito · account: '.$r->user->email : 'ANONIMO: non è registrato e non ha ancora lasciato email o telefono. Se finisce la registrazione ti arriva un\'altra email con i suoi dati.'),
        ];
    }

    /** Al tocco: email a Max con tutto quello che si sa (anche «anonimo»). */
    public static function avvisaMaxTocco(RichiestaTitolare $r): void
    {
        $to = config('mail.leads_monitor_email');
        if (! $to) {
            return;
        }
        try {
            Notification::route('mail', $to)->notify((new AvvisoPrenotazioneNotification(
                '[Schede] Qualcuno ha premuto «Sei il titolare?»: '.$r->scheda->nome,
                [...self::chi($r), 'La richiesta è salvata: la vedi in «Sei il titolare?» e in Attività trovate. Finché non approvi, nessuno prende la scheda.'],
                'Apri la richiesta',
                route('admin.titolari.show', $r),
            ))->locale('it'));
        } catch (\Throwable $e) {
            report($e);
        }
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
                    ...self::chi($r),
                ], 'Approva o rifiuta', $url))->locale('it'));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
