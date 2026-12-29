@extends('layouts.admin')

@section('title', 'Campagne')

@section('content')
@php
    $perc = fn (int $a, int $b) => $b > 0 ? round($a * 100 / $b).'%' : '—';
    $cella = 'padding:8px 6px;border-top:1px solid #f0f0f4;text-align:right;white-space:nowrap';
@endphp
<div class="card" style="max-width:760px;margin:0 auto">
    <h1 style="margin:0 0 6px">📣 Campagne</h1>
    <p style="color:#666;margin:0 0 12px">Quante persone arrivano da ogni link e cosa fanno. Solo numeri: nessun dato di chi visita, nessun cookie di pubblicità.</p>

    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px">
        @foreach ([7 => '7 giorni', 30 => '30 giorni', 90 => '3 mesi', 365 => '1 anno'] as $g => $label)
            <a href="{{ route('admin.campagne.index', ['giorni' => $g]) }}" class="btn {{ $giorni === $g ? '' : 'btn-secondary' }}" style="min-height:40px;display:inline-grid;place-items:center">{{ $label }}</a>
        @endforeach
    </div>

    @if (! $righe)
        <p style="color:#666">Nessuna campagna in questo periodo.</p>
    @else
        <div style="overflow-x:auto">
            <table style="width:100%;border-collapse:collapse;font-size:.92rem">
                <thead><tr style="color:#666;font-size:.8rem">
                    <th style="text-align:left;padding:6px">Campagna</th><th style="{{ $cella }}">👀 Visite</th><th style="{{ $cella }}">✍️ Iscritti</th>
                    <th style="{{ $cella }}">🌐 Siti online</th><th style="{{ $cella }}">🔑 Schede chieste</th><th style="{{ $cella }}">✅ Prese</th>
                </tr></thead>
                <tbody>
                @foreach ($righe as $r)
                    <tr>
                        <td style="padding:8px 6px;border-top:1px solid #f0f0f4"><strong>{{ $r['ref'] }}</strong></td>
                        <td style="{{ $cella }}">{{ $r['visite'] }}</td>
                        <td style="{{ $cella }}">{{ $r['iscritti'] }} <small style="color:#888">{{ $perc($r['iscritti'], $r['visite']) }}</small></td>
                        <td style="{{ $cella }}">{{ $r['siti'] }}</td>
                        <td style="{{ $cella }}">{{ $r['richieste'] }}</td>
                        <td style="{{ $cella }}">{{ $r['prese'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <p style="color:#888;font-size:.8rem;margin-top:8px">La percentuale accanto agli iscritti = iscritti su visite. Una visita = una persona per campagna (rivedere la pagina non conta di nuovo).</p>
    @endif

    <details style="border:1px solid #e5e5ee;border-radius:16px;padding:10px 14px;margin-top:14px">
        <summary style="cursor:pointer;font-weight:800;min-height:32px">🔗 Come scrivere i link degli annunci</summary>
        <p style="margin:6px 0">Il nome comincia con <code>google-</code>, <code>facebook-</code>, <code>instagram-</code>, <code>locandina-</code>, <code>volantino-</code> o <code>campagna-</code>, poi quello che vuoi (solo lettere, numeri e trattini):</p>
        <ul style="margin:6px 0 6px 18px">
            <li>per chi vuole il sito: <code>{{ url('/crea-sito') }}?ref=google-senise</code></li>
            <li>per i titolari di un paese: <code>{{ url('/attivita/senise') }}?ref=facebook-titolari-senise</code></li>
            <li>vanno bene anche i link di Google con <code>utm_source=google&amp;utm_campaign=senise</code> (diventa «google-senise»)</li>
        </ul>
        <p style="color:#666;font-size:.85rem;margin:6px 0">Chi arriva dal link viene ricordato anche se prima guarda le schede: quando si iscrive o chiede la sua scheda, conta per quella campagna.</p>
    </details>
</div>
@endsection
