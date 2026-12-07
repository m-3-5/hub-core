{{-- Tasti lingua piccoli (IT · EN · FR) del percorso veloce: stessa pagina con ?lingua=xx, la scelta resta nel cookie. --}}
<nav class="qs-lang" aria-label="{{ __('Lingua') }}">
    @foreach (\App\Support\Lingua::disponibili() as $codice => $l)
        <a href="{{ \App\Support\Lingua::url($codice) }}" hreflang="{{ $codice }}" lang="{{ $codice }}" @if($codice === app()->getLocale()) aria-current="true" @endif>{{ $l['sigla'] }}</a>
    @endforeach
</nav>
