@extends('guides.layout')

{{-- Strada C (Max 29/12/2026): «Non è la sua attività». Chi segnala lascia nome, cellulare e permesso: Max controlla. --}}
@section('title', __('Non è la sua attività?').' · '.$a->nome)
@section('robots', 'noindex, nofollow')
@section('top', $a->comune)

@section('content')
<style>
    .sg-box { background: #fff; border: 1px solid var(--line); border-radius: 20px; padding: 18px; margin: 16px 0; }
    .sg-box label { display: block; font-weight: 700; margin: 12px 0 4px; }
    .sg-box input[type=text], .sg-box input[type=tel], .sg-box textarea { width: 100%; min-height: 48px; border: 1px solid var(--line); border-radius: 14px; padding: 10px 14px; font: inherit; }
    .sg-btn { display: flex; align-items: center; justify-content: center; width: 100%; min-height: 56px; border: 0; border-radius: 16px; font-weight: 800; font-size: 1.05rem; color: #fff; background: linear-gradient(135deg, var(--accent), var(--accent2)); margin-top: 14px; font-family: inherit; cursor: pointer; }
    .sg-err { color: #b91c1c; font-size: .9rem; margin: 4px 0 0; }
</style>
@if (session('inviata'))
    <div class="sg-box" style="text-align:center">
        <div style="font-size:3rem;line-height:1">✅</div>
        <h1 style="margin:8px 0 6px;font-size:1.4rem">{{ __('Segnalazione inviata') }}</h1>
        <p style="margin:0">{{ __('Grazie: controlliamo chi è il titolare di :nome e ti chiamiamo se serve. Intanto ogni modifica al sito passa da noi.', ['nome' => $a->nome]) }}</p>
    </div>
@else
    <h1 style="font-size:1.4rem;margin:8px 0">🚩 {{ __('Non è la sua attività?') }}</h1>
    <p>{{ __('Il sito di :nome è stato preso da qualcuno che dice di esserne il titolare. Se non è così, diccelo: controlliamo noi.', ['nome' => $a->nome]) }}</p>
    <form class="sg-box" method="POST" action="{{ route('schede.segnala-titolare.invia', $a->id) }}">
        @csrf
        <label for="sg-nome">{{ __('Il tuo nome') }}</label>
        <input id="sg-nome" type="text" name="nome" value="{{ old('nome') }}" required minlength="3" maxlength="120" autocomplete="name">
        @error('nome')<p class="sg-err">{{ $message }}</p>@enderror
        <label for="sg-tel">{{ __('Il tuo cellulare') }}</label>
        <input id="sg-tel" type="tel" name="telefono" value="{{ old('telefono') }}" required maxlength="40" autocomplete="tel" inputmode="tel">
        @error('telefono')<p class="sg-err">{{ $message }}</p>@enderror
        <label for="sg-msg">{{ __('Cosa non va (facoltativo)') }}</label>
        <textarea id="sg-msg" name="messaggio" maxlength="1000" rows="3">{{ old('messaggio') }}</textarea>
        <label style="font-weight:400;display:flex;gap:8px;align-items:flex-start"><input type="checkbox" name="consenso" value="1" style="margin-top:4px" @checked(old('consenso'))> {{ __('Vi autorizzo a chiamarmi o scrivermi (anche su WhatsApp) per verificare.') }}</label>
        @error('consenso')<p class="sg-err">{{ $message }}</p>@enderror
        <button class="sg-btn" type="submit">{{ __('Invia la segnalazione') }}</button>
    </form>
@endif
@endsection
