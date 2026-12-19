<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex, nofollow">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Accedi — inm35.it') }}</title>
    <style>
        body {
            font-family: "Segoe UI", system-ui, sans-serif;
            background: #4c2fe0;
            min-height: 100dvh; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 16px;
            position: relative; overflow-x: hidden;
            margin: 0; padding: 20px;
        }
        .card {
            background: #fff; padding: 36px 32px; border-radius: 24px;
            width: 100%; max-width: 400px; box-shadow: 0 24px 60px rgba(21,19,43,.3); position: relative;
        }
        /* Tema «Max Junior» (19/12/2026): viola pieno, Max Junior al PC che accoglie */
        body::before { content: ""; position: fixed; right: -90px; top: -90px; width: 300px; height: 300px; border-radius: 50%; background: #6a50ff; }
        .mj-hello { position: relative; display: flex; align-items: flex-end; gap: 12px; width: 100%; max-width: 400px; }
        .mj-hello .mj-ava { border: 4px solid #fff; }
        .mj-hello p { margin: 0; background: #fff; color: #15132b; border-radius: 20px 20px 20px 6px; padding: 10px 14px; font-weight: 800; font-size: 1rem; line-height: 1.3; }
        h1 { margin: 0 0 8px; font-size: 1.6rem; }
        .sub { color: #64748b; margin: 0 0 24px; font-size: .95rem; }
        label { display: block; margin-bottom: 6px; font-weight: 600; font-size: .9rem; }
        input[type=email], input[type=password], input#email, input#password {
            width: 100%; padding: 12px 14px; margin-bottom: 16px;
            border: 1.5px solid #dcd8f0; border-radius: 14px; font-size: 1rem; min-height: 50px; box-sizing: border-box;
        }
        input:focus { outline: 3px solid rgba(76,47,224,.25); border-color: #4c2fe0; }
        .remember {
            display: flex; align-items: flex-start; gap: 10px;
            font-weight: 500; font-size: .9rem; margin-bottom: 20px; color: #334155;
        }
        .remember input { width: auto; margin: 3px 0 0; }
        .remember small { display: block; color: #94a3b8; font-weight: 400; margin-top: 2px; }
        button {
            width: 100%; background: #ff5a3c; min-height: 54px;
            color: #fff; border: 0; padding: 14px; border-radius: 16px;
            font-weight: 800; cursor: pointer; font-size: 1.05rem; box-shadow: 0 8px 20px rgba(255,90,60,.35);
        }
        .error { color: #dc2626; font-size: .9rem; margin-bottom: 12px; }
        .success { color: #15803d; background: #f0fdf4; padding: 12px; border-radius: 10px; font-size: .9rem; margin-bottom: 16px; }
        .links { margin-top: 20px; text-align: center; font-size: .9rem; }
        .links a { color: #4c2fe0; text-decoration: none; font-weight: 600; }
        .links a:hover { text-decoration: underline; }
        .back { display: block; margin-top: 14px; color: #64748b; }
        .seg { display: grid; grid-template-columns: 1fr 1fr; gap: 4px; padding: 4px; background: #f1f5f9; border-radius: 14px; margin: 0 0 22px; }
        .seg a, .seg span { display: flex; align-items: center; justify-content: center; min-height: 48px; border-radius: 11px; font-weight: 700; text-decoration: none; color: #475569; }
        .seg span { background: #fff; color: #4c2fe0; box-shadow: 0 2px 8px rgba(15,23,42,.08); }
        .login-lang { position: relative; z-index: 1; display: flex; justify-content: center; margin: 0 0 14px; }
        .login-lang .ui-lang-row { display: flex; flex-wrap: wrap; gap: 4px; justify-content: center; }
        .login-lang .ui-lang-row a { color: #fff; background: rgba(255,255,255,.14); border-radius: 999px; padding: 6px 9px; font-weight: 700; font-size: .78rem; text-decoration: none; }
        .login-lang .ui-lang-row a.is-on { background: #fff; color: #4c2fe0; }
        .pw-wrap { position: relative; margin-bottom: 16px; }
        .pw-wrap input#password { margin-bottom: 0; }
        .pw-wrap input { padding-right: 92px !important; }
        .pw-eye { position: absolute; right: 6px; top: 50%; transform: translateY(-50%); min-height: 38px !important; width: auto !important; margin: 0 !important; padding: 0 12px !important; border-radius: 10px !important; background: #f0edff !important; color: #4c2fe0 !important; font-weight: 800; font-size: .85rem !important; box-shadow: none !important; }
        .help { margin: 16px 0 0; font-size: .86rem; color: #5d5a78; line-height: 1.5; text-align: center; }
        .help a { color: #4c2fe0; font-weight: 700; }
        .login-legal { position: relative; z-index: 1; text-align: center; color: #e2ddff; font-size: .8rem; line-height: 1.6; margin: 18px auto 8px; max-width: 420px; }
        .login-legal a { color: #fff; font-weight: 700; }
    </style>
@include('layouts.partials.ui')
</head>
<body>
<div class="login-lang">@include('layouts.partials.lingue', ['tipo' => 'riga'])</div>
<div class="mj-hello">
    @include('partials.max-junior-avatar', ['size' => 72])
    <p>{{ __('Ciao! Entra e ti aiuto io.') }}</p>
</div>
<div class="card">
    <h1>inm35.it</h1>
    <p class="sub">{{ __('Accedi alla tua attività') }}</p>
    <nav class="seg" aria-label="{{ __('Accedi o registrati') }}"><span aria-current="page">{{ __('Accedi') }}</span><a href="{{ route('registration.create') }}">{{ __('Registrati') }}</a></nav>

    @if (session('status'))
        <p class="success">{{ session('status') }}</p>
    @endif

    @error('email')
        <p class="error">{{ $message }}</p>
    @enderror

    @include('layouts.partials.google-button')

    <form method="POST" action="{{ route('admin.login.submit') }}">
        @csrf
        <label for="email">{{ __('Email o cellulare') }}</label>
        <input type="text" inputmode="email" name="email" id="email" value="{{ old('email') }}" required autofocus autocomplete="username" maxlength="190">

        <label for="password">{{ __('Password') }}</label>
        <div class="pw-wrap">
            <input type="password" name="password" id="password" required autocomplete="current-password">
            <button type="button" class="pw-eye" aria-controls="password" aria-pressed="false" data-mostra="{{ __('Mostra') }}" data-nascondi="{{ __('Nascondi') }}">{{ __('Mostra') }}</button>
        </div>

        <label class="remember">
            <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
            <span>{!! __('Ricordami su questo dispositivo <small>Resta connesso anche dopo la chiusura del browser</small>') !!}</span>
        </label>

        <button type="submit">{{ __('Accedi') }}</button>
    </form>

    <div class="links">{!! __('<a href=":primo">Password dimenticata? Ricevi istruzioni via email</a> <a class="back" href=":secondo">← Torna alla home</a>', ['primo' => e(route('admin.password.request')), 'secondo' => e(route('welcome'))]) !!}</div>
    <p class="help">{{ __('Entri col cellulare e non ricordi la password? Scrivici e ti aiutiamo noi.') }}<br>
        <a href="mailto:{{ config('company.email') }}">{{ config('company.email') }}</a> · <a href="tel:{{ preg_replace('/\s+/', '', config('company.phone')) }}">{{ config('company.phone') }}</a></p>
</div>
<footer class="login-legal">
    <a href="{{ route('privacy') }}">{{ __('Privacy') }}</a> · <a href="{{ route('privacy') }}#cookie">{{ __('Cookie') }}</a> · <a href="{{ route('terms.economic') }}">{{ __('Condizioni') }}</a><br>
    {{ config('company.name') }} · {{ __('P. IVA') }} {{ config('company.vat') }} · {{ config('company.seat.city') }} ({{ config('company.seat.province') }})
</footer>
<script>
    document.querySelectorAll('.pw-eye').forEach(function (b) {
        b.addEventListener('click', function () {
            const i = document.getElementById(b.getAttribute('aria-controls'));
            const vedi = i.type === 'password';
            i.type = vedi ? 'text' : 'password';
            b.setAttribute('aria-pressed', vedi ? 'true' : 'false');
            b.textContent = vedi ? b.dataset.nascondi : b.dataset.mostra;
        });
    });
</script>
</body>
</html>
