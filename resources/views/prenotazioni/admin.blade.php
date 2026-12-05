<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <title>Prenotazioni e chat · Admin</title>
    <meta name="robots" content="noindex">
    @include('magazzino._testa')
</head>
<body>
@include('layouts.partials.public-nav')
<main class="m-wrap">
    <h1 style="font-size:1.3rem;margin:0 0 10px">🛒 Prenotazioni e chat (tutte)</h1>
    @if (session('success'))<p class="m-ok">{{ session('success') }}</p>@endif
    <div class="mg-box" style="display:flex;gap:10px;align-items:center;justify-content:space-between;flex-wrap:wrap">
        <span><strong>{{ $emailAccese ? '🔔 Email ai negozi: ACCESE' : '🔕 Email ai negozi: spente' }}</strong><br><small class="m-muted">{{ $emailAccese ? 'Le proposte arrivano ai negozi; a te la copia.' : 'Per ora le proposte arrivano solo a te: avvisa tu il negozio.' }}</small></span>
        <form method="POST" action="{{ route('admin.prenotazioni.email') }}">@csrf<input type="hidden" name="accese" value="{{ $emailAccese ? '0' : '1' }}"><button class="mg-b {{ $emailAccese ? '' : 'mg-b--pieno' }}" type="submit">{{ $emailAccese ? 'Spegni' : 'Accendi' }}</button></form>
    </div>
    @if ($prenotazioni->isEmpty())
        <p class="m-muted">Ancora nessuna prenotazione.</p>
    @else
        <ul class="mg-lista">
            @foreach ($prenotazioni as $p)
                <li><a class="mg-p" style="grid-template-columns:minmax(0,1fr) auto" href="{{ route('prenotazione.mostra', $p) }}">
                    <span style="min-width:0"><b>{{ $p->tenant?->name }} · {{ $p->quantita }} × {{ $p->prodotto_nome }}</b>
                        <small>{{ $p->cliente_email }}{{ $p->comune ? ' · '.$p->comune : '' }} · {{ $p->messaggi_count }} messaggi · {{ $p->updated_at->timezone('Europe/Rome')->format('d/m H:i') }}</small></span>
                    <span class="mg-q {{ $p->stato === 'in_attesa' ? 'mg-q--basso' : '' }}" style="font-size:.85rem">{{ $p->statoTesto() }}</span>
                </a></li>
            @endforeach
        </ul>
        <div style="margin-top:12px">{{ $prenotazioni->links() }}</div>
    @endif
    @include('magazzino._aiuto', ['pagina' => 'admin'])
</main>
</body>
</html>
