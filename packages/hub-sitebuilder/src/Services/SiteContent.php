<?php

namespace M35\HubSitebuilder\Services;

use App\Models\Tenant;
use App\Support\BrandFonts;
use Illuminate\Support\Str;
use M35\HubSitebuilder\Models\GeneratedSite;

/** Testi del sito: regole di validazione, trasformazione e salvataggio condivisi da area riservata e link segreto. */
class SiteContent
{
    /**
     * Quanto è «piena di dettagli» una foto (insegne, scritte, vetrine): media della differenza tra pixel vicini,
     * sulla foto rimpicciolita in grigio. Sotto 18 è calma (va bene come sfondo del titolo), sopra è meglio in cornice.
     */
    public static function photoBusy(string $path): float
    {
        if (! is_file($path) || ! function_exists('imagecreatefromstring')) {
            return 0.0;
        }

        return (float) \Illuminate\Support\Facades\Cache::rememberForever('photo_busy:'.md5($path.'|'.@filemtime($path)), function () use ($path) {
            $src = @imagecreatefromstring((string) file_get_contents($path));
            if (! $src) {
                return 0.0;
            }
            $w = imagesx($src);
            $h = imagesy($src);
            $sw = 160;
            $sh = max(2, (int) round($h * $sw / max(1, $w)));
            $small = imagecreatetruecolor($sw, $sh);
            imagecopyresampled($small, $src, 0, 0, 0, 0, $sw, $sh, $w, $h);
            imagedestroy($src);

            $gray = [];
            for ($y = 0; $y < $sh; $y++) {
                for ($x = 0; $x < $sw; $x++) {
                    $c = imagecolorat($small, $x, $y);
                    $gray[$y][$x] = (int) round(0.299 * (($c >> 16) & 255) + 0.587 * (($c >> 8) & 255) + 0.114 * ($c & 255));
                }
            }
            imagedestroy($small);

            $total = 0;
            $n = 0;
            for ($y = 0; $y < $sh - 1; $y++) {
                for ($x = 0; $x < $sw - 1; $x++) {
                    $total += abs($gray[$y][$x + 1] - $gray[$y][$x]) + abs($gray[$y + 1][$x] - $gray[$y][$x]);
                    $n++;
                }
            }

            return $n ? round($total / $n, 1) : 0.0;
        });
    }

