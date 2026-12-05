{{-- Selettore della lingua. $tipo = 'menu' (tasto 🌐 con tendina, per le barre in alto) oppure 'riga' (tasti affiancati, per il piede).
     Ogni tasto apre la stessa pagina con ?lingua=xx: la scelta resta nel cookie e, se si è entrati, sull'account. --}}
@php($lingueSito = \App\Support\Lingua::disponibili())
@php($linguaOra = app()->getLocale())
@if (($tipo ?? 'menu') === 'riga')
    <nav class="ui-lang-row" aria-label="{{ __('Lingua') }}">
        @foreach ($lingueSito as $codice => $l)
            <a href="{{ \App\Support\Lingua::url($codice) }}" hreflang="{{ $codice }}" lang="{{ $codice }}" rel="alternate" @if($codice === $linguaOra) aria-current="true" class="is-on" @endif>{{ $l['nome'] }}</a>
        @endforeach
    </nav>
@else
    <details class="ui-lang">
        <summary aria-label="{{ __('Lingua') }}: {{ $lingueSito[$linguaOra]['nome'] ?? $linguaOra }}">🌐 <b>{{ $lingueSito[$linguaOra]['sigla'] ?? strtoupper($linguaOra) }}</b></summary>
        <div class="ui-lang__menu">
            @foreach ($lingueSito as $codice => $l)
                <a href="{{ \App\Support\Lingua::url($codice) }}" hreflang="{{ $codice }}" lang="{{ $codice }}" rel="alternate" @if($codice === $linguaOra) aria-current="true" class="is-on" @endif><b>{{ $l['sigla'] }}</b> {{ $l['nome'] }}</a>
            @endforeach
        </div>
    </details>
@endif
