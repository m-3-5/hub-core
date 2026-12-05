{{-- Barra in alto delle pagine pubbliche di inm35.it: tutte le sezioni sempre in vista (stili in public/css/hub-ui.css). --}}
@php
    $pubItems = [
        ['Promo', 'promo', route('promo.hub-archive'), request()->routeIs('promo.hub-archive')],
        ['Annunci', 'classifieds', route('classifieds.board'), request()->routeIs('classifieds.board')],
        ['Magazzino', 'archive', route('magazzino.guida'), request()->routeIs('magazzino.guida')],
        ['Sito a 1 €', 'globe', route('site.start'), request()->routeIs('site.start')],
        ['Prezzi', 'tag', route('pricing.show'), request()->routeIs('pricing.show')],
        ['Guide', 'book', route('guides.index'), request()->routeIs('guides.*') || request()->routeIs('terms.*')],
        ['Cerca', 'search', route('search'), request()->routeIs('search')],
    ];
@endphp
<nav class="ui-pub" aria-label="Menu del sito">
    <a class="ui-pub__brand" href="{{ route('welcome') }}" aria-label="Hub Core - Home">
        <span class="ui-pub__logo ui-pub__logo--img"><img src="{{ asset('images/logo-piramide-128.png') }}" alt="M 3.5" width="32" height="32"></span><span class="ui-pub__name">Hub Core</span>
    </a>
    <div class="ui-pub__links" data-ui-scroll>
        @foreach ($pubItems as $it)
            <a href="{{ $it[2] }}" class="{{ $it[3] ? 'is-active' : '' }} {{ $it[0] === 'Guide' ? 'ui-pub__opt' : '' }}" @if($it[3]) aria-current="page" @endif><span class="ui-pub__ico">@include('layouts.partials.icon', ['name' => $it[1], 'size' => 19])</span><span>{{ $it[0] }}</span></a>
        @endforeach
    </div>
    @auth<a class="ui-pub__cta" href="{{ route('app.index') }}">La mia app</a>@else<a class="ui-pub__cta" href="{{ route('admin.login') }}">Accedi</a>@endauth
</nav>
