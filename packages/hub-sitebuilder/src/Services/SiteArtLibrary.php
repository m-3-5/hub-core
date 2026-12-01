<?php

namespace M35\HubSitebuilder\Services;

use App\Models\Tenant;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Figure pronte per la parte in alto dei siti, una cartella per settore: resources/site-art/{settore}/.
 * Nessuna chiamata all'IA: il settore si capisce dalle parole del sito e i colori diventano quelli del cliente.
 * Per aggiungerne basta mettere un file (svg, webp, png, jpg) nella cartella del settore.
 * Negli SVG i colori segnaposto #c00001…#c00005 sono: principale, scuro, chiaro, sfondo, accento.
 */
class SiteArtLibrary
{
    /** settore => [etichetta, stile della pagina, parole (inizio parola) che lo riconoscono]. */
    public const SECTORS = [
        'autoscuola' => ['Autoscuola', 'amichevole', 'autoscuol, scuola guida, patent, foglio rosa, guida sicura'],
        'auto' => ['Auto e officina', 'moderno', 'auto, officin, meccanic, carrozz, gommist, pneumatic, autolavagg, motor, ricambi, elettrauto, noleggio, concessionari'],
        'capelli' => ['Parrucchieri', 'elegante', 'parrucch, capell, barb, taglio, piega, acconciatur, hair, colore, meches, shatush, salone'],
        'bellezza' => ['Estetica', 'elegante', 'estetic, bellezza, beauty, unghie, nails, massagg, spa, trucco, makeup, ceretta, viso, benessere, epilazion'],
        'ristorazione' => ['Ristoranti e pizzerie', 'amichevole', 'ristorant, pizz, trattor, osteri, agriturism, cucina, menu, catering, gastronom, rosticcer, paninotec, braceri'],
        'bar' => ['Bar e pasticcerie', 'amichevole', 'bar, caff, pasticc, gelat, cornett, colazion, aperitiv, panett, forno, torte, dolci'],
        'dentista' => ['Dentisti', 'moderno', 'dentist, dental, odontoiatr, denti, ortodon, impiantolog, sorriso'],
        'salute' => ['Salute', 'moderno', 'medic, salute, farmac, fisioterap, osteopat, psicolog, nutrizion, ottic, infermier, ambulator, visite, terapi'],
        'impianti' => ['Impianti e domotica', 'tech', 'impiant, elettric, idraulic, videocitof, citofon, domotic, caldai, climatizz, condizionator, fotovolta, antifurt, allarm, videosorveglian, antenn, termoidraul'],
        'edilizia' => ['Edilizia', 'classico', 'edil, costruzion, ristruttur, murator, pittur, imbianch, cartongess, piastrell, infissi, serrament, falegnam, fabbro, marmi, pavimen, cantier'],
        'negozio' => ['Negozi', 'moderno', 'negozi, abbigliament, calzatur, boutique, moda, gioiell, profumer, regali, ferrament, arredament, mobili, fior, tabacch, supermercat, alimentar, vestit, sartori'],
        'ufficio' => ['Studi e pratiche', 'classico', 'pratiche, studio, avvocat, legale, commercialist, notai, assicur, consulen, caf, patronat, bollo, fiscal, contabil, agenzia, immobiliar, geometr, architett, ingegner, delegazion'],
        'tecnologia' => ['Telefoni e computer', 'tech', 'smartphone, telefon, cellular, computer, informatic, software, web, riparazion, display, assistenza tecnic, tablet, elettronic, sos'],
        'scuola' => ['Lezioni e corsi', 'amichevole', 'lezion, ripetizion, scuola, corsi, corso, insegn, matematic, inglese, doposcuol, formazion, musica, danza, tutor'],
        'ospitalita' => ['Case vacanza e B&B', 'amichevole', 'b&b, bed, hotel, alberg, camere, vacanz, affitt, appartament, ospit, turism, soggiorn, casa vacanze'],
        'sport' => ['Sport e palestre', 'moderno', 'palestr, sport, fitness, calcio, tennis, padel, piscin, allenament, personal trainer, yoga, pilates, crossfit'],
        'natura' => ['Agricoltura e prodotti', 'amichevole', 'agricol, azienda agricola, olio, vino, orto, frutta, verdura, miele, formagg, contadin, vivai, giardin, peperon, biologic, cantina'],
        'animali' => ['Animali', 'amichevole', 'animal, veterinar, cani, cane, gatti, toelett, pet, cucciol, mangimi'],
        'pulizie' => ['Pulizie', 'amichevole', 'pulizi, lavander, sanific, stireri, tintori, disinfest, spurgh'],
        'eventi' => ['Eventi e foto', 'elegante', 'event, matrimon, fotograf, cerimoni, animazion, feste, festa, dj, wedding, video, balloon, bomboniere'],
        'comunita' => ['Associazioni', 'classico', 'associazion, volontar, onlus, parrocch, comune, pro loco, comitat, soci, circolo, ente'],
        'persona' => ['Sito personale', 'moderno', 'mi chiamo, portfolio, curriculum, artista, scrittor, poesi, hobby'],
        'generico' => ['Per tutti', 'moderno', ''],
    ];

