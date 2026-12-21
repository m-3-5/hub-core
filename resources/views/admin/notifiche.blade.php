@extends('layouts.admin')

@section('title', __('Avvisi'))

@section('content')
<h1 style="font-size:1.35rem;margin:0 0 4px">{{ __('Avvisi e ricevute') }}</h1>
<p style="color:#64748b;margin:0 0 16px">{{ __('La sera ti arriva una sola email con tutto.') }}</p>

@if ($righe->isEmpty())
    <div class="nt-vuoto">@include('layouts.partials.icon', ['name' => 'bell', 'size' => 34])<p>{{ __('Nessun avviso, per ora.') }}</p></div>
@else
    <ul class="nt-list">
        @foreach ($righe as $r)
            <li @class(['nt-nuovo' => $r['nuovo']])>
                <a href="{{ $r['url'] ?? '#' }}">
                    <span class="nt-ic">@include('layouts.partials.icon', ['name' => $r['icona'], 'size' => 20])</span>
                    <span class="nt-t"><b>{{ $r['titolo'] }}</b><small>{{ $r['testo'] }}@if ($r['attivita']) · {{ $r['attivita'] }}@endif</small></span>
                    <time>{{ $r['quando']->timezone(config('app.timezone'))->isToday() ? $r['quando']->timezone(config('app.timezone'))->format('H:i') : $r['quando']->timezone(config('app.timezone'))->format('d/m') }}</time>
                </a>
            </li>
        @endforeach
    </ul>
@endif

<style>
    .nt-list { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
    .nt-list a { display: flex; align-items: center; gap: 12px; padding: 14px; min-height: 64px; background: #fff; border-radius: 16px; box-shadow: 0 2px 10px rgba(15,23,42,.06); color: inherit; text-decoration: none; }
    .nt-nuovo a { box-shadow: inset 4px 0 0 #6366f1, 0 2px 10px rgba(15,23,42,.06); }
    .nt-ic { width: 42px; height: 42px; border-radius: 12px; flex: none; display: grid; place-items: center; background: #eef2ff; color: #4f46e5; }
    .nt-t { flex: 1; min-width: 0; display: grid; gap: 2px; }
    .nt-t b { font-size: .95rem; overflow-wrap: anywhere; }
    .nt-t small { color: #64748b; }
    .nt-list time { color: #94a3b8; font-size: .8rem; flex: none; }
    .nt-vuoto { text-align: center; color: #94a3b8; padding: 40px 0; }
</style>
@endsection
