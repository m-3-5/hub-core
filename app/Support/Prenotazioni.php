<?php

namespace App\Support;

use App\Models\Prenotazione;
use App\Models\PrenotazioneMessaggio;
use App\Models\ProdottoMagazzino;
use App\Models\Tenant;
use App\Notifications\AvvisoPrenotazioneNotification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * Prenotazioni dalla ricerca nel paese: il cittadino propone l'acquisto, il negozio risponde (confermo, non disponibile,
 * propongo altro) e si scrivono in chat. Ogni passo: email all'altra parte, avviso sul telefono del cittadino (piramide35)
 * e copia a Max. Le email ai negozi veri partono solo con l'interruttore acceso: prima vanno a Max.
 */
class Prenotazioni
{
    public static function emailAziende(): bool
    {
        return Impostazioni::get('prenotazioni.email_aziende') === '1';
    }

    public static function crea(Tenant $t, array $d): Prenotazione
    {
        $prodotto = isset($d['prodotto_id']) ? ProdottoMagazzino::query()->where('tenant_id', $t->id)->find($d['prodotto_id']) : null;
        $p = Prenotazione::create([
            'tenant_id' => $t->id,
            'prodotto_id' => $prodotto?->id,
            'prodotto_nome' => Str::limit($prodotto?->nome ?? trim((string) $d['prodotto']), 250, ''),
            'quantita' => max(1, min(99, (int) ($d['quantita'] ?? 1))),
            'cliente_email' => Str::lower(trim($d['email'])),
            'cliente_nome' => isset($d['nome']) ? Str::limit(trim($d['nome']), 120, '') : null,
            'cliente_rif' => $d['rif'] ?? null,
            'origine' => $d['origine'] ?? 'piramide35',
            'lingua' => in_array($d['lingua'] ?? 'it', Lingua::accettate(), true) ? ($d['lingua'] ?? 'it') : 'it',
            'stato' => 'in_attesa',
            'comune' => $d['comune'] ?? null,
        ]);
        if (filled($d['messaggio'] ?? null)) {
            self::messaggio($p, 'cliente', $d['messaggio']);
        }

        $chi = $p->cliente_nome ?: 'Un cliente';
        self::allAzienda($p, '🛒 Proposta d\'acquisto: '.$p->quantita.' × «'.Str::limit($p->prodotto_nome, 50).'»', [
            '**'.$chi.'**'.($p->comune ? ' di '.$p->comune : '').' vuole prenotare da voi:',
            '**'.$p->quantita.' × '.$p->prodotto_nome.'**',
            filled($d['messaggio'] ?? null) ? 'Messaggio: «'.Str::limit($d['messaggio'], 500).'»' : 'Nessun messaggio.',
            'Rispondete con un tocco: confermo, non disponibile, oppure proponete altro e scrivetevi in chat.',
        ], 'Rispondi alla proposta');

        return $p;
    }

    /** Il negozio risponde: confermata / non_disponibile / proposta (con testo). Confermata = si scala dal magazzino. */
    public static function rispondi(Prenotazione $p, string $stato, ?string $testo, string $chi = 'azienda'): void
    {
        $p->update(['stato' => $stato, 'risposta_at' => now()]);
        $predefinito = ['confermata' => 'Confermato: ve lo teniamo da parte.', 'non_disponibile' => 'Mi dispiace, al momento non è disponibile.', 'proposta' => 'Vi proponiamo un\'alternativa.'][$stato] ?? '';
        self::messaggio($p, $chi, filled($testo) ? $testo : $predefinito);

        if ($stato === 'confermata' && $p->prodotto && ! $p->scaricata) {
            $p->prodotto->muovi(-$p->quantita, 'Prenotazione n. '.$p->id, 'Prenotazione');
            $p->update(['scaricata' => true]);
        }

        self::alCliente($p, match ($stato) {
            'confermata' => ['✅ Prenotazione confermata', '✅ Booking confirmed', '✅ Réservation confirmée', '✅ Reserva confirmada', '✅ Reservierung bestätigt'],
            'non_disponibile' => ['❌ Non disponibile', '❌ Not available', '❌ Pas disponible', '❌ No disponible', '❌ Nicht verfügbar'],
            default => ['💬 Il negozio ti propone altro', '💬 The shop suggests something else', '💬 Le magasin vous propose autre chose', '💬 La tienda te propone otra cosa', '💬 Das Geschäft schlägt dir etwas anderes vor'],
        }, filled($testo) ? $testo : $predefinito);
    }

    public static function scrivi(Prenotazione $p, string $da, string $testo): void
    {
        self::messaggio($p, $da, $testo);
        if ($da === 'cliente') {
            self::allAzienda($p, '💬 Nuovo messaggio sulla prenotazione n. '.$p->id, [
                '«'.Str::limit($testo, 600).'»', 'Prenotazione: '.$p->quantita.' × '.$p->prodotto_nome,
            ], 'Rispondi');
        } else {
            self::alCliente($p, ['💬 '.$p->tenant->name.' ti ha scritto', '💬 '.$p->tenant->name.' wrote to you', '💬 '.$p->tenant->name.' vous a écrit', '💬 '.$p->tenant->name.' te ha escrito', '💬 '.$p->tenant->name.' hat dir geschrieben'], $testo);
        }
    }

