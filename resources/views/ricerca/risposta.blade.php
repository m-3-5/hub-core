<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Grazie della risposta · inm35.it</title>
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
            <h1>Perfetto, grazie!</h1>
            <p>Da adesso chi cerca «{{ $domanda->richiesta->testo }}» a {{ $domanda->richiesta->comune ?: 'il tuo paese' }} trova <strong>{{ $domanda->tenant->name }}</strong>.</p>
            <p>Se la persona ha lasciato l'email, le abbiamo detto di contattarti.</p>
        @else
            <h1>Grazie, ricevuto</h1>
            <p>Non ti chiederemo più questa cosa.</p>
        @endif
        <p class="m-muted m-small">Per tenere aggiornato quello che vendi e fai (anche senza pubblicarlo) vai su Profilo in inm35.it.</p>
    </div>
</main>
</body>
</html>
