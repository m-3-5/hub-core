@extends('layouts.admin')

@section('title', __('Ordini — :nome', ['nome' => $tenant->name]))

@section('content')
@php
    $eur = fn (int $cents) => number_format($cents / 100, 2, ',', '.').' €';
    $channelLabel = ['site' => __('Sito'), 'hub' => 'inm35.it'];
    $heldCents = (int) $orders->filter->isHeld()->sum('amount_cents');
    $payoutLabel = ['held' => __('🛡️ Trattenuto'), 'released' => __('✓ Liberato'), 'frozen' => __('⏸ Segnalazione'), 'refunded' => __('↩ Rimborsato')];
@endphp
<div class="card">
    <div class="ph-row">
        <div>
            <h1 style="margin:0">{{ __('Ordini') }}</h1>
        </div>
        <div class="ph-act"><div class="chips">
        @if (in_array($tenant->type ?: 'azienda', ['azienda', 'ente'], true))
            <a class="btn btn-secondary" href="{{ route('admin.services.index', $tenant) }}">{{ __('← Servizi') }}</a>
        @else
            <a class="btn btn-secondary" href="{{ route('admin.classifieds.index', $tenant) }}">{{ __('← Annunci') }}</a>
        @endif
        </div></div>
    </div>

    <div style="display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));margin-bottom:28px">
        @foreach (['site' => __('Dal tuo sito'), 'hub' => __('Da inm35.it')] as $channel => $label)
            <div class="card" style="background:#fafafa;padding:18px">
                <h2 style="margin:0 0 8px;font-size:1rem">{{ $label }}</h2>
                <div style="font-size:1.5rem;font-weight:700">{{ $eur($summary[$channel]['total_cents']) }}</div>
                <div style="color:#666;font-size:.88rem">{{ __(':primo ordini in tutto · questo mese :secondo (:terzo)', ['primo' => $summary[$channel]['count'], 'secondo' => $eur($thisMonth[$channel]['total_cents']), 'terzo' => $thisMonth[$channel]['count']]) }}</div>
                @if ($channel === 'hub' && $commissionActive)
                    <div style="margin-top:8px;font-size:.88rem;color:#8a6100">{!! __('Commissione maturata: <strong>:primo</strong> · ancora da pagare: :secondo', ['primo' => e($eur($summary['hub']['commission_cents'])), 'secondo' => e($eur($summary['hub']['unpaid_cents']))]) !!}</div>
                @endif
            </div>
        @endforeach
    </div>

    @if ($heldCents > 0)
        <div style="background:#eef2ff;border:1px solid #c7d2fe;border-radius:12px;padding:12px 14px;margin-bottom:20px;font-size:.92rem;color:#3730a3">
            {!! __('🛡️ <strong>:n</strong> custoditi da Hub Core, in arrivo.', ['n' => e($eur($heldCents))]) !!} @include('layouts.partials.costs-link')
        </div>
    @endif

    @if ($orders->isEmpty())
        <p style="color:#666">{{ __('Nessun ordine pagato ancora.') }}</p>
    @else
        <div style="overflow-x:auto">
            <table class="rtable" style="width:100%;border-collapse:collapse;font-size:.92rem">
                <thead>
                    <tr style="text-align:left;border-bottom:2px solid #eee">
                        <th style="padding:8px">{{ __('Data') }}</th>
                        <th style="padding:8px">{{ __('Cosa') }}</th>
                        <th style="padding:8px">{{ __('Cliente') }}</th>
                        <th style="padding:8px">{{ __('Canale') }}</th>
                        <th style="padding:8px;text-align:right">{{ __('Importo') }}</th>
                        @if ($commissionActive)<th style="padding:8px;text-align:right">{{ __('Commissione') }}</th>@endif
                    </tr>
                </thead>
                <tbody>
                @foreach ($orders as $order)
                    <tr style="border-bottom:1px solid #f0f0f0;vertical-align:top">
                        <td data-label="{{ __('Data') }}" style="padding:8px;white-space:nowrap">{{ $order->paid_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</td>
                        <td data-label="{{ __('Cosa') }}" style="padding:8px">
                            @foreach ($order->items as $item)
                                <div>{{ ($item['quantity'] ?? 1) > 1 ? $item['quantity'].' × ' : '' }}{{ $item['title'] ?? 'Voce' }}@if (($item['type'] ?? '') === 'quote') <span style="color:#888">{{ __('(preventivo)') }}</span>@endif</div>
                            @endforeach
                        </td>
                        <td data-label="{{ __('Cliente') }}" style="padding:8px">
                            {{ $order->customer_name ?: '—' }}
                            @if ($order->customer_email)<div style="color:#666;font-size:.85rem">{{ $order->customer_email }}</div>@endif
                            @if ($order->customer_phone)<div style="color:#666;font-size:.85rem">{{ $order->customer_phone }}</div>@endif
                        </td>
                        <td data-label="{{ __('Canale') }}" style="padding:8px">{{ $channelLabel[$order->channel] ?? $order->channel }}</td>
                        <td data-label="{{ __('Importo') }}" style="padding:8px;text-align:right;white-space:nowrap">
                            {{ $eur($order->amount_cents) }}
                            @if ($order->isProtected())
                                <div style="font-size:.8rem;color:#4338ca">{{ $payoutLabel[$order->payout_status] ?? __('Protetto') }}@if ($order->isHeld() && $order->release_at) · {{ __('fino al :data', ['data' => $order->release_at->timezone(config('app.timezone'))->format('d/m')]) }}@endif</div>
                                @if ($order->payout_status === 'released')
                                    <div style="font-size:.78rem;color:#166534">{{ __('hai ricevuto :primo (Stripe −:secondo)', ['primo' => $eur($order->payout_cents), 'secondo' => $eur($order->stripe_fee_cents)]) }}</div>
                                @elseif ($order->payout_status === 'refunded')
                                    <div style="font-size:.78rem;color:#6b7280">{{ __('cliente rimborsato') }}</div>
                                @else
                                    <div style="font-size:.78rem;color:#6b7280">{{ __('ricevi circa :primo', ['primo' => $eur($order->amount_cents - $order->commission_cents - \M35\HubPayments\Support\StripeFees::estimateCents($order->amount_cents))]) }}</div>
                                @endif
                                @if ($order->problem_message)
                                    <div style="font-size:.8rem;color:#b45309;max-width:260px;white-space:normal">{{ __('⚠ Il cliente segnala: «:primo». Rispondigli per sbloccare il pagamento.', ['primo' => \Illuminate\Support\Str::limit($order->problem_message, 140)]) }}</div>
                                @endif
                            @endif
                        </td>
                        @if ($commissionActive)
                            <td data-label="{{ __('Commissione') }}" style="padding:8px;text-align:right;white-space:nowrap">{{ $order->commission_cents ? $eur($order->commission_cents) : '—' }}</td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