    /**
     * Il colore principale di un logo (il più presente tra quelli vivi: niente bianco, nero, grigi o trasparente),
     * scurito quanto basta perché il testo bianco dei pulsanti si legga. Null se il logo è solo bianco/nero/grigio.
     */
    public static function logoColor(string $path): ?string
    {
        if (! is_file($path) || ! function_exists('imagecreatefromstring')) {
            return null;
        }
        $src = @imagecreatefromstring((string) file_get_contents($path));
        if (! $src) {
            return null;
        }
        $small = imagecreatetruecolor(48, 48);
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagecopyresampled($small, $src, 0, 0, 0, 0, 48, 48, imagesx($src), imagesy($src));
        imagedestroy($src);

        $buckets = []; // tinta (24 spicchi) => [quanti, r, g, b]
        for ($y = 0; $y < 48; $y++) {
            for ($x = 0; $x < 48; $x++) {
                $c = imagecolorat($small, $x, $y);
                if ((($c >> 24) & 127) > 60) {
                    continue; // trasparente
                }
                [$r, $g, $b] = [($c >> 16) & 255, ($c >> 8) & 255, $c & 255];
                $max = max($r, $g, $b);
                $min = min($r, $g, $b);
                if ($max < 40 || $max - $min < 45) {
                    continue; // nero o grigio/bianco
                }
                $h = self::hue($r, $g, $b, $max, $min);
                $k = (int) floor($h / 15);
                $buckets[$k] ??= [0, 0, 0, 0];
                $buckets[$k][0]++;
                $buckets[$k][1] += $r;
                $buckets[$k][2] += $g;
                $buckets[$k][3] += $b;
            }
        }
        imagedestroy($small);

        uasort($buckets, fn ($a, $b) => $b[0] <=> $a[0]);
        $top = reset($buckets);
        if (! $top || $top[0] < 12) {
            return null; // pochi pixel colorati: meglio il colore scelto dall'IA
        }
        [$n, $r, $g, $b] = $top;
        [$r, $g, $b] = [$r / $n, $g / $n, $b / $n];

        // Troppo chiaro per il testo bianco (giallo, celeste…): si scurisce mantenendo la tinta.
        $lum = fn ($r, $g, $b) => (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255;
        while ($lum($r, $g, $b) > 0.5) {
            [$r, $g, $b] = [$r * 0.9, $g * 0.9, $b * 0.9];
        }

        return sprintf('#%02x%02x%02x', (int) round($r), (int) round($g), (int) round($b));
    }

    private static function hue(int $r, int $g, int $b, int $max, int $min): float
    {
        $d = $max - $min;
        $h = match ($max) {
            $r => fmod(($g - $b) / $d, 6),
            $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        };

        return fmod($h * 60 + 360, 360);
    }

    /** @return array<string, array<int, string>> */
    public static function rules(): array
    {
        return [
            'tagline' => ['required', 'string', 'max:200'],
            'services' => ['required', 'string', 'max:1000'],
            'brands' => ['nullable', 'string', 'max:600'],
            'cta_label' => ['nullable', 'string', 'max:60'],
            'extra' => ['nullable', 'string', 'max:1000'],
            // Testi in più scritti dall'IA (punti di forza, servizi spiegati, domande, stile), in JSON.
            'extras' => ['nullable', 'string', 'max:12000'],
            // Dati facoltativi (passi «Foto», «Dove e quando», «Altro»): arrivano solo dalla creazione guidata.
            'more' => ['nullable', 'in:1'],
            'address' => ['nullable', 'string', 'max:200'],
            'hours' => ['nullable', 'string', 'max:300'],
            'facebook' => ['nullable', 'string', 'max:200', 'regex:~^(https?://)?([a-z0-9-]+\.)?(facebook|fb)\.com/\S+$~i'],
            'instagram' => ['nullable', 'string', 'max:200', 'regex:~^(@?[A-Za-z0-9._]{1,30}|(https?://)?(www\.)?instagram\.com/[A-Za-z0-9._]{1,30}/?)$~'],
            // Partita IVA italiana (11 cifre) o numero IVA di un altro paese (es. FR12345678901, DE123456789)
            'vat' => ['nullable', 'string', 'max:24', 'regex:/^\s*(?:[A-Za-z]{2}[\s.\-]*)?(?:[0-9A-Za-z][\s.\-]*){7,14}$/'],
            // Più sedi (Max 21/12/2026): nome della sede principale e fino a 3 altre sedi con il loro indirizzo.
            'sede_nome' => ['nullable', 'string', 'max:60'],
            'sedi' => ['nullable', 'array', 'max:'.self::MAX_ALTRE_SEDI],
            'sedi.*.nome' => ['nullable', 'string', 'max:60'],
            'sedi.*.indirizzo' => ['nullable', 'string', 'max:200'],
            'reviews' => ['nullable', 'array', 'max:3'],
            'reviews.*.text' => ['nullable', 'string', 'max:300'],
            'reviews.*.name' => ['nullable', 'string', 'max:60'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'photos' => ['nullable', 'array', 'max:6'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'remove_photos' => ['nullable', 'boolean'],
            'remove_logo' => ['nullable', 'boolean'],
            // Orari giorno per giorno (per «Aperto ora»): giorni 1=lunedì … 7=domenica, fino a due fasce.
            'days' => ['nullable', 'array'],
            'days.*' => ['integer', 'between:1,7'],
            'open1' => ['nullable', 'date_format:H:i'],
            'close1' => ['nullable', 'date_format:H:i'],
            'open2' => ['nullable', 'date_format:H:i'],
            'close2' => ['nullable', 'date_format:H:i'],
            // «Stesso orario tutti i giorni» tolto (same_hours=0): orari giorno per giorno in week[1..7].
            'same_hours' => ['nullable', 'in:0,1'],
            'week' => ['nullable', 'array'],
            'week.*.open' => ['nullable', 'in:0,1'],
            'week.*.open1' => ['nullable', 'date_format:H:i'],
            'week.*.close1' => ['nullable', 'date_format:H:i'],
            'week.*.open2' => ['nullable', 'date_format:H:i'],
            'week.*.close2' => ['nullable', 'date_format:H:i'],
        ];
    }

    /**
     * Orario settimanale: stessi orari per i giorni scelti (una o due fasce, anche oltre mezzanotte),
     * oppure giorno per giorno se «Stesso orario tutti i giorni» è tolto (same_hours=0).
     * Se i giorni aperti hanno tutti gli stessi orari si salva sempre nella forma semplice {days, ranges};
     * altrimenti c'è anche week = {giorno: fasce} (days = giorni aperti, ranges = fasce del primo, per chi legge solo quelle).
     *
     * @param  array<string, mixed>  $validated
     * @return array{days: array<int, int>, ranges: array<int, array{0: string, 1: string}>, week?: array<int, array<int, array{0: string, 1: string}>>}|null
     */
    public static function schedule(array $validated): ?array
    {
        if ((string) ($validated['same_hours'] ?? '1') === '0' && is_array($validated['week'] ?? null)) {
            $week = [];
            foreach (range(1, 7) as $d) {
                $row = $validated['week'][$d] ?? $validated['week'][(string) $d] ?? null;
                if (! is_array($row) || (string) ($row['open'] ?? '0') !== '1') {
                    continue;
                }
                if ($ranges = self::ranges($row)) {
                    $week[$d] = $ranges;
                }
            }
            if (! $week) {
                return null;
            }
            $first = reset($week);
            $same = collect($week)->every(fn ($r) => $r === $first);

            return $same
                ? ['days' => array_keys($week), 'ranges' => $first]
                : ['days' => array_keys($week), 'ranges' => $first, 'week' => $week];
        }

        $days = collect($validated['days'] ?? [])->map(fn ($d) => (int) $d)->filter(fn ($d) => $d >= 1 && $d <= 7)->unique()->sort()->values()->all();
        $ranges = self::ranges($validated);

        return $days && $ranges ? ['days' => $days, 'ranges' => $ranges] : null;
    }

    /** Una o due fasce da open1/close1 e open2/close2. @return array<int, array{0: string, 1: string}> */
    private static function ranges(array $row): array
    {
        $ranges = [];

        foreach ([1, 2] as $i) {
            $open = $row['open'.$i] ?? null;
            $close = $row['close'.$i] ?? null;

            if (is_string($open) && is_string($close) && preg_match('/^\d{2}:\d{2}$/', $open) && preg_match('/^\d{2}:\d{2}$/', $close) && $open !== $close) {
                $ranges[] = [$open, $close];
            }
        }

        return $ranges;
    }

    /**
     * Giorno per giorno (1=lunedì … 7=domenica) le fasce di apertura: vale per le due forme dell'orario.
     *
     * @return array<int, array<int, array{0: string, 1: string}>>
     */
    public static function weekly(?array $schedule): array
    {
        if (! $schedule) {
            return [];
        }
        if (! empty($schedule['week']) && is_array($schedule['week'])) {
            $week = [];
            foreach ($schedule['week'] as $d => $ranges) {
                $week[(int) $d] = $ranges;
            }
            ksort($week);

            return $week;
        }

        return collect($schedule['days'] ?? [])->mapWithKeys(fn ($d) => [(int) $d => $schedule['ranges'] ?? []])->all();
    }

    /** «Lun-Sab 9:00-13:00 e 16:00-20:00» (oppure «Lun-Ven 9:00-19:00, Sab 9:00-13:00»): riassunto leggibile dell'orario. */
    public static function scheduleText(?array $schedule, string $lang = 'it'): ?string
    {
        if (! $schedule) {
            return null;
        }

        $names = SiteTranslations::dayNames($lang);
        $time = fn ($t) => (int) substr($t, 0, 2).':'.substr($t, 3, 2);
        $hoursOf = fn ($ranges) => collect($ranges)->map(fn ($r) => $time($r[0]).'-'.$time($r[1]))->implode(' '.SiteTranslations::ui($lang, 'e').' ');
        $daysOf = function (array $days) use ($names) {
            $groups = [];
            foreach ($days as $d) {
                $last = array_key_last($groups);
                if ($last !== null && end($groups[$last]) === $d - 1) {
                    $groups[$last][] = $d;
                } else {
                    $groups[] = [$d];
                }
            }

            return collect($groups)->map(fn ($g) => count($g) > 2 ? $names[$g[0]].'-'.$names[end($g)] : implode(', ', array_map(fn ($d) => $names[$d], $g)))->implode(', ');
        };

        if (empty($schedule['week'])) {
            return $daysOf($schedule['days']).' '.$hoursOf($schedule['ranges']);
        }

        // Giorno per giorno: i giorni con gli stessi orari vanno insieme, in ordine dal lunedì.
        $byHours = [];
        foreach (self::weekly($schedule) as $d => $ranges) {
            $byHours[$hoursOf($ranges)][] = $d;
        }

        return collect($byHours)->map(fn ($days, $hours) => $daysOf($days).' '.$hours)->implode(', ');
    }

    /** Partita IVA italiana: solo le 11 cifre (come prima); numero IVA estero: con la sigla del paese, es. FR12345678901. */
    public static function vat(?string $vat): ?string
    {
        $v = strtoupper(preg_replace('/[\s.\-]/', '', (string) $vat));
        if (preg_match('/^(IT)?(\d{11})$/', $v, $m)) {
            return $m[2];
        }

        return $v !== '' ? $v : null;
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'facebook.regex' => 'Scrivi l\'indirizzo della pagina Facebook (es. facebook.com/latuaattivita).',
            'instagram.regex' => 'Scrivi il nome Instagram (es. @latuaattivita).',
            'vat.regex' => 'Controlla la partita IVA: 11 cifre in Italia, oppure il numero IVA del tuo paese (es. FR12345678901).',
            'photos.max' => 'Al massimo 6 foto.',
            'photos.*.image' => 'Una delle foto non è un\'immagine.',
            'photos.*.max' => 'Una delle foto è troppo pesante (max 8 MB).',
            'logo.max' => 'Il logo è troppo pesante (max 4 MB).',
        ];
    }

    /** Altre sedi oltre a quella dell'indirizzo principale (Max 21/12/2026). */
    public const MAX_ALTRE_SEDI = 3;

    /**
     * Nome della sede principale e altre sedi, puliti (le righe senza indirizzo si tolgono).
     *
     * @param  array<string, mixed>  $validated
     * @return array{sede_nome: ?string, sedi: array<int, array{nome: ?string, indirizzo: string}>}
     */
    public static function sediDaForm(array $validated): array
    {
        return [
            'sede_nome' => SiteCopyWriter::clean($validated['sede_nome'] ?? '', 60) ?: null,
            'sedi' => collect($validated['sedi'] ?? [])
                ->map(fn ($r) => ['nome' => SiteCopyWriter::clean($r['nome'] ?? '', 60) ?: null, 'indirizzo' => SiteCopyWriter::clean($r['indirizzo'] ?? '', 200)])
                ->filter(fn ($r) => $r['indirizzo'] !== '')
                ->take(self::MAX_ALTRE_SEDI)->values()->all(),
        ];
    }

    /**
     * Tutte le sedi da mostrare nel sito: prima quella dell'indirizzo principale, poi le altre.
     * La mappa cerca l'indirizzo esatto, così come è scritto.
     *
     * @param  array<string, mixed>  $info
     * @return array<int, array{nome: ?string, indirizzo: string, maps: string, embed: string}>
     */
    public static function sedi(?string $indirizzo, array $info): array
    {
        $righe = [];
        if (trim((string) $indirizzo) !== '') {
            $righe[] = ['nome' => $info['sede_nome'] ?? null, 'indirizzo' => trim((string) $indirizzo)];
        }
        foreach ((array) ($info['sedi'] ?? []) as $r) {
            if (trim((string) ($r['indirizzo'] ?? '')) !== '') {
                $righe[] = ['nome' => $r['nome'] ?? null, 'indirizzo' => trim((string) $r['indirizzo'])];
            }
        }

        return array_map(fn ($r) => $r + [
            'maps' => 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($r['indirizzo']),
            'embed' => 'https://www.google.com/maps?q='.rawurlencode($r['indirizzo']).'&output=embed',
        ], $righe);
    }

    /**
     * Dati facoltativi puliti: orari, social, P.IVA, frasi dei clienti.
     *
     * @param  array<string, mixed>  $validated
     * @return array{hours: ?string, facebook: ?string, instagram: ?string, vat: ?string, reviews: array<int, array{text: string, name: string}>}
     */
    public static function info(array $validated): array
    {
        $facebook = trim((string) ($validated['facebook'] ?? ''));
        $instagram = trim((string) ($validated['instagram'] ?? ''));

        if ($instagram !== '') {
            $handle = trim(preg_replace('~^(https?://)?(www\.)?instagram\.com/~i', '', ltrim($instagram, '@')) ?? '', '/');
            $instagram = $handle !== '' ? 'https://www.instagram.com/'.$handle : '';
        }

        return [
            'hours' => SiteCopyWriter::clean($validated['hours'] ?? '', 300) ?: null,
            'schedule' => self::schedule($validated),
            'facebook' => $facebook !== '' ? (preg_match('~^https?://~i', $facebook) ? $facebook : 'https://'.$facebook) : null,
            'instagram' => $instagram ?: null,
            'vat' => self::vat($validated['vat'] ?? null),
            'reviews' => collect($validated['reviews'] ?? [])
                ->map(fn ($r) => ['text' => SiteCopyWriter::clean($r['text'] ?? '', 300), 'name' => SiteCopyWriter::clean($r['name'] ?? '', 60)])
                ->filter(fn ($r) => $r['text'] !== '')
                ->take(3)->values()->all(),
        ];
    }

    /**
     * Salva logo e foto nuovi (le foto nuove sostituiscono quelle di prima).
     *
     * @param  array{logo?: ?string, photos?: array<int, string>}  $old
     * @return array{media: array{logo: ?string, photos: array<int, string>}, new: array<int, string>}
     */
    public static function storeMedia(Tenant $tenant, \Illuminate\Http\Request $request, array $old): array
    {
        $dir = 'sites/'.$tenant->slug.'/media';
        $new = [];
        $logo = $request->boolean('remove_logo') ? null : ($old['logo'] ?? null);
        $photos = $request->boolean('remove_photos') ? [] : ($old['photos'] ?? []);

        if ($request->hasFile('logo')) {
            $logo = $new[] = $request->file('logo')->store($dir, 'public');
        }

        if ($request->hasFile('photos')) {
            $photos = [];

            foreach (array_slice($request->file('photos'), 0, 6) as $file) {
                $photos[] = $new[] = $file->store($dir, 'public');
            }
        }

        return ['media' => ['logo' => $logo, 'photos' => array_values($photos)], 'new' => $new];
    }

    /**
     * Foto da far controllare all'IA, rimpicciolite (meno peso, meno costo).
     *
     * @param  array<int, string>  $paths  percorsi sul disco «public»
     * @return array<int, array{mime: string, data: string}>
     */
    public static function imagesForCheck(array $paths): array
    {
        $disk = \Illuminate\Support\Facades\Storage::disk('public');
        $out = [];

        foreach ($paths as $path) {
            if (! $path || ! $disk->exists($path)) {
                continue;
            }

            $bytes = $disk->get($path);
            $small = self::shrink($bytes);
            $out[] = $small ?? ['mime' => $disk->mimeType($path) ?: 'image/jpeg', 'data' => base64_encode($bytes)];
        }

        return $out;
    }

    /** @return array{mime: string, data: string}|null */
    private static function shrink(string $bytes): ?array
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $img = @imagecreatefromstring($bytes);

        if (! $img) {
            return null;
        }

        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, 768 / max($w, $h));
        $small = imagescale($img, max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));

