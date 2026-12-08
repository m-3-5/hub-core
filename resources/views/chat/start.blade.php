<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <title>{{ __('Scrivi a :nome', ['nome' => $tenant->name]) }}</title>
    <meta name="robots" content="noindex, nofollow">
    @include('magazzino._testa')
</head>
<body>
@include('layouts.partials.public-nav')
<main class="m-wrap">
    <h1 style="font-size:1.3rem;margin:0">💬 {{ __('Scrivi a :nome', ['nome' => $tenant->name]) }}</h1>
    @if ($context['title'])<p class="m-muted" style="margin:4px 0">{{ $context['title'] }}</p>@endif
    <p class="m-small m-muted">{{ __('Ti mandiamo per email il link della chat. Così trovi tutte le risposte.') }}</p>

    <form method="POST" action="{{ route('chat.store', $tenant) }}">
        @csrf
        @foreach (['payable_service_id' => 'servizio', 'classified_ad_id' => 'annuncio', 'promo_id' => 'promo'] as $col => $param)
            @if (! empty($context['ids'][$col]))<input type="hidden" name="{{ $param }}" value="{{ $context['ids'][$col] }}">@endif
        @endforeach
        <input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px">
        <label class="mg-l" for="ch-name">{{ __('Il tuo nome') }}</label>
        <input class="mg-campo" id="ch-name" name="name" required maxlength="120" value="{{ old('name') }}" autocomplete="name">
        @error('name')<p class="mg-err">{{ $message }}</p>@enderror
        <label class="mg-l" for="ch-email">Email</label>
        <input class="mg-campo" id="ch-email" type="email" name="email" required maxlength="190" value="{{ old('email') }}" autocomplete="email">
        @error('email')<p class="mg-err">{{ $message }}</p>@enderror
        <label class="mg-l" for="ch-phone">{{ __('Telefono (facoltativo)') }}</label>
        <input class="mg-campo" id="ch-phone" type="tel" name="phone" maxlength="30" value="{{ old('phone') }}" autocomplete="tel">
        <label class="mg-l" for="ch-msg">{{ __('Messaggio') }}</label>
        <textarea class="mg-campo" id="ch-msg" name="message" rows="4" required maxlength="2000">{{ old('message', $context['title'] ? __('Ciao, mi interessa «:titolo».', ['titolo' => $context['title']]) : '') }}</textarea>
        @error('message')<p class="mg-err">{{ $message }}</p>@enderror
        <button class="mg-b mg-b--pieno" type="submit" style="width:100%;margin-top:14px">{{ __('💬 Invia e apri la chat') }}</button>
    </form>
    <p class="m-small m-muted" style="margin-top:12px">{{ __('La chat la leggiamo solo se qualcuno segnala un problema o se vediamo un pericolo di truffa.') }} <a href="{{ route('privacy') }}">{{ __('Privacy') }}</a></p>
</main>
</body>
</html>
