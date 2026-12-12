<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#6366f1">
    <meta name="robots" content="noindex">
    <title>{{ __(':primo — Hub Core', ['primo' => $forSite ? __('Crea il tuo sito') : __('Registrati')]) }}</title>
    @include('layouts.partials.favicon')
    @include('layouts.partials.wizard-css', ['color' => '#6366f1'])
    <style>
        .wz-stage { padding-left: 16px; padding-right: 16px; }
        .mail { display: inline-flex; gap: 8px; align-items: center; background: #e8f5e9; color: #2e7d32; font-weight: 600; padding: 8px 14px; border-radius: 99px; font-size: .92rem; overflow-wrap: anywhere; }
        label.q { display: block; font-weight: 700; margin: 22px 0 10px; font-size: 1.05rem; }
        .choices .choice { min-height: 64px; }
        .choice input { position: absolute; opacity: 0; pointer-events: none; }
        .choice:has(input:checked) { border-color: var(--c); background: var(--c-soft); }
    </style>
    @include('layouts.partials.ui')
</head>
<body>
<div class="wz">
    <div class="wz-top">
        <a class="wz-x" href="{{ route('welcome') }}" aria-label="{{ __('Esci') }}">✕</a>
        <div class="wz-progress"><i style="width:90%"></i></div>
        <div class="wz-count"></div>
    </div>

    <form class="wz-stage" method="POST" action="{{ route('google.signup.store') }}">
        @csrf
        @if ($errors->any())
            <div class="banner bad">{{ $errors->first() }}</div>
        @endif

        <span class="mail">✓ {{ $email }}</span>
        <h1>{{ $forSite ? __('Ultimo passo, poi il sito') : __('Ultimo passo') }}</h1>
        <p class="sub">{{ __('Google ha confermato la tua email. Mancano due risposte.') }}</p>

        <label class="q">{{ __('Per chi è?') }}</label>
        <div class="choices">
            <label class="choice"><input type="radio" name="type" value="azienda" @checked(old('type', 'azienda') === 'azienda')><span class="ico">🏢</span><span>{!! __('<b>Azienda</b><small>Negozio, studio, attività con clienti</small>') !!}</span></label>
            <label class="choice"><input type="radio" name="type" value="ente" @checked(old('type') === 'ente')><span class="ico">🏛️</span><span>{!! __('<b>Ente o associazione</b><small>Eventi, comunicazioni, iniziative</small>') !!}</span></label>
                <label class="choice"><input type="radio" name="type" value="privato" @checked(old('type') === 'privato')><span class="ico">👤</span><span>{!! __('<b>Privato</b><small>:primo</small>', ['primo' => e($forSite ? __('Il tuo sito personale') : __('Annunci gratis, e il tuo sito a 1 €'))]) !!}</span></label>
        </div>

        <label class="q" for="company">{{ __('Come si chiama?') }}</label>
        <input class="field" id="company" name="company_name" type="text" maxlength="120" required autocomplete="organization" value="{{ old('company_name') }}" placeholder="{{ __('Es. Salone Anna') }}">

        <label class="q" for="contact">{!! __('E tu come ti chiami? <small style="font-weight:400;color:var(--muted)">(facoltativo)</small>') !!}</label>
        <input class="field" id="contact" name="contact_name" type="text" maxlength="120" autocomplete="name" value="{{ old('contact_name') }}" placeholder="{{ __('Es. Anna Rossi') }}">

        <p class="hint" style="margin-top:18px">{{ __('Hai 15 € di credito in regalo, senza carta. Usiamo i tuoi dati solo per gestire il tuo account.') }}</p>

        <div class="wz-bar" style="margin:0 -16px">
            <div class="wz-bar-in"><button type="submit" class="btn main">{{ $forSite ? __('Crea il mio spazio e il sito') : __('Entra') }}</button></div>
        </div>
    </form>
</div>
</body>
</html>
