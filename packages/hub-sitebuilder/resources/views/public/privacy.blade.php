<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, follow">
    <title>Privacy e cookie | {{ $tenant->name }}</title>
    <style>
        :root { --primary: {{ preg_match('/^#[0-9a-f]{6}$/i', (string) $tenant->primary_color) ? $tenant->primary_color : '#6366f1' }}; }
        body { margin: 0; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; color: #1c1d24; line-height: 1.6; background: #fafafc; }
        .wrap { max-width: 760px; margin: 0 auto; padding: 28px 20px 60px; }
        a { color: var(--primary); }
        .back { display: inline-block; font-weight: 700; text-decoration: none; margin-bottom: 18px; }
        h1 { font-size: 2rem; line-height: 1.15; margin: 0 0 6px; }
        h2 { font-size: 1.2rem; margin: 30px 0 8px; color: var(--primary); }
        .card { background: #fff; border: 1px solid #e4e4ee; border-radius: 16px; padding: 16px 18px; }
        small { color: #666876; }
    </style>
</head>
<body>
<main class="wrap">
    <a class="back" href="{{ route('site.public.show', $tenant) }}">← {{ $tenant->name }}</a>
    <h1>Privacy e cookie</h1>
    <small>Informativa ai sensi degli artt. 13 e 14 del Regolamento UE 2016/679 (GDPR) e delle Linee guida del Garante sui cookie.</small>

    <h2>Chi è il titolare</h2>
    <div class="card">
        <b>{{ $tenant->name }}</b>
        @if ($tenant->address)<br>{{ $tenant->address }}@elseif ($tenant->comune)<br>{{ $tenant->comune }}@endif
        @if ($vat)<br>P.IVA {{ $vat }}@endif
        @if ($tenant->phone)<br>Tel. <a href="tel:{{ preg_replace('/[^0-9+]/', '', $tenant->phone) }}">{{ $tenant->phone }}</a>@endif
    </div>

    <h2>Quali dati trattiamo</h2>
    <p>Questo sito non ha moduli di registrazione e non raccoglie dati per pubblicità. Se ci contatti per telefono, WhatsApp, email o sui social, usiamo il tuo nome, il tuo recapito e quello che ci scrivi solo per risponderti e per darti il servizio che chiedi (art. 6.1.b GDPR), e li conserviamo per il tempo necessario o per gli obblighi di legge (per esempio fiscali).</p>
    <p>Quando visiti il sito il server registra in automatico dati tecnici (indirizzo IP, browser, pagine viste) per farlo funzionare e tenerlo sicuro (legittimo interesse, art. 6.1.f). Questi registri si conservano solo per il tempo strettamente necessario.</p>

    <h2 id="chat">Chat di inm35.it</h2>
    <p>Se ci scrivi dalla <b>chat di inm35.it</b> (tasto «Scrivi in chat»), i messaggi passano da {{ config('company.name') }}. Per prevenire truffe, {{ config('company.name') }} controlla in automatico le frasi sospette e legge una chat solo se qualcuno la segnala o se scatta un avviso (legittimo interesse, art. 6.1.f GDPR). Le chat si cancellano 12 mesi dopo l'ultimo messaggio. Dettagli nella <a href="{{ route('privacy') }}#chat">privacy di inm35.it</a>.</p>

    <h2>Chi ospita il sito</h2>
    <p>Il sito è ospitato da {{ config('company.name') }} (inm35.it), P.IVA {{ config('company.vat') }}, {{ config('company.seat.street') }}, {{ config('company.seat.zip') }} {{ config('company.seat.city') }} ({{ config('company.seat.province') }}), che tratta i dati tecnici solo per conto del titolare (responsabile del trattamento, art. 28 GDPR).</p>

    <h2 id="cookie">Cookie</h2>
    <p>Il sito usa solo <b>cookie tecnici</b>, necessari a farlo funzionare e a proteggerlo (sessione e sicurezza dei moduli). Non usa cookie di profilazione né di statistica di terze parti, quindi non serve il tuo consenso.</p>
    <p>La mappa di Google, i video e i collegamenti a Facebook, Instagram e WhatsApp si aprono <b>solo se li tocchi tu</b>: da quel momento valgono le regole privacy di quei servizi (Google, Meta).</p>
    <p>Puoi cancellare o bloccare i cookie dalle impostazioni del tuo browser.</p>

    <h2>I tuoi diritti</h2>
    <p>Puoi chiedere in ogni momento di vedere, correggere o cancellare i tuoi dati, limitarne l'uso od opporti (artt. 15–22 GDPR), contattando il titolare ai recapiti qui sopra. Puoi anche fare reclamo al Garante per la protezione dei dati personali (<a href="https://www.garanteprivacy.it" target="_blank" rel="noopener">garanteprivacy.it</a>).</p>

</main>
</body>
</html>
