<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ __('Grazie della risposta · inm35.it') }}</title>
    @include('layouts.partials.favicon')
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#4f46e5">
    @include('classifieds.partials.mobile-css')
@include('layouts.partials.ui')
</head>
<body>
@include('layouts.partials.public-nav')
<main class="m-wrap">
    <div class="m-center" style="padding-top:24px">
        <div style="font-size:3rem" aria-hidden="true">{{ $risposta === 'si' ? '✅' : '👍' }}</div>
        @if ($risposta === 'si')
            <h1>{{ __('Perfetto, grazie!') }}</h1>
            <p>{!! __('Da adesso chi cerca «:primo» a :secondo trova <strong>:terzo</strong>.', ['primo' => e($domanda->richiesta->testo), 'secondo' => e($domanda->richiesta->comune ?: __('il tuo paese')), 'terzo' => e($domanda->tenant->name)]) !!}</p>
            <p>{{ __('Se la persona ha lasciato l\'email, le abbiamo detto di contattarti.') }}</p>
        @else
            <h1>{{ __('Grazie, ricevuto') }}</h1>
            <p>{{ __('Non ti chiederemo più questa cosa.') }}</p>
        @endif
        <p class="m-muted m-small">{{ __('Per tenere aggiornato quello che vendi e fai (anche senza pubblicarlo) vai su Profilo in inm35.it.') }}</p>
    </div>
</main>
</body>
</html>
