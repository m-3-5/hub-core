@extends('layouts.admin')

@section('title', $kind['plural'].' — '.$tenant->name)

@section('content')
<style>
    .svc-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 20px; }
    .svc-card { background: #fff; border-radius: 16px; overflow: hidden; border: 1px solid rgba(0,0,0,.06); box-shadow: 0 6px 20px rgba(0,0,0,.06); display: flex; flex-direction: column; }
    .svc-card__media { display: block; aspect-ratio: 4/3; background: linear-gradient(135deg,#fdf2f8,#fff); }
    .svc-card__media img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .svc-card__placeholder { width: 100%; height: 100%; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; color: #b8879e; }
    .svc-card__placeholder span { font-size: .75rem; }
    .svc-card__body { padding: 16px; display: flex; flex-direction: column; gap: 6px; flex: 1; }
    .svc-card h3 { margin: 0; font-size: 1.05rem; }
    .svc-card h3 a { color: #1a1a2e; text-decoration: none; }
    .svc-card__price { margin: 0 0 4px; font-weight: 700; color: #444; }
    .svc-badge { display: inline-block; font-size: .72rem; font-weight: 700; padding: 3px 10px; border-radius: 999px; width: fit-content; }
    .svc-badge--live { background: #e8f5e9; color: #2e7d32; }
    .svc-badge--off { background: #f1f1f4; color: #777; }
    .svc-card__actions { display: flex; flex-wrap: wrap; gap: 6px; margin-top: auto; padding-top: 10px; }
    .svc-inline { display: contents; }
    .svc-btn { background: #f4f4f8; color: #333; border: 0; border-radius: 999px; padding: 7px 12px; font-size: .82rem; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-block; }
    .svc-btn:hover { background: #e9e9f0; }
    .svc-btn--danger { background: #fdecea; color: #c62828; }
    .svc-btn--danger:hover { background: #fbdedb; }
    @media (max-width: 480px) {
        .svc-grid { grid-template-columns: 1fr; }
        .svc-card__actions { justify-content: space-between; }
        .svc-btn { flex: 1; text-align: center; }
    }
</style>

<div class="card">
    <div class="ph-row">
        <div>
            <h1 style="margin:0">{{ $kind['plural'] }}</h1>
        </div>
        <div class="ph-act">
            <div class="chips">
                <a class="btn btn-secondary" href="{{ route('admin.orders.index', $tenant) }}">{{ __('Ordini') }}</a>
                <a class="btn btn-secondary" href="{{ route('admin.quotes.index', $tenant) }}">{{ __('Preventivi') }}</a>
                @if ($stripeConfigured)
                    <a class="btn btn-secondary" href="{{ route('admin.services.payment-links', $tenant) }}">{{ __('Link di pagamento') }}</a>
                @endif
            </div>
            {{-- sempre in vista: senza un modo per farsi pagare il wizard porta prima a sceglierlo --}}
            <div class="fab-bar"><a class="btn" href="{{ route('admin.wizard.show', [$tenant, $kind['type']]) }}">+ {{ $kind['new'] }}</a></div>
        </div>
    </div>

    @if (session('status'))
        <p class="alert">{{ session('status') }}</p>
    @endif
    @error('stripe')
        <p class="error">{{ $message }}</p>
    @enderror

    @if ($kind['quota'] && $quota['remaining'] === 0)
        <p class="ui-note">{{ __('Hai usato tutti quelli inclusi.') }} @include('layouts.partials.costs-link')</p>
    @endif

    @if (! $canSell)
        <p class="ui-note">{!! __('Senza pagamento online sono in vetrina: i clienti ti chiedono info. <a href=":primo">💳 Ricevi pagamenti →</a>', ['primo' => e(route('admin.payout.setup', $tenant))]) !!}</p>
    @endif

    @include('hub-payments::admin.services._connect-card', ['tenant' => $tenant])

    @if ($kind['route'] === 'services')
    <details class="card" id="stripe-keys" style="background:#fafafa;margin-bottom:24px;padding:20px" @if ($stripeConfigured || $errors->has('stripe_secret_key')) open @endif>
        <summary style="cursor:pointer;font-weight:700;min-height:44px;display:flex;align-items:center">{{ __('💳 Il tuo Stripe') }}</summary>
        @if ($stripeConfigured)
            <p style="margin:0 0 12px;color:#2e7d32">{!! __('✓ Collegato — chiave: <code>:primo</code>', ['primo' => e($stripeMasked)]) !!}</p>
        @else
            <p style="margin:0 0 12px;color:#c62828">{!! __('Inserisci la <strong>Secret key</strong> del tuo conto Stripe (Dashboard → Sviluppatori → Chiavi API).') !!}</p>
        @endif
        <form method="POST" action="{{ route('admin.services.stripe-settings', $tenant) }}" style="display:grid;gap:12px;max-width:520px">
            @csrf
            <div>
                <label for="stripe_secret_key">{{ __('Secret key') }}</label>
                <input type="password" name="stripe_secret_key" id="stripe_secret_key" placeholder="sk_live_…" style="width:100%;padding:10px;border:1px solid #ddd;border-radius:8px" autocomplete="off">
                @error('stripe_secret_key')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="stripe_publishable_key">{{ __('Publishable key (opzionale)') }}</label>
                <input type="text" name="stripe_publishable_key" id="stripe_publishable_key" placeholder="pk_live_…" style="width:100%;padding:10px;border:1px solid #ddd;border-radius:8px">
            </div>
            <button type="submit" class="btn btn-secondary">{{ __('Salva chiavi Stripe') }}</button>
        </form>
    </details>

    @if ($stripeConfigured)
        @include('hub-payments::admin.services._webhook-card', ['tenant' => $tenant, 'stripeConfigured' => $stripeConfigured])
    @endif
    @endif

    @if ($services->isEmpty())
        <p style="color:#666">{{ __('Nessun :primo ancora.', ['primo' => $kind['singular']]) }}</p>
    @else
        <div class="svc-grid">
            @foreach ($services as $service)
                @include('hub-payments::admin.services._service-card', ['tenant' => $tenant, 'service' => $service, 'kind' => $kind])
            @endforeach
        </div>
    @endif
</div>
@endsection
