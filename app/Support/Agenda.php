<?php

namespace App\Support;

use App\Models\Appuntamento;
use App\Notifications\AvvisoPrenotazioneNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Agenda di M 3.5: orari liberi (config/agenda.php), richiesta del cliente, conferma o rifiuto di Max,
 * email a Max e al cliente (nella sua lingua) e il calendario .ics per Google Calendar, iPhone e Outlook.
 */
class Agenda
{
    /** Giorni con almeno un'ora libera: [['giorno' => Carbon, 'ore' => [Carbon, …]], …] (ora di Roma). */
    public static function liberi(): array
    {
        $fuso = config('agenda.fuso');
        $oggi = now($fuso)->startOfDay();
        $occupate = self::occupate($oggi, $oggi->copy()->addDays(config('agenda.giorni_avanti') + 1));
        $giorni = [];
        for ($i = 0; $i <= config('agenda.giorni_avanti'); $i++) {
            $giorno = $oggi->copy()->addDays($i);
            $ore = array_values(array_filter(self::oreDelGiorno($giorno), fn (Carbon $o) => self::prenotabile($o) && ! isset($occupate[$o->copy()->utc()->format('Y-m-d H:i')])));
            if ($ore) {
                $giorni[] = ['giorno' => $giorno, 'ore' => $ore];
            }
        }

        return $giorni;
    }

    /** L'ora scelta è una di quelle dell'agenda, nel futuro (con il preavviso) e non presa da altri. */
    public static function libera(Carbon $inizio): bool
    {
        $inizio = $inizio->copy()->timezone(config('agenda.fuso'));
        $valida = collect(self::oreDelGiorno($inizio->copy()->startOfDay()))->contains(fn (Carbon $o) => $o->equalTo($inizio));

        return $valida && self::prenotabile($inizio)
            && ! Appuntamento::occupa()->where('inizio', $inizio->copy()->utc())->exists();
    }

    /** Il cliente chiede l'appuntamento: resta «da confermare» e quell'ora non la può prendere nessun altro. */
    public static function chiedi(Carbon $inizio, array $d, string $lingua): Appuntamento
    {
        $email = Str::lower(trim($d['email']));
        if (Appuntamento::where('email', $email)->where('stato', 'richiesta')->count() >= config('agenda.richieste_aperte_per_email')) {
            throw new RuntimeException('troppe');
        }

        $a = DB::transaction(function () use ($inizio, $d, $email, $lingua) {
            if (! self::libera($inizio)) {
                throw new RuntimeException('occupata');
            }

            return Appuntamento::create([
                'inizio' => $inizio->copy()->utc(),
                'fine' => $inizio->copy()->addMinutes(config('agenda.durata_minuti'))->utc(),
                'stato' => 'richiesta',
                'nome' => Str::limit(trim($d['nome']), 120, ''),
                'email' => $email,
                'telefono' => filled($d['telefono'] ?? null) ? Str::limit(trim($d['telefono']), 40, '') : null,
                'attivita' => filled($d['attivita'] ?? null) ? Str::limit(trim($d['attivita']), 160, '') : null,
                'messaggio' => filled($d['messaggio'] ?? null) ? Str::limit(trim(strip_tags($d['messaggio'])), 2000, '') : null,
                'lingua' => Lingua::valida($lingua) ?? 'it',
            ]);
        });

        self::aMax($a, '📅 Richiesta di appuntamento: '.self::quando($a, 'it').' · '.$a->nome, array_filter([
            '**'.$a->nome.'**'.($a->attivita ? ' ('.$a->attivita.')' : '').' chiede un appuntamento:',
            '**'.self::quando($a, 'it').'**',
            'Email: '.$a->email.($a->telefono ? ' · Tel. '.$a->telefono : ''),
            $a->messaggio ? 'Messaggio: «'.Str::limit($a->messaggio, 600).'»' : null,
            'Lingua del cliente: '.strtoupper($a->lingua).'. Conferma o rifiuta con un tocco: il cliente riceve l\'email.',
        ]), 'Conferma o rifiuta');
        self::alCliente($a, 'ricevuta');

        return $a;
    }

    /** Max risponde: confermato (con il tasto «Aggiungi al calendario» per il cliente) o rifiutato. */
    public static function rispondi(Appuntamento $a, string $stato, ?string $testo): void
    {
        $a->update(['stato' => $stato, 'risposta' => filled($testo) ? Str::limit(trim(strip_tags($testo)), 2000, '') : null, 'risposta_at' => now()]);
        self::alCliente($a, $stato);
    }

