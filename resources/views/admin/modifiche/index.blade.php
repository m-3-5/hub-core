@extends('layouts.admin')

@section('title', 'Modifiche dei titolari')

@section('content')
@php
    $riga = 'display:flex;gap:8px;align-items:center;padding:10px 0;border-top:1px solid #f0f0f4;font-size:.95rem;text-decoration:none;color:inherit';
    $tag = fn ($t, $bg, $c) => '<span style="font-size:.75rem;padding:2px 8px;border-radius:99px;background:'.$bg.';color:'.$c.';white-space:nowrap">'.e($t).'</span>';
    $stati = ['approvata' => ['accettata', '#e7f7ec', '#17642f'], 'automatica' => ['passata da sola', '#eef2ff', '#3730a3'], 'rifiutata' => ['rifiutata', '#fde8e8', '#8a1c1c'], 'annullata' => ['annullata', '#f3f3f6', '#555']];
@endphp
<div class="card" style="max-width:720px;margin:0 auto">
    <h1 style="margin:0 0 6px">✏️ Modifiche dei titolari</h1>
    <p style="color:#666;margin:0 0 12px">Chi ha preso una scheda: foto, testi e orari vanno online da soli; nome, telefono, indirizzo, sedi e link aspettano te (se non sono uguali alla scheda). Nei primi {{ \App\Support\ModificheTitolare::PROVA_GIORNI }} giorni, o con una segnalazione aperta, aspetta tutto.</p>

    @if ($segnalazioni->isNotEmpty())
        <h2 style="font-size:1.05rem;margin:14px 0 4px">🚩 Segnalazioni «non è la sua attività» ({{ $segnalazioni->count() }})</h2>
        @foreach ($segnalazioni as $s)
            <div style="border:1px solid #f3dca0;background:#fff8e8;border-radius:14px;padding:10px 12px;margin:8px 0">
                <strong>{{ $s->scheda?->nome }}</strong> ({{ $s->scheda?->comune }}) · presa da {{ $s->tenant?->name ?? '—' }}<br>
                <span style="font-size:.9rem">Segnala: {{ $s->nome }} · <a href="tel:{{ $s->telefono }}">{{ $s->telefono }}</a> · {{ $s->created_at->timezone('Europe/Rome')->format('d/m H:i') }}</span>
                @if ($s->messaggio)<p style="margin:6px 0;font-size:.9rem">«{{ $s->messaggio }}»</p>@endif
                @if ($s->scheda?->telefono)<p style="margin:4px 0;font-size:.85rem;color:#666">Numero della scheda da chiamare: <a href="tel:{{ $s->scheda->telefono }}">{{ $s->scheda->telefono }}</a></p>@endif
                <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
                    <form method="POST" action="{{ route('admin.modifiche.segnalazione', [$s, 'vera']) }}" onsubmit="return confirm('La scheda torna libera e il sito di {{ $s->tenant?->name }} si nasconde. Confermi?')">@csrf<button class="btn" style="background:#b91c1c;min-height:44px">È vera: togli la scheda</button></form>
                    <form method="POST" action="{{ route('admin.modifiche.segnalazione', [$s, 'falsa']) }}">@csrf<button class="btn btn-secondary" style="min-height:44px">È falsa: chiudi</button></form>
                </div>
            </div>
        @endforeach
    @endif

    <h2 style="font-size:1.05rem;margin:16px 0 4px">⏳ Aspettano te ({{ $attesa->count() }})</h2>
    @forelse ($attesa as $m)
        <a href="{{ route('admin.modifiche.show', $m) }}" style="{{ $riga }}">
            <strong style="flex:1">{{ $m->tenant?->name }}</strong>
            <span style="color:#666;font-size:.85rem">{{ implode(', ', array_unique(array_map([\App\Support\ModificheTitolare::class, 'etichetta'], $m->campi))) }}</span>
            {!! $tag(\App\Support\ModificheTitolare::motivoTesto($m->motivo), '#fff3d6', '#8a5a00') !!}
        </a>
    @empty
        <p style="color:#666">Nessuna modifica da controllare. 👍</p>
    @endforelse

    <details style="border:1px solid #e5e5ee;border-radius:16px;padding:10px 14px;margin-top:16px">
        <summary style="cursor:pointer;font-weight:800;min-height:32px">🕘 Storico ({{ $storico->count() }})</summary>
        @forelse ($storico as $m)
            <a href="{{ route('admin.modifiche.show', $m) }}" style="{{ $riga }}">
                <span style="color:#888;font-size:.8rem;white-space:nowrap">{{ $m->created_at->timezone('Europe/Rome')->format('d/m H:i') }}</span>
                <strong style="flex:1">{{ $m->tenant?->name }}</strong>
                <span style="color:#666;font-size:.85rem">{{ implode(', ', array_unique(array_map([\App\Support\ModificheTitolare::class, 'etichetta'], $m->campi))) }}</span>
                {!! $tag(...$stati[$m->stato]) !!}
            </a>
        @empty
            <p style="color:#666">Ancora niente.</p>
        @endforelse
    </details>
</div>
@endsection
