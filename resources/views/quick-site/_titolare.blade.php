{{-- «Sei il titolare?» (Max 27/12/2026): codice WhatsApp al numero della scheda, oppure lo controlla Max. --}}
@php
    $tel = (string) $r->scheda->telefono;
    $finale = substr(preg_replace('/\D/', '', $tel), -3);
@endphp
<section class="dn-info" id="titolare" style="margin:18px 0;border:2px solid var(--c)">
    @if (session('titolare_ok') || $r->stato === 'approvata')
        <div>✅ <b>{{ session('titolare_ok') ?: __('Fatto! La scheda di :nome ora è tua.', ['nome' => $r->scheda->nome]) }}</b></div>
    @elseif ($r->aperta() && $r->codice_inviato_at)
        <div>🔑 <b>{{ __('Sei il titolare di :nome?', ['nome' => $r->scheda->nome]) }}</b></div>
        <div>{{ __('Ti abbiamo mandato un codice su WhatsApp al numero della scheda (finisce con :fine). Scrivilo qui:', ['fine' => $finale]) }}</div>
        @if (session('titolare_info'))<div>{{ session('titolare_info') }}</div>@endif
        @error('codice')<div style="color:#b42318;font-weight:700">{{ $message }}</div>@enderror
        <form method="POST" action="{{ route('titolare.codice', $r) }}" style="display:grid;gap:10px">@csrf
            <label class="qs-field"><input name="codice" inputmode="numeric" autocomplete="one-time-code" maxlength="7" placeholder="······" required aria-label="{{ __('Codice di 6 cifre') }}" style="letter-spacing:.5em;text-align:center;font-size:1.6rem;font-weight:800"></label>
            <button class="qs-btn" type="submit">{{ __('Conferma il codice') }}</button>
        </form>
        <form method="POST" action="{{ route('titolare.nuovo-codice', $r) }}">@csrf
            <button class="qs-btn qs-btn--light" type="submit">{{ __('Non è arrivato? Mandane un altro') }}</button>
        </form>
    @elseif ($r->aperta())
        <div>🔑 <b>{{ __('Sei il titolare di :nome?', ['nome' => $r->scheda->nome]) }}</b></div>
        <div>{{ __('Lo controlliamo noi (di solito con una telefonata al numero della scheda) e ti avvisiamo per email.') }}</div>
    @endif
</section>
