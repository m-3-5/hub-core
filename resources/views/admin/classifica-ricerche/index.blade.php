@extends('layouts.admin')

@section('title', 'Parole più cercate')

@section('content')
@php
    $tipo = fn (array $t) => $t ? implode(', ', $t) : null;
    $riga = 'display:flex;gap:8px;align-items:center;padding:9px 0;border-top:1px solid #f0f0f4;font-size:.95rem';
    $manca = '<span style="font-size:.78rem;padding:2px 8px;border-radius:99px;background:#fde8e8;color:#8a1c1c;white-space:nowrap">manca il tag</span>';
@endphp
<div class="card" style="max-width:640px;margin:0 auto">
    <h1 style="margin:0 0 6px">📊 Parole più cercate</h1>
    <p style="color:#666;margin:0 0 12px">Le ricerche dei cittadini, senza le tue prove. <strong>Rosso</strong> = la ricerca non sa a che attività mandarle: è un tag da aggiungere.</p>

    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px">
        @foreach ([7 => '7 giorni', 30 => '30 giorni', 90 => '3 mesi', 365 => '1 anno'] as $g => $label)
            <a href="{{ route('admin.classifica-ricerche.index', ['giorni' => $g]) }}" class="btn {{ $c['giorni'] === $g ? '' : 'btn-secondary' }}" style="min-height:40px;display:inline-grid;place-items:center">{{ $label }}</a>
        @endforeach
    </div>

    <p style="margin:0 0 14px"><strong>{{ $c['totale'] }}</strong> ricerche · <strong>{{ $c['senza'] }}</strong> senza risultato</p>

    @if (! $c['totale'])
        <p style="color:#666">Nessuna ricerca in questo periodo.</p>
    @else
        <details open style="border:1px solid #e5e5ee;border-radius:16px;padding:10px 14px;margin-bottom:12px">
            <summary style="cursor:pointer;font-weight:800;min-height:32px">🧩 Senza risultato, per significato ({{ count($c['senza_gruppi']) }})</summary>
            <p style="color:#666;font-size:.85rem;margin:4px 0 8px">Le stesse richieste scritte in modi o lingue diverse, insieme: qui conviene aggiungere parole alle schede o cercare aziende.</p>
            @forelse ($c['senza_gruppi'] as $g)
                <div style="{{ $riga }}"><strong style="flex:1">{{ $g['significato'] }}</strong><span>×{{ $g['volte'] }}</span>{!! $tipo($g['tipi']) ? '' : $manca !!}</div>
                <div style="font-size:.8rem;color:#777;margin:-6px 0 4px">«{{ implode('» · «', array_slice($g['esempi'], 0, 4)) }}»@if ($g['comuni']) · {{ collect($g['comuni'])->map(fn ($n, $c) => $c.($n > 1 ? ' ×'.$n : ''))->implode(', ') }}@endif</div>
            @empty
                <p style="color:#666;margin:6px 0">Nessuna ricerca senza risultato. 👍</p>
            @endforelse
        </details>

        <details open style="border:1px solid #e5e5ee;border-radius:16px;padding:10px 14px;margin-bottom:12px">
            <summary style="cursor:pointer;font-weight:800;min-height:32px">❌ Mai trovate ({{ count($c['mancanti']) }})</summary>
            @forelse ($c['mancanti'] as $f)
                <div style="{{ $riga }}"><strong style="flex:1">«{{ $f['testo'] }}»</strong><span>×{{ $f['volte'] }}</span>{!! $tipo($f['tipi']) ? '' : $manca !!}</div>
                @if ($tipo($f['tipi']))<div style="font-size:.8rem;color:#777;margin:-6px 0 4px">va a: {{ $tipo($f['tipi']) }} (ma nessuna attività trovata)</div>@endif
            @empty
                <p style="color:#666;margin:6px 0">Tutte le ricerche hanno trovato qualcosa. 👍</p>
            @endforelse
        </details>

        <details open style="border:1px solid #e5e5ee;border-radius:16px;padding:10px 14px;margin-bottom:12px">
            <summary style="cursor:pointer;font-weight:800;min-height:32px">🔤 Parole più cercate</summary>
            @foreach ($c['parole'] as $i => $p)
                <div style="{{ $riga }}"><span style="color:#999;width:22px">{{ $i + 1 }}</span><strong style="flex:1">{{ $p['esempio'] }}</strong><span>×{{ $p['volte'] }}</span>{!! $tipo($p['tipi']) ? '' : $manca !!}</div>
                <div style="font-size:.8rem;color:#777;margin:-6px 0 4px 30px">{{ $p['senza'] ? $p['senza'].' senza risultato · ' : '' }}{{ $tipo($p['tipi']) ?? '' }}</div>
            @endforeach
        </details>

        <details style="border:1px solid #e5e5ee;border-radius:16px;padding:10px 14px;margin-bottom:12px">
            <summary style="cursor:pointer;font-weight:800;min-height:32px">💬 Frasi intere</summary>
            @foreach ($c['frasi'] as $f)
                <div style="{{ $riga }}"><strong style="flex:1">«{{ $f['testo'] }}»</strong><span>×{{ $f['volte'] }}</span>{!! $tipo($f['tipi']) ? '' : $manca !!}</div>
                <div style="font-size:.8rem;color:#777;margin:-6px 0 4px">{{ $f['senza'] ? $f['senza'].' senza risultato · ' : '' }}{{ $tipo($f['tipi']) ?? '' }}</div>
            @endforeach
        </details>
    @endif

    <p style="font-size:.85rem;color:#777">Dal computer: <code>php artisan ricerca:classifica --giorni=30</code>. Frasi dal web: <code>docs/tag/classifica-web.md</code>.</p>
</div>
@endsection
