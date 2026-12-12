<h2>{{ __('Perché un conto o una carta dedicati') }}</h2>
<p>{!! __('Se vendi, conviene avere un posto <strong>solo per i soldi delle vendite</strong>. Così vedi subito quanto hai incassato, non mescoli le spese personali e la contabilità (e le tasse) sono più semplici.') !!}</p>

<h2>{{ __('Le possibilità') }}</h2>
<table>
    <tr><th>{{ __('Soluzione') }}</th><th>{{ __('Com\'è fatta') }}</th><th>{{ __('Adatta per') }}</th></tr>
    <tr><td>{!! __('<strong>Conto corrente</strong> della tua banca') !!}</td><td>{{ __('Hai già un IBAN; di solito ha canone e costi per i bonifici.') }}</td><td>{{ __('Chi ha già un conto e vende poco.') }}</td></tr>
    <tr><td>{!! __('<strong>Carta prepagata con IBAN</strong>') !!}</td><td>{{ __('Una carta ricaricabile con IBAN italiano: puoi ricevere bonifici e usarla per le spese.') }}</td><td>{{ __('Privati e piccole vendite.') }}</td></tr>
    <tr><td>{!! __('<strong>Conto online</strong>') !!}</td><td>{{ __('Si apre dal telefono in pochi minuti, con IBAN e carta; ci sono opzioni dedicate alle attività.') }}</td><td>{{ __('Chi vuole costi bassi e gestione da app.') }}</td></tr>
</table>

<h2>{{ __('Cosa controllare prima di scegliere') }}</h2>
<ul>
    <li>{!! __('Che l\'<strong>IBAN sia italiano</strong> (inizia con IT): alcuni servizi accettano solo IBAN del tuo paese per gli accrediti.') !!}</li>
    <li>{!! __('Che sia <strong>intestato a te</strong> (o alla tua attività): non usare conti di altre persone.') !!}</li>
    <li>{!! __('Canone, costo di bonifici e prelievi, <strong>limiti di importo</strong> e se accetta <strong>bonifici istantanei</strong>.') !!}</li>
    <li>{!! __('Che l\'azienda sia <strong>regolata</strong> (banca o istituto di pagamento autorizzato): lo trovi indicato nel sito ufficiale.') !!}</li>
    <li>{!! __('Se sei un\'attività con partita IVA, verifica che il conto sia utilizzabile per uso <strong>professionale</strong>.') !!}</li>
</ul>

<h2>{{ __('Come si apre (in generale)') }}</h2>
<ol>
    <li>{!! __('Scarica l\'app <strong>ufficiale</strong> dall\'App Store o da Google Play (controlla il nome dell\'azienda).') !!}</li>
    <li>{{ __('Registrati con numero di telefono e email e verifica l\'identità (documento e video-selfie).') }}</li>
    <li>{!! __('Attendi l\'approvazione e copia il tuo <strong>IBAN</strong> dall\'app.') !!}</li>
    <li>{{ __('Usa quell\'IBAN quando Stripe, PayPal o i tuoi clienti ti chiedono dove accreditare i soldi.') }}</li>
</ol>

<div class="box">
    <b>{{ __('Un consiglio') }}</b>
    <p>{{ __('Se hai dubbi tra più soluzioni, chiedi a un commercialista o a un consulente: la scelta dipende da come sei inquadrato (privato, libero professionista, impresa).') }}</p>
</div>
