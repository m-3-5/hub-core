@extends('layouts.admin')

@section('title', __('Messaggi clienti — :nome', ['nome' => $tenant->name]))

@section('content')
<div class="card">
    <h1 style="margin:0 0 8px">{{ __('Messaggi clienti — :primo', ['primo' => $tenant->name]) }}</h1>

    @if ($customerTickets->isEmpty())
        <p style="color:#666">{{ __('Nessun messaggio per ora.') }}</p>
    @endif

    @foreach ($customerTickets as $customerTicket)
        @php
            $isNew = $customerTicket->isNew();
            $statusColor = $isNew ? '#e65100' : '#2e7d32';
            $statusLabel = $isNew ? __('Da gestire') : __('Gestito');
        @endphp
        <div style="border:1px solid #eee;border-radius:12px;padding:16px;margin-bottom:14px">
            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:10px;margin-bottom:8px">
                <strong>{{ $customerTicket->name }}</strong>
                <span style="font-size:12px;font-weight:700;padding:4px 10px;border-radius:999px;background:{{ $statusColor }}20;color:{{ $statusColor }}">
                    {{ $statusLabel }}
                </span>
            </div>
            <p style="color:#444;margin:0 0 8px">{{ \Illuminate\Support\Str::limit($customerTicket->message, 160) }}</p>
            <p style="margin:0 0 10px"><a class="btn" href="{{ route('admin.customer-tickets.show', [$tenant, $customerTicket]) }}" style="min-height:48px;display:inline-flex;align-items:center">{{ $customerTicket->messages_count > 1 ? __('💬 Apri la chat (:n)', ['n' => $customerTicket->messages_count]) : __('💬 Rispondi in chat') }}</a>
                @if ($customerTicket->suspicious_at && ! $customerTicket->review_closed_at)<span style="font-size:12px;font-weight:700;padding:4px 10px;border-radius:999px;background:#fff8db;color:#6b4e00">{{ __('⚠️ Attenzione') }}</span>@endif
            </p>
            <p style="font-size:13px;color:#666;margin:0 0 8px">
                @if ($customerTicket->email)<a href="mailto:{{ $customerTicket->email }}">✉️ {{ $customerTicket->email }}</a>@endif
                @if ($customerTicket->email && $customerTicket->phone) &nbsp;·&nbsp; @endif
                @if ($customerTicket->phone)<a href="tel:{{ $customerTicket->phone }}">📞 {{ $customerTicket->phone }}</a>@endif
            </p>
            @if ($customerTicket->promo)
                <p style="font-size:12px;color:#888;margin:0 0 10px">📎 {{ $customerTicket->promo->title }}</p>
            @elseif ($customerTicket->classifiedAd)
                <p style="font-size:12px;color:#888;margin:0 0 10px">{{ __('📋 Annuncio: :primo', ['primo' => $customerTicket->classifiedAd->title]) }}</p>
            @elseif ($customerTicket->payableService)
                <p style="font-size:12px;color:#888;margin:0 0 10px">🛍️ {{ $customerTicket->payableService->title }}</p>
            @endif
            <p style="font-size:12px;color:#888;margin:0 0 12px">{{ ($customerTicket->last_message_at ?? $customerTicket->created_at)->timezone('Europe/Rome')->format('d/m/Y H:i') }}</p>

            <form method="POST" action="{{ route('admin.customer-tickets.toggle-status', [$tenant, $customerTicket]) }}">
                @csrf
                <button type="submit" class="btn btn-secondary">
                    {{ $isNew ? __('Segna come gestito') : __('Segna come da gestire') }}
                </button>
            </form>
        </div>
    @endforeach
</div>
@endsection