        ob_start();
        imagejpeg($small ?: $img, null, 80);

        return ['mime' => 'image/jpeg', 'data' => base64_encode((string) ob_get_clean())];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public static function answers(array $validated): array
    {
        $answers = [
            'tagline' => trim(strip_tags($validated['tagline'])),
            'services' => collect(explode(',', strip_tags($validated['services'])))
                ->map(fn ($s) => trim($s))
                ->filter()
                ->take(20)
                ->values()
                ->all(),
            'cta_label' => trim(strip_tags((string) ($validated['cta_label'] ?? ''))) ?: 'Contattaci',
            'extra' => trim(strip_tags((string) ($validated['extra'] ?? ''))) ?: null,
        ];

        // Marchi trattati (facoltativi): solo se il modulo li manda.
        if (array_key_exists('brands', $validated)) {
            $answers['brands'] = collect(explode(',', strip_tags((string) $validated['brands'])))
                ->map(fn ($s) => Str::limit(trim($s), 40, ''))
                ->filter()
                ->unique()
                ->take(30)
                ->values()
                ->all();
        }

        // Solo se il modulo li manda (la creazione guidata sì, il link segreto no: lì restano quelli di prima).
        if (array_key_exists('extras', $validated)) {
            $decoded = json_decode((string) $validated['extras'], true);
            $answers['extras'] = self::extras(is_array($decoded) ? $decoded : []);
        }

        return $answers;
    }

