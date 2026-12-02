@extends('layouts.admin')

@section('title', 'Schede per la ricerca')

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
