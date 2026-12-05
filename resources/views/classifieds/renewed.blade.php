<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $renewed ? 'Annuncio rinnovato' : 'Annuncio non rinnovabile' }} · inm35.it</title>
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
        <div style="font-size:3rem" aria-hidden="true">{{ $renewed ? '✅' : 'ℹ️' }}</div>
        @if ($renewed)
            <h1>Fatto: rinnovato</h1>
            <p>«{{ $ad->title }}» resta online fino al {{ $ad->expires_at?->timezone(config('app.timezone'))->format('d/m/Y') }}.</p>
            @if ($ad->tenant)
                <p><a class="m-btn" href="{{ $ad->publicUrl() }}">Vedi l'annuncio</a></p>
            @endif
        @else
            <h1>Non si può rinnovare</h1>
            <p>Questo annuncio è scaduto da troppo tempo o non è online. Puoi scriverne uno nuovo: è gratis.</p>
            <p><a class="m-btn" href="{{ route('classifieds.private.create') }}">Nuovo annuncio</a></p>
        @endif
    </div>
</main>
</body>
</html>
