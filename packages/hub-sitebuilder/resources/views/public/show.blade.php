<!DOCTYPE html>
<html lang="{{ $lang ?? ($base ?? 'it') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    @php
        $base = $base ?? \M35\HubSitebuilder\Services\SiteTranslations::base($site ?? null);
        $lang = $lang ?? $base;
        $langs = $langs ?? [];
        $t = fn (string $it) => \M35\HubSitebuilder\Services\SiteTranslations::ui($lang, $it);
        $answers = $localAnswers ?? ($site->answers ?? []);
        $extras = $answers['extras'] ?? [];
        $tagline = $answers['tagline'] ?? $tenant->name;
        $services = \M35\HubSitebuilder\Services\SiteContent::servicesFor($answers);
        $strengths = $extras['strengths'] ?? [];
        $faq = $extras['faq'] ?? [];
        $closing = $extras['closing'] ?? '';
        $ctaLabel = $answers['cta_label'] ?? 'Contattaci';
        $about = $answers['extra'] ?? null;

        // Stile: quello scelto dall'attività nel profilo, altrimenti quello proposto dall'IA.
        // Lo stile scelto nel riepilogo della creazione guidata vince; altrimenti quello del profilo.
        $styleKey = $extras['style'] ?? \App\Support\BrandFonts::keyForTenant($tenant);
        $brandFont = \App\Support\BrandFonts::get($styleKey);
        $dark = $styleKey === 'digitale';
        // Colori del sito (proposta di Junior approvata, 21/12/2026); senza, quelli dell'attività
        $colori = array_filter((array) ($extras['colors'] ?? []), fn ($c) => is_string($c) && preg_match('/^#[0-9a-fA-F]{6}$/', $c));
        $primary = $colori['principale'] ?? ($tenant->primary_color ?: '#6366f1');

        $disk = \Illuminate\Support\Facades\Storage::disk('public');
        $info = $answers['info'] ?? [];
        $media = $answers['media'] ?? [];
        $photos = array_map(fn ($p) => $disk->url($p), $media['photos'] ?? []);
        $logo = ! empty($media['logo']) ? $disk->url($media['logo']) : null;
        $reviews = $info['reviews'] ?? [];
        $hours = $info['hours'] ?? null;
        $socials = array_filter(['Facebook' => $info['facebook'] ?? null, 'Instagram' => $info['instagram'] ?? null]);
        $vat = $info['vat'] ?? null;
        // Una foto vera batte qualsiasi grafica: se c'è, la prima diventa lo sfondo in alto.
        $heroVisual = $photos[0] ?? ($site->hero_video_path
            ? $disk->url($site->hero_video_path)
            : ($site->hero_svg_path ? $disk->url($site->hero_svg_path) : null));
        // Come mostrare la parte in alto (sceglie da solo, così non viene mai brutta):
        //  bg    = foto larga e «calma» come sfondo;
        //  split = foto piena di dettagli (insegne, vetrine) o non larga: colori del sito a sinistra, foto in cornice a destra
        //          (con 4+ foto, un piccolo mosaico);
        //  brand = senza foto: colori del sito, logo e i servizi come etichette.
        $heroMode = 'brand';
        if (! empty($media['photos'][0]) && $disk->exists($media['photos'][0])) {
            $size = @getimagesize($disk->path($media['photos'][0]));
            $ratio = $size && $size[1] > 0 ? $size[0] / $size[1] : 1;
            $heroMode = $ratio >= 1.6 && \M35\HubSitebuilder\Services\SiteContent::photoBusy($disk->path($media['photos'][0])) < 18 ? 'bg' : 'split';
        }
        if (in_array($extras['hero_mode'] ?? null, ['bg', 'split', 'brand'], true) && (($extras['hero_mode'] === 'brand') || count($photos))) {
            $heroMode = $extras['hero_mode'];
        }
        // Il disegno moderno a tema creato dall'IA (uguale per tutti i siti) vince: in alto c'è lui, le foto vanno sotto.
        $heroArt = $site->hero_svg_path && str_contains($site->hero_svg_path, '/art-') && $disk->exists($site->hero_svg_path) ? $disk->url($site->hero_svg_path) : null;
        if ($heroArt && empty($extras['hero_mode'])) {
            $heroMode = 'art';
        }
        $heroFramed = $heroMode === 'split';
        $heroCollage = $heroFramed && count($photos) >= 4 ? [$photos[2], $photos[3]] : [];
        if ($heroMode !== 'bg') {
            $heroVisual = null; // sfondo pulito con i colori del sito: niente foto confuse dietro al titolo
        }
        $ratingCount = count($info['reviews'] ?? []);
        $aboutPhoto = $photos[1] ?? null;
        // Forma di ogni foto (verticale, larga o quadrata): la card la segue, così la foto la riempie tagliata il meno possibile.
        $shapes = array_map(function ($p) use ($disk) {
            $size = $disk->exists($p) ? @getimagesize($disk->path($p)) : null;
            $r = $size && $size[1] > 0 ? $size[0] / $size[1] : 1;

            return $r < 0.85 ? 'tall' : ($r > 1.45 ? 'wide' : 'square');
        }, $media['photos'] ?? []);
        // Galleria: le foto larghe si alternano grande/piccola (G P, P G…), così le righe sono piene e sfalsate.
        $wideCount = 0;
        $galleryShapes = array_map(function ($shape) use (&$wideCount) {
            if ($shape !== 'wide') {
                return $shape;
            }

            return in_array($wideCount++ % 4, [0, 3], true) ? 'wide' : 'square';
        }, $shapes);
        $schedule = $info['schedule'] ?? null;
        $hoursText = trim(implode(' · ', array_filter([\M35\HubSitebuilder\Services\SiteContent::scheduleText($schedule, $lang), $hours])));
        // Quello che l'attività pubblica già su inm35.it entra da solo nel sito.
        $promos = \App\Models\Promo::query()->where('tenant_id', $tenant->id)->active()->latest('published_at')->take(6)->get();
        $shop = class_exists(\M35\HubPayments\Models\PayableService::class)
            ? \M35\HubPayments\Models\PayableService::query()->where('tenant_id', $tenant->id)->where('status', 'active')->where('published_to_site', true)->latest()->take(6)->get()
            : collect();
        // Annunci pubblicati (case, auto, oggetti, lavoro…): anche loro entrano da soli.
        $ads = \App\Models\ClassifiedAd::query()->where('tenant_id', $tenant->id)->published()->latest('published_at')->take(6)->get();
        // Novità, eventi e articoli pubblicati su Facebook con #novita, #evento, #blog.
        // Articoli, servizi e prodotti tradotti col tasto «Traduci» (App\Support\TraduzioniContenuti), nelle altre lingue del sito
        $tradotto = fn (string $tipo, string $id) => $lang !== $base ? \App\Support\TraduzioniContenuti::per($tenant->id, $tipo, $id, $lang) : null;
        // solo in memoria: niente si salva
        $promos->each(fn ($p) => ($tr = $tradotto('promo', (string) $p->id)) ? $p->forceFill(array_intersect_key($tr, array_flip(['title', 'description', 'cta_label']))) : null);
        $shop->each(fn ($x) => ($tr = $tradotto('servizio', (string) $x->id)) ? $x->forceFill(array_intersect_key($tr, array_flip(['title', 'description']))) : null);
        $news = collect($answers['news'] ?? [])->take(6)->map(function ($n) use ($disk, $tradotto) {
            if (! empty($n['id']) && ($tr = $tradotto('articolo', (string) $n['id']))) {
                $n = array_merge($n, array_intersect_key($tr, ['title' => 1, 'text' => 1]));
            }
            $n['image_url'] = ! empty($n['image']) && $disk->exists($n['image']) ? $disk->url($n['image']) : null;
            $n['when'] = ! empty($n['event_at']) ? \Illuminate\Support\Carbon::parse($n['event_at'])->timezone(config('app.timezone')) : null;

            return $n;
        });
        $tel = $tenant->phone ? preg_replace('/[^0-9+]/', '', $tenant->phone) : null;
        // WhatsApp solo per i cellulari italiani (3xx) o numeri già con prefisso internazionale.
        $waNumber = $tel ? ltrim(preg_match('/^3\d{8,9}$/', $tel) ? '39'.$tel : (str_starts_with($tel, '+') ? $tel : ''), '+') : '';
        $waUrl = $waNumber ? 'https://wa.me/'.$waNumber.'?text='.rawurlencode(str_replace(':name', $tenant->name, $t('Ciao :name, vi scrivo dal vostro sito'))) : null;
        $ctaUrl = $waUrl && str_contains(strtolower($ctaLabel), 'whatsapp') ? $waUrl : ($tel ? 'tel:'.$tel : '#contatti');
        $hasContacts = $tel || $tenant->address;
        $mapsUrl = $tenant->address ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($tenant->address) : null;
        // Tutte le sedi (Max 21/12/2026): la principale e le altre, ognuna con la sua mappa
        $sedi = \M35\HubSitebuilder\Services\SiteContent::sedi($tenant->address, $info);
        $initial = mb_strtoupper(mb_substr(trim($tenant->name), 0, 1));
        $lead = $about ? \Illuminate\Support\Str::limit(\Illuminate\Support\Str::before($about.' ', '. ').'.', 140) : null;
        $siteUrl = $lang === $base ? route('site.public.show', $tenant) : route('site.public.lang', [$tenant, $lang]);
        $langUrl = fn (string $l) => $l === $base ? route('site.public.show', $tenant) : route('site.public.lang', [$tenant, $l]);
        // Descrizione per Google: frase intera, tagliata su una parola (mai «sbrighi pa...»).
        $description = trim($tagline.($about ? ' — '.$about : ''));
        if (mb_strlen($description) > 158) {
            $description = rtrim(mb_substr($description, 0, mb_strrpos(mb_substr($description, 0, 156), ' ') ?: 156), ' ,;:—-').'…';
        }
        // Immagine quando si condivide il sito (WhatsApp, Facebook): la foto, se no il logo; mai quella di inm35.it se c'è altro.
        $shareImage = $photos[0] ?? $logo ?? asset('images/og-hub-core.png');
        $favicon = $logo ?: 'data:image/svg+xml,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="14" fill="'.$primary.'"/><text x="32" y="44" font-family="Arial,sans-serif" font-size="36" font-weight="700" fill="#fff" text-anchor="middle">'.e($initial).'</text></svg>');
    @endphp
    @php
        // Opzioni a 1 €: SEO (titolo, descrizione, parole, testi delle foto) e «Fatti trovare dall'IA».
        $seo = $lang === $base ? \M35\HubSitebuilder\Services\SiteAddons::data($site, 'seo') : [];
        $aiOn = \M35\HubSitebuilder\Services\SiteAddons::active($site, 'ai');
        $alts = $seo['alts'] ?? [];
        $alt = fn (int $i) => $alts[$i] ?? ($tenant->name.($i ? ' — '.$t('foto').' '.($i + 1) : ''));
        if (! empty($seo['description'])) { $description = $seo['description']; }
    @endphp
    <title>{{ $seo['title'] ?? ($tenant->name.' — '.$tagline) }}</title>
    <meta name="description" content="{{ $description }}">
    @if (! empty($seo['keywords']))<meta name="keywords" content="{{ implode(', ', $seo['keywords']) }}">@endif
    @if ($aiOn)<link rel="alternate" type="text/plain" title="llms.txt" href="{{ route('site.public.llms', $tenant) }}">@endif
    <link rel="canonical" href="{{ $siteUrl }}">
    @if (count($langs))
        <link rel="alternate" hreflang="{{ $base }}" href="{{ $langUrl($base) }}">
        @foreach ($langs as $l)<link rel="alternate" hreflang="{{ $l }}" href="{{ $langUrl($l) }}">@endforeach
        <link rel="alternate" hreflang="x-default" href="{{ $langUrl($base) }}">
    @endif
    <meta property="og:title" content="{{ $tenant->name }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="{{ \M35\HubSitebuilder\Services\SiteTranslations::LANGS[$lang][3] ?? 'it_IT' }}">
    <meta property="og:url" content="{{ $siteUrl }}">
    <meta property="og:image" content="{{ $shareImage }}">
    <meta property="og:image:alt" content="{{ $tenant->name }}">
    <meta property="og:site_name" content="{{ $tenant->name }}">
    <meta name="twitter:card" content="{{ count($photos) ? 'summary_large_image' : 'summary' }}">
    <meta name="twitter:description" content="{{ $description }}">
    <link rel="icon" href="{{ $favicon }}">
    <link rel="apple-touch-icon" href="{{ $logo ?: asset('pwa/apple-touch-icon.png') }}">
    <meta name="twitter:title" content="{{ $tenant->name }}">
    <meta name="twitter:image" content="{{ $shareImage }}">
    @unless ($site->isLive())<meta name="robots" content="noindex">@endunless
    <meta name="theme-color" content="{{ $primary }}">
    <script type="application/ld+json">{!! json_encode(array_filter([
        '@'.'context' => 'https://schema.org',
        '@type' => ['ente' => 'Organization', 'privato' => 'Person'][$tenant->type] ?? 'LocalBusiness',
        'name' => $tenant->name,
        'description' => $tagline,
        'url' => $siteUrl,
        'areaServed' => $info['area'] ?? null,
        'openingHours' => $hours ?: null,
        'telephone' => $tenant->phone,
        'address' => $tenant->address,
        'image' => $photos[0] ?? $logo,
        'logo' => $logo,
        'vatID' => $vat,
        'sameAs' => array_values($socials) ?: null,
    ] + ($aiOn ? array_diff_key(\M35\HubSitebuilder\Services\SiteAddons::structuredData($tenant, $site, $answers), ['faq' => 1]) : [])), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
    @if ($aiOn && ($faqLd = \M35\HubSitebuilder\Services\SiteAddons::structuredData($tenant, $site, $answers)['faq'] ?? null))<script type="application/ld+json">{!! json_encode($faqLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>@endif
    <link href="{{ \App\Support\BrandFonts::cssUrl($brandFont) }}" rel="stylesheet">
    <style>
        :root {
            --primary: {{ $primary }};
            --primary-dark: color-mix(in srgb, var(--primary) 70%, #000);
            --primary-soft: color-mix(in srgb, var(--primary) 12%, {{ $dark ? '#0d0f14' : '#fff' }});
            --ink: {{ $colori['testo'] ?? ($dark ? '#eef0f5' : '#14161a') }};
            --paper: {{ $colori['sfondo'] ?? ($dark ? '#0d0f14' : '#ffffff') }};
            --tasto: {{ $colori['tasto'] ?? $primary }};
            --soft: {{ $dark ? '#161922' : '#f7f7f4' }};
            --card: {{ $dark ? '#1b1f2a' : '#ffffff' }};
            --muted: {{ $dark ? '#a4a9b6' : '#5b6169' }};
            --line: {{ $dark ? '#2a2f3c' : '#ecece8' }};
            --radius: {{ in_array($styleKey, ['amichevole'], true) ? '26px' : (in_array($styleKey, ['classico', 'tech'], true) ? '10px' : '18px') }};
            --font-display: {!! $brandFont['display'] !!};
            --font-body: {!! $brandFont['body'] !!};
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html { scroll-behavior: smooth; }
        body { font-family: var(--font-body), system-ui, sans-serif; color: var(--ink); background: var(--paper); line-height: 1.6; -webkit-font-smoothing: antialiased; }
        img { max-width: 100%; display: block; }
        a { color: inherit; }
        h1, h2, h3 { font-family: var(--font-display), sans-serif; letter-spacing: -.01em; text-wrap: balance; line-height: 1.15; }
        .wrap { max-width: 1100px; margin: 0 auto; padding: 0 16px; }
        @media (min-width: 700px) { .wrap { padding: 0 28px; } }

        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 52px; padding: 0 26px; border-radius: 999px; font-weight: 700; font-size: 1rem; text-decoration: none; background: var(--tasto, var(--primary)); color: #fff; border: 2px solid transparent; transition: transform .15s, box-shadow .15s; box-shadow: 0 10px 24px color-mix(in srgb, var(--tasto, var(--primary)) 35%, transparent); }
        .btn:hover { transform: translateY(-2px); }
        .btn.ghost { background: rgba(255,255,255,.14); border-color: rgba(255,255,255,.55); box-shadow: none; backdrop-filter: blur(6px); }
        .btn.wa { background: #1fa855; box-shadow: 0 10px 24px rgba(31,168,85,.3); }
        .btn.light { background: #fff; color: var(--primary-dark); box-shadow: none; }

        /* Barra in alto */
        .top { position: sticky; top: 0; z-index: 30; background: color-mix(in srgb, var(--paper) 88%, transparent); backdrop-filter: blur(10px); border-bottom: 1px solid var(--line); }
        .top .wrap { display: flex; align-items: center; justify-content: space-between; gap: 12px; min-height: 60px; }
        .brand { display: flex; align-items: center; gap: 10px; font-family: var(--font-display); font-weight: 700; text-decoration: none; font-size: 1.05rem; min-width: 0; }
        .brand span:last-child { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .mono { flex: none; width: 38px; height: 38px; border-radius: 12px; display: grid; place-items: center; background: var(--primary); color: #fff; font-weight: 800; }
        .top nav { display: none; gap: 22px; font-weight: 600; font-size: .95rem; }
        .top nav a { text-decoration: none; color: var(--muted); }
        .top nav a:hover { color: var(--ink); }
        .top .btn { min-height: 42px; padding: 0 18px; font-size: .9rem; box-shadow: none; white-space: nowrap; flex: none; }
        /* Sul telefono i tasti sono già nella barra in basso. */
        @media (max-width: 759px) { body.has-dock .top .btn { display: none; } }
        @media (min-width: 860px) { .top nav { display: flex; } }
        /* Lingue del sito: piccole sigle sempre visibili, anche sul telefono. */
        .langs { display: flex; gap: 2px; flex: none; font-size: .78rem; font-weight: 700; margin-left: auto; }
        .langs a { padding: 6px 7px; border-radius: 8px; color: var(--muted); text-decoration: none; }
        .langs a[aria-current] { background: var(--primary-soft); color: var(--ink); }

        /* Hero */
        .hero { position: relative; overflow: hidden; color: #fff; background: linear-gradient(135deg, var(--primary-dark), #0d0f14); }
        .hero-bg { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; opacity: .9; }
        .hero-scrim { position: absolute; inset: 0; background: linear-gradient(180deg, rgba(0,0,0,.25), rgba(0,0,0,.65)), radial-gradient(circle at 15% 85%, color-mix(in srgb, var(--primary) 55%, transparent), transparent 55%); }
        .hero-inner { position: relative; z-index: 2; padding-top: 72px; padding-bottom: 120px; }
        .hero-inner > * { max-width: 720px; }
        .eyebrow { display: inline-flex; align-items: center; gap: 8px; font-size: .78rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; background: rgba(255,255,255,.14); border: 1px solid rgba(255,255,255,.3); padding: 7px 14px; border-radius: 99px; margin-bottom: 18px; }
        .hero h1 { font-size: clamp(2.1rem, 6.4vw, 3.6rem); margin-bottom: 16px; }
        .hero p.lead { font-size: 1.08rem; opacity: .92; max-width: 560px; margin-bottom: 26px; }
        .hero-actions { display: flex; flex-wrap: wrap; gap: 12px; }
        /* Foto in alto sempre intera: sul telefono in cornice sotto il titolo; al computer anche come sfondo se è larga. */
        .hero.has-photo .hero-bg { filter: blur(26px) saturate(1.1); transform: scale(1.15); opacity: .75; }
        .hero-shot { position: relative; display: block; margin: 30px auto 0; width: auto; height: auto; max-width: 100%; max-height: 380px; border-radius: 22px; border: 4px solid rgba(255,255,255,.85); box-shadow: 0 24px 60px rgba(0,0,0,.35); cursor: zoom-in; }
        /* Senza foto confuse dietro: sfondo coi colori del sito, luci morbide e una trama leggera. */
        .hm-split, .hm-brand { background: radial-gradient(circle at 85% 20%, color-mix(in srgb, var(--primary) 55%, transparent), transparent 45%), radial-gradient(circle at 10% 90%, color-mix(in srgb, var(--primary) 35%, transparent), transparent 50%), linear-gradient(135deg, var(--primary-dark), #0b0d12); }
        .hm-split .hero-scrim, .hm-brand .hero-scrim { background: radial-gradient(rgba(255,255,255,.07) 1px, transparent 1px) 0 0 / 22px 22px; }
        .hero-media { position: relative; margin: 30px auto 0; max-width: 520px; }
        .hero-media .hero-shot { margin: 0 auto; }
        .hm-split .hero-shot { width: 100%; max-height: none; aspect-ratio: 4 / 3; object-fit: cover; }
        .hm-split .hero-media:not(.collage) .hero-shot { aspect-ratio: auto; max-height: 420px; width: auto; }
        .hero-mini { display: none; }
        .hero-badge { position: absolute; left: -10px; bottom: 18px; background: #fff; color: #14161a; font-weight: 800; font-size: .88rem; padding: 10px 14px; border-radius: 14px; box-shadow: 0 14px 30px rgba(0,0,0,.25); }
        .hero-trust { display: flex; flex-wrap: wrap; gap: 8px 18px; margin-top: 18px; font-size: .92rem; opacity: .95; }
        .hero-trust a { text-decoration: none; }
        .hero-stars { color: #fbbf24; letter-spacing: 1px; }
        .hero-chips { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 20px; }
        .hero-chips span { background: rgba(255,255,255,.12); border: 1px solid rgba(255,255,255,.25); border-radius: 99px; padding: 8px 14px; font-weight: 600; font-size: .9rem; backdrop-filter: blur(6px); }
        .hero-card { display: none; }
        /* Disegno a tema: parte in alto chiara e moderna, testo scuro, disegno grande accanto al titolo. */
        .hm-art { color: var(--ink); background: radial-gradient(circle at 90% 10%, color-mix(in srgb, var(--primary) 18%, transparent), transparent 45%), linear-gradient(170deg, var(--primary-soft), var(--paper) 85%); }
        .hm-art .hero-scrim { background: radial-gradient(color-mix(in srgb, var(--primary) 14%, transparent) 1px, transparent 1px) 0 0 / 24px 24px; opacity: .7; }
        .hm-art .eyebrow, .hm-art .hero-open { background: var(--card); border-color: color-mix(in srgb, var(--primary) 25%, var(--line)); color: var(--primary-dark); }
        .hm-art h1 { color: var(--ink); }
        .hm-art p.lead { color: var(--muted); opacity: 1; }
        .hm-art .btn.ghost { background: var(--card); color: var(--ink); border-color: var(--line); }
        .hm-art .hero-trust { color: var(--muted); }
        .hero-art { position: relative; margin: 26px auto 0; max-width: min(320px, 86vw); }
        /* Il logo del cliente sulla figura: il sito sembra subito suo, anche senza foto. */
        .hero-logo { position: absolute; left: 0; bottom: 6%; width: 34%; aspect-ratio: 1; display: grid; place-items: center; padding: 10%; background: #fff; border-radius: 24%; box-shadow: 0 18px 40px rgba(0,0,0,.18), 0 0 0 6px color-mix(in srgb, var(--primary) 18%, transparent); animation: heroFloat 7s ease-in-out infinite reverse; }
        .hero-logo img { width: 100%; height: 100%; object-fit: contain; filter: none !important; animation: none !important; }
        .hero-art img { width: 100%; height: auto; filter: drop-shadow(0 24px 40px color-mix(in srgb, var(--primary) 22%, transparent)); animation: heroFloat 7s ease-in-out infinite; }
        @keyframes heroFloat { 50% { transform: translateY(-10px); } }
        @media (prefers-reduced-motion: reduce) { .hero-art img { animation: none; } }
        @media (min-width: 900px) {
            .hm-bg .hero-bg { filter: none; transform: none; opacity: .9; }
            .hero:not(.framed) .hero-media { display: none; }
            .hm-art .hero-art { margin: 0; max-width: none; }
            .hero.framed .hero-inner, .hm-brand .hero-inner, .hm-art .hero-inner { display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(0, .9fr); gap: 56px; align-items: center; }
            .hero.framed .hero-media { margin: 0; max-width: none; }
            .hero.framed .hero-media:not(.collage) .hero-shot { max-width: 100%; max-height: 460px; }
            .hero-media.collage { display: grid; grid-template-columns: 2fr 1fr; grid-template-rows: 1fr 1fr; gap: 12px; }
            .hero-media.collage .hero-shot { grid-row: span 2; height: 100%; aspect-ratio: auto; min-height: 340px; }
            .hero-media.collage .hero-mini { display: block; width: 100%; height: 100%; object-fit: cover; border-radius: 18px; border: 3px solid rgba(255,255,255,.85); cursor: zoom-in; }
            .hero-card { display: grid; place-items: center; gap: 18px; justify-self: center; width: min(360px, 100%); aspect-ratio: 1; border-radius: 32px; background: rgba(255,255,255,.1); border: 1px solid rgba(255,255,255,.25); backdrop-filter: blur(10px); box-shadow: 0 30px 70px rgba(0,0,0,.35); padding: 34px; text-align: center; }
            .hero-card img { max-width: 70%; max-height: 60%; object-fit: contain; border-radius: 18px; background: #fff; padding: 14px; }
            .hero-card b { font-family: var(--font-display); font-size: 7rem; line-height: 1; }
            .hero-card span { font-family: var(--font-display); font-weight: 700; font-size: 1.2rem; }
        }
        .wave { position: absolute; left: 0; right: 0; bottom: -1px; width: 100%; height: 70px; z-index: 3; display: block; }

        /* Sezioni */
        .section { padding: 64px 0; }
        .section.soft { background: var(--soft); }
        .head { text-align: center; max-width: 640px; margin: 0 auto 34px; }
        .kicker { color: var(--primary); font-weight: 800; letter-spacing: .1em; text-transform: uppercase; font-size: .78rem; display: block; margin-bottom: 8px; }
        .head h2 { font-size: clamp(1.6rem, 4.5vw, 2.3rem); }
        @media (min-width: 700px) { .section { padding: 88px 0; } }

        .strengths { display: grid; gap: 16px; margin-top: -20px; }
        .strength { background: var(--card); border: 1px solid var(--line); border-radius: var(--radius); padding: 24px; box-shadow: 0 14px 34px rgba(16,18,24,.06); }
        .ico { width: 56px; height: 56px; border-radius: 16px; display: grid; place-items: center; font-size: 1.7rem; background: var(--primary-soft); margin-bottom: 14px; }
        .strength h3 { font-size: 1.15rem; margin-bottom: 6px; }
        .strength p { color: var(--muted); }
        @media (min-width: 760px) { .strengths { grid-template-columns: repeat(3, 1fr); } }

        .services { display: grid; gap: 14px; grid-template-columns: repeat(auto-fit, minmax(min(290px, 100%), 1fr)); }
        .service { position: relative; background: var(--card); border: 1px solid var(--line); border-radius: var(--radius); padding: 22px; display: flex; gap: 16px; align-items: flex-start; transition: transform .2s, box-shadow .2s, border-color .2s; overflow: hidden; }
        .service::after { content: ''; position: absolute; left: 0; top: 0; bottom: 0; width: 4px; background: var(--primary); opacity: 0; transition: opacity .2s; }
        .service:hover { transform: translateY(-3px); box-shadow: 0 16px 34px rgba(16,18,24,.08); border-color: color-mix(in srgb, var(--primary) 35%, var(--line)); }
        .service:hover::after { opacity: 1; }
        .service .ico { flex: none; margin: 0; width: 50px; height: 50px; font-size: 1.5rem; }
        .service h3 { font-size: 1.08rem; margin-bottom: 4px; }
        .service p { color: var(--muted); font-size: .95rem; }
        .brands { margin-top: 26px; text-align: center; }
        .brands h3 { font-size: .85rem; letter-spacing: .08em; text-transform: uppercase; color: var(--muted); margin-bottom: 12px; }
        .brands ul { list-style: none; padding: 0; margin: 0; display: flex; flex-wrap: wrap; justify-content: center; align-items: center; gap: 10px; }
        .brands li { background: var(--card); border: 1px solid var(--line); border-radius: 99px; padding: 8px 16px; font-weight: 700; max-width: 100%; overflow-wrap: anywhere; }
        .brands li.has-logo { background: #fff; border-radius: 16px; padding: 8px 14px; display: flex; align-items: center; }
        .brands li.has-logo img { display: block; height: 44px; width: auto; max-width: 130px; object-fit: contain; }

        .about { display: grid; gap: 28px; align-items: center; }
        .about-art { position: relative; aspect-ratio: 1; max-width: min(340px, 60vw); width: 100%; margin: 0 auto; border-radius: 32px; background: linear-gradient(135deg, var(--primary), var(--primary-dark)); display: grid; place-items: center; color: #fff; overflow: hidden; }
        .about-art b { font-family: var(--font-display); font-size: clamp(6rem, 22vw, 9rem); line-height: 1; opacity: .95; }
        .about-art::before, .about-art::after { content: ''; position: absolute; border-radius: 50%; border: 2px solid rgba(255,255,255,.25); }
        .about-art::before { width: 70%; height: 70%; top: -18%; right: -18%; }
        .about-art::after { width: 50%; height: 50%; bottom: -12%; left: -12%; background: rgba(255,255,255,.08); }
        .about-text h2 { font-size: clamp(1.6rem, 4.5vw, 2.3rem); margin-bottom: 14px; }
        .about-text p { color: var(--muted); font-size: 1.08rem; }
        @media (min-width: 820px) { .about { grid-template-columns: 1fr 1.2fr; gap: 56px; } }

        .faq { max-width: 760px; margin: 0 auto; display: grid; gap: 12px; }
        .faq details { background: var(--card); border: 1px solid var(--line); border-radius: var(--radius); padding: 0 20px; }
        .faq summary { list-style: none; cursor: pointer; font-weight: 700; min-height: 60px; display: flex; align-items: center; justify-content: space-between; gap: 14px; }
        .faq summary::-webkit-details-marker { display: none; }
        .faq summary::after { content: '+'; flex: none; width: 30px; height: 30px; border-radius: 50%; display: grid; place-items: center; background: var(--primary-soft); color: var(--primary); font-size: 1.2rem; transition: transform .2s; }
        .faq details[open] summary::after { transform: rotate(45deg); }
        .faq details p { color: var(--muted); padding-bottom: 18px; }

        .band { position: relative; overflow: hidden; border-radius: 28px; padding: 44px 24px; text-align: center; color: #fff; background: linear-gradient(135deg, var(--primary), var(--primary-dark)); }
        .band::before { content: ''; position: absolute; width: 320px; height: 320px; border-radius: 50%; right: -90px; top: -120px; background: rgba(255,255,255,.1); }
        .band::after { content: ''; position: absolute; width: 220px; height: 220px; border-radius: 50%; left: -70px; bottom: -110px; border: 2px solid rgba(255,255,255,.2); }
        .band h2 { position: relative; font-size: clamp(1.5rem, 4.4vw, 2.2rem); margin-bottom: 22px; }
        .band .hero-actions { position: relative; justify-content: center; }

        .contacts { display: grid; gap: 14px; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); }
        .contact { display: flex; align-items: center; gap: 14px; background: var(--card); border: 1px solid var(--line); border-radius: var(--radius); padding: 18px; text-decoration: none; min-height: 76px; }
        .contact .ico { margin: 0; width: 48px; height: 48px; font-size: 1.35rem; flex: none; }
        .contact small { display: block; color: var(--muted); font-size: .82rem; }
        .contact b { overflow-wrap: anywhere; }

        /* Footer */
        footer { background: #0f1117; color: #c8ccd6; padding: 56px 0 calc(28px + env(safe-area-inset-bottom)); }
        .foot { display: grid; gap: 32px; grid-template-columns: minmax(0, 1fr); }
        .foot .brand span:last-child { white-space: normal; overflow: visible; }
        .foot li, .foot p { overflow-wrap: anywhere; }
        .foot .brand { color: #fff; margin-bottom: 12px; }
        .foot p { color: #9aa0ad; font-size: .95rem; max-width: 340px; }
        .foot h4 { color: #fff; font-size: .82rem; letter-spacing: .1em; text-transform: uppercase; margin-bottom: 12px; }
        .foot ul { list-style: none; display: grid; gap: 8px; }
        .foot a { text-decoration: none; color: #c8ccd6; }
        .foot a:hover { color: #fff; }
        .legal { margin-top: 40px; padding-top: 20px; border-top: 1px solid #262a35; display: flex; flex-wrap: wrap; gap: 8px 18px; justify-content: space-between; font-size: .85rem; color: #8a90a0; }
        .legal a { color: #c8ccd6; }
        .made { display: inline-flex; align-items: center; gap: 6px; }
        .made b { color: #fff; }
        @media (min-width: 760px) { .foot { grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr) minmax(0, 1fr); } }

        /* Logo, foto, galleria, recensioni, dove e quando */
        .mono.logo { object-fit: contain; background: #fff; padding: 3px; border: 1px solid var(--line); }
        .about-art.photo { background: var(--soft); }
        .about-art.photo::before, .about-art.photo::after { display: none; }
        /* Foto sempre intere e tutte della stessa misura: lo spazio che avanza è la stessa foto, sfocata. */
        /* Foto piene nella card. La card segue la forma della foto (mosaico sfalsato): grandi e poco tagliate. */
        .about-art.photo { cursor: zoom-in; }
        .about-art.logo { background: var(--card); border: 1px solid var(--line); box-shadow: 0 24px 60px rgba(16,18,24,.10); padding: 14%; }
        .about-art.logo img { width: 100%; height: 100%; object-fit: contain; position: relative; z-index: 1; }
        .about-art.logo::before { border-color: var(--primary-soft); } .about-art.logo::after { background: var(--primary-soft); border-color: transparent; }
        .about-art.photo img { width: 100%; height: 100%; object-fit: cover; }
        .about-art.photo.wide { aspect-ratio: 4 / 3; max-width: min(480px, 100%); }
        .about-art.photo.tall { aspect-ratio: 3 / 4; max-width: min(360px, 80vw); }
        .gallery { display: grid; gap: 10px; grid-template-columns: repeat(2, 1fr); grid-auto-rows: 150px; grid-auto-flow: dense; }
        .shot { position: relative; border: 0; padding: 0; cursor: zoom-in; border-radius: var(--radius); overflow: hidden; background: var(--soft); box-shadow: 0 10px 28px rgba(15, 20, 30, .12); }
        .shot img { width: 100%; height: 100%; object-fit: cover; display: block; transition: transform .6s ease; }
        .shot:hover img { transform: scale(1.06); }
        /* Tocco elegante: sfumatura in basso e icona «ingrandisci», così si capisce che la foto si apre intera. */
        .shot::after { content: ''; position: absolute; inset: auto 0 0 0; height: 45%; background: linear-gradient(180deg, transparent, rgba(0, 0, 0, .38)); pointer-events: none; transition: opacity .3s; }
        .shot::before { content: '⤢'; position: absolute; right: 10px; bottom: 10px; z-index: 1; width: 34px; height: 34px; border-radius: 50%; display: grid; place-items: center; background: rgba(255, 255, 255, .9); color: #14161a; font-size: 1rem; box-shadow: 0 4px 12px rgba(0, 0, 0, .2); transition: transform .3s; }
        .shot:hover::before { transform: scale(1.1); }
        /* La foto piccola si stringe un po' verso il centro, dove di solito c'è il soggetto. */
        .shot.square img { object-position: center 40%; }
        .shot.wide { grid-column: span 2; }
        .shot.tall { grid-row: span 2; }
        @media (min-width: 760px) { .gallery { grid-template-columns: repeat(3, 1fr); grid-auto-rows: 300px; gap: 14px; } }
        .reviews { display: grid; gap: 14px; grid-template-columns: repeat(auto-fit, minmax(min(280px, 100%), 1fr)); }
        .review { background: var(--card); border: 1px solid var(--line); border-radius: var(--radius); padding: 24px; position: relative; }
        .review::before { content: '“'; position: absolute; right: 18px; top: -6px; font-size: 5rem; line-height: 1; color: var(--primary-soft); font-family: Georgia, serif; }
        .stars { color: #f5b301; letter-spacing: 2px; margin-bottom: 8px; }
        .review blockquote { font-size: 1.05rem; }
        .review figcaption { margin-top: 10px; color: var(--muted); font-weight: 700; font-size: .92rem; }
        .where { display: grid; gap: 16px; margin-top: 22px; background: var(--card); border: 1px solid var(--line); border-radius: var(--radius); padding: 20px; }
        .where h3 { font-size: 1.2rem; margin-bottom: 8px; }
        .where p { color: var(--muted); margin-top: 4px; }
        .map { min-height: 220px; border-radius: calc(var(--radius) - 6px); background: linear-gradient(135deg, var(--primary-soft), var(--soft)); display: grid; place-items: center; text-align: center; gap: 8px; padding: 16px; overflow: hidden; }
        .map small { color: var(--muted); font-size: .8rem; }
        .where .sede { margin-top: 10px; }
        .sede-map { display: inline-block; margin-top: 6px; padding: 6px 12px; border-radius: 999px; border: 1px solid var(--line); background: var(--soft); color: var(--text); font: inherit; font-size: .85rem; cursor: pointer; }
        .map iframe { width: 100%; height: 100%; min-height: 260px; border: 0; }
        .map.on { padding: 0; }
        @media (min-width: 760px) { .where { grid-template-columns: 1fr 1.3fr; align-items: center; } }
        .socials { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 14px; }
        .socials a { border: 1px solid #343a48; border-radius: 99px; padding: 8px 14px; font-size: .88rem; min-height: 40px; display: inline-flex; align-items: center; }
        .lightbox { position: fixed; inset: 0; z-index: 60; background: rgba(5,6,10,.92); display: none; place-items: center; padding: 16px; }
        .lightbox.on { display: grid; }
        .lightbox img { max-width: 100%; max-height: 86vh; border-radius: 14px; }
        .lightbox button { position: absolute; top: calc(12px + env(safe-area-inset-top)); right: 12px; width: 48px; height: 48px; border-radius: 50%; border: 0; background: rgba(255,255,255,.15); color: #fff; font-size: 1.4rem; cursor: pointer; }

        /* Offerte e acquisti (promo e servizi già pubblicati su inm35.it) */
        /* Schede di misura fissa e centrate: anche con una sola offerta non diventano enormi. */
        .cards { display: grid; gap: 14px; grid-template-columns: repeat(auto-fit, minmax(min(250px, 100%), 320px)); justify-content: center; }
        .card { display: flex; flex-direction: column; background: var(--card); border: 1px solid var(--line); border-radius: var(--radius); overflow: hidden; text-decoration: none; transition: transform .2s, box-shadow .2s; }
        .card:hover { transform: translateY(-3px); box-shadow: 0 16px 34px rgba(16,18,24,.08); }
        .card-img { position: relative; aspect-ratio: 4/3; background: linear-gradient(135deg, var(--primary), var(--primary-dark)); display: grid; place-items: center; color: #fff; font-weight: 800; text-align: center; padding: 0; }
        .card-img span { padding: 16px; font-family: var(--font-display); font-size: 1.2rem; }
        .card-img img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
        .card-img em { position: absolute; top: 10px; left: 10px; font-style: normal; background: #fff; color: var(--primary-dark); font-weight: 800; font-size: .75rem; padding: 5px 10px; border-radius: 99px; }
        .card-body { padding: 16px 18px 18px; display: flex; flex-direction: column; gap: 4px; flex: 1; }
        .card-body h3 { font-size: 1.05rem; }
        .card-body p { color: var(--muted); font-size: .92rem; }
        .card-body .price { color: var(--ink); font-weight: 800; font-size: 1.15rem; }
        .card-cta { margin-top: auto; padding-top: 8px; color: var(--primary); font-weight: 800; }
        .card.news details { margin: 4px 0; } .card.news summary { cursor: pointer; color: var(--primary); font-weight: 700; }
        .card.news .news-text { margin-top: 8px; color: var(--muted, #555); font-size: .95rem; line-height: 1.55; }
        .more { text-align: center; margin-top: 18px; }
        .more a { display: inline-flex; align-items: center; min-height: 48px; font-weight: 700; color: var(--primary); }
        .open-now { display: inline-flex; align-items: center; gap: 8px; font-weight: 700; }
        .open-now::before { content: ''; width: 10px; height: 10px; border-radius: 50%; background: #9aa0ad; }
        .open-now.is-open::before { background: #22c55e; box-shadow: 0 0 0 4px rgba(34,197,94,.25); }
        .open-now:empty { display: none; }
        .hero-open { background: rgba(255,255,255,.14); border: 1px solid rgba(255,255,255,.3); padding: 7px 14px; border-radius: 99px; font-size: .85rem; margin: 0 0 18px 8px; }

        /* Barra fissa su telefono */
        .dock { position: fixed; left: 0; right: 0; bottom: 0; z-index: 40; display: flex; gap: 10px; padding: 10px 16px calc(10px + env(safe-area-inset-bottom)); background: color-mix(in srgb, var(--paper) 92%, transparent); backdrop-filter: blur(10px); border-top: 1px solid var(--line); }
        .dock .btn { flex: 1; min-height: 50px; padding: 0 12px; box-shadow: none; }
        body.has-dock { padding-bottom: 76px; }
        @media (min-width: 760px) { .dock { display: none; } body.has-dock { padding-bottom: 0; } }

        /* Comparsa morbida scorrendo (solo con JavaScript e senza «riduci movimento») */
        .js .rv { opacity: 0; transform: translateY(22px); transition: opacity .6s ease, transform .6s ease; }
        .js .rv.in { opacity: 1; transform: none; }
        @media (prefers-reduced-motion: reduce) { .js .rv { opacity: 1; transform: none; transition: none; } html { scroll-behavior: auto; } }
    </style>
    <script>document.documentElement.classList.add('js');</script>
@include('layouts.partials.ui')
</head>
<body class="{{ $tel ? 'has-dock' : '' }}" @if ($schedule) data-schedule='@json($schedule)' data-open-labels='@json(\M35\HubSitebuilder\Services\SiteTranslations::openNowLabels($lang))' @endif>
@if (! empty($anteprimaJunior))
<div role="note" style="position:sticky;top:0;z-index:100;padding:10px 14px;background:#4c2fe0;color:#fff;font:700 .9rem/1.3 system-ui,sans-serif;text-align:center">👀 {{ __('Anteprima della bozza di Junior: online non è cambiato ancora niente.') }}</div>
@endif

<header class="top">
    <div class="wrap">
        <a class="brand" href="#top">@if ($logo)<img class="mono logo" src="{{ $logo }}" alt="">@else<span class="mono">{{ $initial }}</span>@endif<span>{{ $tenant->name }}</span></a>
        <nav aria-label="{{ $t('Sezioni') }}">
            @if (count($services))<a href="#servizi">{{ $t('Servizi') }}</a>@endif
            @if ($about)<a href="#chi-siamo">{{ $t('Chi siamo') }}</a>@endif
            @if ($promos->isNotEmpty())<a href="#offerte">{{ $t('Offerte') }}</a>@endif
            @if ($ads->isNotEmpty())<a href="#annunci">{{ $t('Annunci') }}</a>@endif
            @if ($news->isNotEmpty())<a href="#novita">{{ $t('Novità') }}</a>@endif
            @if ($shop->isNotEmpty())<a href="#acquista">{{ $t('Acquista') }}</a>@endif
            @if (count($photos) > 1)<a href="#foto">{{ $t('Foto') }}</a>@endif
            @if (count($faq))<a href="#domande">{{ $t('Domande') }}</a>@endif
            @if ($hasContacts)<a href="#contatti">{{ $t('Contatti') }}</a>@endif
        </nav>
        @if (count($langs))
            <div class="langs" aria-label="{{ $t('Lingua') }}">@foreach ([$base, ...$langs] as $l)<a href="{{ $langUrl($l) }}" hreflang="{{ $l }}" lang="{{ $l }}" @if ($l === $lang) aria-current="true" @endif>{{ strtoupper($l) }}</a>@endforeach</div>
        @endif
        @if ($hasContacts)<a class="btn" href="{{ $ctaUrl }}">{{ \Illuminate\Support\Str::limit($ctaLabel, 22) }}</a>@endif
    </div>
</header>

<section class="hero hm-{{ $heroMode }}{{ count($photos) ? ' has-photo' : '' }}{{ $heroFramed ? ' framed' : '' }}" id="top">
    @if ($heroVisual)
        <img class="hero-bg" src="{{ $heroVisual }}" alt="">
    @endif
    <div class="hero-scrim"></div>
    <div class="wrap hero-inner">
        <div class="hero-text">
        <span class="eyebrow">{{ $tenant->name }}</span>
        @if ($schedule)<span class="open-now hero-open" data-open-now></span>@endif
        <h1>{{ $tagline }}</h1>
        @if ($lead)<p class="lead">{{ $lead }}</p>@endif
        <div class="hero-actions">
            @if ($hasContacts)<a class="btn" href="{{ $ctaUrl }}">{{ $ctaLabel }}</a>@endif
            @if ($waUrl && $ctaUrl !== $waUrl)<a class="btn ghost" href="{{ $waUrl }}" target="_blank" rel="noopener">WhatsApp</a>@endif
            @if (count($services))<a class="btn ghost" href="#servizi">{{ $t('Cosa offriamo') }}</a>@endif
        </div>
        @if ($ratingCount || $tenant->address)
            <div class="hero-trust">
                @if ($ratingCount)<a href="#recensioni"><b class="hero-stars">★★★★★</b> {{ $ratingCount }} {{ $t($ratingCount === 1 ? 'recensione' : 'recensioni') }}</a>@endif
                @if ($tenant->address)<span>📍 {{ preg_match('/\p{L}/u', $town = trim(\Illuminate\Support\Str::afterLast(trim(preg_replace('/\d{5}/', '', $tenant->address)), ','))) ? \Illuminate\Support\Str::limit($town, 40) : \Illuminate\Support\Str::limit($tenant->address, 40) }}</span>@endif
            </div>
        @endif
        @if ($heroMode === 'brand' && count($services))
            <div class="hero-chips" aria-hidden="true">
                @foreach (array_slice($services, 0, 4) as $sv)<span>{{ $sv['icon'] }} {{ \Illuminate\Support\Str::limit($sv['name'], 28) }}</span>@endforeach
            </div>
        @endif
        </div>
        @if (count($photos) && in_array($heroMode, ['bg', 'split'], true))
            <div class="hero-media{{ $heroCollage ? ' collage' : '' }}">
                <img class="hero-shot" src="{{ $photos[0] }}" alt="{{ $alt(0) }}" data-full="{{ $photos[0] }}">
                @foreach ($heroCollage as $ci => $cp)<img class="hero-mini m{{ $ci }}" src="{{ $cp }}" alt="{{ $alt($ci + 2) }}" data-full="{{ $cp }}" loading="lazy">@endforeach
                @if ($ratingCount)<span class="hero-badge">⭐ {{ $t('Clienti soddisfatti') }}</span>@endif
            </div>
        @elseif ($heroMode === 'art')
            <div class="hero-art"><img src="{{ $heroArt }}" alt="" width="800" height="640">@if ($logo)<span class="hero-logo"><img src="{{ $logo }}" alt="{{ $tenant->name }}"></span>@endif</div>
        @elseif ($heroMode === 'brand')
            <div class="hero-card" aria-hidden="true">
                @if ($logo)<img src="{{ $logo }}" alt="">@else<b>{{ $initial }}</b>@endif
                <span>{{ $tenant->name }}</span>
            </div>
        @endif
    </div>
    <svg class="wave" viewBox="0 0 1440 70" preserveAspectRatio="none" aria-hidden="true"><path fill="{{ count($strengths) ? ($dark ? '#0d0f14' : '#ffffff') : ($dark ? '#0d0f14' : '#ffffff') }}" d="M0,40 C240,80 480,0 720,24 C960,48 1200,70 1440,30 L1440,70 L0,70 Z"/></svg>
</section>

@if (count($strengths))
<section class="section" style="padding-top:40px" aria-label="{{ $t('Perché sceglierci') }}">
    <div class="wrap">
        <div class="head rv"><span class="kicker">{{ $t('Perché sceglierci') }}</span></div>
        <div class="strengths">
            @foreach ($strengths as $s)
                <div class="strength rv"><div class="ico" aria-hidden="true">{{ $s['icon'] }}</div><h3>{{ $s['title'] }}</h3><p>{{ $s['text'] }}</p></div>
            @endforeach
        </div>
    </div>
</section>
@endif

@if (count($services))
<section class="section soft" id="servizi">
    <div class="wrap">
        <div class="head rv"><span class="kicker">{{ $t('Servizi') }}</span><h2>{{ $t('Cosa offriamo') }}</h2></div>
        <div class="services">
            @foreach ($services as $service)
                <div class="service rv">
                    <div class="ico" aria-hidden="true">{{ $service['icon'] }}</div>
                    <div><h3>{{ $service['name'] }}</h3>@if ($service['line'])<p>{{ $service['line'] }}</p>@endif</div>
                </div>
            @endforeach
        </div>
        @php($brandNames = (array) ($site->answers['brands'] ?? $answers['brands'] ?? []))
        @if (count($brandNames))
            <div class="brands rv">
                <h3>{{ $t('Marchi trattati') }}</h3>
                <ul>
                    @php($brandLogos = (array) ($site->answers['brand_logos'] ?? []))
                    @foreach ($brandNames as $brandName)
                        @php($brandLogo = $brandLogos[\Illuminate\Support\Str::lower($brandName)] ?? null)
                        @if ($brandLogo)
                            <li class="has-logo"><img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($brandLogo) }}" alt="{{ $brandName }}" title="{{ $brandName }}" loading="lazy"></li>
                        @else
                            <li>{{ $brandName }}</li>
                        @endif
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</section>
@endif

@if ($about)
<section class="section" id="chi-siamo">
    <div class="wrap about">
        @if ($aboutPhoto)<div class="about-art photo {{ $shapes[1] ?? 'square' }} rv" data-full="{{ $aboutPhoto }}"><img src="{{ $aboutPhoto }}" alt="{{ $alt(1) }}" loading="lazy"></div>@elseif ($logo)<div class="about-art logo rv" aria-hidden="true"><img src="{{ $logo }}" alt="" loading="lazy"></div>@else<div class="about-art rv" aria-hidden="true"><b>{{ $initial }}</b></div>@endif
        <div class="about-text rv"><span class="kicker">{{ $t('Chi siamo') }}</span><h2>{{ $tenant->name }}</h2><p>{{ $about }}</p></div>
    </div>
</section>
@endif

@if ($promos->isNotEmpty())
<section class="section soft" id="offerte">
    <div class="wrap">
        <div class="head rv"><span class="kicker">{{ $t('Offerte del momento') }}</span><h2>{{ $t('Approfittane adesso') }}</h2></div>
        <div class="cards">
            @foreach ($promos as $promo)
                <a class="card rv" href="{{ route('promo.show', [$tenant, $promo]) }}">
                    <div class="card-img">@if ($promo->imageUrl())<img src="{{ $promo->imageUrl() }}" alt="{{ $promo->title }}" loading="lazy">@else<span>{{ \Illuminate\Support\Str::limit($promo->title, 40) }}</span>@endif<em>Promo</em></div>
                    <div class="card-body">
                        <h3>{{ $promo->title }}</h3>
                        @if (! $promo->always_active && $promo->ends_at)<p>{{ $t('Fino al') }} {{ $promo->ends_at->format('d/m') }}</p>@endif
                        <span class="card-cta">{{ $t('Scopri') }} →</span>
                    </div>
                </a>
            @endforeach
        </div>
        <p class="more rv"><a href="{{ route('promo.archive', $tenant) }}">{{ $t('Tutte le offerte') }}</a></p>
    </div>
</section>
@endif

@if ($shop->isNotEmpty())
<section class="section" id="acquista">
    <div class="wrap">
        <div class="head rv"><span class="kicker">{{ $t('Acquista online') }}</span><h2>{{ $t('Paghi subito, in sicurezza') }}</h2></div>
        <div class="cards">
            @foreach ($shop as $item)
                <a class="card rv" href="{{ route('services.public.show', [$tenant, $item]) }}">
                    <div class="card-img">@if ($item->coverImageUrl())<img src="{{ $item->coverImageUrl() }}" alt="{{ $item->title }}" loading="lazy">@else<span>{{ \Illuminate\Support\Str::limit($item->title, 40) }}</span>@endif @if ($item->onPromo())<em>{{ $t('In promo') }}</em>@endif</div>
                    <div class="card-body">
                        <h3>{{ $item->title }}</h3>
                        <p class="price">{{ $item->amountEuros() }} €</p>
                        <span class="card-cta">{{ $t($item->type === 'product' ? 'Compra' : 'Prenota e paga') }} →</span>
                    </div>
                </a>
            @endforeach
        </div>
        <p class="more rv"><a href="{{ route('services.public.archive', $tenant) }}">{{ $t('Vedi tutto') }}</a></p>
    </div>
</section>
@endif

@if ($ads->isNotEmpty())
<section class="section soft" id="annunci">
    <div class="wrap">
        <div class="head rv"><span class="kicker">{{ $t('Annunci') }}</span><h2>{{ $t('I nostri annunci') }}</h2></div>
        <div class="cards">
            @foreach ($ads as $ad)
                <a class="card rv" href="{{ route('classifieds.show', [$tenant, $ad]) }}">
                    <div class="card-img">@if ($ad->coverUrl())<img src="{{ $ad->coverUrl() }}" alt="{{ $ad->title }}" loading="lazy">@else<span>{{ $ad->categoryIcon() }} {{ \Illuminate\Support\Str::limit($ad->title, 40) }}</span>@endif<em>{{ $ad->categoryIcon() }}</em></div>
                    <div class="card-body">
                        <h3>{{ $ad->title }}</h3>
                        @if ($ad->priceLabel())<p class="price">{{ $ad->priceLabel() }}</p>@endif
                        <span class="card-cta">{{ $t('Scopri') }} →</span>
                    </div>
                </a>
            @endforeach
        </div>
        <p class="more rv"><a href="{{ route('classifieds.tenant-board', $tenant) }}">{{ $t('Tutti gli annunci') }}</a></p>
    </div>
</section>
@endif

@if ($news->isNotEmpty())
<section class="section" id="novita">
    <div class="wrap">
        <div class="head rv"><span class="kicker">{{ $t('Novità ed eventi') }}</span><h2>{{ $t('Le ultime da noi') }}</h2></div>
        <div class="cards">
            @foreach ($news as $n)
                <article class="card news rv">
                    <div class="card-img">@if ($n['image_url'])<img src="{{ $n['image_url'] }}" alt="{{ $n['title'] }}" loading="lazy">@else<span>{{ \Illuminate\Support\Str::limit($n['title'], 40) }}</span>@endif<em>{{ $t($n['type'] === 'event' ? 'Evento' : ($n['type'] === 'blog' ? 'Articolo' : 'Novità')) }}</em></div>
                    <div class="card-body">
                        <h3>{{ $n['title'] }}</h3>
                        @if ($n['when'])<p class="price">📅 {{ $n['when']->format('d/m') }}@if ($n['when']->format('H:i') !== '00:00') · {{ $n['when']->format('H:i') }}@endif</p>@endif
                        @if (! empty($n['text']))
                            <details><summary>{{ $t('Leggi') }}</summary><p class="news-text">{!! nl2br(e($n['text'])) !!}</p></details>
                        @endif
                        @if (! empty($n['url']))<a class="card-cta" href="{{ $n['url'] }}" target="_blank" rel="noopener">{{ $t('Vedi su Facebook') }} →</a>@endif
                    </div>
                </article>
            @endforeach
        </div>
    </div>
</section>
@endif

@if (count($photos) > 1)
<section class="section soft" id="foto">
    <div class="wrap">
        <div class="head rv"><span class="kicker">{{ $t('Foto') }}</span><h2>{{ $t("Dai un'occhiata") }}</h2></div>
        <div class="gallery">
            @foreach ($photos as $i => $p)
                <button type="button" class="shot {{ $galleryShapes[$i] ?? 'square' }} rv" data-full="{{ $p }}" aria-label="{{ $t('Apri foto') }} {{ $i + 1 }}"><img src="{{ $p }}" alt="{{ $alt($i) }}" loading="lazy"></button>
            @endforeach
        </div>
    </div>
</section>
@endif

@if (count($reviews))
<section class="section" id="recensioni" aria-label="{{ $t('Cosa dicono i clienti') }}">
    <div class="wrap">
        <div class="head rv"><span class="kicker">{{ $t('Dicono di noi') }}</span><h2>{{ $t('Parola ai clienti') }}</h2></div>
        <div class="reviews">
            @foreach ($reviews as $r)
                <figure class="review rv"><div class="stars" aria-hidden="true">★★★★★</div><blockquote>«{{ $r['text'] }}»</blockquote>@if ($r['name'])<figcaption>{{ $r['name'] }}</figcaption>@endif</figure>
            @endforeach
        </div>
    </div>
</section>
@endif

@if (count($faq))
<section class="section soft" id="domande">
    <div class="wrap">
        <div class="head rv"><span class="kicker">{{ $t('Domande frequenti') }}</span><h2>{{ $t('Le risposte che cerchi') }}</h2></div>
        <div class="faq">
            @foreach ($faq as $i => $f)
                <details class="rv" @if ($i === 0) open @endif><summary>{{ $f['q'] }}</summary><p>{{ $f['a'] }}</p></details>
            @endforeach
        </div>
    </div>
</section>
@endif

@if ($hasContacts)
<section class="section" id="contatti">
    <div class="wrap">
        <div class="band rv">
            <h2>{{ $closing ?: $t('Scrivici o chiamaci: ti rispondiamo presto') }}</h2>
            <div class="hero-actions">
                @if ($waUrl)<a class="btn light" href="{{ $waUrl }}" target="_blank" rel="noopener">{{ $t('Scrivici su WhatsApp') }}</a>@endif
                @if ($tel)<a class="btn ghost" href="tel:{{ $tel }}">{{ $t('Chiama') }} {{ $tenant->phone }}</a>@endif
            </div>
        </div>

        @if ($tenant->address || $hoursText)
        <div class="where rv">
            <div class="where-text">
                <h3>{{ $t('Dove e quando') }}</h3>
                @foreach ($sedi as $i => $sede)
                    <p class="sede">📍 @if ($sede['nome'])<b>{{ $sede['nome'] }}</b><br>@endif{{ $sede['indirizzo'] }}
                        @if (count($sedi) > 1)<button type="button" class="sede-map" data-map-src="{{ $sede['embed'] }}">🗺️ {{ $t('Mappa') }}</button>@endif
                    </p>
                @endforeach
                @if ($schedule)<p class="open-now" data-open-now></p>@endif
                @if ($hoursText)<p>🕒 {{ $hoursText }}</p>@endif
            </div>
            @if ($sedi)
                <div class="map" id="map" data-src="{{ $sedi[0]['embed'] }}">
                    <button type="button" class="btn light" id="map-btn">🗺️ {{ $t('Mostra la mappa') }}</button>
                    <small>{{ $t('La mappa è di Google: si carica solo se la apri.') }}</small>
                </div>
            @endif
        </div>
        @endif

        <div class="contacts" style="margin-top:22px">
            @if ($tel)<a class="contact rv" href="tel:{{ $tel }}"><span class="ico" aria-hidden="true">📞</span><span><small>{{ $t('Telefono') }}</small><b>{{ $tenant->phone }}</b></span></a>@endif
            @if ($waUrl)<a class="contact rv" href="{{ $waUrl }}" target="_blank" rel="noopener"><span class="ico" aria-hidden="true">💬</span><span><small>WhatsApp</small><b>{{ $t('Scrivici ora') }}</b></span></a>@endif
            @foreach ($sedi as $sede)<a class="contact rv" href="{{ $sede['maps'] }}" target="_blank" rel="noopener"><span class="ico" aria-hidden="true">📍</span><span><small>{{ $sede['nome'] ?: $t('Dove siamo') }}</small><b>{{ $sede['indirizzo'] }}</b></span></a>@endforeach
            {{-- Max 21/12/2026: il sito esterno dell'attività, fuori dall'app, in una nuova scheda --}}
            @if (($esterno = \App\Support\LinkEsterno::tipo($tenant->website)) && $esterno['tipo'] === 'sito')<a class="contact rv" href="{{ $tenant->website }}" target="_blank" rel="noopener nofollow"><span class="ico" aria-hidden="true">🌐</span><span><small>{{ $t('Sito ufficiale') }} ↗</small><b>{{ preg_replace('#^https?://(www\.)?#i', '', rtrim($tenant->website, '/')) }}</b></span></a>@endif
        </div>
    </div>
</section>
@endif

@include('layouts.partials.share-bar', ['shareTitle' => $tenant->name, 'shareUrl' => $siteUrl, 'shareSection' => true, 'shareLabel' => $t('Condividi questo sito')])

<footer>
    <div class="wrap">
        <div class="foot">
            <div>
                <a class="brand" href="#top">@if ($logo)<img class="mono logo" src="{{ $logo }}" alt="">@else<span class="mono">{{ $initial }}</span>@endif<span>{{ $tenant->name }}</span></a>
                <p>{{ $tagline }}</p>
            </div>
            @if ($hasContacts || $hoursText || $socials)
            <div>
                <h4>{{ $t('Contatti') }}</h4>
                <ul>
                    @if ($tel)<li><a href="tel:{{ $tel }}">{{ $tenant->phone }}</a></li>@endif
                    @if ($waUrl)<li><a href="{{ $waUrl }}" target="_blank" rel="noopener">WhatsApp</a></li>@endif
                    @foreach ($sedi as $sede)<li><a href="{{ $sede['maps'] }}" target="_blank" rel="noopener">@if ($sede['nome']){{ $sede['nome'] }}: @endif{{ $sede['indirizzo'] }}</a></li>@endforeach
                    @if ($hoursText)<li>{{ $hoursText }}</li>@endif
                </ul>
                @if ($socials)<div class="socials">@foreach ($socials as $label => $url)<a href="{{ $url }}" target="_blank" rel="noopener">{{ $label }}</a>@endforeach</div>@endif
            </div>
            @endif
            <div>
                <h4>{{ $t('Pagina') }}</h4>
                <ul>
                    <li><a href="#top">{{ $t('Inizio') }}</a></li>
                    @if (count($services))<li><a href="#servizi">{{ $t('Servizi') }}</a></li>@endif
                    @if ($about)<li><a href="#chi-siamo">{{ $t('Chi siamo') }}</a></li>@endif
                    @if (count($faq))<li><a href="#domande">{{ $t('Domande frequenti') }}</a></li>@endif
                    @if ($hasContacts)<li><a href="#contatti">{{ $t('Contatti') }}</a></li>@endif
                </ul>
            </div>
        </div>
        <div class="legal">
            <span>© {{ now()->year }} {{ $tenant->name }}@if ($vat) · {{ $t('P.IVA') }} {{ $vat }}@endif · <a href="{{ route('site.public.privacy', $lang === $base ? [$tenant] : [$tenant, 'lingua' => $lang]) }}">{{ $t('Privacy') }}</a> · <a href="{{ route('site.public.privacy', $lang === $base ? [$tenant] : [$tenant, 'lingua' => $lang]) }}#cookie">{{ $t('Cookie') }}</a> · <a href="{{ route('content-report.create', ['tipo' => 'sito', 'id' => $tenant->slug]) }}" rel="nofollow">{{ $t('Segnala') }}</a>@if ($schedaPresa = \App\Models\AttivitaTrovata::where('tenant_id', $tenant->id)->value('id')) · <a href="{{ route('schede.segnala-titolare', $schedaPresa) }}" rel="nofollow">{{ __('Non è la sua attività?') }}</a>@endif</span>
            <a class="made" href="{{ route('site.start', ['ref' => 'sito-'.$tenant->slug]) }}">{{ $t("Sito creato con l'IA di") }} <b>inm35.it</b> · {{ $t('crea il tuo') }}</a>
        </div>
    </div>
</footer>

@if ($tel)
<div class="dock">
    <a class="btn" href="tel:{{ $tel }}">📞 {{ $t('Chiama') }}</a>
    @if ($waUrl)<a class="btn wa" href="{{ $waUrl }}" target="_blank" rel="noopener">💬 WhatsApp</a>@endif
</div>
@endif

<div class="lightbox" id="lightbox" role="dialog" aria-modal="true" aria-label="{{ $t('Foto') }}"><button type="button" aria-label="{{ $t('Chiudi') }}">✕</button><img alt=""></div>

<script>
(function () {
    // «Aperto ora / Chiuso»: ora italiana, fasce anche oltre mezzanotte.
    var raw = document.body.getAttribute('data-schedule');
    if (!raw) return;
    var sch; try { sch = JSON.parse(raw); } catch (e) { return; }
    var toMin = function (t) { var p = t.split(':'); return (+p[0]) * 60 + (+p[1]); };
    var fmt = function (m) { m = m % 1440; return Math.floor(m / 60) + ':' + ('0' + (m % 60)).slice(-2); };
    var L = {}; try { L = JSON.parse(document.body.getAttribute('data-open-labels') || '{}'); } catch (e) {}
    var names = (L.days && L.days.length > 1) ? L.days : ['', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato', 'domenica'];
    var parts = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/Rome', weekday: 'short', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(new Date());
    var get = function (t) { return (parts.find(function (p) { return p.type === t; }) || {}).value; };
    var day = { Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6, Sun: 7 }[get('weekday')];
    var now = (+get('hour')) * 60 + (+get('minute'));
    // Intervalli della settimana in minuti dal lunedì 00:00.
    var spans = [];
    sch.days.forEach(function (d) {
        // Orari giorno per giorno (week) o gli stessi per tutti i giorni scelti (ranges).
        var rs = (sch.week && sch.week[d]) ? sch.week[d] : sch.ranges;
        rs.forEach(function (r) {
            var o = toMin(r[0]), c = toMin(r[1]);
            if (c <= o) c += 1440;
            spans.push([(d - 1) * 1440 + o, (d - 1) * 1440 + c]);
        });
    });
    var t = (day - 1) * 1440 + now, week = 7 * 1440, text, open = false;
    var current = spans.find(function (s) { return (t >= s[0] && t < s[1]) || (t + week >= s[0] && t + week < s[1]); });
    if (current) {
        open = true;
        text = (L.open || 'Aperto ora · chiude alle') + ' ' + fmt(current[1]);
    } else {
        var next = spans.map(function (s) { return s[0] > t ? s[0] : s[0] + week; }).sort(function (a, b) { return a - b; })[0];
        if (next !== undefined) {
            var nd = Math.floor((next % week) / 1440) + 1, diff = Math.floor(next / 1440) - Math.floor(t / 1440);
            var at = L.at || 'alle', tom = L.tomorrow || 'domani alle';
            text = (L.closed || 'Chiuso · apre') + ' ' + (diff === 0 ? at + ' ' : diff === 1 ? tom + ' ' : names[nd] + ' ' + at + ' ') + fmt(next % 1440);
        }
    }
    document.querySelectorAll('[data-open-now]').forEach(function (el) { el.textContent = text || ''; el.classList.toggle('is-open', open); });
})();
(function () {
    // Foto a schermo intero.
    var box = document.getElementById('lightbox');
    document.querySelectorAll('[data-full]').forEach(function (b) {
        b.addEventListener('click', function () { box.querySelector('img').src = b.dataset.full; box.classList.add('on'); });
    });
    box.addEventListener('click', function () { box.classList.remove('on'); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') box.classList.remove('on'); });

    // Mappa di Google solo se la persona la apre (niente cookie di terzi prima).
    var map = document.getElementById('map');
    if (map) {
        var apri = function (src) {
            map.innerHTML = '<iframe src="' + src + '" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="{{ $t('Mappa') }}"></iframe>';
            map.classList.add('on');
        };
        document.getElementById('map-btn').addEventListener('click', function () { apri(map.dataset.src); });
        // Più sedi: ogni sede apre la sua mappa
        document.querySelectorAll('[data-map-src]').forEach(function (b) {
            b.addEventListener('click', function () { apri(b.getAttribute('data-map-src')); map.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); });
        });
    }
})();
(function () {
    var items = document.querySelectorAll('.rv');
    var showAll = function () { items.forEach(function (el) { el.classList.add('in'); }); };
    // Sicurezza: nessuna sezione deve mai restare nascosta (vecchi browser, anteprime, stampa).
    setTimeout(showAll, 1500);
    window.addEventListener('beforeprint', showAll);
    if (!('IntersectionObserver' in window)) { showAll(); return; }
    var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } });
    }, { rootMargin: '0px 0px -8% 0px' });
    items.forEach(function (el) { io.observe(el); });
})();
</script>
{{-- Avviso cookie: solo tecnici, quindi basta informare (nessun consenso da chiedere). Una volta sola. --}}
<div class="cookie-note" id="cookie-note" hidden>
    <span>🍪 {{ $t('Questo sito usa solo cookie tecnici.') }} <a href="{{ route('site.public.privacy', $lang === $base ? [$tenant] : [$tenant, 'lingua' => $lang]) }}#cookie">{{ $t('Info') }}</a></span>
    <button type="button" id="cookie-ok">OK</button>
</div>
<style>
    .cookie-note { position: fixed; left: 12px; right: 12px; bottom: calc(12px + env(safe-area-inset-bottom)); z-index: 90; max-width: 460px; display: flex; align-items: center; gap: 12px; padding: 12px 14px; border-radius: 16px; background: #16171d; color: #fff; font-size: .92rem; box-shadow: 0 14px 34px rgba(0,0,0,.3); }
    .cookie-note[hidden] { display: none; }
    .cookie-note span { flex: 1; }
    .cookie-note a { color: #fff; font-weight: 700; }
    .cookie-note button { flex: none; min-width: 64px; min-height: 44px; border: 0; border-radius: 12px; background: var(--primary); color: #fff; font: inherit; font-weight: 800; cursor: pointer; }
</style>
<script>
(function () {
    if (window.self !== window.top) return; // anteprima dentro l'app: niente avviso
    try { if (localStorage.getItem('cookie-ok')) return; } catch (e) {}
    var box = document.getElementById('cookie-note');
    box.hidden = false;
    document.getElementById('cookie-ok').addEventListener('click', function () {
        box.hidden = true;
        try { localStorage.setItem('cookie-ok', '1'); } catch (e) {}
    });
})();
</script>
</body>
</html>
