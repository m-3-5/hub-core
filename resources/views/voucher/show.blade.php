<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ __('Codice buono · inm35.it') }}</title>
    @include('layouts.partials.favicon')
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#4f46e5">
    @include('classifieds.partials.mobile-css')
@include('layouts.partials.ui')
</head>
<body>
@include('layouts.partials.public-nav')
<main class="m-wrap m-center">
    <div class="m-big">🎁</div>
    <h1>{{ __('Hai un codice buono?') }}</h1>
    <p class="m-muted">{{ __('Il premio dei giochi di piramide35.com diventa credito qui.') }}</p>

    @if ($errors->any())<div class="m-error" style="margin-top:14px">{{ $errors->first() }}</div>@endif

    @guest
        @if ($code !== '')
            <p style="margin-top:14px;font-family:ui-monospace,monospace;font-weight:700;word-break:break-all">{{ $code }}</p>
        @endif
        <p class="m-muted" style="margin-top:14px">{{ __('Prima entra: poi il buono si carica sul tuo credito.') }}</p>
        <form method="POST" action="{{ route('email-login.send') }}" style="text-align:left;margin-top:14px">@csrf
            <input type="hidden" name="next" value="{{ $back }}">
            <label class="m-field"><span>{{ __('La tua email') }}</span>
                <input type="email" name="email" required maxlength="190" autocomplete="email" inputmode="email" value="{{ old('email') }}">
            </label>
            <button class="m-btn" type="submit">{{ __('Mandami il link per entrare') }}</button>
        </form>
        @if (session('sent'))<div class="m-ok" style="margin-top:14px">{{ __('📩 Link mandato a :primo: aprilo dal telefono.', ['primo' => session('sent')]) }}</div>@endif
        <p class="m-muted m-small" style="margin-top:16px">{!! __('Hai la password? <a href=":primo">Accedi</a> · <a href=":secondo">Google</a>', ['primo' => e(route('admin.login')), 'secondo' => e(route('google.login'))]) !!}</p>
    @else
        @if ($check && $check['ok'])
            <div class="m-ok" style="margin-top:14px">{!! __('Buono da <b>:primo</b> · valido fino al :secondo', ['primo' => e(\App\Support\PayPerUse::euro($check['cents'])), 'secondo' => e($check['expires_on']->format('d/m/Y'))]) !!}</div>
        @elseif ($check)
            <div class="m-error" style="margin-top:14px">{{ $check['error'] }}</div>
        @endif
        <form method="POST" action="{{ route('voucher.redeem') }}" style="text-align:left;margin-top:14px">@csrf
            @if ($tenant)<input type="hidden" name="attivita" value="{{ $tenant->slug }}">@endif
            <label class="m-field"><span>{{ __('Codice') }}</span>
                <input type="text" name="codice" required maxlength="80" autocapitalize="characters" autocomplete="off" spellcheck="false" value="{{ old('codice', $code) }}" placeholder="M35G-…" style="font-family:ui-monospace,monospace">
            </label>
            <button class="m-btn" type="submit">{{ __('Usa il buono') }}</button>
        </form>
        @if ($tenant)
            <p class="m-muted m-small" style="margin-top:16px">{!! __('Va sul credito di <b>:primo</b> · <a href=":secondo">Pagamenti</a>', ['primo' => e($tenant->name), 'secondo' => e(route('admin.credit.show', $tenant))]) !!}</p>
        @endif
    @endguest
    <p class="m-muted m-small" style="margin-top:10px">{{ __('Ogni buono vale una volta · massimo :primo al mese', ['primo' => \App\Support\GameVoucher::monthlyLimit()]) }}</p>
</main>
</body>
</html>