    /**
     * Pulisce i testi in più: niente HTML, lunghezze massime, una sola emoji come icona.
     *
     * @param  array<string, mixed>  $raw
     * @return array{service_details: array<int, array{name: string, line: string, icon: string}>, strengths: array<int, array{title: string, text: string, icon: string}>, faq: array<int, array{q: string, a: string}>, closing: string, style: ?string}
     */
    public static function extras(array $raw): array
    {
        $strengths = collect(is_array($raw['strengths'] ?? null) ? $raw['strengths'] : [])
            ->filter(fn ($s) => is_array($s))
            ->map(fn ($s) => [
                'title' => SiteCopyWriter::clean($s['title'] ?? '', 40),
                'text' => SiteCopyWriter::clean($s['text'] ?? '', 140),
                'icon' => self::icon($s['icon'] ?? ''),
            ])
            ->filter(fn ($s) => $s['title'] !== '')
            ->take(3)->values()->all();

        $faq = collect(is_array($raw['faq'] ?? null) ? $raw['faq'] : [])
            ->filter(fn ($f) => is_array($f))
            ->map(fn ($f) => ['q' => SiteCopyWriter::clean($f['q'] ?? '', 120), 'a' => SiteCopyWriter::clean($f['a'] ?? '', 300)])
            ->filter(fn ($f) => $f['q'] !== '' && $f['a'] !== '')
            ->take(5)->values()->all();

        $style = is_string($raw['style'] ?? null) ? strtolower(trim($raw['style'])) : '';

        return [
            'service_details' => self::serviceDetails($raw['service_details'] ?? []),
            'strengths' => $strengths,
            'faq' => $faq,
            'closing' => SiteCopyWriter::clean($raw['closing'] ?? '', 140),
            'style' => isset(BrandFonts::PRESETS[$style]) ? $style : null,
        ];
    }

