{{--
    Chat di Junior nell'app (Max 19/12/2026). Non sparisce: al massimo diventa un'icona in basso a destra.
    - consenso + token: risponde Junior (Gemini, subito); Max automatico è il puntino sull'icona;
    - token finiti: avviso «ricarica qui», risponde Max automatico e Junior diventa il puntino; con la ricarica si scambiano da soli;
    - lavoro grosso: il titolare dice «Sì, preparalo tu», la barra mostra a che punto è (ricevuta, sto creando, pronta) e Junior scrive qui; lo schermo intero solo col tasto ⤢.
    Si apre con [data-junior-apri] (la fascia in alto della home) e con i tasti «Crea con Max Junior» se Junior non è spento.
    Voce: dettatura col microfono e risposte lette ad alta voce (se il telefono lo permette).
--}}
@if (isset($tenant) && $tenant instanceof \App\Models\Tenant && auth()->check() && auth()->user()->lavoraPer($tenant) && ! $tenant->isGuestPending())
@once
@php
    $jcStato = \App\Support\MaxJuniorStato::per($tenant);
    $jcTxt = [
        'junior' => __('Junior'), 'max' => __('Max automatico'), 'muse' => __('Junior'), 'tu' => __('Tu'),
        'attivo' => __('Ti rispondo subito'), 'finiti' => __('Risponditore automatico'), 'spento' => __('Risponditore automatico'), 'assente' => __('Risponditore automatico'),
        'ciaoJ' => __('Ciao! Sono Junior: creo al posto tuo. Dimmi cosa vuoi fare e mi metto all\'opera.'),
        'ciaoM' => __('Ciao! Sono Max, il risponditore automatico. Ti aiuto a farlo da solo, oppure giro il messaggio a Max.'),
        'scrivi' => __('Scrivi a Junior…'), 'scriviM' => __('Scrivi a Max…'), 'invia' => __('Invia'),
        'errore' => __('Non riesco a rispondere adesso. Riprova tra poco.'), 'pensa' => __('Sta scrivendo…'),
        'riprova' => __('Riprova'), 'apri' => __('Tocca per vedere'), 'noImg' => __('L\'immagine non si carica.'), 'noVideo' => __('Il video non si carica.'),
        'parla' => __('Parla'), 'ascolto' => __('Ti ascolto…'), 'voceOn' => __('Leggi le risposte ad alta voce'), 'voceSi' => __('Voce sì'), 'voceNo' => __('Voce no'), 'voceSpegni' => __('Spegni la voce'), 'voceAccendi' => __('Accendi la voce: leggo le risposte ad alta voce'),
        'chips' => $tenant->type === 'privato'
            ? [__('Voglio pubblicare un annuncio'), __('Voglio il mio sito'), __('Come funziona?')]
            : [__('Voglio fare una promo'), __('Voglio il mio sito'), __('Aggiungo un prodotto'), __('Come funziona?')],
    ];
