{{-- Footer unico delle pagine pubbliche di inm35.it: compatto, in stile app (stili in public/css/hub-ui.css).
     Parametri facoltativi: $footExtra = [['Etichetta', 'url'], ...] link in più. --}}
<footer class="ui-foot">
    <div class="ui-foot__top">
        <a class="ui-foot__brand" href="{{ route('welcome') }}"><span class="ui-pub__logo ui-pub__logo--img"><img src="{{ asset('images/logo-piramide-128.png') }}" alt="M 3.5" width="32" height="32"></span><span><b>Hub Core</b><small>{{ __('La tua attività in un\'app') }}</small></span></a>
        <nav class="ui-foot__links" aria-label="{{ __('Link utili') }}">
            <a href="{{ route('promo.hub-archive') }}">{{ __('Promo') }}</a>
            <a href="{{ route('classifieds.board') }}">{{ __('Annunci') }}</a>
            <a href="{{ route('magazzino.guida') }}">{{ __('Magazzino digitale') }}</a>
            <a href="{{ route('site.start') }}">{{ __('Sito a 1 €') }}</a>
            <a href="{{ route('pricing.show') }}">{{ __('Prezzi') }}</a>
            <a href="{{ route('guides.index') }}">{{ __('Guide') }}</a>
            <a href="{{ route('search') }}">{{ __('Cerca') }}</a>
            <a href="https://piramide35.com/app/cerca" target="_blank" rel="noopener">{{ __('Cerca nel tuo paese') }} · piramide35.com</a>
            @if (config('landing.facebook_group.url'))
                <a href="{{ config('landing.facebook_group.url') }}" target="_blank" rel="noopener">Facebook</a>
            @endif
            @foreach (($footExtra ?? []) as $x)<a href="{{ $x[1] }}">{{ $x[0] }}</a>@endforeach
        </nav>
        @auth<a class="ui-foot__cta" href="{{ route('app.index') }}">{{ __('La mia app') }}</a>@else<a class="ui-foot__cta" href="{{ route('admin.login') }}">{{ __('Accedi') }}</a>@endauth
    </div>
    @include('layouts.partials.lingue', ['tipo' => 'riga'])
    <div class="ui-foot__legal">@include('layouts.partials.company-footer')</div>
</footer>
