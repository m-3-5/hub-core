<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <title>{{ __('Richiesta inviata · M 3.5') }}</title>
    <meta name="robots" content="noindex">
    @include('magazzino._testa')
</head>
<body>
@include('layouts.partials.public-nav')
<main class="m-wrap" style="text-align:center">
    <p style="font-size:3rem;margin:24px 0 8px" aria-hidden="true">📅</p>
    <h1 style="font-size:1.4rem;margin:0">{{ __('Richiesta inviata') }}</h1>
    <p class="m-muted">{{ __('Ti abbiamo scritto un\'email. Appena confermiamo l\'orario ricevi la conferma con il tasto «Aggiungi al calendario».') }}</p>
    <p style="margin-top:20px"><a class="mg-b" href="{{ route('welcome') }}">{{ __('Torna a inm35.it') }}</a></p>
</main>
</body>
</html>
