<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <title>{{ __('Prenotazioni · :primo', ['primo' => $t->name]) }}</title>
    <meta name="robots" content="noindex">
    @include('magazzino._testa')
</head>
<body>
@include('layouts.partials.public-nav')
<main class="m-wrap">
    <p style="margin:0 0 8px">{!! __('<a href=":primo" style="display:inline-flex;align-items:center;min-height:48px">← Magazzino</a>', ['primo' => e(route('magazzino.index', $t))]) !!}</p>
    <h1 style="font-size:1.3rem;margin:0 0 10px">{{ __('🛒 Prenotazioni') }}</h1>
    @if ($prenotazioni->isEmpty())
        <p class="m-muted">{{ __('Ancora nessuna prenotazione. Quando un cliente trova un vostro prodotto con «Cerca nel tuo paese» e lo prenota, arriva qui (e vi arriva un\'email).') }}</p>
    @else
        <ul class="mg-lista">
            @foreach ($prenotazioni as $p)
                <li>
                    <a class="mg-p" style="grid-template-columns:minmax(0,1fr) auto" href="{{ route('prenotazione.mostra', $p) }}">
                        <span style="min-width:0">
                            <b>{{ $p->quantita }} × {{ $p->prodotto_nome }}</b>
                            <small>{{ $p->cliente_nome ?: $p->cliente_email }}{{ $p->comune ? ' · '.$p->comune : '' }} · {{ $p->updated_at->timezone('Europe/Rome')->format('d/m H:i') }}</small>
                        </span>
                        <span class="mg-q {{ $p->stato === 'in_attesa' ? 'mg-q--basso' : '' }}" style="font-size:.85rem">{{ $p->statoTesto(app()->getLocale()) }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
        <div style="margin-top:12px">{{ $prenotazioni->links() }}</div>
    @endif
</main>
@include('magazzino._aiuto', ['pagina' => 'prenotazioni'])
</body>
</html>