    public static function annulla(Prenotazione $p): void
    {
        $p->update(['stato' => 'annullata']);
        self::messaggio($p, 'cliente', 'Prenotazione annullata dal cliente.');
        self::allAzienda($p, '🚫 Prenotazione n. '.$p->id.' annullata', ['Il cliente ha annullato: '.$p->quantita.' × '.$p->prodotto_nome], 'Vedi');
    }

    private static function messaggio(Prenotazione $p, string $da, string $testo): void
    {
        PrenotazioneMessaggio::create(['prenotazione_id' => $p->id, 'da' => $da, 'testo' => Str::limit(trim(strip_tags($testo)), 2000, '')]);
        $p->touch();
    }

    /** Al negozio (se l'interruttore è acceso e ha un'email) e sempre una copia a Max. */
    private static function allAzienda(Prenotazione $p, string $oggetto, array $righe, string $tasto): void
    {
        $p->loadMissing('tenant.users');
        $destinatari = CreditNotices::owners($p->tenant);
        $vero = self::emailAziende() && $destinatari->isNotEmpty();
        try {
            if ($vero) {
                Notification::send($destinatari, new AvvisoPrenotazioneNotification($oggetto, $righe, $tasto, $p->linkAzienda()));
            }
        } catch (Throwable $e) {
            Log::warning('Prenotazione: email al negozio non inviata', ['prenotazione' => $p->id, 'message' => $e->getMessage()]);
        }
        $nota = $vero ? 'Copia per Max: inviata anche a '.$p->tenant->name.'.'
            : ($destinatari->isEmpty() ? 'Per Max: '.$p->tenant->name.' non ha un\'email su inm35.it: avvisalo tu (tel. '.($p->tenant->phone ?: '—').').'
                : 'Per Max: interruttore «email ai negozi» spento, al negozio non è partito niente.');
        self::aMax('[Prenotazioni] '.$p->tenant->name.' · '.$oggetto, array_merge([$nota], $righe), $p->linkAzienda());
    }

    /** Al cliente: email nella sua lingua + avviso sul telefono (piramide35), e copia a Max. */
    private static function alCliente(Prenotazione $p, array $titoli, string $testo): void
    {
        $i = match (Lingua::perEmail($p->lingua)) { 'en' => 1, 'fr' => 2, 'es' => 3, 'de' => 4, default => 0 };
        $titolo = $titoli[$i];
        $tasto = ['Apri la chat', 'Open the chat', 'Ouvrir la discussion', 'Abrir el chat', 'Chat öffnen'][$i];
        try {
            Notification::route('mail', $p->cliente_email)->notify(new AvvisoPrenotazioneNotification(
                $titolo.' · '.$p->tenant->name, [$p->quantita.' × '.$p->prodotto_nome, '«'.Str::limit($testo, 600).'»'], $tasto, $p->linkCliente()));
        } catch (Throwable $e) {
            Log::warning('Prenotazione: email al cliente non inviata', ['prenotazione' => $p->id, 'message' => $e->getMessage()]);
        }
        self::avvisoTelefono($p, $titolo, Str::limit($testo, 140));
        self::aMax('[Prenotazioni] '.$p->tenant->name.' → cliente · '.$titoli[0], [$p->quantita.' × '.$p->prodotto_nome, '«'.Str::limit($testo, 600).'»', 'Cliente: '.$p->cliente_email], $p->linkAzienda());
    }

    private static function aMax(string $oggetto, array $righe, string $url): void
    {
        try {
            if ($max = CreditNotices::maxEmail()) {
                Notification::route('mail', $max)->notify(new AvvisoPrenotazioneNotification($oggetto, $righe, 'Apri la prenotazione', $url));
            }
        } catch (Throwable $e) {
            Log::warning('Prenotazione: copia a Max non inviata', ['message' => $e->getMessage()]);
        }
    }

    /** Avviso firmato a piramide35, che lo manda sul telefono del cittadino (se ha acceso le notifiche). */
    private static function avvisoTelefono(Prenotazione $p, string $titolo, string $testo): void
    {
        $segreto = (string) config('hub.annunci_condivisi.secret');
        if ($p->origine !== 'piramide35' || $segreto === '') {
            return;
        }
        $corpo = json_encode(['email' => $p->cliente_email, 'titolo' => $titolo, 'testo' => $testo, 'prenotazione' => $p->id, 'lingua' => $p->lingua], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ora = (string) time();
        try {
            Http::timeout(8)->withHeaders(['X-Hub-Timestamp' => $ora, 'X-Hub-Signature' => 'sha256='.hash_hmac('sha256', $ora.'.'.$corpo, $segreto)])
                ->withBody($corpo, 'application/json')->post(config('hub.annunci_condivisi.piramide_url').'/api/hub/avviso');
        } catch (Throwable $e) {
            Log::info('Prenotazione: avviso al telefono non partito', ['prenotazione' => $p->id, 'message' => $e->getMessage()]);
        }
    }
}
