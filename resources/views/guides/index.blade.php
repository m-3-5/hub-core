@extends('guides.layout')

@section('title', __('Guide: come si usa inm35.it e come ricevere i soldi'))
@section('description', __('Guide semplici per scegliere come farti pagare: pagamenti protetti Hub Core, Stripe, PayPal, bonifico, carte e conti online.'))
@section('back_url', route('welcome'))
@section('top', __('Guide'))

@section('content')
<h1>{{ __('Come si usa inm35.it') }}</h1>
<div class="cards" style="margin-bottom:28px">
    <a class="card" href="{{ route('guides.features') }}"><span class="ico">✨</span><div><b>{{ __('Cosa puoi fare con inm35.it') }}</b><span>{{ __('Tutte le cose attive, in breve.') }}</span></div></a>
    <a class="card" href="{{ route('guides.app') }}"><span class="ico">📖</span><div><b>{{ __('Guida passo passo') }}</b><span>{{ __('Promo, prodotti, servizi, magazzino, sito, annunci, credito.') }}</span></div></a>
    <a class="card" href="{{ route('magazzino.guida') }}"><span class="ico">🏷️</span><div><b>{{ __('Magazzino digitale') }}</b><span>{{ __('Prodotti dal telefono, ricerca nel paese su piramide35.com e prenotazioni.') }}</span></div></a>
    <a class="card" href="{{ route('guides.facebook') }}"><span class="ico">📘</span><div><b>{{ __('Pubblica da Facebook') }}</b><span>{{ __('Collega la pagina e usa gli hashtag.') }}</span></div></a>
</div>

<h2>{{ __('Come vuoi ricevere i soldi?') }}</h2>
<p class="lead">{{ __('Quando vendi puoi scegliere la strada che preferisci. Qui trovi spiegato, passo dopo passo, come aprire gli account e cosa controllare.') }}</p>

<div class="cards">
    @foreach ($guides as $slug => $g)
        <a class="card" href="{{ route('guides.show', $slug) }}">
            <span class="ico">{{ $g['emoji'] }}</span>
            <div><span class="tag">{{ $g['level'] }}</span><b>{{ $g['title'] }}</b><span>{{ $g['summary'] }}</span></div>
        </a>
    @endforeach
</div>

<div class="box">
    <b>{{ __('Non sai quale scegliere?') }}</b>
    <p>{!! __('Se vendi tramite inm35.it scegli i <a href=":primo">pagamenti protetti</a>: ti tutelano e tutelano chi compra. Sul tuo sito puoi sempre incassare anche direttamente.', ['primo' => e(route('guides.show', 'pagamenti-protetti'))]) !!}</p>
    <p class="small">{!! __('Costi e condizioni: leggi le <a href=":primo">condizioni economiche</a>.', ['primo' => e(route('terms.economic'))]) !!}</p>
</div>
@endsection
