<!DOCTYPE html>
@php
    // I segnaposto si proteggono; il resto del testo è nostro (contiene solo <b> e <a>).
    $r = fn (string $k) => strtr($p[$k], [
        ':company' => e(config('company.name')),
        ':vat' => e(config('company.vat')),
        ':address' => e(config('company.seat.street').', '.config('company.seat.zip').' '.config('company.seat.city').' ('.config('company.seat.province').')'),
        ':link' => e(route('privacy').'#chat'),
    ]);
@endphp
<html lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, follow">
    <title>{{ $p['title'] }} | {{ $tenant->name }}</title>
    <style>
        :root { --primary: {{ preg_match('/^#[0-9a-f]{6}$/i', (string) $tenant->primary_color) ? $tenant->primary_color : '#6366f1' }}; }
        body { margin: 0; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; color: #1c1d24; line-height: 1.6; background: #fafafc; }
        .wrap { max-width: 760px; margin: 0 auto; padding: 28px 20px 60px; }
        a { color: var(--primary); }
        .back { display: inline-block; font-weight: 700; text-decoration: none; margin-bottom: 18px; }
        h1 { font-size: 2rem; line-height: 1.15; margin: 0 0 6px; }
        h2 { font-size: 1.2rem; margin: 30px 0 8px; color: var(--primary); }
        .card { background: #fff; border: 1px solid #e4e4ee; border-radius: 16px; padding: 16px 18px; }
        small { color: #666876; }
    </style>
</head>
<body>
<main class="wrap">
    <a class="back" href="{{ $back }}">← {{ $tenant->name }}</a>
    <h1>{{ $p['title'] }}</h1>
    <small>{{ $p['intro'] }}</small>

    <h2>{{ $p['h_owner'] }}</h2>
    <div class="card">
        <b>{{ $tenant->name }}</b>
        @if ($tenant->address)<br>{{ $tenant->address }}@elseif ($tenant->comune)<br>{{ $tenant->comune }}@endif
        @if ($vat)<br>{{ $p['vat'] }} {{ $vat }}@endif
        @if ($tenant->phone)<br>{{ $p['tel'] }} <a href="tel:{{ preg_replace('/[^0-9+]/', '', $tenant->phone) }}">{{ $tenant->phone }}</a>@endif
    </div>

    <h2>{{ $p['h_data'] }}</h2>
    <p>{!! $r('data1') !!}</p>
    <p>{!! $r('data2') !!}</p>

    <h2 id="chat">{{ $p['h_chat'] }}</h2>
    <p>{!! $r('chat') !!}</p>

    <h2>{{ $p['h_host'] }}</h2>
    <p>{!! $r('host') !!}</p>

    <h2 id="cookie">{{ $p['h_cookie'] }}</h2>
    <p>{!! $r('cookie1') !!}</p>
    <p>{!! $r('cookie2') !!}</p>
    <p>{!! $r('cookie3') !!}</p>

    <h2>{{ $p['h_rights'] }}</h2>
    <p>{!! $r('rights') !!}</p>

</main>
</body>
</html>
