<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex, nofollow">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Accedi — Hub Core') }}</title>
    <style>
        body {
            font-family: "Segoe UI", system-ui, sans-serif;
            background: linear-gradient(160deg, #1e1b4b, #312e81 45%, #4c1d95);
            min-height: 100dvh; display: flex; align-items: center; justify-content: center;
            margin: 0; padding: 20px;
        }
        .card {
            background: #fff; padding: 36px 32px; border-radius: 24px;
            width: 100%; max-width: 400px; box-shadow: 0 24px 60px rgba(0,0,0,.25);
        }
        h1 { margin: 0 0 8px; font-size: 1.6rem; }
        .sub { color: #64748b; margin: 0 0 24px; font-size: .95rem; }
        label { display: block; margin-bottom: 6px; font-weight: 600; font-size: .9rem; }
        input[type=email], input[type=password], input#email {
            width: 100%; padding: 12px 14px; margin-bottom: 16px;
            border: 1px solid #e2e8f0; border-radius: 12px; font-size: 1rem;
        }
        input:focus { outline: 2px solid #818cf8; border-color: transparent; }
        .remember {
            display: flex; align-items: flex-start; gap: 10px;
            font-weight: 500; font-size: .9rem; margin-bottom: 20px; color: #334155;
        }
        .remember input { width: auto; margin: 3px 0 0; }
        .remember small { display: block; color: #94a3b8; font-weight: 400; margin-top: 2px; }
        button {
            width: 100%; background: linear-gradient(135deg, #6366f1, #a855f7);
            color: #fff; border: 0; padding: 14px; border-radius: 12px;
            font-weight: 700; cursor: pointer; font-size: 1rem;
        }
        .error { color: #dc2626; font-size: .9rem; margin-bottom: 12px; }
        .success { color: #15803d; background: #f0fdf4; padding: 12px; border-radius: 10px; font-size: .9rem; margin-bottom: 16px; }
        .links { margin-top: 20px; text-align: center; font-size: .9rem; }
        .links a { color: #6366f1; text-decoration: none; font-weight: 600; }
        .links a:hover { text-decoration: underline; }
        .back { display: block; margin-top: 14px; color: #64748b; }
        .seg { display: grid; grid-template-columns: 1fr 1fr; gap: 4px; padding: 4px; background: #f1f5f9; border-radius: 14px; margin: 0 0 22px; }
        .seg a, .seg span { display: flex; align-items: center; justify-content: center; min-height: 48px; border-radius: 11px; font-weight: 700; text-decoration: none; color: #475569; }
        .seg span { background: #fff; color: #4338ca; box-shadow: 0 2px 8px rgba(15,23,42,.08); }
    </style>
@include('layouts.partials.ui')
</head>
<body>
<div class="card">
    <h1>Hub Core</h1>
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
        <input type="password" name="password" id="password" required autocomplete="current-password">

        <label class="remember">
            <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
            <span>{!! __('Ricordami su questo dispositivo <small>Resta connesso anche dopo la chiusura del browser</small>') !!}</span>
        </label>

        <button type="submit">{{ __('Accedi') }}</button>
    </form>

    <div class="links">{!! __('<a href=":primo">Password dimenticata? Ricevi istruzioni via email</a> <a class="back" href=":secondo">← Torna alla home</a>', ['primo' => e(route('admin.password.request')), 'secondo' => e(route('welcome'))]) !!}</div>
</div>
</body>
</html>
