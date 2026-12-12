@extends('guides.layout')

@section('title', __('Email di Hub Core'))
@section('description', __('Scegli se ricevere le idee del mese da Hub Core.'))
@section('back_url', route('welcome'))
@section('top', 'Email')


@section('content')
<h1>{{ __('Idee del mese per :primo', ['primo' => $tenant->name]) }}</h1>

@if (! empty($done))
    <p class="lead">{{ $out ? __('Fatto: non ti mandiamo più le idee del mese.') : __('Fatto: riceverai di nuovo le idee del mese.') }}</p>
@endif

@if ($out)
    <p>{{ __('Non ricevi le email con idee e offerte. Le email su pagamenti, accesso e messaggi dei clienti continuano ad arrivare, perché servono al servizio.') }}</p>
    <form method="POST" action="{{ request()->fullUrl() }}">
        @csrf
        <input type="hidden" name="resubscribe" value="1">
        <button type="submit" class="btn">{{ __('Voglio di nuovo le idee del mese') }}</button>
    </form>
@else
    <p>{{ __('Una volta al mese ti mandiamo qualche idea per farti trovare da più clienti, e a volte un\'offerta.') }}</p>
    <form method="POST" action="{{ request()->fullUrl() }}">
        @csrf
        <button type="submit" class="btn">{{ __('Non mandatemele più') }}</button>
    </form>
@endif
@endsection
