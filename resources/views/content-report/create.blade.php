<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <title>{{ __('Segnala un contenuto') }}</title>
    <meta name="robots" content="noindex, nofollow">
    @include('magazzino._testa')
    <style>
        .cr-scelte{display:grid;gap:8px;margin:6px 0 4px}
        .cr-scelte label{display:flex;align-items:center;gap:10px;min-height:52px;padding:0 14px;border:1px solid #d9d9e3;border-radius:14px;background:#fff;cursor:pointer;font-weight:600}
        .cr-scelte input{width:20px;height:20px;flex:none}
        .cr-scelte label:has(input:checked){border-color:#c62828;background:#fff5f5}
    </style>
</head>
<body>
@include('layouts.partials.public-nav')
<main class="m-wrap">
    <h1 style="font-size:1.3rem;margin:0">🚩 {{ __('Segnala un contenuto') }}</h1>
    <p class="m-muted" style="margin:4px 0"><a href="{{ $item['url'] }}">{{ $item['title'] }}</a></p>
    <p class="m-small m-muted">{{ __('La segnalazione arriva a noi di inm35.it. La controlliamo e, se serve, togliamo il contenuto.') }}</p>

    @if (session('ok'))
        <p class="m-ok">{{ session('ok') }}</p>
        <a class="mg-b mg-b--pieno" href="{{ $item['url'] }}" style="width:100%;margin-top:10px">{{ __('← Torna indietro') }}</a>
    @else
    <form method="POST" action="{{ route('content-report.store') }}">
        @csrf
        <input type="hidden" name="tipo" value="{{ $item['kind'] }}">
        <input type="hidden" name="id" value="{{ $item['id'] }}">
        <input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px">

        <p class="mg-l">{{ __('Cosa non va?') }}</p>
        <div class="cr-scelte" role="radiogroup" aria-label="{{ __('Cosa non va?') }}">
            @foreach ($reasons as $key => $label)
                <label><input type="radio" name="reason" value="{{ $key }}" required @checked(old('reason') === $key)> {{ $label }}</label>
            @endforeach
        </div>
        @error('reason')<p class="mg-err">{{ $message }}</p>@enderror

        <label class="mg-l" for="cr-details">{{ __('Vuoi aggiungere qualcosa? (facoltativo)') }}</label>
        <textarea class="mg-campo" id="cr-details" name="details" rows="3" maxlength="1000">{{ old('details') }}</textarea>

        <label class="mg-l" for="cr-email">{{ __('La tua email (facoltativa, se vuoi una risposta)') }}</label>
        <input class="mg-campo" id="cr-email" type="email" name="email" maxlength="190" value="{{ old('email') }}" autocomplete="email">
        @error('email')<p class="mg-err">{{ $message }}</p>@enderror

        <button class="mg-b mg-b--pieno" type="submit" style="width:100%;margin-top:14px;background:#c62828;border-color:#c62828">{{ __('Invia la segnalazione') }}</button>
    </form>
    @endif
    <p class="m-small m-muted" style="margin-top:12px"><a href="{{ route('privacy') }}#segnalazioni">{{ __('Privacy') }}</a></p>
</main>
</body>
</html>
