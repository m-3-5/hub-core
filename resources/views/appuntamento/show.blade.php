<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <title>{{ __('Prendi un appuntamento · M 3.5') }}</title>
    <meta name="description" content="{{ __('Scegli giorno e ora: ti aiutiamo con il sito, l\'app e la tua attività online, anche in sede da te.') }}">
    @include('magazzino._testa')
    <style>
        .ap-giorno{margin:16px 0 6px;font-size:1rem;text-transform:capitalize}
        .ap-ore{display:flex;flex-wrap:wrap;gap:8px}
        .ap-ora input{position:absolute;opacity:0;pointer-events:none}
        .ap-ora span{display:inline-flex;align-items:center;justify-content:center;min-width:84px;min-height:48px;padding:0 14px;border-radius:14px;border:1px solid #d9dcef;background:#fff;font-weight:700;cursor:pointer}
        .ap-ora input:checked + span{background:#4f46e5;border-color:#4f46e5;color:#fff}
        .ap-ora input:focus-visible + span{outline:3px solid #a5b4fc;outline-offset:2px}
        .ap-barra{position:sticky;bottom:0;background:rgba(255,255,255,.96);padding:12px 0 16px;border-top:1px solid #eceef6;margin-top:16px}
        .ap-hp{position:absolute;left:-5000px}
    </style>
</head>
<body>
@include('layouts.partials.public-nav')
<main class="m-wrap">
    <h1 style="font-size:1.4rem;margin:0">📅 {{ __('Prendi un appuntamento') }}</h1>
    <p class="m-muted" style="margin:6px 0 0">{{ __('Dal lunedì al sabato, dalle 17 alle 20. Anche in sede da te. Ti confermiamo noi l\'orario via email.') }}</p>

    @if ($errors->any())<p class="mg-err">{{ $errors->first() }}</p>@endif

    @if ($giorni === [])
        <div class="mg-box"><p style="margin:0">{{ __('Al momento non ci sono orari liberi. Scrivici a info@inm35.net.') }}</p></div>
    @else
    <form method="POST" action="{{ route('appuntamento.store') }}">
        @csrf
        <fieldset style="border:0;padding:0;margin:0">
            <legend class="mg-l">{{ __('1. Scegli giorno e ora') }}</legend>
            @foreach ($giorni as $g)
                <h2 class="ap-giorno">{{ $g['giorno']->locale(app()->getLocale())->isoFormat('dddd D MMMM') }}</h2>
                <div class="ap-ore">
                    @foreach ($g['ore'] as $o)
                        <label class="ap-ora"><input type="radio" name="ora" value="{{ $o->format('Y-m-d H:i') }}" required @checked(old('ora') === $o->format('Y-m-d H:i'))><span>{{ $o->format('H:i') }}</span></label>
                    @endforeach
                </div>
            @endforeach
        </fieldset>

        <p class="mg-l">{{ __('2. I tuoi dati') }}</p>
        <label class="mg-l" for="ap-nome">{{ __('Nome e cognome') }}</label>
        <input class="mg-campo" id="ap-nome" name="nome" value="{{ old('nome') }}" required maxlength="120" autocomplete="name">
        <label class="mg-l" for="ap-email">{{ __('Email') }}</label>
        <input class="mg-campo" id="ap-email" type="email" name="email" value="{{ old('email') }}" required maxlength="190" autocomplete="email">
        <label class="mg-l" for="ap-tel">{{ __('Telefono (facoltativo)') }}</label>
        <input class="mg-campo" id="ap-tel" type="tel" name="telefono" value="{{ old('telefono') }}" maxlength="40" autocomplete="tel">
        <label class="mg-l" for="ap-att">{{ __('La tua attività (facoltativo)') }}</label>
        <input class="mg-campo" id="ap-att" name="attivita" value="{{ old('attivita') }}" maxlength="160" placeholder="{{ __('Es. Pizzeria da Mario, Senise') }}">
        <label class="mg-l" for="ap-msg">{{ __('Di cosa vuoi parlare? (facoltativo)') }}</label>
        <textarea class="mg-campo" id="ap-msg" name="messaggio" rows="3" maxlength="2000" placeholder="{{ __('Es. il sito fatto da voi, in sede da me') }}">{{ old('messaggio') }}</textarea>
        <div class="ap-hp" aria-hidden="true"><label>Sito <input name="sito" tabindex="-1" autocomplete="off"></label></div>

        <div class="ap-barra">
            <button class="mg-b mg-b--pieno" type="submit" style="width:100%;background:#4f46e5;border-color:#4f46e5">{{ __('Chiedi l\'appuntamento') }}</button>
            <p class="m-muted" style="margin:8px 0 0;font-size:.85rem;text-align:center">{{ __('Usiamo i tuoi dati solo per rispondere a questa richiesta.') }} <a href="{{ route('privacy') }}">{{ __('Privacy') }}</a></p>
        </div>
    </form>
    @endif
</main>
</body>
</html>
