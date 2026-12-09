@extends('layouts.admin')

@section('title', __('Bonifici — :nome', ['nome' => $tenant->name]))

@section('content')
@php $eur = fn (int $cents) => number_format($cents / 100, 2, ',', '.').' €'; @endphp
<div class="card">
    <h1 style="margin:0 0 12px">{{ __('Bonifici') }}</h1>
    @include('hub-payments::admin.orders.partials.tabs', ['active' => 'payouts'])
    <p style="color:#666;font-size:.88rem">{{ __('I soldi che Stripe manda sul conto in banca dell\'attività, già tolte le commissioni.') }}</p>

    @if ($payouts->isEmpty())
        <p style="color:#666">{{ __('Nessun bonifico ancora (o Stripe non è ancora stato allineato).') }}</p>
    @else
        <table class="rtable" style="width:100%;border-collapse:collapse;font-size:.92rem">
            <thead>
                <tr style="text-align:left;border-bottom:2px solid #eee">
                    <th style="padding:8px">{{ __('Data') }}</th>
                    <th style="padding:8px">{{ __('Stato') }}</th>
                    <th style="padding:8px;text-align:right">{{ __('Importo') }}</th>
                </tr>
            </thead>
            <tbody>
            @foreach ($payouts as $p)
                <tr style="border-bottom:1px solid #f0f0f0">
                    <td data-label="{{ __('Data') }}" style="padding:8px">{{ ($p->arrival_date ?? $p->stripe_created_at)?->format('d/m/Y') }}</td>
                    <td data-label="{{ __('Stato') }}" style="padding:8px">{{ __(\M35\HubPayments\Models\StripePayout::STATUSES[$p->status] ?? $p->status) }}@if ($p->failure_message)<div style="color:#991b1b;font-size:.8rem">{{ $p->failure_message }}</div>@endif</td>
                    <td data-label="{{ __('Importo') }}" style="padding:8px;text-align:right">{{ $eur($p->amount_cents) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
