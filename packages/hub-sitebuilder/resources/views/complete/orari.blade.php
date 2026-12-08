@extends('hub-sitebuilder::complete._page')
@section('title', __('Orari e indirizzo'))
@section('content')
    <span class="cs-free">{{ __('Gratis') }}</span>
    <h1>{{ __('Orari e indirizzo') }}</h1>
    <p class="qs-sub">{{ __('Così il sito mostra «Aperto ora» e la mappa.') }}</p>

    <form method="POST" action="{{ $action }}" id="cs-form" data-busy="{{ __('Salvo…') }}">
        @csrf
        <label class="qs-field">
            <b>{{ __('Indirizzo') }}</b>
            <input name="address" maxlength="200" autocomplete="street-address" placeholder="{{ __('Via, numero, città') }}" value="{{ old('address', $tenant->address) }}">
        </label>
        <b style="display:block;font-size:1.05rem;margin:4px 0 10px">{{ __('Quando sei aperto?') }}</b>
        @include('hub-sitebuilder::partials.hours', ['schedule' => $info['schedule'] ?? null])
        <p class="qs-note" style="text-align:left;margin-bottom:14px">{{ __('Orario continuato? Compila solo «Mattina» (es. 9:00 – 19:00).') }}</p>
        <label class="qs-field">
            <input name="hours" maxlength="300" placeholder="{{ __('Note sugli orari (facoltativo): es. domenica su prenotazione') }}" value="{{ old('hours', $info['hours'] ?? '') }}">
        </label>
    </form>
@endsection
@section('bar')
    <div class="qs-bar"><button class="qs-btn" type="submit" form="cs-form">{{ __('Salva') }}</button></div>
@endsection
