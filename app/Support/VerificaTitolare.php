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
     * Al tasto «Sei il titolare?»: chi preme lascia nome, cellulare e il permesso di essere contattato (Max 27/12/2026).
     * Più tocchi della stessa persona sulla stessa scheda = una richiesta e un solo avviso a Max.
     *
     * @param  array{nome: string, telefono: string}  $dati
     * @return array{0: RichiestaTitolare, 1: bool} la richiesta e se è nuova
     */
    public static function alTocco(Request $request, AttivitaTrovata $scheda, string $vuole, array $dati, ?int $userId): array
    {
        $prima = RichiestaTitolare::find($request->session()->get('richiesta_tocco'));
        $nuova = ! ($prima && $prima->attivita_trovata_id === $scheda->id && ! $prima->registrata() && $prima->aperta());
        $r = $nuova ? new RichiestaTitolare(['attivita_trovata_id' => $scheda->id, 'stato' => 'in_attesa']) : $prima;
        $r->fill([
            'nome' => $dati['nome'], 'telefono' => $dati['telefono'], 'consenso_at' => now(),
            'user_id' => $r->user_id ?? $userId, 'vuole' => implode(',', array_values(array_unique([...$r->tasti(), $vuole]))),
            'campagna' => $r->campagna ?? Campagne::attuale($request),
        ])->save();
        $request->session()->put('richiesta_tocco', $r->id);
        if ($nuova) {
            Misure::segna('scheda_chiesta');
        }

        return [$r, $nuova];
    }

    /** Dopo la registrazione col sito veloce: se in sessione c'è una scheda presa, apre la richiesta (con i tasti premuti). */
    public static function daSessione(Request $request, Tenant $tenant): ?RichiestaTitolare
    {
        $id = $request->session()->pull('scheda_presa');
        $vuole = (array) $request->session()->pull('scheda_vuole', []);
        $tocco = $request->session()->pull('richiesta_tocco');
        $scheda = $id ? AttivitaTrovata::find($id) : null;
        if (! $scheda || ! $scheda->pubblica()) {
            return null;
        }

        $r = self::apri($scheda, $tenant, $request->user()?->id, $vuole, $tocco ? (int) $tocco : null);
        $request->session()->put('richiesta_titolare', $r->id);

        return $r;
    }

    /**
     * Una richiesta per (scheda, attività): niente doppioni, niente email ripetute a Max.
     * $tocco: la richiesta lasciata col tasto (nome e cellulare), che ora diventa di questa attività: per Max resta una riga sola.
     *
     * @param  list<string>  $vuole  i tasti premuti (sito, promo, prodotti…)
     */
    public static function apri(AttivitaTrovata $scheda, Tenant $tenant, ?int $userId, array $vuole = [], ?int $tocco = null): RichiestaTitolare
    {
        $t = $tocco ? RichiestaTitolare::find($tocco) : null;
        $t = $t && $t->attivita_trovata_id === $scheda->id && ! $t->registrata() && $t->aperta() ? $t : null;

        $r = RichiestaTitolare::where(['attivita_trovata_id' => $scheda->id, 'tenant_id' => $tenant->id, 'stato' => 'in_attesa'])->first();
        $nuova = false;
        if (! $r && $t) {
            $t->update(['tenant_id' => $tenant->id, 'user_id' => $userId ?? $t->user_id]);
            [$r, $t, $nuova] = [$t, null, true];
        } elseif (! $r) {
            $r = RichiestaTitolare::create(['attivita_trovata_id' => $scheda->id, 'tenant_id' => $tenant->id, 'user_id' => $userId, 'stato' => 'in_attesa']);
            $nuova = true;
        }
        $tasti = array_values(array_unique([...$r->tasti(), ...($t?->tasti() ?? []), ...$vuole]));
        $r->update(array_filter(['vuole' => implode(',', $tasti) ?: null, 'nome' => $r->nome ?? $t?->nome, 'telefono' => $r->telefono ?? $t?->telefono, 'consenso_at' => $r->consenso_at ?? $t?->consenso_at]));
        $t?->delete();

        if ($nuova) {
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
            $r->update(['stato' => 'rifiutata', 'come' => 'max', 'deciso_at' => now(), 'codice_hash' => null, 'nome' => null, 'telefono' => null]); // privacy: rifiutata = dati di chi ha chiesto cancellati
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
            ...($r->nome ? ['Chi: '.$r->nome.' · cellulare '.$r->telefono.' · ti autorizza a chiamarlo o scrivergli (anche su WhatsApp) dal '.$r->consenso_at?->timezone('Europe/Rome')->format('d/m/Y H:i')] : []),
            $r->registrata()
                ? 'Attività registrata: '.$r->tenant->name.' · email: '.($r->user?->email ?: '—')
                : 'Sito non ancora creato: se finisce la registrazione ti arriva un\'altra email.',
        ];
    }

    /** Al tasto: avviso a Max (email con chi è; su WhatsApp con CallMeBot solo scheda e link). */
    public static function avvisaMaxTocco(RichiestaTitolare $r): void
    {
        $s = $r->scheda;
        WhatsApp::aMax('🔑 Richiesta «Sei il titolare?» per '.$s->nome.' ('.$s->comune.').'."\nApri: ".route('admin.titolari.show', $r));
        $to = config('mail.leads_monitor_email');
        if (! $to) {
            return;
        }
        try {
            Notification::route('mail', $to)->notify((new AvvisoPrenotazioneNotification(
                '[Schede] '.$r->nome.' chiede la scheda di '.$s->nome,
                self::chi($r), 'Apri la richiesta', route('admin.titolari.show', $r),
            ))->locale('it'));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Il messaggio WhatsApp che chi chiede manda a Max col suo telefono. */
    public static function linkWhatsAppMax(RichiestaTitolare $r): ?string
    {
        $max = preg_replace('/\D/', '', (string) config('landing.whatsapp'));
        if ($max === '') {
            return null;
        }
        $testo = __('Ciao, sono :nome (:tel). Sono il titolare di :scheda a :comune e vorrei la scheda: :url. Vi autorizzo a chiamarmi o scrivermi.', [
            'nome' => $r->nome, 'tel' => $r->telefono, 'scheda' => $r->scheda->nome, 'comune' => $r->scheda->comune, 'url' => $r->scheda->urlPubblico(),
        ]);

        return 'https://wa.me/'.$max.'?text='.rawurlencode($testo);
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