    /** @return array<int, array{name: string, line: string, icon: string}> */
    public static function serviceDetails(mixed $raw): array
    {
        $items = is_array($raw) ? $raw : explode(',', (string) $raw);

        return collect($items)
            ->map(fn ($s) => is_array($s)
                ? ['name' => $s['name'] ?? '', 'line' => $s['line'] ?? '', 'icon' => $s['icon'] ?? '']
                : ['name' => $s, 'line' => '', 'icon' => ''])
            ->map(fn ($s) => [
                // La virgola separa i servizi nel modulo: dentro un nome diventa uno spazio.
                'name' => trim(preg_replace('/\s+/', ' ', str_replace(',', ' ', SiteCopyWriter::clean($s['name'], 60))) ?? ''),
                'line' => SiteCopyWriter::clean($s['line'], 140),
                'icon' => self::icon($s['icon']),
            ])
            ->filter(fn ($s) => $s['name'] !== '')
            ->unique('name')
            ->take(8)->values()->all();
    }

    /** Una sola emoji (o simbolo): niente lettere, numeri o HTML. Altrimenti una spunta. */
    public static function icon(mixed $value): string
    {
        $value = trim((string) $value);
        $first = function_exists('grapheme_substr') ? (grapheme_substr($value, 0, 1) ?: '') : mb_substr($value, 0, 2);

        return ($first === '' || preg_match('/[\p{L}\p{N}<>&"\'\s]/u', $first)) ? '✓' : $first;
    }

