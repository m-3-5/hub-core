<h2>{{ __('Cos\'è') }}</h2>
<p>{{ __('PayPal permette di ricevere pagamenti con il conto PayPal, la carta o la carta collegata del cliente. È molto conosciuto: molti clienti si fidano a pagare così.') }}</p>

<h2>{{ __('Come aprire un conto PayPal per vendere') }}</h2>
<ol>
    <li>{!! __('Vai sul sito ufficiale <a href="https://www.paypal.com/it/business" target="_blank" rel="noopener">paypal.com/it/business</a> e scegli di aprire un <strong>conto Business</strong> (consigliato se vendi con regolarità; il conto Personale ha più limiti per le vendite).') !!}</li>
    <li>{{ __('Registrati con email e password, poi inserisci i dati dell\'attività o i tuoi dati personali.') }}</li>
    <li>{!! __('Collega un <strong>conto bancario o una carta</strong> per poter trasferire i soldi ricevuti.') !!}</li>
    <li>{{ __('Verifica l\'identità e l\'email: senza verifica i prelievi possono essere limitati.') }}</li>
    <li>{!! __('Attiva la <strong>verifica in due passaggi</strong>.') !!}</li>
</ol>

<h2>{{ __('Come farti pagare con un link') }}</h2>
<ol>
    <li>{!! __('Crea il tuo link personale <strong>PayPal.me</strong> da <a href="https://www.paypal.com/paypalme/" target="_blank" rel="noopener">paypal.com/paypalme</a>: è un indirizzo del tipo <code>paypal.me/tuonome</code>.') !!}</li>
    <li>{!! __('Puoi aggiungere l\'importo alla fine del link (es. <code>paypal.me/tuonome/25</code>) per far pagare esattamente quella cifra.') !!}</li>
    <li>{{ __('Invia il link al cliente o mettilo nella descrizione del prodotto.') }}</li>
</ol>

<h2>{{ __('Suggerimenti utili') }}</h2>
<ul>
    <li>{!! __('Chiedi al cliente di pagare con <strong>«Beni e servizi»</strong> e non «Amici e familiari»: è l\'opzione che dà protezione a lui e a te per le vendite.') !!}</li>
    <li>{!! __('Controlla la tabella delle commissioni PayPal sul <a href="https://www.paypal.com/it/business/paypal-business-fees" target="_blank" rel="noopener">sito ufficiale</a>: cambiano per tipo di pagamento e paese.') !!}</li>
    <li>{!! __('PayPal può <strong>trattenere</strong> i fondi di un nuovo conto o in caso di contestazione: non contare sui soldi finché non sono disponibili.') !!}</li>
    <li>{{ __('Conserva sempre prova di consegna o di prestazione: ti serve se il cliente apre una contestazione.') }}</li>
</ul>

<div class="box warn">
    <b>{{ __('Vendita diretta') }}</b>
    <p>{!! __('Con PayPal gestisci tu rimborsi e contestazioni, e per ora Hub Core non registra in automatico questi pagamenti. Per la protezione di Hub Core usa i <a href=":primo">pagamenti protetti</a>.', ['primo' => e(route('guides.show', 'pagamenti-protetti'))]) !!}</p>
</div>

<a class="btn-ghost" href="https://www.paypal.com/it/business" target="_blank" rel="noopener">{{ __('Apri un conto PayPal Business ↗') }}</a>
