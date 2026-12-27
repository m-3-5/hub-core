@extends('layouts.admin')

@section('title', 'Sei il titolare? — '.$r->scheda->nome)

@section('content')
@php
    $s = $r->scheda;
    $statoLab = ['in_attesa' => '⏳ Da decidere', 'approvata' => '✅ Approvata', 'rifiutata' => '❌ Rifiutata'][$r->stato] ?? $r->stato;
@endphp
<div class="card" style="max-width:640px;margin:0 auto">
    <p style="margin:0 0 4px"><a href="{{ route('admin.titolari.index') }}">← Tutte le richieste</a></p>
    <h1 style="margin:0 0 6px">🔑 {{ $s->nome }}</h1>
    <p style="margin:0 0 14px;font-weight:800">{{ $statoLab }}@if ($r->come === 'codice') · presa col codice WhatsApp @endif</p>

    <div style="display:grid;gap:10px">
        <div style="border:1px solid #e5e5ee;border-radius:16px;padding:12px 14px">
            <div style="color:#666;font-size:.85rem">LA SCHEDA (dati del tuo elenco)</div>
            <div><strong>{{ $s->nome }}</strong> · {{ $s->comune }}</div>
            @if ($s->indirizzo)<div>📍 {{ $s->indirizzo }}</div>@endif
            @if ($s->telefono)
                <div>📞 <a href="tel:{{ preg_replace('/[^\d+]/', '', $s->telefono) }}" style="font-weight:800">{{ $s->telefono }}</a> ← chiama questo numero</div>
            @else
                <div style="color:#8a1c1c">📞 La scheda non ha un numero: chiedi la visura o un documento.</div>
            @endif
            <div><a href="{{ $s->urlPubblico() }}" target="_blank" rel="noopener">Apri la scheda ↗</a></div>
        </div>
        <div style="border:1px solid #e5e5ee;border-radius:16px;padding:12px 14px">
            <div style="color:#666;font-size:.85rem">CHI DICE DI ESSERE IL TITOLARE</div>
            @if ($r->registrata())
                <div><strong>{{ $r->tenant->name }}</strong> · sito {{ $r->tenant->isWaitingOwnerCheck() ? 'pronto ma nascosto finché approvi' : 'creato' }}</div>
            @else
                <div><strong>Sito non ancora creato</strong></div>
            @endif
            @if ($r->nome)<div>🙋 <strong>{{ $r->nome }}</strong> · 📱 <a href="tel:{{ preg_replace('/[^\d+]/', '', $r->telefono) }}" style="font-weight:800">{{ $r->telefono }}</a></div>
                <div style="color:#14653a;font-size:.9rem">✅ Ti autorizza a chiamarlo o scrivergli (anche su WhatsApp) · {{ $r->consenso_at?->timezone('Europe/Rome')->format('d/m/Y H:i') }}</div>@endif
            @if ($r->user)<div>✉️ {{ $r->user->email }}</div>@endif
            @if ($r->tenant?->phone)<div>📱 {{ $r->tenant->phone }}</div>@endif
            <div>Ha premuto: <strong>{{ implode(', ', $r->tasti()) ?: 'sito' }}</strong></div>
            <div style="color:#666;font-size:.9rem">Richiesta del {{ $r->created_at->timezone('Europe/Rome')->format('d/m/Y H:i') }}</div>
            <div style="color:#666;font-size:.9rem">{{ $r->codice_inviato_at ? 'Codice WhatsApp mandato al numero della scheda: se lo scrive giusto, la scheda passa da sola.' : 'Nessun codice mandato (numero fisso o WhatsApp di Meta non collegato).' }}</div>
        </div>
    </div>

    <details style="margin:14px 0">
        <summary style="cursor:pointer;font-weight:800;min-height:32px">Come controllo che sia davvero il titolare?</summary>
        <ol style="margin:8px 0 0;padding-left:20px;display:grid;gap:4px">
            <li>Chiama il numero <strong>della scheda</strong> (non uno che ti dà chi si registra) e chiedi se hanno fatto loro la richiesta.</li>
            <li>Per le società guarda la visura su InfoCamere: il nome deve essere di un socio o di chi ti confermano al telefono.</li>
            <li>Un'email col dominio dell'azienda è un buon segno; una Gmail qualsiasi da sola non basta.</li>
        </ol>
    </details>

    @php($cell = \App\Support\WhatsApp::cellulare($s->telefono))
    @php($cellChi = \App\Support\WhatsApp::cellulare($r->telefono))
    @if ($s->telefono || $r->user || $r->telefono)
        <div style="display:flex;flex-wrap:wrap;gap:8px;margin:0 0 12px">
            @if ($s->telefono)<a class="btn btn-secondary" href="tel:{{ preg_replace('/[^\d+]/', '', $s->telefono) }}" style="min-height:48px;display:inline-grid;place-items:center">📞 Chiama la scheda</a>@endif
            @if ($cell)<a class="btn btn-secondary" href="https://wa.me/{{ $cell }}" target="_blank" rel="noopener" style="min-height:48px;display:inline-grid;place-items:center">💬 WhatsApp alla scheda</a>@endif
            @if ($r->telefono)<a class="btn btn-secondary" href="tel:{{ preg_replace('/[^\d+]/', '', $r->telefono) }}" style="min-height:48px;display:inline-grid;place-items:center">📱 Chiama chi ha chiesto</a>@endif
            @if ($cellChi)<a class="btn btn-secondary" href="https://wa.me/{{ $cellChi }}" target="_blank" rel="noopener" style="min-height:48px;display:inline-grid;place-items:center">💬 WhatsApp a chi ha chiesto</a>@endif
            @if ($r->user)<a class="btn btn-secondary" href="mailto:{{ $r->user->email }}" style="min-height:48px;display:inline-grid;place-items:center">✉️ Scrivi a chi ha chiesto</a>@endif
        </div>
    @endif

    @if ($r->stato !== 'approvata')
        @if ($r->registrata())
        <p style="color:#666;margin:0 0 6px">Finché non approvi, il sito di {{ $r->tenant->name }} si può preparare e cambiare ma <strong>non si vede online</strong>.</p>
        @else
        <p style="color:#8a5a00;margin:0 0 6px">Per collegare la scheda deve prima finire la registrazione.</p>
        @endif
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;position:sticky;bottom:0;background:#fff;padding:10px 0">
            @if ($r->registrata())<form method="POST" action="{{ route('admin.titolari.approva', $r) }}" onsubmit="return confirm('La scheda passa a {{ addslashes($r->tenant->name) }}. Confermi?')">@csrf
                <button class="btn" type="submit" style="width:100%;min-height:56px;font-size:1.1rem">✅ Collega la scheda</button>
            </form>@endif
            @if ($r->aperta())<form method="POST" action="{{ route('admin.titolari.rifiuta', $r) }}">@csrf
                <button class="btn btn-secondary" type="submit" style="width:100%;min-height:56px;font-size:1.1rem">❌ Rifiuta</button>
            </form>@endif
        </div>
    @endif
</div>
@endsection
