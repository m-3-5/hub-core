@extends('layouts.admin')

@section('title', __('Chat segnalate'))

@section('content')
<div class="card" style="max-width:720px;margin:0 auto;padding:16px">
    <h1 style="margin:0 0 6px;font-size:1.35rem">{{ __('🚩 Chat segnalate e sospette') }}</h1>
    <p style="color:#666;margin:0 0 12px">{{ __('Qui ci sono solo le chat segnalate o con parole da truffa. Ogni volta che ne apri una resta scritto.') }}</p>
    <p style="display:flex;gap:8px;margin:0 0 14px">
        <a class="btn {{ $closed ? 'btn-secondary' : '' }}" href="{{ route('admin.segnalazioni.index') }}" style="min-height:44px;display:inline-flex;align-items:center">{{ __('Da guardare') }}</a>
        <a class="btn {{ $closed ? '' : 'btn-secondary' }}" href="{{ route('admin.segnalazioni.index', ['chiuse' => 1]) }}" style="min-height:44px;display:inline-flex;align-items:center">{{ __('Chiuse') }}</a>
    </p>

    @if ($contentReports->isNotEmpty())
        <h2 style="font-size:1.1rem;margin:0 0 8px">{{ __('🚩 Annunci, promo e siti segnalati') }}</h2>
        @foreach ($contentReports as $r)
            <div style="border:1px solid #f3caca;background:#fff5f5;border-radius:14px;padding:14px;margin-bottom:10px">
                <strong>{{ \App\Models\ContentReport::kindLabels()[$r->kind] ?? $r->kind }} · {{ $r->title }}</strong>
                <span style="display:block;color:#666;font-size:14px">{{ $r->tenant?->name }} · {{ \App\Models\ContentReport::reasonLabels()[$r->reason] ?? $r->reason }} · {{ $r->created_at->format('d/m H:i') }}</span>
                @if ($r->details)<span style="display:block;font-size:14px;margin-top:4px">{{ $r->details }}</span>@endif
                @if ($r->reporter_email)<span style="display:block;font-size:13px;color:#888">{{ $r->reporter_email }}</span>@endif
                <span style="display:flex;flex-wrap:wrap;gap:8px;margin-top:8px">
                    <a class="btn btn-secondary" href="{{ $r->url }}" target="_blank" rel="noopener" style="min-height:44px;display:inline-flex;align-items:center">{{ __('Apri') }}</a>
                    <form method="POST" action="{{ route('admin.segnalazioni.content-close', $r) }}">@csrf<button class="btn" type="submit" style="min-height:44px">{{ $r->closed_at ? __('Riapri') : __('Chiudi') }}</button></form>
                </span>
            </div>
        @endforeach
        <h2 style="font-size:1.1rem;margin:16px 0 8px">{{ __('💬 Chat') }}</h2>
    @endif

    @forelse ($tickets as $t)
        <a href="{{ route('admin.segnalazioni.show', $t) }}" style="display:block;border:1px solid #eee;border-radius:14px;padding:14px;margin-bottom:10px;color:inherit;text-decoration:none;min-height:64px">
            <strong>{{ $t->reported_at ? '🚩' : '⚠️' }} {{ $t->tenant->name }} ↔ {{ $t->name }}</strong>
            @if ($t->subjectLabel())<span style="display:block;color:#666;font-size:14px">{{ $t->subjectLabel() }}</span>@endif
            <span style="display:block;font-size:13px;color:#888;margin-top:4px">
                @if ($t->reported_at){{ __('Segnalata da :chi', ['chi' => $t->reported_by === 'cliente' ? __('cliente') : __('venditore')]) }} · {{ $t->reported_at->format('d/m H:i') }}@endif
                @if ($t->suspicious_reasons) · {{ collect($t->suspicious_reasons)->map(fn ($k) => \App\Support\ScamCheck::shortName($k))->implode(', ') }}@endif
            </span>
        </a>
    @empty
        <p style="color:#666">{{ __('Nessuna chat da guardare.') }}</p>
    @endforelse
    {{ $tickets->links() }}
</div>
@endsection