    /** Il settore più adatto alle parole del sito. */
    public static function sector(Tenant $tenant, array $answers): string
    {
        $texts = [ // [testo, peso]
            [$tenant->name, 3],
            [implode(' ', (array) ($answers['services'] ?? [])), 2],
            [($answers['tagline'] ?? '').' '.($answers['extra'] ?? ''), 1],
        ];
        $best = null;
        $top = 0;

        foreach (self::SECTORS as $key => [, , $words]) {
            $score = 0;
            foreach (array_filter(array_map('trim', explode(',', $words))) as $word) {
                // Parole corte (bar, spa, web…): solo intere, altrimenti «bar» riconoscerebbe «barba».
                $re = '/(?<!\pL)'.preg_quote($word, '/').(mb_strlen($word) <= 4 ? '(?!\pL)' : '').'/iu';
                foreach ($texts as [$text, $weight]) {
                    $score += preg_match($re, (string) $text) ? $weight : 0;
                }
            }
            if ($score > $top) {
                [$best, $top] = [$key, $score];
            }
        }

        return $best ?? (['privato' => 'persona', 'ente' => 'comunita'][$tenant->type] ?? 'generico');
    }

    /** Stile della pagina consigliato per il settore (se l'IA non ne ha scelto uno). */
    public static function style(string $sector): string
    {
        return self::SECTORS[$sector][1] ?? 'moderno';
    }

    /** @return array<string, string> chiave «settore/file» => etichetta, solo figure che esistono davvero. */
    public static function all(): array
    {
        $out = [];
        foreach (self::SECTORS as $sector => [$label]) {
            foreach (self::files($sector) as $file) {
                $out[$sector.'/'.$file] = $label;
            }
        }

        return $out;
    }

    /** Crea la figura coi colori del sito e restituisce il percorso salvato (null se il settore non ha figure). */
    public static function make(Tenant $tenant, array $answers, string $directory, ?string $key = null): ?string
    {
        if ($key === null || ! isset(self::all()[$key])) {
            $sector = self::sector($tenant, $answers);
            $files = self::files($sector) ?: self::files($sector = 'generico');
            if (! $files) {
                return null;
            }
            // Più figure nello stesso settore: ogni attività ne ha una sua, sempre la stessa.
            $key = $sector.'/'.$files[crc32((string) $tenant->slug) % count($files)];
        }

        $path = $directory.'/art-'.Str::random(20).'.'.pathinfo($key, PATHINFO_EXTENSION);
        Storage::disk('public')->put($path, self::content($key, $tenant->primary_color));

        return $path;
    }

    /** Il file, già colorato se è un SVG. */
    public static function content(string $key, ?string $color): string
    {
        $raw = (string) file_get_contents(self::dir().'/'.$key);
        if (! str_ends_with($key, '.svg')) {
            return $raw;
        }

        $c = preg_match('/^#[0-9a-f]{6}$/i', (string) $color) ? $color : '#6366f1';

        return strtr($raw, [
            '#c00001' => $c,
            '#c00002' => self::mix($c, '#101425', .38),
            '#c00003' => self::mix($c, '#ffffff', .58),
            '#c00004' => self::mix($c, '#ffffff', .86),
            '#c00005' => self::accent($c),
        ]);
    }

    /** @return array<int, string> */
    private static function files(string $sector): array
    {
        $files = array_map('basename', glob(self::dir().'/'.$sector.'/*.{svg,webp,png,jpg}', GLOB_BRACE) ?: []);
        sort($files);

        return $files;
    }

    private static function dir(): string
    {
        return resource_path('site-art');
    }

    private static function mix(string $a, string $b, float $t): string
    {
        [$x, $y] = [sscanf($a, '#%02x%02x%02x'), sscanf($b, '#%02x%02x%02x')];

        return sprintf('#%02x%02x%02x', ...array_map(fn ($i) => (int) round($x[$i] + ($y[$i] - $x[$i]) * $t), [0, 1, 2]));
    }

    /** Accento caldo che si stacca dal colore del sito: arancio, ma azzurro-verde se il sito è già rosso, arancio o giallo. */
    private static function accent(string $c): string
    {
        [$r, $g, $b] = sscanf($c, '#%02x%02x%02x');

        return $r > 170 && $b < 110 ? '#1fa6a0' : '#f59f3a';
    }
}
