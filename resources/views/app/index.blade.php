<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Le tue attività') }} — inm35.it</title>
    <style>
        body { margin: 0; font-family: "Segoe UI", system-ui, sans-serif; background: #f6f5ff; color: #15132b; min-height: 100dvh; }
        .wrap { max-width: 720px; margin: 0 auto; padding: 32px 16px; }
        h1 { margin: 0 0 8px; }
        p { color: #64748b; }
        .top { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 12px; }
        .btn { display: inline-block; padding: 10px 16px; border-radius: 10px; text-decoration: none; font-weight: 600; border: 0; cursor: pointer; }
        .btn-ghost { background: #e2e8f0; color: #0f172a; }
        .tenant-grid { display: grid; gap: 14px; }
        .tenant-card {
            display: flex; justify-content: space-between; align-items: center; gap: 16px;
            background: #fff; padding: 20px; border-radius: 18px;
            box-shadow: 0 8px 24px rgba(15,23,42,.06); text-decoration: none; color: inherit;
        }
        .tenant-card:hover { box-shadow: 0 12px 32px rgba(15,23,42,.1); }
        .tenant-card strong { display: block; font-size: 1.1rem; }
        .tenant-card small { color: #64748b; }
        .dot { width: 48px; height: 48px; border-radius: 16px; flex-shrink: 0; display: grid; place-items: center; color: #fff; font-weight: 900; font-size: 1.3rem; }
        .tenant-card { border-radius: 22px; min-height: 76px; }
        .tenant-card .go { width: 40px; height: 40px; border-radius: 14px; background: #f0edff; color: #4c2fe0; display: grid; place-items: center; font-weight: 900; }
        .mjh { margin-bottom: 18px; }
    </style>
@include('layouts.partials.ui')
</head>
<body class="hub-app">
@include('layouts.partials.vista-cliente')
<div class="wrap">
    <div class="top">
        <div>
            <h1>{{ __('Ciao, :nome', ['nome' => $user->name]) }}</h1>
            <p>{{ __('Scegli l\'attività da gestire') }}</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            @include('layouts.partials.lingue', ['tipo' => 'menu'])
            @if ($user->isSuperAdmin())
                <a class="btn btn-ghost" href="{{ route('admin.dashboard') }}">{{ __('Pannello admin') }}</a>
            @endif
            <form method="POST" action="{{ route('admin.logout') }}">
                @csrf
                <button type="submit" class="btn btn-ghost">{{ __('Esci') }}</button>
            </form>
        </div>
    </div>

    <section class="mjh" aria-label="Max Junior"><div class="mjh__band" style="padding-bottom:18px">
        <span class="mjh__ava">@include('partials.max-junior-avatar', ['size' => 72])</span>
        <p class="mjh__bubble"><b>{{ __('Quale attività apriamo oggi?') }}</b></p>
    </div></section>

    @include('layouts.partials.install-app')

    <div class="tenant-grid">
        @foreach ($tenants as $tenant)
            <a class="tenant-card" href="{{ route('app.home', $tenant) }}">
                <div style="display:flex;align-items:center;gap:14px">
                    @php($logoAttivita = app(\App\Services\TenantBrandManager::class)->logoUrl($tenant))
                    <span class="dot" style="background:{{ $logoAttivita ? '#fff' : ($tenant->primary_color ?: '#4c2fe0') }};overflow:hidden">@if ($logoAttivita)<img src="{{ $logoAttivita }}" alt="" style="width:100%;height:100%;object-fit:contain">@else{{ mb_strtoupper(mb_substr($tenant->name, 0, 1)) }}@endif</span>
                    <div>
                        <strong>{{ $tenant->name }}</strong>
                        <small>{{ $tenant->website }}</small>
                    </div>
                </div>
                <span class="go" aria-hidden="true">→</span>
            </a>
        @endforeach
    </div>
</div>
</body>
</html>
