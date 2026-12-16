<?php

namespace App\Support;

use App\Models\AttivitaTrovata;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Fase 2 del piano (Max 16/12/2026): «Quanto ti cercano?» per le attività non iscritte, con i numeri veri del paese
 * (config/domanda_paesi.php) e quelli dell'app (volte_trovata, cose cercate). Prepara anche il messaggio e i link pronti
 * (WhatsApp, Facebook, Instagram) che Max manda a mano, uno a uno: da qui non parte nessun messaggio.
 */
class QuantoTiCercano
{
    public static function paese(string $comune): ?array
    {
        return config('domanda_paesi.'.Str::slug($comune));
    }

    /** Il gruppo di ricerche di quell'attività nel suo paese, o null se il paese o il tipo non li conosciamo. */
    public static function domanda(AttivitaTrovata $a): ?array
    {
        $p = self::paese((string) $a->comune);
        if (! $p) {
            return null;
        }
        $voce = CatalogoGenerico::voce($a->categoria_chiave);
        foreach ([$a->categoria_chiave, $voce['macro'] ?? null, $a->tipo] as $k) {
            if (filled($k) && ($g = $p['chiavi'][$k] ?? null) && isset($p['gruppi'][$g])) {
                return $p['gruppi'][$g] + ['chiave' => $g, 'paese' => $p['nome'], 'periodo' => $p['periodo']];
            }
        }

        return null;
    }

    /** Link pubblico firmato (non si possono indovinare le altre attività cambiando il numero). */
    public static function link(AttivitaTrovata $a): string
    {
        return URL::signedRoute('quanto-ti-cercano.show', ['attivita' => $a->id]);
    }

    /** Il messaggio che Max manda: solo numeri veri, nessuna promessa. */
    public static function messaggio(AttivitaTrovata $a): string
    {
        $d = self::domanda($a);
        $righe = ['Buongiorno '.$a->nome.'! Sono Max di M 3.5, siamo di Senise.'];
        if ($d) {
            $righe[] = 'Nella zona di '.$d['paese'].' su Google ci sono '.number_format($d['frasi'], 0, ',', '.').' modi diversi di cercare '.$d['bisogno'].', ognuno almeno 10 volte al mese.';
        }
        if ($a->volte_trovata > 0) {
            $righe[] = 'Nella nostra app Piramide35 vi hanno già trovato '.$a->volte_trovata.' '.($a->volte_trovata === 1 ? 'volta' : 'volte').'.';
        }
        $righe[] = 'Qui i numeri della vostra attività: '.self::link($a);
        $righe[] = 'Con inm35.it vi fate trovare da chi cerca in paese: il sito lo fate da soli con 1 €, oppure ve lo facciamo noi con 50 € + IVA. Vi interessa?';

        return implode("\n\n", $righe);
    }

    /** Il numero per WhatsApp (solo cellulari italiani: i fissi non hanno WhatsApp), o null. */
    public static function cellulare(?string $telefono): ?string
    {
        $n = preg_replace('/\D+/', '', (string) $telefono);
        $n = str_starts_with($n, '0039') ? substr($n, 4) : (str_starts_with($n, '39') && strlen($n) >= 11 ? substr($n, 2) : $n);

        return preg_match('/^3\d{8,9}$/', $n) ? '39'.$n : null;
    }

    /**
     * I tasti pronti per Max: WhatsApp col testo già scritto (solo cellulari), chiamata per i fissi, ricerca su Facebook e Instagram
     * (o la loro pagina se la mappa la conosce).
     *
     * @return array<int, array{0: string, 1: string}> [etichetta, link]
     */
    public static function tasti(AttivitaTrovata $a): array
    {
        $testo = self::messaggio($a);
        $chi = $a->nome.' '.$a->comune;
        $social = collect((array) $a->social);
        $tasti = [];
        if ($cell = self::cellulare($a->telefono)) {
            $tasti[] = ['💬 WhatsApp', 'https://wa.me/'.$cell.'?text='.rawurlencode($testo)];
        } elseif (filled($a->telefono)) {
            $tasti[] = ['📞 Chiama', 'tel:'.preg_replace('/[^\d+]/', '', (string) $a->telefono)];
        }
        $tasti[] = ['📘 Facebook', $social->first(fn ($s) => str_contains((string) $s, 'facebook.com')) ?: 'https://www.facebook.com/search/top?q='.rawurlencode($chi)];
        $tasti[] = ['📸 Instagram', $social->first(fn ($s) => str_contains((string) $s, 'instagram.com')) ?: 'https://www.instagram.com/explore/search/keyword/?q='.rawurlencode($chi)];

        return $tasti;
    }
}
