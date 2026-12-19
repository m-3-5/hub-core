@extends('layouts.admin')

@section('title', __('Chat segnalata'))

@section('content')
@php $tenant = $ticket->tenant; @endphp
<div class="card" style="max-width:640px;margin:0 auto;padding:16px">
    <p style="margin:0 0 8px"><a href="{{ route('admin.segnalazioni.index') }}" style="display:inline-flex;align-items:center;min-height:44px">{{ __('← Segnalazioni') }}</a></p>
    <h1 style="margin:0;font-size:1.25rem">{{ $tenant->name }} ↔ {{ $ticket->name }}</h1>
    @if ($ticket->subjectLabel())<p style="color:#666;margin:4px 0">{{ $ticket->subjectLabel() }}</p>@endif
    <p style="font-size:14px;color:#444;margin:8px 0">
        {{ __('Cliente') }}: {{ $ticket->email ?: '—' }} {{ $ticket->phone ? '· '.$ticket->phone : '' }}<br>
        @if ($ticket->reported_at)🚩 {{ __('Segnalata da :chi', ['chi' => $ticket->reported_by === 'cliente' ? __('cliente') : __('venditore')]) }} · {{ $ticket->reported_at->timezone('Europe/Rome')->format('d/m/Y H:i') }}@if ($ticket->report_reason): «{{ $ticket->report_reason }}»@endif<br>@endif
        @if ($ticket->suspicious_reasons)⚠️ {{ collect($ticket->suspicious_reasons)->map(fn ($k) => \App\Support\ScamCheck::shortName($k))->implode(', ') }}@endif
    </p>
    <p style="display:flex;flex-wrap:wrap;gap:8px;margin:8px 0 14px">
        <a class="btn btn-secondary" href="{{ route('admin.customer-tickets.index', $tenant) }}" style="min-height:44px;display:inline-flex;align-items:center">{{ __('Attività') }}</a>
        @if ($ticket->classifiedAd)<a class="btn btn-secondary" href="{{ route('admin.classifieds.edit', [$tenant, $ticket->classifiedAd]) }}" style="min-height:44px;display:inline-flex;align-items:center">{{ __('Annuncio') }}</a>@endif
    </p>

    @include('chat._bubbles', ['me' => 'max', 'names' => ['cliente' => $ticket->name, 'venditore' => $tenant->name, 'max' => 'M 3.5 (Max)']])

    @if ($ticket->hasChat())
        @include('chat._write', ['action' => route('admin.segnalazioni.write', $ticket)])
        <p style="font-size:13px;color:#777;margin:0">{{ __('Quello che scrivi qui lo leggono tutti e due, firmato «M 3.5 (Max)».') }}</p>
    @endif

    <form method="POST" action="{{ route('admin.segnalazioni.close', $ticket) }}" style="margin:14px 0">
        @csrf
        <button class="btn {{ $ticket->review_closed_at ? 'btn-secondary' : '' }}" type="submit" style="width:100%;min-height:52px">{{ $ticket->review_closed_at ? __('Riapri la segnalazione') : __('✅ Chiudi la segnalazione') }}</button>
    </form>

    <details>
        <summary style="cursor:pointer;min-height:44px;display:flex;align-items:center">{{ __('Chi ha letto questa chat') }}</summary>
        <ul style="font-size:13px;color:#555">
            @foreach ($ticket->accesses as $a)
                <li>{{ $a->created_at?->timezone('Europe/Rome')->format('d/m/Y H:i') }} · {{ $a->user?->name ?? '—' }} · {{ $a->reason }}</li>
            @endforeach
        </ul>
    </details>
</div>
@endsection