    /** Dettagli (riga e icona) per ogni servizio mostrato: chi li ha cambiati a mano li vede senza riga. */
    public static function servicesFor(array $answers): array
    {
        $details = collect($answers['extras']['service_details'] ?? [])->keyBy(fn ($d) => Str::lower($d['name']));

        return collect($answers['services'] ?? [])
            ->map(function ($s) use ($details) {
                // servizi salvati come {name, line, icon} (bozze di Max Junior fino al 21/12/2026): si leggono lo stesso
                if (is_array($s)) {
                    $name = trim((string) ($s['name'] ?? ''));

                    return $name === '' ? null : ['name' => $name, 'line' => (string) ($s['line'] ?? ''), 'icon' => self::icon($s['icon'] ?? '')];
                }

                return $details->get(Str::lower((string) $s)) ?? ['name' => (string) $s, 'line' => '', 'icon' => '✓'];
            })
            ->filter()->values()->all();
    }

    /**
     * Mette i servizi nel formato del sito: i nomi in «services», riga e icona in «extras.service_details».
     *
     * @param  list<array{name?: string, line?: string, icon?: string}|string>  $servizi
     */
    public static function conServizi(array $answers, array $servizi): array
    {
        $details = [];
        foreach ($servizi as $s) {
            $s = is_array($s) ? $s : ['name' => (string) $s];
            $name = trim((string) ($s['name'] ?? ''));
            if ($name !== '') {
                $details[] = ['name' => $name, 'line' => (string) ($s['line'] ?? ''), 'icon' => self::icon($s['icon'] ?? '')];
            }
        }
        $answers['services'] = array_column($details, 'name');
        $answers['extras']['service_details'] = $details;

        return $answers;
    }

