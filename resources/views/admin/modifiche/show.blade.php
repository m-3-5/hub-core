@extends('layouts.admin')

@section('title', 'Modifica di '.$m->tenant?->name)

@section('content')
@php
    use App\Support\ModificheTitolare as MT;
    use Illuminate\Support\Arr;
    $chi = $m->chi;
    $foto = fn ($v) => collect(array_filter([$v['logo'] ?? null, ...($v['photos'] ?? [])]))->map(fn ($p) => \Illuminate\Support\Facades\Storage::disk('public')->url($p));
@endphp
<div class="card" style="max-width:720px;margin:0 auto">
    <p style="margin:0 0 6px"><a href="{{ route('admin.modifiche.index') }}">← Tutte le modifiche</a></p>
    <h1 style="margin:0 0 6px">✏️ {{ $m->tenant?->name }}</h1>
    <p style="color:#666;margin:0 0 10px">{{ $m->created_at->timezone('Europe/Rome')->format('d/m/Y H:i') }} · {{ ['in_attesa' => 'aspetta te', 'approvata' => 'accettata', 'automatica' => 'passata da sola', 'rifiutata' => 'rifiutata', 'annullata' => 'annullata'][$m->stato] }}@if ($m->inAttesa()) ({{ MT::motivoTesto($m->motivo) }})@endif</p>

    <div style="border:1px solid #e5e5ee;border-radius:14px;padding:10px 12px;margin-bottom:12px">
        <strong>Chi ha modificato</strong><br>
        {{ $chi['nome'] ?? '—' }} · email {{ $chi['email'] ?? '—' }} · cellulare @if (! empty($chi['cellulare']))<a href="tel:{{ $chi['cellulare'] }}">{{ $chi['cellulare'] }}</a>@else — @endif
        @if (($chi['via'] ?? '') === 'link')<br><span style="color:#666;font-size:.85rem">dal link segreto arrivato per email</span>@endif
        @if ($m->richiesta?->scheda)<br><span style="color:#666;font-size:.85rem">Scheda: {{ $m->richiesta->scheda->nome }} ({{ $m->richiesta->scheda->comune }})@if ($m->richiesta->scheda->telefono) · tel. della scheda {{ $m->richiesta->scheda->telefono }}@endif · presa il {{ $m->richiesta->deciso_at?->timezone('Europe/Rome')->format('d/m/Y') }}</span>@endif
    </div>

    @foreach ($m->campi as $p)
        @php $a = Arr::get($m->prima, $p); $b = Arr::get($m->dopo, $p); @endphp
        <div style="border-top:1px solid #f0f0f4;padding:10px 0">
            <strong>{{ MT::etichetta($p) }}</strong>
            @if ($p === 'answers.media')
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:6px">
                    <div><small style="color:#888">Prima</small><div style="display:flex;flex-wrap:wrap;gap:4px">@foreach ($foto((array) $a) as $u)<img src="{{ $u }}" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:8px">@endforeach</div></div>
                    <div><small style="color:#888">Dopo</small><div style="display:flex;flex-wrap:wrap;gap:4px">@foreach ($foto((array) $b) as $u)<img src="{{ $u }}" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:8px">@endforeach</div></div>
                </div>
            @else
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:6px;font-size:.9rem">
                    <div style="background:#fbeaea;border-radius:10px;padding:8px"><small style="color:#888">Prima</small><br>{{ MT::testo($a) }}</div>
                    <div style="background:#e9f7ee;border-radius:10px;padding:8px"><small style="color:#888">Dopo</small><br>{{ MT::testo($b) }}</div>
                </div>
            @endif
        </div>
    @endforeach

    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px">
        @if ($m->inAttesa())
            <form method="POST" action="{{ route('admin.modifiche.decidi', [$m, 'approva']) }}">@csrf<button class="btn" style="min-height:48px">✅ Accetta e metti online</button></form>
            <form method="POST" action="{{ route('admin.modifiche.decidi', [$m, 'rifiuta']) }}">@csrf<button class="btn btn-secondary" style="min-height:48px">❌ Rifiuta</button></form>
        @elseif ($m->applicata())
            <form method="POST" action="{{ route('admin.modifiche.decidi', [$m, 'annulla']) }}" onsubmit="return confirm('Rimetto queste parti com\'erano prima?')">@csrf<button class="btn btn-secondary" style="min-height:48px">↩️ Annulla (torna com'era)</button></form>
        @endif
        @if ($avviso && $m->stato !== 'rifiutata')
            <a class="btn btn-secondary" href="{{ $avviso }}" target="_blank" rel="noopener" style="min-height:48px;display:inline-grid;place-items:center">📲 Avvisa il numero di prima</a>
        @endif
    </div>
    @if ($avviso)<p style="color:#888;font-size:.8rem;margin-top:6px">«Avvisa il numero di prima» apre WhatsApp col messaggio già scritto: lo mandi tu, dal tuo telefono.</p>@endif
</div>
@endsection
