@extends('guides.layout')

{{-- Pagina pubblica «Elimina l'account» (Google Play la chiede come link web; collaudo 19/12/2026). I testi delle regole sono quelli della privacy. --}}
@section('title', __('Elimina l\'account'))
@section('description', __('Come eliminare il tuo account inm35.it e cosa succede ai tuoi dati.'))
@section('back_url', route('privacy'))
@section('top', __('Elimina l\'account'))

@php
    $co = config('company');
    $attivita = auth()->check() ? auth()->user()->accessibleTenants()->first() : null;
@endphp

@section('content')
<h1>{{ __('Elimina l\'account') }}</h1>
<p class="lead">{{ __('Puoi eliminare il tuo account quando vuoi, dal telefono o dal computer.') }}</p>

<h2>{{ __('Come si fa') }}</h2>
<ol>
    <li>{{ __('Entra in inm35.it con il tuo account.') }}</li>
    <li>{{ __('Apri «Profilo» e poi «⚙️ Account».') }}</li>
    <li>{{ __('Spunta «Ho capito» e tocca «Elimina account».') }}</li>
</ol>
<p>
    @if ($attivita)
        <a class="btn-main" href="{{ route('admin.account.show', $attivita) }}">{{ __('Vai a «Account»') }}</a>
    @else
        <a class="btn-main" href="{{ route('admin.login') }}">{{ __('Entra') }}</a>
    @endif
</p>

<h2>{{ __('Cosa succede ai tuoi dati') }}</h2>
<ul>
    <li>{{ __('«Elimina account»: sito, promo, annunci e prodotti vanno offline subito. Dopo 30 giorni cancelliamo per sempre dati, foto, testi e chat. Prima di allora puoi annullare.') }}</li>
    <li>{{ __('Teniamo solo i dati di fatture e ricevute per 10 anni, come chiede la legge. Una chat segnalata resta finché la segnalazione non è chiusa.') }}</li>
    <li>{{ __('Prima di eliminare devono chiudersi i pagamenti protetti in corso e va pagato il credito già usato.') }}</li>
</ul>

<h2>{{ __('Non riesci a entrare?') }}</h2>
<p>{!! __('Scrivi a <a href=":link">:email</a> dall\'indirizzo email del tuo account, con oggetto «Elimina account». Ti rispondiamo entro 30 giorni.', ['link' => e('mailto:'.$co['email'].'?subject='.rawurlencode('Elimina account')), 'email' => e($co['email'])]) !!}</p>
@endsection