    /** Salva i testi dopo il controllo: il sito è modificato adesso, quindi ogni avviso di rimozione decade. */
    public static function save(Tenant $tenant, array $answers, ?array $hero = null, bool $draft = false): GeneratedSite
    {
        $site = $tenant->generatedSite ?: new GeneratedSite(['tenant_id' => $tenant->id]);

        // Il link segreto non manda testi in più, foto e dati facoltativi: si tengono quelli già salvati.
        foreach (['extras', 'info', 'media', 'brands'] as $key) {
            if (! array_key_exists($key, $answers) && isset($site->answers[$key])) {
                $answers[$key] = $site->answers[$key];
            }
        }

        // Le lingue pagate restano sempre (si ritraducono a parte se i testi cambiano).
        // Così come le novità e i lavori arrivati da Facebook (#novita, #evento, #blog, #lavori) e i loghi dei marchi («Completa il tuo sito»).
        foreach (['i18n', 'addons', 'news', 'facebook_works', 'offline_at', 'blocked_at', 'brand_logos'] as $key) {
            if (isset($site->answers[$key])) {
                $answers[$key] = $site->answers[$key];
            }
        }
        // La lingua del sito resta quella di prima quando il sito è online o chi salva non la manda;
        // un'anteprima riscritta in un'altra lingua prende la nuova (Max 18/12/2026).
        if (isset($site->answers['lingua']) && ($site->published_at || ! isset($answers['lingua']))) {
            $answers['lingua'] = $site->answers['lingua'];
        }

        $site->fill([
            'answers' => $answers,
            // Anteprima: non va online (e resta a Max, se sta facendo le modifiche chieste).
            'status' => $draft ? ($site->status === 'with_max' ? 'with_max' : 'draft') : 'published',
            'published_at' => $draft ? null : ($site->published_at ?? now()),
            'last_edited_at' => now(),
            'warned_at' => null,
            'delete_after' => null,
        ]);

        if ($hero) {
            $site->hero_svg_path = $hero['svg_path'];
            $site->hero_video_path = $hero['video_path'];
        }

        $site->save();

        return $site;
    }

    /** Mette il nuovo disegno in alto e cancella dal disco quello vecchio (e l'eventuale video di sfondo). */
    public static function replaceArt(GeneratedSite $site, string $path): void
    {
        $disk = \Illuminate\Support\Facades\Storage::disk('public');
        foreach (array_filter([$site->hero_svg_path, $site->hero_video_path]) as $old) {
            if ($old !== $path) {
                $disk->delete($old);
            }
        }
        $site->forceFill(['hero_svg_path' => $path, 'hero_video_path' => null])->save();
    }

    public static function heroDir(Tenant $tenant): string
    {
        return 'sites/'.$tenant->slug.'/'.Str::uuid();
    }
}
