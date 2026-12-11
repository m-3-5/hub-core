@extends('guides.layout')

@section('title', __('Pubblica da Facebook'))
@section('description', __('Scrivi il post sulla tua pagina Facebook una volta sola: con un hashtag diventa promo, prodotto, servizio, novità, evento, articolo o foto del tuo sito su inm35.it.'))
@section('back_url', url('/'))
@section('top', 'Facebook')

@section('content')
<h1>{{ __('Pubblica da Facebook') }}</h1>
<p class="lead">{!! __('Scrivi il post sulla pagina Facebook della tua attività, come fai sempre. Aggiungi <strong>un hashtag</strong> e il post finisce da solo nel posto giusto su inm35.it e nel tuo sito: niente da ricopiare.') !!}</p>

<h2>{{ __('1. Collega la pagina (una volta sola)') }}</h2>
<ol>
    <li>{!! __('Entra su <a href=":primo">inm35.it</a> e apri <strong>Facebook</strong> nel menu (o in Profilo).', ['primo' => e(url('/'))]) !!}</li>
    <li>{!! __('Premi <strong>«Collega Facebook»</strong>, entra con il tuo Facebook e dai il permesso all\'app «Hub Core».') !!}</li>
    <li>{!! __('Scegli la <strong>pagina della tua attività</strong>. Fatto: vedi «✅ Collegata».') !!}</li>
</ol>
<p>{{ __('Leggiamo solo i post della pagina che scegli. Non pubblichiamo niente su Facebook al posto tuo e puoi scollegare quando vuoi.') }}</p>

<h2>{{ __('2. Gli hashtag: cosa fa ognuno') }}</h2>
<table>
    <thead><tr><th>{{ __('Hashtag') }}</th><th>{{ __('Dove va il post') }}</th><th>{{ __('Costo') }}</th></tr></thead>
    <tbody>
        <tr><td>{!! __('<strong>#promo</strong>') !!}</td><td>{!! __('Diventa una <strong>promo</strong> con la sua pagina, da condividere su WhatsApp, e compare nelle «Offerte» del tuo sito. Serve una foto. Puoi scegliere anche altri hashtag per le promo (es. #offerta, #blackfriday) nella pagina Facebook del pannello.') !!}</td><td>{{ __('1 € (poi a scalare)') }}</td></tr>
        <tr><td>{!! __('<strong>#prodotto</strong>') !!}</td><td>{!! __('Diventa un <strong>prodotto</strong> in vetrina e nel tuo sito («Acquista online»). Scrivi il prezzo nel testo, es. «25 €» o «€ 25,90».') !!}</td><td>1 €</td></tr>
        <tr><td>{!! __('<strong>#servizio</strong><br><small>(anche #servizi, #nuovoservizio)</small>') !!}</td><td>{!! __('Diventa un <strong>servizio</strong> in vetrina e nel tuo sito. Scrivi il prezzo, es. «40 €».') !!}</td><td>1 €</td></tr>
        <tr><td>{!! __('<strong>#novita</strong><br><small>(anche #novità, #news)</small>') !!}</td><td>{!! __('Va in <strong>«Novità ed eventi»</strong> del tuo sito, con la foto e il link al post.') !!}</td><td>{{ __('gratis') }}</td></tr>
        <tr><td>{!! __('<strong>#evento</strong>') !!}</td><td>{!! __('Va in «Novità ed eventi» come <strong>evento</strong>, con la data se la scrivi: «24 ottobre alle 18:30» o «24/10 ore 21».') !!}</td><td>{{ __('gratis') }}</td></tr>
        <tr><td>{!! __('<strong>#blog</strong>') !!}</td><td>{!! __('Diventa un <strong>articolo</strong> in «Novità ed eventi»: la prima riga è il titolo, il resto il testo.') !!}</td><td>{{ __('gratis') }}</td></tr>
        <tr><td>{!! __('<strong>#lavori</strong><br><small>(anche #galleria)</small>') !!}</td><td>{!! __('La foto va nella <strong>galleria</strong> del tuo sito (le ultime 12).') !!}</td><td>{{ __('gratis') }}</td></tr>
    </tbody>
</table>
<p>{!! __('Un post <strong>senza questi hashtag</strong> resta solo su Facebook. Se ne metti più di uno vale il primo in quest\'ordine: #promo, #prodotto, #servizio, #evento, #novita, #blog, #lavori.') !!}</p>

<h2>{{ __('3. Come scrivere il post') }}</h2>
<ul>
    <li>{!! __('<strong>Prima riga = titolo.</strong> Esempio: «Crema viso idratante».') !!}</li>
    <li>{!! __('<strong>Dopo, il testo</strong>: cosa è, per chi, fino a quando. Gli altri hashtag (es. #skincare) restano come parole.') !!}</li>
    <li>{!! __('<strong>Una bella foto</strong>: per promo e lavori è obbligatoria, per gli altri è consigliata.') !!}</li>
</ul>
<p>{!! __('<em>Esempio:</em><br> «Piega + trattamento lucidante<br>Capelli morbidi per le feste, 35 € fino al 31 dicembre #servizio»') !!}</p>

<h2>{{ __('4. Quando va online da solo') }}</h2>
<ul>
    <li>{!! __('<strong>Promo, prodotti e servizi</strong> vanno online subito se hai credito (15 € in regalo la prima volta, poi ricariche da 5 € in «Pagamenti»), e il testo passa il controllo. Prodotti e servizi servono anche del prezzo.') !!}</li>
    <li>{!! __('Altrimenti restano <strong>da completare</strong>: li trovi in Promo, Prodotti o Servizi del pannello, aggiungi quello che manca e pubblichi tu.') !!}</li>
    <li>{!! __('<strong>Novità, eventi, articoli e lavori</strong> sono gratis e vanno nel tuo sito: quello fatto su inm35.it oppure il sito che hai già, se lo abbiamo collegato a inm35.it.') !!}</li>
    <li>{{ __('Con il sito fatto su inm35.it hai 3 promo, 3 prodotti e 3 servizi inclusi.') }}</li>
</ul>

<h2>{{ __('5. Togliere qualcosa') }}</h2>
<p>{!! __('Cancellare il post su Facebook non lo toglie da inm35.it: eliminalo dal pannello (Promo, Prodotti, Servizi); le foto della galleria le cambi da «Sito web». Le novità più vecchie escono da sole quando ne arrivano di nuove (il sito ne tiene 12); per toglierne una prima, scrivici. Per scollegare la pagina: Facebook nel menu → «Scollega la pagina». Dettagli in <a href=":primo#facebook">Privacy</a>.', ['primo' => e(route('privacy'))]) !!}</p>
@endsection
