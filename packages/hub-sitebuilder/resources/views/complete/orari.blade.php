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
        {{-- Più sedi (Max 21/12/2026): ognuna col suo nome e indirizzo, tutte nel sito e nella mappa --}}
        <label class="qs-field">
            <input name="sede_nome" maxlength="60" placeholder="{{ __('Nome di questa sede (es. Sede legale)') }}" value="{{ old('sede_nome', $info['sede_nome'] ?? '') }}">
        </label>
        <details class="cs-sedi" @if (! empty($info['sedi'])) open @endif>
            <summary><b>{{ __('Hai altre sedi?') }}</b></summary>
            @for ($i = 0; $i < \M35\HubSitebuilder\Services\SiteContent::MAX_ALTRE_SEDI; $i++)
                <div class="cs-sede">
                    <input name="sedi[{{ $i }}][nome]" maxlength="60" placeholder="{{ __('Nome (es. Ufficio di Roma)') }}" value="{{ old("sedi.$i.nome", $info['sedi'][$i]['nome'] ?? '') }}">
                    <input name="sedi[{{ $i }}][indirizzo]" maxlength="200" placeholder="{{ __('Via, numero, CAP, città') }}" value="{{ old("sedi.$i.indirizzo", $info['sedi'][$i]['indirizzo'] ?? '') }}">
                </div>
            @endfor
        </details>
        <style>
            .cs-sedi { margin: 0 0 16px; }
            .cs-sedi summary { cursor: pointer; padding: 12px 0; font-size: 1.05rem; }
            .cs-sede { display: grid; gap: 8px; margin-bottom: 14px; }
            .cs-sede input { width: 100%; min-height: 50px; padding: 12px 14px; border: 1px solid #cbd5e1; border-radius: 12px; font: inherit; }
        </style>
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
