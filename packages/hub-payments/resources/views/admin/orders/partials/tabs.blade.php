@php $canSee = fn (string $s) => \M35\HubPayments\Support\PaymentsAccess::allows($tenant, $s, auth()->user()); @endphp
<div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:16px;border-bottom:1px solid #eee;padding-bottom:10px">
    <a href="{{ route('admin.orders.index', $tenant) }}" class="btn {{ $active === 'orders' ? 'btn-primary' : 'btn-secondary' }}">{{ __('Pagamenti') }}</a>
    @if ($canSee('clienti'))<a href="{{ route('admin.orders.customers', $tenant) }}" class="btn {{ $active === 'customers' ? 'btn-primary' : 'btn-secondary' }}">{{ __('Clienti') }}</a>@endif
    @if ($canSee('bonifici'))<a href="{{ route('admin.orders.payouts', $tenant) }}" class="btn {{ $active === 'payouts' ? 'btn-primary' : 'btn-secondary' }}">{{ __('Bonifici') }}</a>@endif
</div>
