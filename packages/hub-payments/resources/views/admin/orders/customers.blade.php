@extends('layouts.admin')

@section('title', __('Clienti — :nome', ['nome' => $tenant->name]))

@section('content')
@php $eur = fn (int $cents) => number_format($cents / 100, 2, ',', '.').' €'; @endphp
<div class="card">
    <h1 style="margin:0 0 12px">{{ __('Clienti') }}</h1>
    @include('hub-payments::admin.orders.partials.tabs', ['active' => 'customers'])

    <form method="GET" style="display:flex;gap:8px;margin-bottom:16px">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('Cerca per nome, email o telefono') }}" style="flex:1">
        <button class="btn btn-secondary">{{ __('Cerca') }}</button>
    </form>
    <p style="color:#666;font-size:.85rem">{{ __(':n clienti, dai pagamenti e dal conto Stripe.', ['n' => $total]) }}</p>

    <div style="overflow-x:auto">
        <table class="rtable" style="width:100%;border-collapse:collapse;font-size:.92rem">
            <thead>
                <tr style="text-align:left;border-bottom:2px solid #eee">
                    <th style="padding:8px">{{ __('Cliente') }}</th>
                    <th style="padding:8px">{{ __('Pagamenti') }}</th>
                    <th style="padding:8px;text-align:right">{{ __('Speso') }}</th>
                    <th style="padding:8px">{{ __('Ultima volta') }}</th>
                </tr>
            </thead>
            <tbody>
            @foreach ($customers as $c)
                <tr style="border-bottom:1px solid #f0f0f0;vertical-align:top">
                    <td data-label="{{ __('Cliente') }}" style="padding:8px">
                        {{ $c['name'] ?: '—' }}
                        @if ($c['email'])<div style="color:#666;font-size:.85rem"><a href="{{ route('admin.orders.index', [$tenant, 'q' => $c['email']]) }}">{{ $c['email'] }}</a></div>@endif
                        @if ($c['phone'])<div style="color:#666;font-size:.85rem">{{ $c['phone'] }}</div>@endif
                    </td>
                    <td data-label="{{ __('Pagamenti') }}" style="padding:8px">
                        {{ __(':p pagati su :n', ['p' => $c['paid_count'], 'n' => $c['orders']]) }}
                        @if ($c['problems'])<div style="color:#991b1b;font-size:.8rem">{{ __(':n da seguire', ['n' => $c['problems']]) }}</div>@endif
                        @if (! $c['orders'])<div style="color:#888;font-size:.8rem">{{ __('solo nel conto Stripe') }}</div>@endif
                    </td>
                    <td data-label="{{ __('Speso') }}" style="padding:8px;text-align:right;white-space:nowrap">{{ $eur($c['paid_cents']) }}</td>
                    <td data-label="{{ __('Ultima volta') }}" style="padding:8px;white-space:nowrap">{{ $c['last_at'] ? \Illuminate\Support\Carbon::parse($c['last_at'])->timezone(config('app.timezone'))->format('d/m/Y') : '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    @if ($lastPage > 1)
        <div style="display:flex;gap:8px;margin-top:12px">
            @if ($page > 1)<a class="btn btn-secondary" href="{{ request()->fullUrlWithQuery(['page' => $page - 1]) }}">←</a>@endif
            <span style="padding:6px">{{ $page }} / {{ $lastPage }}</span>
            @if ($page < $lastPage)<a class="btn btn-secondary" href="{{ request()->fullUrlWithQuery(['page' => $page + 1]) }}">→</a>@endif
        </div>
    @endif
</div>
@endsection
