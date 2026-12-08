@extends('hub-sitebuilder::complete._page')
@section('title', __('Chiedi a Max'))
@push('head')
<style>
    .mx-chips { display: flex; flex-wrap: wrap; gap: 8px; margin: 0 0 14px; }
    .mx-chips label { position: relative; }
    .mx-chips input { position: absolute; opacity: 0; }
    .mx-chips span { display: inline-flex; align-items: center; min-height: 48px; padding: 0 16px; border: 2px solid var(--line); border-radius: 99px; font-weight: 800; cursor: pointer; }
    .mx-chips input:checked + span { background: var(--c); border-color: var(--c); color: #fff; }
</style>
@endpush
@section('content')
    <h1>✋ {{ __('Chiedi a Max') }}</h1>
    <p class="qs-sub">{{ __('Testi, colori, struttura o altro: scrivi cosa vuoi e lo sistema lui. Il sito resta online.') }}</p>
    <form method="POST" action="{{ $action }}" id="cs-form" data-busy="{{ __('Invio…') }}">
        @csrf
        <div class="mx-chips">
            @foreach (\M35\HubSitebuilder\Http\Controllers\Admin\SiteReviewController::TOPICS as $topic)
                <label><input type="checkbox" name="topics[]" value="{{ $topic }}" @checked(in_array($topic, (array) old('topics', []), true))><span>{{ __($topic) }}</span></label>
            @endforeach
        </div>
        <label class="qs-field">
            <textarea name="change_message" maxlength="1500" required minlength="5" placeholder="{{ __('Es. Vorrei il verde al posto del blu e una foto del laboratorio in alto.') }}">{{ old('change_message') }}</textarea>
        </label>
        <p class="qs-note" style="text-align:left">{{ __('Ti rispondiamo per email.') }}</p>
    </form>
@endsection
@section('bar')
    <div class="qs-bar"><button class="qs-btn" type="submit" form="cs-form">{{ __('Invia a Max') }}</button></div>
@endsection
