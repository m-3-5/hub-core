<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#6366f1">
    <title>inm35.it — {{ __('La tua attività online, semplice') }}</title>
    <meta name="description" content="{{ __('Promo, servizi, negozio, agenda, affitti e sito web in un\'unica app. Per aziende, privati ed enti — provalo gratis, nessuna carta richiesta.') }}">
    <link rel="canonical" href="{{ \App\Support\Lingua::canonica(url('/')) }}">
    <link rel="search" type="application/opensearchdescription+xml" title="inm35.it" href="{{ route('opensearch') }}">
    @include('layouts.partials.favicon')
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="inm35.it">
    <meta property="og:title" content="inm35.it — {{ __('Tutto per la tua attività, in un\'unica app') }}">
    <meta property="og:description" content="{{ __('Promo, servizi, negozio, agenda, affitti e sito web in un\'unica app. Provalo gratis, nessuna carta richiesta.') }}">
    <meta property="og:image" content="{{ asset('images/og-hub-core.png') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:url" content="{{ url('/') }}">
    <meta property="og:locale" content="{{ \App\Support\Lingua::og() }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="inm35.it — {{ __('Tutto per la tua attività, in un\'unica app') }}">
    <meta name="twitter:description" content="{{ __('Promo, servizi, negozio, agenda, affitti e sito web in un\'unica app.') }}">
    <meta name="twitter:image" content="{{ asset('images/og-hub-core.png') }}">
    <style>
        :root { --accent: #6366f1; --accent2: #8b5cf6; --text: #12122b; --muted: #667085; --line: rgba(18,18,43,.09); }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Segoe UI", system-ui, -apple-system, sans-serif; color: var(--text); background: #f6f7ff; overflow-x: hidden; -webkit-font-smoothing: antialiased; }
        a { color: inherit; }
        .wl-flash { margin: 0; padding: 12px 20px; text-align: center; font-weight: 600; }
        .wl-flash--ok { background: #e8f5e9; color: #2e7d32; }
        .wl-flash--warn { background: #fff3e0; color: #e65100; }

        /* ── Hero ── */
        .wl-cerca { max-width: 1120px; margin: -18px auto 8px; padding: 0 20px; position: relative; z-index: 2; }
        .wl-cerca form { display: grid; grid-template-columns: 1.3fr 1fr auto; gap: 10px; background: #fff; border: 1px solid #e6e3f3; border-radius: 22px; padding: 12px; box-shadow: 0 14px 40px rgba(79, 70, 229, .14); }
        .wl-cerca label { display: grid; gap: 2px; min-width: 0; }
        .wl-cerca label span { font-size: .78rem; font-weight: 800; color: var(--muted); padding-left: 4px; }
        .wl-cerca input { min-height: 48px; border: 1px solid #e6e3f3; border-radius: 14px; padding: 0 14px; font: inherit; font-size: 1rem; min-width: 0; width: 100%; }
        .wl-cerca button { align-self: end; min-height: 48px; border: 0; border-radius: 14px; padding: 0 20px; background: linear-gradient(135deg, var(--accent), #ec4899); color: #fff; font: inherit; font-weight: 800; display: inline-flex; gap: 6px; align-items: center; justify-content: center; cursor: pointer; }
        .wl-cerca p { margin: 10px 4px 0; color: var(--muted); font-size: .92rem; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .wl-cerca p a { background: #fff; border: 1px solid #e6e3f3; border-radius: 999px; padding: 6px 12px; font-weight: 800; text-decoration: none; color: var(--accent); }
        @media (max-width: 640px) { .wl-cerca form { grid-template-columns: 1fr; } .wl-cerca { margin-top: -10px; } }
        .wl-hero { position: relative; overflow: hidden; background: radial-gradient(60% 90% at 88% 0%, #c7d2fe 0, transparent 62%), radial-gradient(50% 70% at 0% 40%, #fbcfe8 0, transparent 60%), #f6f7ff; }
        .wl-hero__in { max-width: 1120px; margin: 0 auto; padding: 56px 20px 40px; display: grid; grid-template-columns: 1.1fr .9fr; gap: 32px; align-items: center; }
        .wl-chip { display: inline-flex; align-items: center; gap: 8px; background: #fff; border: 1px solid var(--line); border-radius: 999px; padding: 6px 14px 6px 8px; font-size: .84rem; font-weight: 700; color: #4338ca; box-shadow: 0 4px 14px rgba(99,102,241,.12); }
        .wl-chip i { width: 22px; height: 22px; border-radius: 50%; background: linear-gradient(135deg, var(--accent), var(--accent2)); color: #fff; display: grid; place-items: center; font-style: normal; }
        .wl-hero h1 { font-size: clamp(2.3rem, 5.4vw, 4rem); line-height: 1.04; letter-spacing: -.035em; margin: 18px 0 16px; }
        .wl-hero h1 em { font-style: normal; background: linear-gradient(120deg, var(--accent), #a855f7 60%, #ec4899); -webkit-background-clip: text; background-clip: text; color: transparent; }
        .wl-hero p.lead { font-size: clamp(1.02rem, 2.2vw, 1.2rem); color: var(--muted); line-height: 1.55; max-width: 520px; margin: 0 0 26px; }
        .wl-btns { display: flex; flex-wrap: wrap; gap: 12px; }
        .wl-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 52px; padding: 0 26px; border-radius: 16px; font-weight: 800; font-size: 1.02rem; text-decoration: none; border: 1px solid var(--line); background: #fff; color: var(--text); transition: transform .15s, box-shadow .15s; }
        .wl-btn:hover { transform: translateY(-2px); }
        .wl-btn--main { background: linear-gradient(135deg, var(--accent), var(--accent2)); color: #fff; border: 0; box-shadow: 0 12px 28px rgba(99,102,241,.38); }
        .wl-trust { display: flex; flex-wrap: wrap; gap: 8px 18px; margin: 22px 0 0; padding: 0; list-style: none; color: var(--muted); font-size: .9rem; font-weight: 600; }
        .wl-trust li { display: flex; align-items: center; gap: 6px; }
        .wl-trust svg { color: #16a34a; }

        /* ── Telefono ── */
        .wl-phone-wrap { display: grid; place-items: center; }
        .wl-phone { width: 276px; border-radius: 42px; padding: 9px; background: #12122b; box-shadow: 0 40px 80px rgba(67,56,202,.35), 0 0 0 2px rgba(255,255,255,.4) inset; transform: rotate(2.5deg); }
        .wl-screen { position: relative; border-radius: 34px; background: #f4f5fb; overflow: hidden; height: 540px; display: flex; flex-direction: column; }
        .wl-screen__bar { display: flex; justify-content: space-between; padding: 12px 20px 0; font-size: .7rem; font-weight: 700; color: #12122b; }
        .wl-app-top { display: flex; align-items: center; gap: 10px; padding: 14px 16px 8px; }
        .wl-av { width: 40px; height: 40px; border-radius: 14px; background: linear-gradient(135deg, var(--accent), var(--accent2)); color: #fff; display: grid; place-items: center; font-weight: 800; }
        .wl-app-top b { display: block; font-size: .95rem; }
        .wl-app-top small { color: var(--muted); font-size: .72rem; }
        .wl-kpis { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; padding: 6px 16px 10px; }
        .wl-kpi { background: #fff; border-radius: 14px; padding: 9px 10px; box-shadow: 0 2px 8px rgba(18,18,43,.05); }
        .wl-kpi b { display: block; font-size: 1.15rem; line-height: 1.1; }
        .wl-kpi span { font-size: .62rem; color: var(--muted); font-weight: 700; }
        .wl-tiles { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; padding: 4px 16px; }
        .wl-tile { background: #fff; border-radius: 18px; padding: 12px; display: flex; flex-direction: column; gap: 8px; box-shadow: 0 2px 8px rgba(18,18,43,.05); font-weight: 800; font-size: .82rem; }
        .wl-tile--wide { grid-column: span 2; flex-direction: row; align-items: center; }
        .wl-tile--wide > span:last-child { text-align: left; }
        .wl-tile--wide small { display: block; font-weight: 600; font-size: .7rem; color: #0f766e; }
        .wl-mag { display: flex; gap: 16px; align-items: flex-start; background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 22px; padding: 20px; }
        .wl-mag h2 { margin: 0 0 6px; }
        .wl-mag p { margin: 0 0 14px; }
        .wl-mag a:not(.wl-btn) { color: #0f766e; font-weight: 800; }
        @media (max-width: 520px) { .wl-mag { flex-direction: column; } }
        .wl-ic { width: 38px; height: 38px; border-radius: 13px; display: grid; place-items: center; color: #fff; background: var(--c, var(--accent)); box-shadow: 0 6px 14px color-mix(in srgb, var(--c, var(--accent)) 40%, transparent); }
        .wl-tabs { margin-top: auto; display: flex; justify-content: space-around; background: #fff; border-top: 1px solid var(--line); padding: 8px 6px 12px; color: #98a2b3; }
        .wl-tabs span { display: grid; justify-items: center; gap: 2px; font-size: .56rem; font-weight: 700; }
        .wl-tabs .on { color: var(--accent); }

        /* ── Sezioni ── */
        .wl-sec { max-width: 1120px; margin: 0 auto; padding: 44px 20px 0; }
        .wl-sec h2 { font-size: clamp(1.5rem, 3.4vw, 2.1rem); letter-spacing: -.02em; margin: 0 0 6px; }
        .wl-sec > p { margin: 0 0 22px; color: var(--muted); }
        .wl-head { display: flex; justify-content: space-between; align-items: end; gap: 12px; flex-wrap: wrap; margin-bottom: 18px; }
        .wl-head h2 { margin: 0; }
        .wl-more { color: var(--accent); font-weight: 800; text-decoration: none; display: inline-flex; align-items: center; gap: 4px; }

        .wl-mods { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; }
        .wl-mod { display: flex; flex-direction: column; gap: 10px; background: #fff; border: 1px solid var(--line); border-radius: 22px; padding: 18px; text-decoration: none; box-shadow: 0 1px 2px rgba(18,18,43,.04), 0 10px 26px rgba(18,18,43,.05); transition: transform .15s, box-shadow .15s; }
        .wl-mod:hover { transform: translateY(-3px); box-shadow: 0 16px 36px rgba(18,18,43,.1); }
        .wl-mod .wl-ic { width: 46px; height: 46px; border-radius: 15px; }
        .wl-mod b { font-size: 1.04rem; }
        .wl-mod span.t { color: var(--muted); font-size: .88rem; line-height: 1.45; }

        .wl-cards { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; }
        .wl-card { display: flex; flex-direction: column; background: #fff; border: 1px solid var(--line); border-radius: 20px; overflow: hidden; text-decoration: none; box-shadow: 0 1px 2px rgba(18,18,43,.04), 0 10px 26px rgba(18,18,43,.05); transition: transform .15s; }
        .wl-card:hover { transform: translateY(-3px); }
        .wl-card__b { padding: 12px 14px 14px; display: grid; gap: 3px; }
        .wl-card__b small { color: var(--accent); font-weight: 800; font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; }
        .wl-card__b b { font-size: .98rem; line-height: 1.25; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; min-height: 2.5em; }
        .wl-card__b span { color: var(--muted); font-size: .84rem; }
        .wl-tag { position: absolute; left: 10px; top: 10px; background: rgba(18,18,43,.7); color: #fff; font-size: .68rem; font-weight: 800; padding: 4px 10px; border-radius: 999px; z-index: 1; }

        .wl-steps { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; }
        .wl-step { background: #fff; border: 1px solid var(--line); border-radius: 22px; padding: 20px; display: flex; gap: 14px; }
        .wl-step i { flex: none; width: 36px; height: 36px; border-radius: 50%; background: linear-gradient(135deg, var(--accent), var(--accent2)); color: #fff; display: grid; place-items: center; font-style: normal; font-weight: 800; }
        .wl-step h3 { margin: 2px 0 4px; font-size: 1.02rem; }
        .wl-step p { margin: 0; color: var(--muted); font-size: .9rem; line-height: 1.45; }

        .wl-price { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; }
        .wl-plan { background: #fff; border: 1px solid var(--line); border-radius: 22px; padding: 20px; }
        .wl-plan b { display: block; font-size: 1.05rem; margin-bottom: 4px; }
        .wl-plan strong { font-size: 2rem; letter-spacing: -.03em; }
        .wl-plan small { color: var(--muted); }
        .wl-plan--hot { background: linear-gradient(145deg, #4f46e5, #8b5cf6); color: #fff; border: 0; box-shadow: 0 20px 40px rgba(79,70,229,.3); }
        .wl-plan--hot small { color: rgba(255,255,255,.8); }

        .wl-cta { max-width: 1120px; margin: 44px auto 0; padding: 0 20px; }
        .wl-cta__in { border-radius: 28px; padding: 36px 24px; text-align: center; color: #fff; background: radial-gradient(60% 120% at 100% 0%, rgba(236,72,153,.55), transparent 60%), linear-gradient(135deg, #4338ca, #7c3aed); box-shadow: 0 24px 50px rgba(67,56,202,.3); }
        .wl-cta__in h2 { margin: 0 0 8px; font-size: clamp(1.5rem, 3.4vw, 2.1rem); letter-spacing: -.02em; }
        .wl-cta__in p { margin: 0 auto 20px; max-width: 560px; opacity: .92; line-height: 1.5; }
        .wl-cta__in .wl-btn { border: 0; }
        .wl-err { background: #fdecea; color: #c62828; padding: 12px 16px; border-radius: 12px; margin: 0 auto 16px; max-width: 560px; }

        footer { text-align: center; color: var(--muted); font-size: .9rem; line-height: 1.9; padding: 32px 20px 40px; }
        footer a { color: var(--accent); text-decoration: none; font-weight: 600; }

        @media (max-width: 900px) {
            .wl-hero__in { grid-template-columns: 1fr; padding-top: 28px; text-align: center; }
            .wl-hero p.lead { margin-left: auto; margin-right: auto; }
            .wl-btns, .wl-trust { justify-content: center; }
            .wl-mods, .wl-cards { grid-template-columns: repeat(2, 1fr); }
            .wl-steps, .wl-price { grid-template-columns: 1fr; }
            .wl-phone { transform: none; }
        }
        @media (max-width: 520px) {
            .wl-btns .wl-btn { flex: 1 1 40%; }
            .wl-btns .wl-btn--main { flex-basis: 100%; }
            .wl-mod { padding: 14px; }
            .wl-mod span.t { display: none; }
            .wl-card__b b { font-size: .9rem; }
        }
        /* Tema «Max Junior» (scelta di Max, 19/12/2026): viola pieno, Max Junior al PC, corallo per l'azione */
        .wl-hero { background: #4c2fe0; color: #fff; }
        .wl-hero::before { content: ""; position: absolute; right: -120px; top: -120px; width: 420px; height: 420px; border-radius: 50%; background: #6a50ff; }
        .wl-hero__in { position: relative; }
        .wl-hero h1 em { background: none; -webkit-background-clip: initial; background-clip: initial; color: #ffd0c4; }
        .wl-hero .lead { color: #e2ddff; }
        .wl-hero .lead strong { color: #fff; }
        .wl-hero .wl-chip { background: #2fd08a; color: #06311f; border: 0; box-shadow: none; }
        .wl-hero .wl-chip i { background: #06311f; }
        .wl-hero .wl-trust, .wl-hero .wl-trust li { color: #e2ddff; }
        .wl-mj { display: flex; align-items: flex-end; gap: 12px; margin: 0 0 18px; }
        .wl-mj .mj-ava { border: 4px solid #fff; }
        .wl-mj p { margin: 0; background: #fff; color: #15132b; border-radius: 20px 20px 20px 6px; padding: 10px 15px; font-weight: 800; line-height: 1.3; max-width: 340px; }
        .wl-mj__msg { min-height: 2.6em; transition: opacity .35s ease, transform .35s ease; }
        .wl-mj__msg.is-out { opacity: 0; transform: translateY(6px); }
        .wl-mj__msg.is-typing { color: #8a87a6; letter-spacing: 3px; }
        .wl-btn--main { background: #ff5a3c; box-shadow: 0 12px 28px rgba(255,90,60,.38); }
        .wl-hero .wl-btn:not(.wl-btn--main):not(.wl-btn--noi) { background: transparent; color: #fff; border: 2px solid rgba(255,255,255,.45); }
        .wl-btn--noi { background: #fff; color: #4c2fe0; border: 0; }
        .wl-paths { display: grid; gap: 8px; margin: 18px 0 0; max-width: 560px; }
        .wl-paths p { margin: 0; background: rgba(255,255,255,.12); border-radius: 14px; padding: 10px 13px; color: #fff; font-size: .9rem; line-height: 1.45; text-align: left; }
        .wl-paths b { color: #ffd0c4; }
        .wl-plan--noi { text-decoration: none; color: inherit; border: 2px solid #4c2fe0 !important; }
        @media (max-width: 900px) { .wl-mj { justify-content: center; text-align: left; } }
        .wl-hero p.lead { color: #e2ddff !important; opacity: 1; }
        .wl-hero .wl-screen { color: #12122b; }
        @media (max-width: 520px) { .wl-btns .wl-btn--noi, .wl-btns .wl-btn { flex-basis: 100%; } }
    </style>
    @isset($jsonLd)
    <script type="application/ld+json">{!! $jsonLd !!}</script>
    @endisset
@include('layouts.partials.ui')
</head>
<body>
@include('layouts.partials.public-nav')
@if (session('success'))
    <p class="wl-flash wl-flash--ok">{{ session('success') }}</p>
@endif
@if (request('checkout') === 'success')
    <p class="wl-flash wl-flash--ok">{{ __('Pagamento ricevuto! Controlla la tua email per impostare la password e iniziare.') }}</p>
@elseif (request('checkout') === 'cancelled')
    <p class="wl-flash wl-flash--warn">{{ __('Pagamento non completato — puoi registrarti di nuovo quando vuoi.') }}</p>
@endif

<section class="wl-hero">
    <div class="wl-hero__in">
        <div>
            <span class="wl-chip"><i>@include('layouts.partials.icon', ['name' => 'check', 'size' => 13])</i> {{ __('Sito a 1 €, pagato dai 15 € in regalo') }}</span>
            <h1>{!! __('Il tuo sito in 5 minuti. <em>Lo scrive Max Junior.</em>') !!}</h1>
            <div class="wl-mj">
                @include('partials.max-junior-avatar', ['size' => 76])
                {{-- La chat finta scorre e racconta come lavora Max Junior (Max 19/12/2026) --}}
                @php $mjMsg = [__('Sono il tuo chatbot: creo al posto tuo.'), __('Dimmi solo cosa vuoi fare: un sito, una promo, un annuncio.'), __('Io ti rispondo e mi metto all\'opera.'), __('Preparo la bozza, tu la approvi. Poi va online.'), __('Dimmi cosa fai, al resto penso io. Anche nella tua lingua.')]; @endphp
                <p class="wl-mj__msg" data-mj-msg="{{ json_encode($mjMsg, JSON_UNESCAPED_UNICODE) }}">{{ $mjMsg[0] }}</p>
            </div>
            <p class="lead">{!! __('Promo, servizi, negozio, magazzino digitale, annunci e sito web. Per <strong>aziende</strong>, <strong>privati</strong> ed <strong>enti</strong> — semplice come le app del telefono.') !!}</p>
            @error('registration')<p class="wl-err">{{ $message }}</p>@enderror
            @error('guest')<p class="wl-err">{{ $message }}</p>@enderror
            <div class="wl-btns">
                <a class="wl-btn wl-btn--main" href="{{ route('site.start') }}">{{ __('Sito web a 1 €') }} @include('layouts.partials.icon', ['name' => 'arrow', 'size' => 18])</a>
                <a class="wl-btn wl-btn--noi" href="{{ route('appuntamento.show') }}">{{ __('Te lo facciamo noi: 50 € + IVA/anno') }}</a>
                <a class="wl-btn" href="{{ route('app.index') }}">{{ __('Apri l\'app') }}</a>
            </div>
            <div class="wl-paths">
                <p>{!! __('<b>Sito a 1 € con Max Junior</b>: ti fa domande, prepara il sito in bozza, tu approvi prima della pubblicazione.') !!} {{ __('Si paga una volta sola, senza rinnovo.') }}</p>
                <p>{!! __('<b>Te lo facciamo noi</b>: Max di M 3.5 costruisce il tuo sito su inm35.it entro 3-5 giorni lavorativi dai materiali completi. Spazio, mantenimento e assistenza di base compresi. Dominio personale escluso.') !!}</p>
            </div>
            @include('layouts.partials.install-app')
            <ul class="wl-trust">
                <li>@include('layouts.partials.icon', ['name' => 'check', 'size' => 16]) {{ __('Annunci gratis') }}</li>
                <li>@include('layouts.partials.icon', ['name' => 'check', 'size' => 16]) {{ __('Funziona da telefono') }}</li>
                <li>@include('layouts.partials.icon', ['name' => 'check', 'size' => 16]) {{ __('Nessun canone mensile obbligatorio') }}</li>
            </ul>
        </div>

        <div class="wl-phone-wrap" aria-hidden="true">
            <div class="wl-phone">
                <div class="wl-screen">
                    <div class="wl-screen__bar"><span>9:41</span><span>●●●</span></div>
                    <div class="wl-app-top"><span class="wl-av">D</span><div><b>{{ __('Demo Attività') }}</b><small>{{ __('Cosa vuoi fare oggi?') }}</small></div></div>
                    <div class="wl-kpis">
                        <div class="wl-kpi"><b>5</b><span>{{ __('Promo') }}</span></div>
                        <div class="wl-kpi"><b>12</b><span>{{ __('Offerte') }}</span></div>
                        <div class="wl-kpi"><b>3</b><span>{{ __('Messaggi') }}</span></div>
                    </div>
                    <div class="wl-tiles">
                        <div class="wl-tile"><span class="wl-ic" style="--c:#8b5cf6">@include('layouts.partials.icon', ['name' => 'promo', 'size' => 20])</span>{{ __('Crea promo') }}</div>
                        <div class="wl-tile"><span class="wl-ic" style="--c:#ec4899">@include('layouts.partials.icon', ['name' => 'services', 'size' => 20])</span>{{ __('Servizi') }}</div>
                        <div class="wl-tile"><span class="wl-ic" style="--c:#6366f1">@include('layouts.partials.icon', ['name' => 'products', 'size' => 20])</span>{{ __('Prodotti') }}</div>
                        <div class="wl-tile"><span class="wl-ic" style="--c:#f59e0b">@include('layouts.partials.icon', ['name' => 'classifieds', 'size' => 20])</span>{{ __('Annunci') }}</div>
                        <div class="wl-tile wl-tile--wide"><span class="wl-ic" style="--c:#0f766e">@include('layouts.partials.icon', ['name' => 'archive', 'size' => 20])</span><span>{{ __('Magazzino') }}<small>{{ __('Ti trovano su piramide35.com') }}</small></span></div>
                    </div>
                    <div class="wl-tabs">
                        <span class="on">@include('layouts.partials.icon', ['name' => 'home', 'size' => 20]){{ __('Home') }}</span>
                        <span>@include('layouts.partials.icon', ['name' => 'promo', 'size' => 20]){{ __('Promo') }}</span>
                        <span>@include('layouts.partials.icon', ['name' => 'services', 'size' => 20]){{ __('Servizi') }}</span>
                        <span>@include('layouts.partials.icon', ['name' => 'messages', 'size' => 20]){{ __('Messaggi') }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- «Cosa cerchi? / Dove?» (proposta grafica, Max 19/12/2026): la stessa ricerca di /cerca, col paese --}}
<section class="wl-cerca" aria-label="{{ __('Cerca') }}">
    <form method="GET" action="{{ route('search') }}" role="search">
        <label><span>{{ __('Cosa cerchi?') }}</span><input type="search" name="q" placeholder="{{ __('pizza, farmacia, idraulico…') }}" maxlength="80"></label>
        <label><span>{{ __('Dove?') }}</span><input type="text" name="paese" placeholder="{{ __('Il tuo paese') }}" maxlength="60" autocomplete="address-level2"></label>
        <button type="submit">@include('layouts.partials.icon', ['name' => 'search', 'size' => 18]) {{ __('Cerca') }}</button>
    </form>
    @php $paesiSchede = (array) config('hub.schede_pubbliche.comuni'); @endphp
    @if ($paesiSchede)
        <p>🏘️ {{ __('Attività per paese') }}: @foreach ($paesiSchede as $c)<a href="{{ route('schede.comune', \Illuminate\Support\Str::slug($c)) }}">{{ $c }}</a>@endforeach</p>
    @endif
</section>

<section class="wl-sec" id="funzioni">
    <h2>{{ __('Tutto sotto mano') }}</h2>
    <p>{{ __('Tocca una voce per iniziare: ogni attività vede solo ciò che le serve.') }}</p>
    <div class="wl-mods">
        @foreach ($slides as $i => $slide)
            <a class="wl-mod" href="{{ $slide['cta_url'] }}">
                <span class="wl-ic" style="--c: {{ $slide['accent'] }}">@include('layouts.partials.icon', ['name' => $slide['icon'] ?? 'promo', 'size' => 23])</span>
                <b>{{ $slide['title'] }}</b>
                <span class="t">{{ $slide['text'] }}</span>
            </a>
        @endforeach
    </div>
</section>

{{-- Magazzino digitale + piramide35.com: chi cerca nel paese trova i prodotti del negozio e li prenota --}}
<section class="wl-sec">
    <div class="wl-mag">
        <span class="wl-ic" style="--c:#0f766e">@include('layouts.partials.icon', ['name' => 'archive', 'size' => 26])</span>
        <div>
            <h2>{{ __('Crea il tuo magazzino digitale') }}</h2>
            <p>{!! __('Carichi i prodotti dal telefono, anche col codice a barre. Chi cerca qualcosa nel tuo paese su :link ti trova, lo mette nei desideri e lo prenota. Tu rispondi dall\'app.', ['link' => '<a href="https://piramide35.com/app/cerca" target="_blank" rel="noopener">piramide35.com</a>']) !!}</p>
            <div class="wl-btns">
                <a class="wl-btn wl-btn--main" href="{{ route('registration.create') }}">{{ __('Crea il magazzino') }} @include('layouts.partials.icon', ['name' => 'arrow', 'size' => 18])</a>
                <a class="wl-btn" href="{{ route('magazzino.guida') }}">{{ __('Come funziona') }}</a>
            </div>
        </div>
    </div>
</section>

{{-- Promo attive e ultimi annunci tolti dalla home (Max 19/12/2026): restano in /promo e /annunci dal menu. --}}

<section class="wl-sec">
    <h2>{{ __('Come funziona') }}</h2>
    <p>{{ __('Tre passi, dal telefono.') }}</p>
    <div class="wl-steps">
        <div class="wl-step"><i>1</i><div><h3>{{ __('Scegli cosa ti serve') }}</h3><p>{{ __('Promo, servizi, negozio, magazzino o annunci: attivi solo ciò che usi.') }}</p></div></div>
        <div class="wl-step"><i>2</i><div><h3>{{ __('Provalo gratis') }}</h3><p>{{ __('Demo completa da subito, nessuna carta per cominciare.') }}</p></div></div>
        <div class="wl-step"><i>3</i><div><h3>{{ __('Vai online') }}</h3><p>{{ __('Promo e servizi compaiono subito sul tuo sito, senza toccare codice.') }}</p></div></div>
    </div>
</section>

<section class="wl-sec">
    <h2>{{ __('Prezzi semplici') }}</h2>
    <p>{{ __('Paghi solo quello che pubblichi, col credito: 15 € in regalo per iniziare.') }}</p>
    <div class="wl-price">
        <div class="wl-plan"><b>{{ __('Annunci') }}</b><strong>{{ __('Gratis') }}</strong> <small>{{ __('per tutti') }}</small></div>
        <div class="wl-plan wl-plan--hot"><b>{{ __('Promo, prodotti, servizi') }}</b><strong>1 €</strong> <small>{{ __('l\'uno · meno se pubblichi di più') }}</small></div>
        <a class="wl-plan wl-plan--noi" href="{{ route('appuntamento.show') }}"><b>{{ __('Il sito te lo facciamo noi') }}</b><strong>50 €</strong> <small>{{ __('+ IVA all\'anno · anche in sede, con 3 mesi di servizi gratis') }}</small></a>
        <div class="wl-plan"><b>{{ __('Sito web') }}</b><strong>1 €</strong> <small>{{ __('con :n promo, prodotti e servizi inclusi', ['n' => (int) config('services.hub_billing.pay_per_use.included_with_site', 3)]) }}</small></div>
        <div class="wl-plan"><b>{{ __('Magazzino digitale') }}</b><strong>1 €</strong> <small>{{ __('una volta sola · fino a 300 prodotti, trovati nella ricerca del paese') }}</small></div>
        <div class="wl-plan"><b>{{ __('Vetrina del magazzino') }}</b><strong>1 €</strong> <small>{{ __('una volta sola · i prodotti con prezzo e foto, anche su Google') }}</small></div>
    </div>
</section>


@include('layouts.partials.share-bar', ['shareTitle' => 'inm35.it — '.__('piattaforma multiservizi per aziende e privati'), 'shareUrl' => \App\Support\Lingua::canonica(route('welcome')), 'shareSection' => true, 'shareLabel' => __('Condividi inm35.it')])

@include('layouts.partials.app-footer')

@include('partials.max-public-chat')
<script>
(function () {
    var el = document.querySelector('[data-mj-msg]');
    if (!el || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    var msgs = JSON.parse(el.getAttribute('data-mj-msg') || '[]'), i = 0;
    if (msgs.length < 2) return;
    setInterval(function () {
        el.classList.add('is-out');
        setTimeout(function () { el.textContent = '•••'; el.classList.add('is-typing'); el.classList.remove('is-out'); }, 350);
        setTimeout(function () {
            el.classList.add('is-out');
            setTimeout(function () { i = (i + 1) % msgs.length; el.textContent = msgs[i]; el.classList.remove('is-typing', 'is-out'); }, 350);
        }, 1300);
    }, 4200);
})();
</script>
</body>
</html>