@endphp
<div id="jc" class="jc" data-stato="{{ $jcStato['stato'] }}"
     data-url="{{ route('admin.chat-junior.index', $tenant) }}"
     data-muse-url="{{ route('admin.chat-junior.muse', $tenant) }}"
     data-max-url="{{ route('admin.chat-junior.max', $tenant) }}"
     data-txt="{{ json_encode($jcTxt, JSON_UNESCAPED_UNICODE) }}">
    <button type="button" class="jc-fab" id="jc-fab" aria-label="{{ __('Apri la chat') }}">
        <span class="jc-fab__main" aria-hidden="true">
            <img class="jc-ava jc-ava--junior" src="{{ asset('images/max-junior/max-junior-idle.jpg') }}" alt="" width="58" height="58" onerror="this.style.visibility='hidden'">
            <span class="jc-ava jc-ava--max">M</span>
        </span>
        <span class="jc-fab__dot" aria-hidden="true" title=""></span>
        <span class="jc-fab__new" id="jc-new" hidden></span>
    </button>

    <section class="jc-panel" id="jc-panel" role="dialog" aria-modal="false" aria-labelledby="jc-nome" hidden>
        <header class="jc-head">
            <span class="jc-head__ava" aria-hidden="true">
                <img class="jc-ava jc-ava--junior" src="{{ asset('images/max-junior/max-junior-idle.jpg') }}" alt="" width="40" height="40" onerror="this.style.visibility='hidden'">
                <span class="jc-ava jc-ava--max">M</span>
            </span>
            <div class="jc-head__t">
                <b id="jc-nome"></b>
                <small id="jc-sub"></small>
            </div>
            <button type="button" class="jc-ico" id="jc-voce" aria-pressed="false" title="{{ __('Leggi le risposte ad alta voce') }}" aria-label="{{ __('Leggi le risposte ad alta voce') }}">🔇 <span class="jc-voce__t">{{ __('Voce no') }}</span></button>
            <button type="button" class="jc-ico" id="jc-full" title="{{ __('Schermo intero') }}" aria-label="{{ __('Schermo intero') }}">⤢</button>
            <button type="button" class="jc-ico" id="jc-riduci" title="{{ __('Riduci a icona') }}" aria-label="{{ __('Riduci a icona') }}">—</button>
        </header>

        <div class="jc-avviso jc-avviso--finiti" data-se="finiti">
            <b>{{ __('Token finiti') }}:</b> <a href="{{ route('admin.credit.show', $tenant) }}#token-max-junior">{{ __('ricarica qui') }}</a>.
            {{ __('Ora parlerai con il risponditore automatico Max.') }}
        </div>
        <div class="jc-avviso jc-avviso--assente" data-se="assente">
            {{ __('Junior adesso non è collegato: ti risponde Max automatico. Se serve una persona, il messaggio arriva a Max.') }}
        </div>
        <div class="jc-avviso jc-avviso--spento" data-se="spento">
            {{ __('Junior non è attivo: con il tuo consenso crea lui al posto tuo.') }}
            <button type="button" class="jc-link" data-mj-attiva>✨ {{ __('Attiva Junior') }}</button>
        </div>
        <div class="jc-avviso jc-avviso--muse" id="jc-muse" hidden>🚀 {{ __('Junior sta lavorando per te: ti scrive qui. Niente va online senza il tuo sì.') }}</div>
        <div class="jc-lavoro" id="jc-lavoro" role="status" aria-live="polite" hidden>
            <div class="jc-lavoro__passi"><span data-f="ricevuta">{{ __('Ricevuta') }}</span><span data-f="creando">{{ __('Sto creando') }}</span><span data-f="pronta">{{ __('Bozza pronta') }}</span></div>
            <div class="jc-lavoro__testo"></div>
        </div>

        <div class="jc-body" id="jc-body" aria-live="polite"></div>

        <form class="jc-form" id="jc-form" autocomplete="off">
            <button type="button" class="jc-mic" id="jc-mic" aria-label="{{ __('Parla') }}" title="{{ __('Parla') }}" hidden>🎤</button>
            <textarea id="jc-testo" rows="1" maxlength="1000" required></textarea>
            <button type="submit" class="jc-send" aria-label="{{ __('Invia') }}">➤</button>
        </form>
    </section>
</div>

