@extends('layouts.admin')

@section('title', __('Chat con :nome', ['nome' => $ticket->name]))

@section('content')
@php $subject = $ticket->subjectLabel(); @endphp
<div class="card" style="max-width:640px;margin:0 auto;padding:16px">
    <p style="margin:0 0 8px"><a href="{{ route('admin.customer-tickets.index', $tenant) }}" style="display:inline-flex;align-items:center;min-height:44px">{{ __('← Messaggi clienti') }}</a></p>
    <h1 style="margin:0;font-size:1.3rem">💬 {{ $ticket->name }}</h1>
    @if ($subject)<p style="color:#666;margin:4px 0">{{ $subject }}</p>@endif
    <p style="font-size:14px;margin:6px 0 14px;display:flex;flex-wrap:wrap;gap:8px">
        @if ($ticket->phone)<a class="btn btn-secondary" href="tel:{{ $ticket->phone }}" style="min-height:44px;display:inline-flex;align-items:center">📞 {{ $ticket->phone }}</a>@endif
        @if ($ticket->email)<a class="btn btn-secondary" href="mailto:{{ $ticket->email }}" style="min-height:44px;display:inline-flex;align-items:center">✉️ {{ __('Email') }}</a>@endif
    </p>

    @if ($errors->any())<p class="alert alert-warning">{{ $errors->first() }}</p>@endif

    @include('chat._bubbles', ['me' => 'venditore', 'names' => ['cliente' => $ticket->name, 'max' => 'M 3.5 (Max)', 'venditore' => $tenant->name]])

    @if ($ticket->hasChat() && ! $ticket->isBlocked())
        @include('chat._write', ['action' => route('admin.customer-tickets.write', [$tenant, $ticket])])
    @elseif (! $ticket->hasChat())
        <p class="alert alert-warning" style="margin-top:14px">{{ __('Questa persona non ha lasciato l\'email: chiamala.') }}</p>
    @endif

    @include('chat._report', ['action' => route('admin.customer-tickets.report', [$tenant, $ticket]), 'done' => (bool) $ticket->reported_at && ! $ticket->review_closed_at])
    @if ($ticket->hasChat())
        @include('chat._block', ['action' => route('admin.customer-tickets.block', [$tenant, $ticket]), 'me' => 'venditore'])
    @endif
    <p style="font-size:13px;color:#777">{{ __('Consigliato: scrivete qui. Se c\'è un problema possiamo leggere la chat e aiutarvi.') }}</p>
</div>
@endsection
