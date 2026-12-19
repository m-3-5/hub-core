<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <title>{{ __('Ecco il tuo sito') }} | inm35.it</title>
    @include('quick-site._head')
    @php
        $codeStep = request('passo') === 'codice' && $codeEmail;
        $open = $codeStep || $errors->any();
    @endphp
    <style>
        body { overflow: hidden; }
        .pv-top { position: fixed; top: 0; left: 0; right: 0; z-index: 20; display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 14px; background: var(--c-dark); color: #fff; font-weight: 700; font-size: .98rem; }
        .pv-top a { color: #fff; background: rgba(255,255,255,.18); border-radius: 12px; padding: 8px 12px; text-decoration: none; font-size: .9rem; white-space: nowrap; }
        .pv-frame { position: fixed; top: 56px; left: 0; right: 0; bottom: 128px; width: 100%; height: calc(100% - 184px); border: 0; background: #fff; }
        .pv-bar small { display: block; text-align: center; color: var(--muted); font-size: .88rem; margin-top: 8px; }

        .sheet-bg { position: fixed; inset: 0; z-index: 40; background: rgba(10,10,30,.55); display: none; }
        .sheet { position: fixed; left: 0; right: 0; bottom: 0; z-index: 41; background: var(--paper); border-radius: 26px 26px 0 0; padding: 12px 20px calc(22px + env(safe-area-inset-bottom)); transform: translateY(105%); transition: transform .25s ease; max-height: 92vh; overflow-y: auto; }
        .sheet > div { max-width: 520px; margin: 0 auto; }
        .open .sheet { transform: none; }
        .open .sheet-bg { display: block; }
        .sheet-grip { width: 48px; height: 5px; border-radius: 9px; background: var(--line); margin: 0 auto 14px; }
        .sheet h2 { font-size: 1.5rem; margin: 0 0 6px; text-align: center; }
        .sheet p.lead { text-align: center; color: var(--muted); margin: 0 0 18px; }
        .sheet .code { letter-spacing: .5em; text-align: center; font-size: 1.8rem !important; font-weight: 800; }
        .sheet-close { display: block; margin: 12px auto 0; background: none; border: 0; color: var(--muted); font: inherit; font-weight: 700; min-height: 48px; cursor: pointer; }
        .g-btn { min-height: 60px !important; border-radius: 18px !important; font-size: 1.1rem !important; }
    </style>
</head>
<body class="{{ $open ? 'open' : '' }}">

<div class="pv-top">
    <span>👀 {{ __('Ecco il tuo sito!') }}</span>
    <a href="{{ route('site.start', ['ref' => $ref, 'riscrivi' => 1]) }}">✏️ {{ __('Riscrivi') }}</a>
</div>

<iframe class="pv-frame" src="{{ route('site.public.show', $tenant) }}" title="{{ __('Anteprima del sito di :nome', ['nome' => $tenant->name]) }}"></iframe>

<div class="qs-bar pv-bar">
    <button class="qs-btn" type="button" id="pv-open">🚀 {{ __('Pubblicalo gratis: registrati') }}</button>
    <small>{{ __('Il sito costa 1 €: lo paghi con i 15 € che ti regaliamo. Niente carta, nessun canone mensile obbligatorio.') }}</small>
</div>

<div class="sheet-bg" id="pv-bg"></div>
<section class="sheet" aria-label="{{ __('Registrati per pubblicare') }}">
    <div>
        <div class="sheet-grip"></div>

        @if (session('success') && $codeStep)
            <div class="qs-ok">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="qs-err" role="alert">{{ $errors->first() }}</div>
        @endif

        @if ($codeStep)
            <h2>{{ __('Scrivi il codice') }}</h2>
            <p class="lead">{!! __('L\'abbiamo mandato a :email', ['email' => '<b>'.e($codeEmail).'</b>']) !!}</p>
            <form method="POST" action="{{ route('quick-site.confirm') }}">
                @csrf
                <label class="qs-field">
                    <input class="code" name="code" required inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" placeholder="······" autofocus aria-label="{{ __('Codice di 6 cifre') }}">
                </label>
                <button class="qs-btn" type="submit">🚀 {{ __('Pubblica il mio sito') }}</button>
            </form>
            <p class="qs-note">{{ __('Non è arrivato? Guarda anche nella posta indesiderata.') }}</p>
            <a class="sheet-close" href="{{ route('quick-site.preview') }}" style="text-align:center;text-decoration:none">{{ __('Cambia email') }}</a>
        @else
            <h2>{{ __('Ultimo passo') }}</h2>
            <p class="lead">{{ __('Registrati e il tuo sito va online subito.') }}</p>

            @if ($googleEnabled)
                @include('layouts.partials.google-button', ['googleParams' => ['ref' => $ref], 'googleLabel' => __('Continua con Google')])
            @endif

            <form method="POST" action="{{ route('quick-site.code') }}">
                @csrf
                <label class="qs-field">
                    <b>{{ __('La tua email') }}</b>
                    <input name="email" type="email" required maxlength="190" autocomplete="email" inputmode="email" placeholder="{{ __('nome@esempio.it') }}" value="{{ old('email', $codeEmail) }}">
                </label>
                <button class="qs-btn" type="submit">{{ __('Mandami il codice') }}</button>
            </form>
            <p class="qs-note">{{ __('Ti arriva un codice di 6 cifre: niente password da ricordare.') }}</p>
            <button class="sheet-close" type="button" id="pv-close">{{ __('Torna al sito') }}</button>
        @endif

        <a class="qs-help" href="https://wa.me/{{ \App\Http\Controllers\QuickSiteController::WHATSAPP }}?text={{ rawurlencode(__('Ciao, vorrei aiuto per pubblicare il mio sito')) }}" target="_blank" rel="noopener">💬 {{ __('Ti aiutiamo noi: :numero', ['numero' => \App\Http\Controllers\QuickSiteController::WHATSAPP_LABEL]) }}</a>
    </div>
</section>

<script>
    const body = document.body;
    document.getElementById('pv-open').addEventListener('click', () => body.classList.add('open'));
    document.getElementById('pv-bg').addEventListener('click', () => body.classList.remove('open'));
    document.getElementById('pv-close')?.addEventListener('click', () => body.classList.remove('open'));
</script>
</body>
</html>
