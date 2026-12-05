@php
    $intestazione = $righe[0];
    $campo = 'width:100%;min-height:48px;padding:10px 12px;border:1px solid #d9d9e3;border-radius:12px;font:inherit;font-size:16px;background:#fff';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Controlla i prodotti · {{ $t->name }}</title>
    @include('layouts.partials.favicon')
    <meta name="robots" content="noindex">
    @include('classifieds.partials.mobile-css')
@include('layouts.partials.ui')
</head>
<body>
@include('layouts.partials.public-nav')
<main class="m-wrap">
    <h1>Controlla il file</h1>
    <p class="m-muted">Ho trovato <strong>{{ number_format(count($righe), 0, ',', '.') }} righe</strong>. Dimmi quale colonna è cosa: quelle che ho riconosciuto sono già scelte.</p>
    <form method="POST" action="{{ $azione }}">@csrf
        <input type="hidden" name="token" value="{{ $token }}">
        @foreach (\App\Support\ListinoFile::CAMPI as $c => $nome)
            <label style="display:block;font-weight:700;margin:12px 0 6px">{{ $nome }}{{ $c === 'nome' ? ' (obbligatorio)' : '' }}</label>
            <select name="mappa[{{ $c }}]" style="{{ $campo }}">
                <option value="">— nessuna —</option>
                @foreach ($intestazione as $i => $h)
                    <option value="{{ $i }}" @selected($mappa[$c] === $i)>Colonna {{ $i + 1 }}: {{ \Illuminate\Support\Str::limit($h, 40) }}</option>
                @endforeach
            </select>
        @endforeach
        <label style="display:flex;gap:10px;align-items:center;min-height:48px;margin-top:12px;font-weight:600">
            <input type="hidden" name="intestazione" value="0"><input type="checkbox" name="intestazione" value="1" style="width:22px;height:22px" @checked(collect($mappa)->filter(fn ($v) => $v !== null)->isNotEmpty())>
            La prima riga sono i titoli delle colonne (non un prodotto)
        </label>

        <h2 style="font-size:1.05rem;margin:18px 0 8px">Le prime righe del file</h2>
        <div style="overflow-x:auto;border:1px solid #e5e5ee;border-radius:12px">
            <table style="border-collapse:collapse;font-size:.85rem;min-width:100%">
                @foreach (array_slice($righe, 0, 8) as $r)
                    <tr>@foreach ($r as $cella)<td style="padding:6px 8px;border-bottom:1px solid #f0f0f4;white-space:nowrap">{{ \Illuminate\Support\Str::limit($cella, 40) }}</td>@endforeach</tr>
                @endforeach
            </table>
        </div>
        <p class="m-muted m-small">Salvando, i prodotti con lo stesso codice (o lo stesso nome) si aggiornano, quelli nuovi si aggiungono. Foto e storico restano.</p>
        <button class="m-btn" type="submit" style="width:100%;min-height:52px;margin-top:10px">Salva i prodotti</button>
    </form>
    <p><a href="{{ $indietro }}" style="display:inline-flex;align-items:center;min-height:48px">← {{ $indietroTesto ?? 'Torna alla scheda' }}</a></p>
</main>
@includeWhen(str_contains($azione, 'magazzino'), 'magazzino._aiuto', ['pagina' => 'importa'])
</body>
</html>
