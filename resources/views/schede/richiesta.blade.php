@extends('guides.layout')

{{-- Dopo «Sei il titolare?» (Max 27/12/2026): richiesta inviata, scrivi a Max su WhatsApp, poi crea il sito. --}}
@section('title', __('Richiesta inviata').' · '.$a->nome)
@section('robots', 'noindex, nofollow')
@section('back_url', $a->urlPubblico())
@section('top', $a->comune)

@section('content')
<style>
    .rq-box { background: #fff; border: 1px solid var(--line); border-radius: 20px; padding: 18px; margin: 16px 0; text-align: center; }
    .rq-btn { display: flex; align-items: center; justify-content: center; gap: 8px; width: 100%; min-height: 56px; border-radius: 16px; font-weight: 800; font-size: 1.05rem; text-decoration: none; margin-top: 10px; }
    .rq-wa { background: #25d366; color: #fff; }
    .rq-sito { background: linear-gradient(135deg, var(--accent), var(--accent2)); color: #fff; }
</style>
<div class="rq-box">
    <div style="font-size:3rem;line-height:1">✅</div>
    <h1 style="margin:8px 0 6px;font-size:1.4rem">{{ __('Richiesta inviata') }}</h1>
    <p style="margin:0">{{ __('Ti contattiamo al :tel per verificare che sei il titolare di :nome.', ['tel' => $r->telefono, 'nome' => $a->nome]) }}</p>
    @if ($whatsapp)
        <a class="rq-btn rq-wa" href="{{ $whatsapp }}" target="_blank" rel="noopener">💬 {{ __('Scrivici su WhatsApp') }}</a>
        <p class="small" style="margin:6px 0 0">{{ __('Così ti rispondiamo prima.') }}</p>
    @endif
    <a class="rq-btn rq-sito" href="{{ route('schede.continua', $a->id) }}">🌐 {{ __('Intanto crea il tuo sito') }}</a>
    <p class="small" style="margin:6px 0 0">{{ __('Lo prepari subito: va online quando abbiamo verificato.') }}</p>
</div>
@endsection