<style>
    /* il vecchio tasto di Max automatico lascia il posto alla chat (Junior e Max nella stessa icona) */
    .max-fab { display: none !important; }
    .jc { --jc: #4c2fe0; --jc-ink: #15132b; font-family: inherit; }
    .jc-fab { position: fixed; right: 16px; bottom: 24px; z-index: 61; width: 66px; height: 66px; padding: 0; border: 0; border-radius: 50%; background: var(--jc); box-shadow: 0 12px 28px rgba(76, 47, 224, .38); cursor: pointer; }
    .jc-fab__main { display: flex; width: 100%; height: 100%; align-items: center; justify-content: center; border-radius: 50%; overflow: hidden; border: 3px solid #fff; }
    .jc-ava { display: none; width: 100%; height: 100%; object-fit: cover; border-radius: 50%; }
    .jc-ava--max { align-items: center; justify-content: center; background: #ff5a3c; color: #fff; font-weight: 900; font-size: 1.5rem; }
    .jc[data-stato="attivo"] .jc-ava--junior { display: block; }
    .jc:not([data-stato="attivo"]) .jc-ava--max { display: flex; }
    /* il puntino: l'altro che aspetta (Max quando lavora Junior, Junior quando risponde Max) */
    .jc-fab__dot { position: absolute; left: -2px; bottom: 2px; width: 18px; height: 18px; border-radius: 50%; border: 3px solid #fff; background: #ff5a3c; }
    .jc:not([data-stato="attivo"]) .jc-fab__dot { background: var(--jc); }
    .jc-fab__new { position: absolute; right: -2px; top: -2px; min-width: 20px; height: 20px; border-radius: 10px; background: #dc2626; border: 2px solid #fff; }
    .jc.is-open .jc-fab { display: none; }
    /* aperta, la chat sta sopra le barre fisse delle pagine (Approva/Rifiuta della bozza) */
    .jc.is-open .jc-panel { z-index: 75; }

    .jc-panel { position: fixed; right: 16px; bottom: 24px; z-index: 62; display: flex; flex-direction: column; width: min(380px, calc(100vw - 24px)); height: min(600px, calc(100dvh - 120px)); background: #fff; color: var(--jc-ink); border-radius: 24px; box-shadow: 0 20px 50px rgba(21, 19, 43, .28); overflow: hidden; }
    .jc-panel[hidden] { display: none; }
    .jc.is-full .jc-panel { inset: 0; width: auto; height: 100dvh; border-radius: 0; }
    .jc-head { display: flex; align-items: center; gap: 10px; padding: 12px 12px 12px 14px; background: var(--jc); color: #fff; }
    .jc-head__ava { position: relative; display: flex; width: 40px; height: 40px; flex: none; border-radius: 50%; overflow: hidden; border: 2px solid #fff; }
    .jc-head__ava .jc-ava--max { font-size: 1.05rem; }
    .jc-head__t { flex: 1; min-width: 0; line-height: 1.2; }
    .jc-head__t b { display: block; font-size: 1.02rem; }
    .jc-head__t small { display: block; font-size: .76rem; opacity: .88; }
    .jc-ico { flex: none; width: 40px; height: 40px; border: 0; border-radius: 12px; background: rgba(255, 255, 255, .16); color: #fff; font-size: 1.05rem; cursor: pointer; }
    #jc-voce { width: auto; padding: 0 10px; font-size: .8rem; font-weight: 700; white-space: nowrap; }
    #jc-voce[aria-pressed="true"] { background: #fff; color: var(--jc); }
    /* il tasto per ridurre a icona si vede sempre e si riconosce */
    #jc-riduci { background: #fff; color: var(--jc); font-weight: 900; }
    .jc-avviso { display: none; padding: 10px 14px; font-size: .86rem; line-height: 1.35; border-bottom: 1px solid #eee; }
    .jc[data-stato="finiti"] .jc-avviso--finiti, .jc[data-stato="spento"] .jc-avviso--spento, .jc[data-stato="assente"] .jc-avviso--assente { display: block; }
    .jc-avviso--finiti { background: #fff4e5; }
    .jc-avviso--finiti a { color: #b45309; font-weight: 800; }
    .jc-avviso--spento { background: #f6f5ff; }
    .jc-avviso--muse { display: block; background: #ecfdf5; font-weight: 700; }
    .jc-avviso--muse[hidden] { display: none; }
    .jc-lavoro { padding: 10px 14px; border-bottom: 1px solid #eee; background: #f8fafc; font-size: .86rem; }
    .jc-lavoro[hidden] { display: none; }
    .jc-lavoro__passi { display: flex; gap: 6px; margin-bottom: 6px; }
    .jc-lavoro__passi span { flex: 1; text-align: center; padding: 4px 2px; border-radius: 999px; background: #e2e8f0; color: #64748b; font-weight: 700; font-size: .76rem; }
    .jc-lavoro__passi span.is-fatto { background: #16a34a; color: #fff; }
    .jc-lavoro__passi span.is-ora { background: var(--jc); color: #fff; animation: jc-pulsa 1.4s ease-in-out infinite; }
    .jc-lavoro[data-fase="errore"] { background: #fff1f2; }
    .jc-lavoro[data-fase="errore"] .jc-lavoro__passi span.is-ora { background: #dc2626; animation: none; }
    @keyframes jc-pulsa { 50% { opacity: .65; } }
    @media (prefers-reduced-motion: reduce) { .jc-lavoro__passi span.is-ora { animation: none; } }
    .jc-link { border: 0; background: none; padding: 0; color: var(--jc); font: inherit; font-weight: 800; cursor: pointer; }
    .jc-body { flex: 1; overflow-y: auto; padding: 14px; display: flex; flex-direction: column; gap: 8px; background: #f7f6fc; overscroll-behavior: contain; }
    .jc-m { max-width: 86%; padding: 9px 13px; border-radius: 18px; font-size: .95rem; line-height: 1.4; white-space: pre-line; word-wrap: break-word; background: #fff; box-shadow: 0 1px 2px rgba(0, 0, 0, .06); align-self: flex-start; border-bottom-left-radius: 6px; }
    .jc-m small { display: block; font-size: .7rem; font-weight: 800; color: var(--jc); margin-bottom: 2px; }
    .jc-m--utente { align-self: flex-end; background: var(--jc); color: #fff; border-radius: 18px 18px 6px 18px; }
    .jc-m--utente small { display: none; }
    .jc-m--max small { color: #d63a1c; }
    .jc-m--muse { background: #ecfdf5; }
    .jc-m--muse small { color: #047857; }
    .jc-m--sistema { align-self: center; max-width: 94%; background: #fff4e5; font-size: .85rem; text-align: center; border-radius: 14px; }
    .jc-m--sistema small { display: none; }
    .jc-m--pensa { color: #6b6890; font-style: italic; }
    .jc-az { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
    .jc-az a, .jc-az button, .jc-chip { display: inline-flex; align-items: center; min-height: 40px; padding: 6px 14px; border-radius: 999px; border: 2px solid var(--jc); background: #fff; color: var(--jc); font: inherit; font-size: .88rem; font-weight: 800; text-decoration: none; cursor: pointer; }
    .jc-img { display: block; width: 100%; max-width: 260px; aspect-ratio: 4 / 3; object-fit: cover; border-radius: 12px; margin: 8px 0 0; }
    .jc-bz { margin-top: 8px; }
    .jc-bz__link { display: flex; gap: 10px; align-items: stretch; padding: 8px; border-radius: 14px; border: 2px solid #e4e2f3; background: #fff; color: inherit; text-decoration: none; white-space: normal; }
    .jc-bz__link:focus-visible { outline: 3px solid var(--jc); }
    .jc-bz__th { position: relative; flex: none; width: 92px; height: 92px; border-radius: 10px; overflow: hidden; background: #f0eefc; display: flex; align-items: center; justify-content: center; }
    .jc-bz__th img, .jc-bz__th video { width: 100%; height: 100%; object-fit: cover; }
    .jc-bz__th.is-err img, .jc-bz__th.is-err video, .jc-bz__th.is-err .jc-bz__play { display: none; }
    .jc-bz__th.is-err::after { content: '⚠️'; font-size: 1.6rem; }
    .jc-bz__play { position: absolute; width: 38px; height: 38px; border-radius: 50%; background: rgba(0, 0, 0, .55); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 1rem; }
    .jc-bz__ico { font-size: 2rem; }
    .jc-bz__inf { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 3px; }
    .jc-bz__inf small { font-size: .72rem; font-weight: 800; color: var(--jc); }
    .jc-bz__inf b { font-size: .92rem; line-height: 1.25; overflow-wrap: anywhere; }
    .jc-bz__inf em { margin-top: auto; font-style: normal; font-size: .8rem; font-weight: 800; color: var(--jc); }
    .jc-bz__st { align-self: flex-start; padding: 2px 8px; border-radius: 999px; font-size: .72rem; font-weight: 800; background: #f1f5f9; color: #64748b; }
    .jc-bz__st--in_attesa { background: #fff4e5; color: #b45309; }
    .jc-bz__st--approvata { background: #dcfce7; color: #15803d; }
    .jc-bz__err { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: 6px; padding: 8px 10px; border-radius: 12px; background: #fff1f2; color: #9f1239; font-size: .85rem; font-weight: 700; }
    .jc-bz__err[hidden] { display: none; }
    .jc-bz__err button { min-height: 40px; padding: 6px 14px; border-radius: 999px; border: 2px solid #9f1239; background: #fff; color: #9f1239; font: inherit; font-weight: 800; cursor: pointer; }
    .jc-az .is-muse { background: var(--jc); color: #fff; }
    .jc-chips { display: flex; flex-wrap: wrap; gap: 6px; }
    .jc-form { display: flex; align-items: flex-end; gap: 8px; padding: 10px 10px calc(10px + env(safe-area-inset-bottom)); border-top: 1px solid #eee; background: #fff; }
    .jc-form textarea { flex: 1; min-height: 44px; max-height: 120px; padding: 11px 14px; border: 2px solid #e4e2f3; border-radius: 22px; font: inherit; font-size: 1rem; resize: none; }
    .jc-form textarea:focus { outline: none; border-color: var(--jc); }
    .jc-send, .jc-mic { flex: none; width: 46px; height: 46px; border: 0; border-radius: 50%; background: var(--jc); color: #fff; font-size: 1.15rem; cursor: pointer; }
    .jc-mic { background: #f0eefc; }
    .jc-mic.is-on { background: #ff5a3c; animation: jc-pulse 1s ease-in-out infinite; }
    @keyframes jc-pulse { 50% { transform: scale(1.08); } }
    @media (max-width: 900px) {
        .jc-fab { bottom: calc(72px + env(safe-area-inset-bottom)); width: 60px; height: 60px; }
        .jc-panel { right: 0; left: 0; bottom: 0; width: auto; height: min(78dvh, 640px); border-radius: 24px 24px 0 0; }
        /* testata compatta (Max 21/12/2026): con i caratteri grandi del telefono il tasto riduci usciva dallo schermo */
        .jc-head { gap: 6px; padding: 8px 10px; }
        .jc-head__ava { width: 34px; height: 34px; }
        .jc-head__t small { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .jc-ico { width: 44px; height: 44px; }
        #jc-voce { width: 44px; padding: 0; }
        .jc-voce__t { display: none; }
        .jc-lavoro { padding: 6px 10px; }
        .jc-bz__th { width: 64px; height: 64px; }
        .jc.is-full .jc-panel { height: 100dvh; }
        /* Tastiera del telefono (Max 21/12/2026): la chat sta sopra la tastiera, mai sotto */
        .jc-panel { bottom: var(--jc-kb, 0px); max-height: calc(var(--jc-vh, 100dvh) - 8px); }
        .jc.is-full .jc-panel { height: var(--jc-vh, 100dvh); max-height: none; }
        /* mentre scrivi dal telefono: tutta l'altezza libera sopra la tastiera; si richiude quando chiudi la tastiera */
        .jc.is-typing .jc-panel { top: var(--jc-top, 0px); bottom: auto; height: var(--jc-vh, 100dvh); max-height: none; border-radius: 0; }
        .jc.is-typing .jc-avviso, .jc.is-typing .jc-lavoro { display: none; }
        /* Collaudo 19/12/2026: la bolla copriva i tasti fissi in basso e la fine delle pagine */
        body:has(.fab-bar) .jc-fab { bottom: calc(144px + env(safe-area-inset-bottom)); }
        body:has(#jc-fab) .app-shell, body:has(#jc-fab) main { padding-bottom: 84px; }
    }
    @media (max-width: 400px) { .jc-fab { width: 52px; height: 52px; right: 12px; } }
    @media (prefers-reduced-motion: reduce) { .jc-mic.is-on { animation: none; } }
</style>
<script>
(function () {
    var root = document.getElementById('jc');
    if (!root || !window.fetch) return;
    var T = JSON.parse(root.dataset.txt || '{}');
    var panel = document.getElementById('jc-panel'), body = document.getElementById('jc-body'), form = document.getElementById('jc-form');
    var input = document.getElementById('jc-testo'), mic = document.getElementById('jc-mic'), voceBtn = document.getElementById('jc-voce');
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var ultimo = 0, caricato = false, timer = null, nuovi = 0, prima = true;
    var voce = localStorage.getItem('jcVoce') === '1';
    var lingua = document.documentElement.lang || 'it';

    function stato() { return root.dataset.stato; }
    function chi() { return stato() === 'attivo' ? 'junior' : 'max'; }
    function intesta() {
        document.getElementById('jc-nome').textContent = T[chi()];
        document.getElementById('jc-sub').textContent = T[stato()] || '';
        input.placeholder = chi() === 'junior' ? T.scrivi : T.scriviM;
    }
    function el(tag, cls, txt) { var e = document.createElement(tag); if (cls) e.className = cls; if (txt != null) e.textContent = txt; return e; }
    function giu() { body.scrollTop = body.scrollHeight; }

    function mostra(m) {
        if (m.id && body.querySelector('[data-id="' + m.id + '"]')) return;
        var b = el('div', 'jc-m jc-m--' + m.ruolo);
        if (m.id) b.dataset.id = m.id;
        b.appendChild(el('small', null, T[m.ruolo] || ''));
        b.appendChild(document.createTextNode(m.testo));
        if (m.azioni && m.azioni.length) {
            var az = el('div', 'jc-az');
            m.azioni.forEach(function (a) {
                var x;
                if (a.bozza) { b.appendChild(scheda(a.bozza)); return; }
                if (a.immagine) {
                    // solo immagini del nostro sito (le salva inm35.it), mai indirizzi esterni
                    if (a.immagine.indexOf(location.origin + '/') !== 0 && a.immagine.charAt(0) !== '/') return;
                    x = el('img', 'jc-img'); x.src = a.immagine; x.alt = ''; x.loading = 'lazy';
                    b.insertBefore(x, az.parentNode ? az : null); return;
                }
                if (a.url) { x = el('a', null, a.etichetta); x.href = a.url; }
                else {
                    x = el('button', a.muse ? 'is-muse' : null, a.etichetta); x.type = 'button';
                    x.addEventListener('click', function () {
                        if (a.attiva) return attiva();
                        x.disabled = true;
                        if (a.muse) manda(root.dataset.museUrl, a.muse, true);
                        else if (a.max) manda(root.dataset.maxUrl, { testo: a.max });
                    });
                }
                az.appendChild(x);
            });
            b.appendChild(az);
        }
        body.appendChild(b);
        if (m.id) ultimo = Math.max(ultimo, m.id);
        if (!prima && voce && (m.ruolo === 'junior' || m.ruolo === 'max' || m.ruolo === 'muse')) leggi(m.testo);
    }
    function nostro(u) { return u && (u.indexOf(location.origin + '/') === 0 || (u.charAt(0) === '/' && u.charAt(1) !== '/')); }
    // Scheda della bozza pronta (Max 21/12/2026): miniatura video/immagine, titolo, tipo, stato; un tocco apre l'anteprima grande.
    // Se la bozza o il file non c'è: errore chiaro e «Riprova».
    function scheda(s) {
        var box = el('div', 'jc-bz');
        var err = el('div', 'jc-bz__err'); err.hidden = true;
        var errT = el('span'), rip = el('button', null, '🔄 ' + T.riprova); rip.type = 'button';
        err.appendChild(errT); err.appendChild(rip);
        function sbaglio(t) { errT.textContent = '⚠️ ' + t; err.hidden = false; }
        if (!s.url || !nostro(s.url)) {
            sbaglio(s.errore || T.errore);
            rip.addEventListener('click', ricarica);
            box.appendChild(err); return box;
        }
        var link = el('a', 'jc-bz__link'); link.href = s.url;
        // aprendo la bozza la chat si riduce a icona, così non copre l'anteprima (Max 21/12/2026)
        link.addEventListener('click', function () { riduci(); });
        var m = s.media, th = el('div', 'jc-bz__th');
        if (m && nostro(m.url)) {
            var x = el(m.tipo === 'video' ? 'video' : 'img');
            if (m.tipo === 'video') { x.muted = true; x.playsInline = true; x.preload = 'metadata'; th.appendChild(el('span', 'jc-bz__play', '▶')); }
            else { x.alt = ''; x.loading = 'lazy'; }
            x.src = m.url;
            x.addEventListener('error', function () { th.classList.add('is-err'); sbaglio(m.tipo === 'video' ? T.noVideo : T.noImg); });
            th.insertBefore(x, th.firstChild);
            rip.addEventListener('click', function () {
                err.hidden = true; th.classList.remove('is-err');
                x.src = m.url + (m.url.indexOf('?') < 0 ? '?' : '&') + 'r=' + Date.now();
                if (x.load && m.tipo === 'video') x.load();
            });
        } else {
            th.appendChild(el('span', 'jc-bz__ico', (s.tipo_testo || '📝').split(' ')[0]));
            rip.addEventListener('click', ricarica);
        }
        link.appendChild(th);
        var inf = el('div', 'jc-bz__inf');
        inf.appendChild(el('small', null, s.tipo_testo || ''));
        inf.appendChild(el('b', null, s.titolo || ''));
        var st = el('span', 'jc-bz__st jc-bz__st--' + (s.stato || ''), s.stato_testo || '');
        inf.appendChild(st);
        inf.appendChild(el('em', null, T.apri + ' →'));
        link.appendChild(inf);
        box.appendChild(link);
        if (s.errore) sbaglio(s.errore);
        box.appendChild(err);
        return box;
    }
    // «Riprova»: ricarica tutta la chat, con lo stato di adesso delle bozze
    function ricarica() {
        body.innerHTML = ''; ultimo = 0; caricato = false; prima = true;
        carica();
    }
    function saluto() {
        if (body.querySelector('.jc-m')) return;
        var b = el('div', 'jc-m jc-m--' + chi());
        b.appendChild(el('small', null, T[chi()]));
        b.appendChild(document.createTextNode(chi() === 'junior' ? T.ciaoJ : T.ciaoM));
        var c = el('div', 'jc-chips jc-az');
        (T.chips || []).forEach(function (t) {
            var x = el('button', 'jc-chip', t); x.type = 'button';
            x.addEventListener('click', function () { invia(t); });
            c.appendChild(x);
        });
        b.appendChild(c);
        body.appendChild(b);
    }
    // Barra «a che punto è» il lavoro di Junior: si aggiorna da sola a ogni controllo (ogni 6 secondi a chat aperta)
    function mostraLavoro(l) {
        var box = document.getElementById('jc-lavoro');
        if (!l) { box.hidden = true; return; }
        var ordine = ['ricevuta', 'creando', 'pronta'], pos = ordine.indexOf(l.fase);
        if (pos < 0) pos = box.dataset.ultima ? ordine.indexOf(box.dataset.ultima) : 0;
        box.querySelectorAll('[data-f]').forEach(function (s, i) {
            s.className = i < pos || (l.fase === 'pronta' && i === pos) ? 'is-fatto' : (i === pos ? 'is-ora' : '');
        });
        if (l.fase !== 'errore') box.dataset.ultima = l.fase;
        box.dataset.fase = l.fase;
        box.querySelector('.jc-lavoro__testo').textContent = l.testo;
        box.hidden = false;
    }

    function aggiorna(d) {
        if (!d) return;
        if (d.stato && d.stato !== stato()) { root.dataset.stato = d.stato; intesta(); }
        document.getElementById('jc-muse').hidden = !d.muse || !!d.lavoro;
        mostraLavoro(d.lavoro);
        (d.messaggi || []).forEach(function (m) {
            var nuovo = m.id > ultimo;
            mostra(m);
            if (nuovo && panel.hidden && !prima && m.ruolo !== 'utente') nuovi++;
        });
        document.getElementById('jc-new').hidden = nuovi === 0;
        if (!body.querySelector('.jc-m')) saluto();
        prima = false;
        giu();
    }
    function chiedi(url, opt) {
        opt = opt || {};
        opt.headers = Object.assign({ 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' }, opt.headers || {});
        opt.credentials = 'same-origin';
        return fetch(url, opt).then(function (r) { if (!r.ok) throw r; return r.json(); });
    }
    function carica() {
        return chiedi(root.dataset.url + (caricato ? '?dopo=' + ultimo : '')).then(function (d) { caricato = true; aggiorna(d); }).catch(function () {});
    }
    function manda(url, dati, schermoIntero) {
        var p = el('div', 'jc-m jc-m--pensa', T.pensa); body.appendChild(p); giu();
        return chiedi(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(dati) })
            .then(function (d) { p.remove(); aggiorna(d); }) // niente schermo intero automatico (Max 20/12/2026): solo il tasto ⤢
            .catch(function () { p.remove(); mostra({ ruolo: 'sistema', testo: T.errore }); giu(); });
    }
    function invia(testo) {
        testo = (testo || '').trim();
        if (!testo) return;
        input.value = ''; alza();
        manda(root.dataset.url, { testo: testo });
    }

    function intero(si) { root.classList.toggle('is-full', !!si); sessionStorage.setItem('jcFull', si ? '1' : ''); }
    function apri(daBanda) {
        if (!daBanda && stato() === 'spento') return false; // da spento i tasti «Crea» aprono la finestra del consenso
        panel.hidden = false; root.classList.add('is-open'); nuovi = 0;
        document.getElementById('jc-new').hidden = true;
        sessionStorage.setItem('jcAperta', '1');
        intesta();
        if (!caricato) carica();
        giu();
        // sul telefono niente tastiera da sola all'apertura: si apre quando tocchi il campo
        if (!telefono()) setTimeout(function () { input.focus({ preventScroll: true }); }, 50);
        ritmo();
        return true;
    }
    function riduci() {
        panel.hidden = true; root.classList.remove('is-open', 'is-typing'); intero(false); zitto();
        sessionStorage.setItem('jcAperta', '');
        ritmo();
    }
    function ritmo() { clearInterval(timer); timer = setInterval(carica, panel.hidden ? 30000 : 6000); }
    function attiva() {
        var d = document.getElementById('mj-crea');
        if (d && d.showModal) { riduci(); d.showModal(); }
    }
    window.juniorChat = { apri: apri, riduci: riduci };

    // Tastiera del telefono (Max 21/12/2026): la chat misura lo spazio libero sopra la tastiera e ci sta dentro;
    // mentre scrivi va a tutta altezza (solo telefono, mai su PC) e torna com'era quando chiudi la tastiera.
    var vv = window.visualViewport;
    function telefono() { return window.matchMedia('(pointer: coarse) and (max-width: 1024px)').matches; }
    function adatta() {
        if (!vv) return;
        var sotto = Math.max(0, Math.round(window.innerHeight - vv.height - vv.offsetTop));
        root.style.setProperty('--jc-kb', sotto + 'px');
        root.style.setProperty('--jc-vh', Math.round(vv.height) + 'px');
        root.style.setProperty('--jc-top', Math.round(vv.offsetTop) + 'px');
        if (!panel.hidden) giu();
    }
    if (vv) { vv.addEventListener('resize', adatta); vv.addEventListener('scroll', adatta); adatta(); }
    var chiudiScrittura = null;
    input.addEventListener('focus', function () {
        clearTimeout(chiudiScrittura);
        if (!telefono()) return;
        root.classList.add('is-typing');
        adatta();
        setTimeout(function () { adatta(); giu(); }, 300); // la tastiera finisce di aprirsi
    });
    input.addEventListener('blur', function () {
        // un attimo di attesa: toccando «Invia» o il microfono la chat non deve saltare
        chiudiScrittura = setTimeout(function () { root.classList.remove('is-typing'); adatta(); }, 250);
    });
    // «Invia» e microfono non chiudono la tastiera
    [form.querySelector('.jc-send'), mic].forEach(function (b) { if (b) b.addEventListener('mousedown', function (e) { e.preventDefault(); }); });

    document.getElementById('jc-fab').addEventListener('click', function () { apri(true); });
    document.getElementById('jc-riduci').addEventListener('click', riduci);
    document.getElementById('jc-full').addEventListener('click', function () { intero(!root.classList.contains('is-full')); });
    root.querySelector('[data-mj-attiva]').addEventListener('click', attiva);
    form.addEventListener('submit', function (e) { e.preventDefault(); invia(input.value); });
    function alza() { input.style.height = 'auto'; input.style.height = Math.min(input.scrollHeight, 120) + 'px'; }
    input.addEventListener('input', alza);
    input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); invia(input.value); } });

    // la fascia in alto della home (e ogni [data-junior-apri]) apre la chat, anche da tastiera
    document.addEventListener('click', function (e) {
        if (e.target.closest('[data-junior-apri]')) { e.preventDefault(); apri(true); }
    });
    document.addEventListener('keydown', function (e) {
        var b = e.target.closest && e.target.closest('[data-junior-apri]');
        if (b && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); apri(true); }
    });

    // Voce: risposte lette ad alta voce e dettatura col microfono
    // Il tasto dice cosa succede adesso, con la scritta (Max 20/12/2026: col solo 🔇 si accendeva la voce volendola spegnere)
    function segnaVoce() {
        voceBtn.firstChild.nodeValue = voce ? '🔊 ' : '🔇 ';
        voceBtn.querySelector('.jc-voce__t').textContent = voce ? T.voceSi : T.voceNo;
        voceBtn.setAttribute('aria-pressed', voce ? 'true' : 'false');
        voceBtn.title = voce ? T.voceSpegni : T.voceAccendi;
        voceBtn.setAttribute('aria-label', voceBtn.title);
    }
    function zitto() { try { if (window.speechSynthesis) speechSynthesis.cancel(); } catch (e) {} }
    function leggi(t) {
        // si ricontrolla ogni volta: spenta in un'altra pagina o scheda = resta muta
        voce = localStorage.getItem('jcVoce') === '1';
        if (!window.speechSynthesis || !voce || panel.hidden) return;
        try { speechSynthesis.cancel(); var u = new SpeechSynthesisUtterance(t); u.lang = lingua; speechSynthesis.speak(u); } catch (e) {}
    }
    if (window.speechSynthesis) {
        segnaVoce();
        voceBtn.addEventListener('click', function () { voce = !voce; localStorage.setItem('jcVoce', voce ? '1' : '0'); segnaVoce(); if (!voce) zitto(); });
        window.addEventListener('storage', function (e) { if (e.key === 'jcVoce') { voce = e.newValue === '1'; segnaVoce(); if (!voce) zitto(); } });
        window.addEventListener('pagehide', zitto);
    } else { voceBtn.hidden = true; }
    var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (SR) {
        mic.hidden = false;
        var rec = null;
        mic.addEventListener('click', function () {
            if (rec) { rec.stop(); return; }
            rec = new SR(); rec.lang = lingua; rec.interimResults = true;
            mic.classList.add('is-on'); input.placeholder = T.ascolto;
            rec.onresult = function (ev) {
                var t = ''; for (var i = 0; i < ev.results.length; i++) t += ev.results[i][0].transcript;
                input.value = t; alza();
                if (ev.results[ev.results.length - 1].isFinal) { rec.stop(); invia(t); }
            };
            rec.onend = rec.onerror = function () { mic.classList.remove('is-on'); rec = null; intesta(); };
            rec.start();
        });
    }

    intesta();
    // la chat non sparisce cambiando pagina: se era aperta si riapre (e a schermo intero se Muse lavorava)
    // nella pagina di una bozza la chat resta un'icona: prima si guarda l'anteprima
    if (document.querySelector('.bz')) sessionStorage.setItem('jcAperta', '');
    if (sessionStorage.getItem('jcAperta') === '1') { apri(true); if (sessionStorage.getItem('jcFull') === '1') intero(true); }
    else { carica(); ritmo(); }
})();
</script>
@endonce
@endif
