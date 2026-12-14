@extends('layouts.admin')

@section('title', __('Schede per la ricerca'))

@section('content')
@php
    $campo = 'width:100%;min-height:48px;padding:10px 12px;border:1px solid #d9d9e3;border-radius:12px;font:inherit;box-sizing:border-box';
    $lab = 'display:block;font-weight:600;font-size:.9rem;margin:8px 0 4px';
@endphp
<div class="card" style="max-width:760px;margin:0 auto">
    <h1 style="margin:0 0 6px">📍 Schede per la ricerca</h1>
    <p style="color:#666;margin:0 0 14px">Chi cerca qualcosa nel suo paese (su piramide35.com e inm35.it) trova prima queste aziende ed enti. Il cliente vede solo nome, cosa ha e come contattarlo: mai il catalogo.
        Le schede <strong>solo ricerca</strong> non hanno account: nessuna email, nessun pagamento.</p>
    @if (session('success'))<p class="alert">{{ session('success') }}</p>@endif
    @if ($errors->any())<p class="alert" style="background:#fde8e8;color:#8a1c1c">{{ $errors->first() }}</p>@endif

    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;border-radius:16px;padding:12px 14px;margin-bottom:14px;background:{{ $domandeAccese ? '#e8f8ef' : '#f4f4f8' }}">
        <div style="flex:1;min-width:220px"><strong>{{ $domandeAccese ? '🔔 Domande alle aziende: ACCESE' : '🔕 Domande alle aziende: spente' }}</strong>
            <div style="color:#555;font-size:.88rem">Quando una ricerca non trova niente, l'email «ce l'hai?» parte solo alle aziende del paese che hanno spuntato «Avvisami» nel Profilo (max 5 al giorno ciascuna).</div></div>
        <form method="POST" action="{{ route('admin.schede-ricerca.domande') }}">@csrf
            <input type="hidden" name="accese" value="{{ $domandeAccese ? '0' : '1' }}">
            <button class="btn {{ $domandeAccese ? 'btn-secondary' : '' }}" type="submit" style="min-height:48px">{{ $domandeAccese ? 'Spegni' : 'Accendi' }}</button>
        </form>
    </div>

    @if ($ricerche->isNotEmpty())
        <details style="border:1px solid #e5e5ee;border-radius:16px;padding:12px 14px;margin-bottom:14px">
            <summary style="cursor:pointer;font-weight:700;min-height:32px">🔎 Ultime ricerche dei cittadini ({{ $ricerche->count() }})</summary>
            <p style="margin:6px 0"><a href="{{ route('admin.classifica-ricerche.index') }}">📊 Parole più cercate →</a></p>
            @foreach ($ricerche as $r)
                <div style="padding:8px 0;border-top:1px solid #f0f0f4;font-size:.92rem">
                    <strong>«{{ $r->testo }}»</strong> · {{ $r->comune ?: '—' }} · {{ $r->created_at->timezone(config('app.timezone'))->format('d/m H:i') }}
                    · {{ ['aperta' => '⏳ non trovata', 'trovata' => '✅ trovata', 'risposta' => '✅ un\'azienda ha risposto', 'trovata_dopo' => '✅ trovata dopo', 'chiusa' => 'chiusa'][$r->stato] ?? $r->stato }}{{ $r->email ? ' · ✉️' : '' }}
                </div>
            @endforeach
        </details>
    @endif

    @foreach ($proposti as $p)
        <div style="border:2px solid #f5c26b;border-radius:16px;padding:12px 14px;margin-bottom:14px;background:#fff8ec">
            <strong>🤖 Mestiere nuovo proposto dall'IA: {{ $p->nome }}</strong>
            <ul style="margin:6px 0 8px;padding-left:18px;font-size:.9rem">@foreach ((array) json_decode($p->servizi, true) as [$sn, $sp])<li>{{ $sn }} <span style="color:#888">({{ $sp }})</span></li>@endforeach</ul>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <form method="POST" action="{{ route('admin.schede-ricerca.mestiere', [$p->chiave, 'approva']) }}">@csrf<button class="btn" type="submit" style="min-height:44px">✅ Approva per tutti</button></form>
                <form method="POST" action="{{ route('admin.schede-ricerca.mestiere', [$p->chiave, 'scarta']) }}">@csrf<button class="btn btn-secondary" type="submit" style="min-height:44px">Scarta</button></form>
            </div>
        </div>
    @endforeach

    <details style="border:2px dashed #c7c2f5;border-radius:16px;padding:12px 14px;margin-bottom:18px" @if ($errors->any()) open @endif>
        <summary style="cursor:pointer;font-weight:700;min-height:32px">＋ Aggiungi una scheda (cliente di piramide35, Comune, Pro Loco, ditta del paese…)</summary>
        <form method="POST" action="{{ route('admin.schede-ricerca.store') }}">@csrf
            <label style="{{ $lab }}">Nome</label><input name="name" value="{{ old('name') }}" maxlength="120" required style="{{ $campo }}">
            <label style="{{ $lab }}">Tipo</label>
            <select name="type" style="{{ $campo }}"><option value="azienda">Azienda o professionista</option><option value="ente" @selected(old('type') === 'ente')>Ente (Comune, Pro Loco, associazione…)</option></select>
            <label style="{{ $lab }}">Comune</label><input name="comune" value="{{ old('comune') }}" maxlength="80" required placeholder="Es. Senise" style="{{ $campo }}">
            <label style="{{ $lab }}">Settore</label><input name="settore" value="{{ old('settore') }}" maxlength="80" placeholder="Es. Ferramenta, Idraulico, Comune" style="{{ $campo }}">
            <label style="{{ $lab }}">Cosa vende e cosa fa (non si vede: serve alla ricerca)</label><textarea name="cosa_facciamo" rows="3" maxlength="3000" style="{{ $campo }}">{{ old('cosa_facciamo') }}</textarea>
            <label style="{{ $lab }}">Telefono (si vede nella risposta)</label><input name="phone" value="{{ old('phone') }}" maxlength="60" style="{{ $campo }}">
            <label style="{{ $lab }}">Sito (facoltativo)</label><input name="website" type="url" value="{{ old('website') }}" maxlength="255" placeholder="https://" style="{{ $campo }}">
            <button class="btn" type="submit" style="margin-top:12px;min-height:48px;width:100%">Crea la scheda</button>
        </form>
    </details>

    @foreach ($schede as $t)
        <details style="border:1px solid #e5e5ee;border-radius:16px;padding:12px 14px;margin-bottom:10px">
            <summary style="cursor:pointer;min-height:40px">
                <strong>{{ $t->name }}</strong>
                <span style="color:#666;font-size:.9rem"> · {{ $t->comune ?: '⚠️ senza comune' }}{{ $t->settore ? ' · '.$t->settore : '' }}
                    · {{ ($t->settings['solo_ricerca'] ?? false) ? 'solo ricerca' : ($t->users_count ? 'iscritta' : 'senza utenti') }}{{ $t->riceve_domande ? ' · 🔔 avvisi' : '' }}</span>
            </summary>
            @php $link = \App\Http\Controllers\SchedaAziendaController::link($t); @endphp
            <div style="margin:4px 0 10px;padding:10px;border-radius:12px;background:#f5f3ff;font-size:.9rem">
                🔗 <strong>Link per l'azienda</strong> (60 giorni, senza password): mestiere, servizi da spuntare, comuni, prodotti da Excel.
                <input readonly value="{{ $link }}" onclick="this.select()" style="width:100%;min-height:44px;margin:6px 0;padding:8px;border:1px solid #d9d9e3;border-radius:10px;font-size:.8rem">
                <a class="btn" href="{{ $link }}" target="_blank" rel="noopener" style="min-height:44px;display:inline-flex;align-items:center">Apri la scheda</a>
                <span style="color:#666">· {{ $t->mestiere ? count((array) $t->servizi).' servizi spuntati' : 'mestiere non scelto' }} · {{ $prodotti[$t->id] ?? 0 }} prodotti</span>
                @php
                    // Invito pronto: lo manda Max, uno per volta, dal suo WhatsApp o dalla sua email (qui non parte niente)
                    $invito = \App\Support\Magazzino::invito($t, $link);
                    $telInvito = preg_replace('/\D+/', '', (string) $t->phone);
                    $telInvito = $telInvito && ! str_starts_with($telInvito, '39') && strlen($telInvito) <= 11 ? '39'.$telInvito : $telInvito;
                    $mailInvito = $t->users->first()?->email ?? $t->email ?? null;
                @endphp
                <details style="margin-top:8px">
                    <summary style="cursor:pointer;min-height:44px;display:flex;align-items:center;font-weight:700">✉️ Invito pronto (lo mandi tu)</summary>
                    <textarea readonly rows="7" onclick="this.select()" style="{{ $campo }};font-size:.85rem">{{ $invito }}</textarea>
                    <span style="display:flex;gap:8px;flex-wrap:wrap;margin-top:6px">
                        @if ($telInvito)<a class="btn" href="https://wa.me/{{ $telInvito }}?text={{ rawurlencode($invito) }}" target="_blank" rel="noopener" style="min-height:48px;display:inline-flex;align-items:center">Apri WhatsApp</a>@endif
                        @if ($mailInvito)<a class="btn" href="mailto:{{ $mailInvito }}?subject={{ rawurlencode('La vostra scheda gratuita nella ricerca del paese') }}&body={{ rawurlencode($invito) }}" style="min-height:48px;display:inline-flex;align-items:center">Apri email</a>@endif
                    </span>
                    <small style="color:#666">Si apre il tuo WhatsApp o la tua email col testo già scritto: controlli e premi tu «Invia».</small>
                </details>
            </div>
            <form method="POST" action="{{ route('admin.schede-ricerca.update', $t) }}">@csrf @method('PUT')
                <label style="{{ $lab }}">Comune</label><input name="comune" value="{{ $t->comune }}" maxlength="80" required style="{{ $campo }}">
                <label style="{{ $lab }}">Settore</label><input name="settore" value="{{ $t->settore }}" maxlength="80" style="{{ $campo }}">
                <label style="{{ $lab }}">Cosa vende e cosa fa</label><textarea name="cosa_facciamo" rows="3" maxlength="3000" style="{{ $campo }}">{{ $t->cosa_facciamo }}</textarea>
                <label style="{{ $lab }}">Telefono</label><input name="phone" value="{{ $t->phone }}" maxlength="60" style="{{ $campo }}">
                <label style="{{ $lab }}">Sito</label><input name="website" type="url" value="{{ $t->website }}" maxlength="255" style="{{ $campo }}">
                <label style="{{ $lab }}">Indirizzo</label><input name="address" value="{{ $t->address }}" maxlength="255" style="{{ $campo }}">
                <button class="btn" type="submit" style="margin-top:12px;min-height:48px;width:100%">Salva</button>
            </form>
        </details>
    @endforeach
</div>
@endsection
