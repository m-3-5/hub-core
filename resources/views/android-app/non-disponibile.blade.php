<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <title>{{ __('Non disponibile nell\'app') }}</title>
    <meta name="robots" content="noindex, nofollow">
    @include('magazzino._testa')
</head>
<body>
@include('layouts.partials.public-nav')
<main class="m-wrap" style="text-align:center">
    <div style="font-size:3rem;margin:24px 0 8px">📱</div>
    <h1 style="font-size:1.3rem;margin:0 0 8px">{{ __('Non disponibile nell\'app') }}</h1>
    <p class="m-muted">{{ __('Questo pagamento non si può fare dall\'app Android.') }}</p>
    <a class="mg-b mg-b--pieno" href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}" style="width:100%;margin-top:16px">{{ __('← Torna indietro') }}</a>
</main>
</body>
</html>