    /** Il calendario di Max: confermati e richieste da confermare, da 30 giorni fa in poi. */
    public static function ics(): string
    {
        $righe = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//M 3.5 S.R.L.//Agenda inm35.it//IT', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'X-WR-CALNAME:Agenda inm35.it', 'X-WR-TIMEZONE:'.config('agenda.fuso'), 'REFRESH-INTERVAL;VALUE=DURATION:PT1H'];
        $tutti = Appuntamento::occupa()->where('inizio', '>=', now()->subDays(30))->orderBy('inizio')->get();
        foreach ($tutti as $a) {
            $confermato = $a->stato === 'confermato';
            $righe = array_merge($righe, [
                'BEGIN:VEVENT',
                'UID:appuntamento-'.$a->id.'@inm35.it',
                'DTSTAMP:'.$a->updated_at->copy()->utc()->format('Ymd\THis\Z'),
                'DTSTART:'.$a->inizio->copy()->utc()->format('Ymd\THis\Z'),
                'DTEND:'.$a->fine->copy()->utc()->format('Ymd\THis\Z'),
                'SUMMARY:'.self::testoIcs(($confermato ? '' : '(da confermare) ').$a->nome.($a->attivita ? ' · '.$a->attivita : '')),
                'DESCRIPTION:'.self::testoIcs(implode("\n", array_filter(['Email: '.$a->email, $a->telefono ? 'Tel. '.$a->telefono : null, $a->messaggio, $a->linkMax()]))),
                'STATUS:'.($confermato ? 'CONFIRMED' : 'TENTATIVE'),
                'END:VEVENT',
            ]);
        }
        $righe[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(fn ($r) => self::piega($r), $righe))."\r\n";
    }

    /** Data e ora nella lingua del cliente, es. «lunedì 21 dicembre, 17:00». */
    public static function quando(Appuntamento $a, string $lingua): string
    {
        return $a->inizioRoma()->locale($lingua)->isoFormat('dddd D MMMM, HH:mm');
    }

    /** @return list<Carbon> le ore di inizio di quel giorno (vuoto se è un giorno chiuso) */
    private static function oreDelGiorno(Carbon $giorno): array
    {
        if (! in_array($giorno->dayOfWeekIso, config('agenda.giorni'), true) || self::festa($giorno)) {
            return [];
        }
        [$h1, $m1] = array_map('intval', explode(':', config('agenda.dalle')));
        [$h2, $m2] = array_map('intval', explode(':', config('agenda.alle')));
        $ora = $giorno->copy()->setTime($h1, $m1);
        $fine = $giorno->copy()->setTime($h2, $m2);
        $durata = max(15, config('agenda.durata_minuti'));
        $ore = [];
        while ($ora->copy()->addMinutes($durata)->lessThanOrEqualTo($fine)) {
            $ore[] = $ora->copy();
            $ora->addMinutes($durata);
        }

        return $ore;
    }

    /** Festa nazionale (Natale, Capodanno, Pasquetta...): niente appuntamenti. */
    public static function festa(Carbon $giorno): bool
    {
        if (in_array($giorno->format('m-d'), (array) config('agenda.feste', []), true)) {
            return true;
        }
        if (! config('agenda.pasquetta', true)) {
            return false;
        }
        // Pasqua (calendario gregoriano, metodo di Meeus) + 1 giorno = Pasquetta
        $y = $giorno->year;
        $a = $y % 19; $b = intdiv($y, 100); $c = $y % 100; $d = intdiv($b, 4); $e = $b % 4; $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30; $i = intdiv($c, 4); $k = $c % 4; $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7; $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $mese = intdiv($h + $l - 7 * $m + 114, 31); $giornoPasqua = (($h + $l - 7 * $m + 114) % 31) + 1;

        return $giorno->format('Y-m-d') === Carbon::create($y, $mese, $giornoPasqua)->addDay()->format('Y-m-d');
    }

    private static function prenotabile(Carbon $inizio): bool
    {
        return $inizio->greaterThanOrEqualTo(now()->addHours(config('agenda.preavviso_ore')))
            && $inizio->lessThanOrEqualTo(now(config('agenda.fuso'))->startOfDay()->addDays(config('agenda.giorni_avanti') + 1));
    }

    /** @return array<string, true> ore già prese (chiave: inizio in UTC «Y-m-d H:i») */
    private static function occupate(Carbon $da, Carbon $a): array
    {
        return Appuntamento::occupa()->whereBetween('inizio', [$da->copy()->utc(), $a->copy()->utc()])->pluck('inizio')
            ->mapWithKeys(fn ($i) => [$i->copy()->utc()->format('Y-m-d H:i') => true])->all();
    }

