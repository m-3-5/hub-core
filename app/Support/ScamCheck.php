<?php

namespace App\Support;

/**
 * Avvisi automatici nella chat tra chi compra e chi vende: cerca le frasi tipiche delle truffe.
 * Non blocca nulla: il messaggio parte, chi lo riceve vede un riquadro giallo e la chat diventa «sospetta» per Max.
 */
class ScamCheck
{
    /** Siti nostri o noti: i loro link non fanno scattare l'avviso. */
    private const SAFE_DOMAINS = ['inm35.it', 'piramide35.com', 'beautyofimage.com', 'stripe.com', 'google.com', 'maps.app.goo.gl', 'wa.me', 'whatsapp.com', 'facebook.com', 'instagram.com', 'youtube.com', 'youtu.be'];

    private const SHORTENERS = ['bit.ly', 'tinyurl.com', 't.ly', 'is.gd', 'cutt.ly', 'rb.gy', 'shorturl.at', 'ow.ly', 'tiny.cc', 'rebrand.ly', 'goo.su', 't.co', 's.id'];

    private const PATTERNS = [
        // Pagare fuori dall'app o fuori dagli accordi
        'fuori' => '/\b(pag(a|o|are|ami|hiamo)|soldi|pagamento)\b[^.!?\n]{0,30}\b(fuori|al\s+di\s+fuori|senza\s+passare)\b|\bfuori\s+(dall\'?\s*app|da\s+inm35|dalla\s+piattaforma|dal\s+sito)\b|\bpay\s+outside\b|\bpayer\s+en\s+dehors\b/iu',
        // Ricariche, carte regalo, trasferimenti anonimi, criptovalute
        'ricarica' => '/\b(post[\s-]?pay|ricaric\w*|western\s*union|money\s*gram|paysafe\w*|gift\s*card|carta\s+regalo|buono\s+amazon|bitcoin|btc|usdt|cripto\w*|crypto\w*|binance|recharge)\b/iu',
        // Codici di verifica, OTP, PIN, CVV
        'codice' => '/\b(otp|cvv|cvc|pin\s+della\s+carta)\b|\bcodic[ei]\b[^.!?\n]{0,25}\b(sms|verifica|conferma|arriva\w*|ricevut\w*|whatsapp|banca|accesso)\b|\b(dammi|mandami|inviami|dimmi|girami)\s+(il|i)\s+codic[ei]\b|\b(verification|confirmation)\s+code\b|\bcode\s+(de\s+)?(vérification|confirmation|sms)\b/iu',
        // Dati della carta o dei documenti
        'dati' => '/\bnumero\s+(della|di)\s+(tua\s+)?carta\b|\b(foto|copia)\s+(del|della|di)\s+(tuo\s+|tua\s+)?(documento|carta\s+d\'identit\w*|patente|carta\s+di\s+credito)\b|\b(?:\d[ -]?){15,18}\d\b/iu',
        // Anticipi per spedizioni o corrieri «che pagano loro»
        'anticipo' => '/\b(il\s+)?corriere\b[^.!?\n]{0,30}\b(paga|pagher\w*|ritira\s+i\s+soldi)\b|\b(spese\s+di\s+)?sdoganament\w*\b|\b(anticip\w*|caparr\w*)\b[^.!?\n]{0,30}\b(spedizion\w*|corriere)\b/iu',
    ];

    /**
     * @return list<string> chiavi degli avvisi trovati (fuori, ricarica, codice, dati, anticipo, link)
     */
    public static function scan(string $text): array
    {
        $found = [];
        foreach (self::PATTERNS as $key => $pattern) {
            if (preg_match($pattern, $text)) {
                $found[] = $key;
            }
        }
        if (self::hasStrangeLink($text)) {
            $found[] = 'link';
        }

        return $found;
    }

    public static function hasStrangeLink(string $text): bool
    {
        if (! preg_match_all('~\b(?:https?://|www\.)([^\s/?#<>"\']+)|\b([a-z0-9-]+(?:\.[a-z0-9-]+)*\.(?:ly|gl|gd|xyz|top|icu|click|link|live|shop|online|site|buzz|cfd|sbs|rest))\b~iu', $text, $m, PREG_SET_ORDER)) {
            return false;
        }
        foreach ($m as $match) {
            $host = strtolower(trim(($match[1] ?? '') ?: ($match[2] ?? ''), '.'));
            $host = preg_replace('/^www\./', '', $host);
            if ($host === '') {
                continue;
            }
            if (in_array($host, self::SHORTENERS, true) || filter_var($host, FILTER_VALIDATE_IP)) {
                return true;
            }
            $safe = collect(self::SAFE_DOMAINS)->contains(fn ($d) => $host === $d || str_ends_with($host, '.'.$d));
            if ($safe) {
                continue;
            }
            // Domini che imitano pagamenti, corrieri, banche o siti di annunci
            if (preg_match('/(pag(a|amento)|paypal|pay-|-pay|poste|corriere|dhl|sda|brt|gls|bartolini|ups|fedex|subito|verific|login|sicur|secure|conferm|rimbors|banca|bank|wallet)/i', $host)) {
                return true;
            }
            if (preg_match('/\.(xyz|top|icu|click|link|live|buzz|cfd|sbs|rest|gq|tk|ml|cf)$/i', $host)) {
                return true;
            }
        }

        return false;
    }

    /** Testo breve per chi legge il messaggio (riquadro giallo). */
    public static function label(string $key): string
    {
        return match ($key) {
            'fuori' => __('Ti chiede di pagare fuori dagli accordi. Non farlo.'),
            'ricarica' => __('Parla di ricariche, carte regalo o criptovalute: sono i pagamenti preferiti dai truffatori.'),
            'codice' => __('Ti chiede un codice. Non dare mai codici SMS, OTP o PIN a nessuno.'),
            'dati' => __('Chiede dati della carta o dei documenti. Non mandarli in chat.'),
            'anticipo' => __('Parla di anticipi per corrieri o spedizioni: è un trucco frequente.'),
            'link' => __('C\'è un link strano. Non aprirlo e non inserire lì i tuoi dati.'),
            default => __('Messaggio sospetto: fai attenzione.'),
        };
    }

    /** Nome breve per Max. */
    public static function shortName(string $key): string
    {
        return match ($key) {
            'fuori' => __('Pagare fuori'),
            'ricarica' => __('Ricariche / cripto'),
            'codice' => __('Codici'),
            'dati' => __('Dati carta o documenti'),
            'anticipo' => __('Anticipo corriere'),
            'link' => __('Link strano'),
            default => $key,
        };
    }
}
