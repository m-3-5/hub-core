@extends('layouts.admin')

@section('title', 'Sei il titolare?')

@section('content')
<div class="card" style="max-width:760px;margin:0 auto">
    <h1 style="margin:0 0 6px">🔑 Sei il titolare?</h1>
    <p style="color:#666;margin:0 0 14px">Chi ha chiesto di prendere una scheda. Con il codice WhatsApp giusto la scheda passa da sola; le altre le approvi tu dopo aver chiamato il numero della scheda.</p>
    @forelse ($richieste as $r)
        <a href="{{ route('admin.titolari.show', $r) }}" style="display:flex;justify-content:space-between;gap:10px;align-items:center;border:1px solid #e5e5ee;border-radius:14px;padding:10px 14px;margin-bottom:8px;text-decoration:none;color:inherit;min-height:52px">
            <span><strong>{{ $r->scheda->nome }}</strong> · {{ $r->scheda->comune }}<br><small style="color:#666">{{ $r->registrata() ? $r->tenant->name : ($r->user ? 'non ha finito la registrazione · '.$r->user->email : '👤 anonimo, non registrato') }} · {{ implode(', ', $r->tasti()) ?: 'sito' }} · {{ $r->created_at->timezone('Europe/Rome')->format('d/m H:i') }}</small></span>
            <span style="font-weight:800;white-space:nowrap">{{ ['in_attesa' => '⏳ da decidere', 'approvata' => '✅', 'rifiutata' => '❌'][$r->stato] ?? $r->stato }}</span>
        </a>
    @empty
        <p>Nessuna richiesta per ora.</p>
    @endforelse
</div>
@endsection
