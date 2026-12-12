<h2>{{ __('Come funziona') }}</h2>
<p>{!! __('Il cliente ti paga con un bonifico sul tuo <strong>IBAN</strong>. È semplice e non ha commissioni da parte di terzi, ma devi controllare tu che i soldi siano arrivati prima di consegnare.') !!}</p>

<h2>{{ __('Cosa serve') }}</h2>
<ul>
    <li>{!! __('Un conto con <strong>IBAN italiano</strong> intestato a te o alla tua attività (conto corrente, carta con IBAN o conto online: vedi la guida su <a href=":primo">carte e conti online</a>).', ['primo' => e(route('guides.show', 'carte-e-conti-online'))]) !!}</li>
    <li>{!! __('I dati da comunicare al cliente: <strong>intestatario, IBAN, importo e causale</strong>.') !!}</li>
</ul>

<h2>{{ __('Come farti pagare in modo ordinato') }}</h2>
<ol>
    <li>{!! __('Scrivi al cliente i dati completi: intestatario, IBAN, importo esatto e una <strong>causale chiara</strong> (es. «Ordine 123 – Mario Rossi»).') !!}</li>
    <li>{!! __('Chiedi la <strong>ricevuta del bonifico</strong> (CRO/TRN) per riconoscerlo più in fretta.') !!}</li>
    <li>{!! __('Prima di consegnare controlla che i soldi siano davvero sul conto: un bonifico «ordinario» può impiegare 1-2 giorni lavorativi; il <strong>bonifico istantaneo</strong> arriva in pochi secondi.') !!}</li>
    <li>{{ __('Segna il pagamento ricevuto e, se serve, emetti ricevuta o fattura.') }}</li>
</ol>

<h2>{{ __('Suggerimenti utili') }}</h2>
<ul>
    <li>{{ __('Per importi alti o clienti nuovi, aspetta l\'accredito vero e non fidarti di una semplice schermata.') }}</li>
    <li>{{ __('Non accettare «assegni» o bonifici con importi in più «da restituire»: è una truffa molto comune.') }}</li>
    <li>{!! __('Tieni separati i soldi delle vendite da quelli personali (vedi <a href=":primo">conti dedicati</a>): ti semplifica la contabilità.', ['primo' => e(route('guides.show', 'carte-e-conti-online'))]) !!}</li>
    <li>{!! __('Il bonifico non ha protezione automatica per il cliente: se vuoi che si fidi di più, usa i <a href=":primo">pagamenti protetti</a>.', ['primo' => e(route('guides.show', 'pagamenti-protetti'))]) !!}</li>
</ul>

<div class="box warn">
    <b>{{ __('Vendita diretta') }}</b>
    <p>{{ __('Con il bonifico gestisci tu tutto: verifica dei pagamenti, rimborsi e ricevute. Hub Core per ora non registra in automatico questi pagamenti.') }}</p>
</div>