    private static function alCliente(Appuntamento $a, string $cosa): void
    {
        $l = Lingua::perEmail($a->lingua) ?? 'it';
        $quando = self::quando($a, $l);
        $t = [
            'ricevuta' => [
                'it' => ['📅 Richiesta ricevuta · M 3.5', 'Abbiamo ricevuto la tua richiesta per **'.$quando.'**.', 'Ti scriviamo appena la confermiamo.', 'Vai su inm35.it'],
                'en' => ['📅 Request received · M 3.5', 'We have received your request for **'.$quando.'**.', 'We will write to you as soon as we confirm it.', 'Go to inm35.it'],
                'fr' => ['📅 Demande reçue · M 3.5', 'Nous avons bien reçu votre demande pour **'.$quando.'**.', 'Nous vous écrivons dès que nous la confirmons.', 'Aller sur inm35.it'],
                'es' => ['📅 Solicitud recibida · M 3.5', 'Hemos recibido tu solicitud para el **'.$quando.'**.', 'Te escribimos en cuanto la confirmemos.', 'Ir a inm35.it'],
                'de' => ['📅 Anfrage erhalten · M 3.5', 'Wir haben deine Anfrage für **'.$quando.'** erhalten.', 'Wir schreiben dir, sobald wir sie bestätigen.', 'Zu inm35.it'],
            ],
            'confermato' => [
                'it' => ['✅ Appuntamento confermato · M 3.5', 'Ti aspettiamo **'.$quando.'**.', 'Aggiungilo al tuo calendario con il tasto qui sotto.', 'Aggiungi al calendario'],
                'en' => ['✅ Appointment confirmed · M 3.5', 'See you on **'.$quando.'**.', 'Add it to your calendar with the button below.', 'Add to calendar'],
                'fr' => ['✅ Rendez-vous confirmé · M 3.5', 'Nous vous attendons **'.$quando.'**.', 'Ajoutez-le à votre agenda avec le bouton ci-dessous.', 'Ajouter à l\'agenda'],
                'es' => ['✅ Cita confirmada · M 3.5', 'Te esperamos el **'.$quando.'**.', 'Añádela a tu calendario con el botón de abajo.', 'Añadir al calendario'],
                'de' => ['✅ Termin bestätigt · M 3.5', 'Wir erwarten dich am **'.$quando.'**.', 'Füge ihn mit der Taste unten zu deinem Kalender hinzu.', 'Zum Kalender hinzufügen'],
            ],
            'rifiutato' => [
                'it' => ['❌ Appuntamento non disponibile · M 3.5', 'Ci dispiace: **'.$quando.'** non siamo disponibili.', 'Scegli un altro orario.', 'Scegli un altro orario'],
                'en' => ['❌ Appointment not available · M 3.5', 'Sorry: we are not available on **'.$quando.'**.', 'Please choose another time.', 'Choose another time'],
                'fr' => ['❌ Rendez-vous non disponible · M 3.5', 'Désolés : nous ne sommes pas disponibles **'.$quando.'**.', 'Choisissez un autre horaire.', 'Choisir un autre horaire'],
                'es' => ['❌ Cita no disponible · M 3.5', 'Lo sentimos: el **'.$quando.'** no estamos disponibles.', 'Elige otra hora.', 'Elegir otra hora'],
                'de' => ['❌ Termin nicht verfügbar · M 3.5', 'Leider sind wir am **'.$quando.'** nicht verfügbar.', 'Bitte wähle eine andere Uhrzeit.', 'Andere Uhrzeit wählen'],
            ],
        ][$cosa][$l];
        $url = match ($cosa) {
            'confermato' => $a->linkGoogle('M 3.5 · inm35.it'),
            'rifiutato' => route('appuntamento.show', ['lingua' => $l]),
            default => route('welcome', ['lingua' => $l]),
        };
        $righe = array_filter([$t[1], $a->risposta ? '«'.Str::limit($a->risposta, 600).'»' : null, $t[2]]);
        try {
            Notification::route('mail', $a->email)->notify(new AvvisoPrenotazioneNotification($t[0], array_values($righe), $t[3], $url));
        } catch (Throwable $e) {
            Log::warning('Agenda: email al cliente non inviata', ['appuntamento' => $a->id, 'message' => $e->getMessage()]);
        }
    }

    private static function aMax(Appuntamento $a, string $oggetto, array $righe, string $tasto): void
    {
        try {
            if ($max = CreditNotices::maxEmail()) {
                Notification::route('mail', $max)->notify(new AvvisoPrenotazioneNotification($oggetto, array_values($righe), $tasto, $a->linkMax()));
            }
        } catch (Throwable $e) {
            Log::warning('Agenda: email a Max non inviata', ['appuntamento' => $a->id, 'message' => $e->getMessage()]);
        }
    }

    private static function testoIcs(string $s): string
    {
        return str_replace(["\\", ';', ',', "\r\n", "\n"], ['\\\\', '\\;', '\\,', '\\n', '\\n'], $s);
    }

    /** Le righe del file .ics non superano 75 byte (regola del formato). */
    private static function piega(string $riga): string
    {
        $out = '';
        while (strlen($riga) > 75) {
            $taglio = 75;
            while ($taglio > 1 && (ord($riga[$taglio]) & 0xC0) === 0x80) {
                $taglio--;
            }
            $out .= substr($riga, 0, $taglio)."\r\n ";
            $riga = substr($riga, $taglio);
        }

        return $out.$riga;
    }
}
