@extends('hub-sitebuilder::complete._page')
@section('title', __('Completa il tuo sito'))
@section('content')
    @if (session('success'))<div class="qs-ok" style="margin-top:12px">{{ session('success') }}</div>@endif
    <h1>{{ __('Completa il tuo sito') }}</h1>
    <p class="qs-sub">{{ __('Aggiungi quello che vuoi, quando vuoi.') }}</p>
    @include('hub-sitebuilder::complete._list', ['items' => $items])
@endsection
@section('bar')
    <div class="qs-bar"><a class="qs-btn" href="{{ route('site.public.show', $tenant) }}" target="_blank" rel="noopener">👀 {{ __('Vedi il sito') }}</a></div>
@endsection
