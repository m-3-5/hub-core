{{--
    Il cerchio dei token di Junior intorno all'avatar (Max 21/12/2026), come l'indicatore di Claude:
    si riempie con i token usati; toccandolo si vede quanti ne restano e quando scadono.
    Parametri: $tenant, $avatar (html dell'avatar già pronto), $misura ('grande' | 'piccolo').
--}}
@php($ct = \App\Support\TokenMaxJunior::cerchio($tenant))
@if ($ct === null)
    {!! $avatar !!}
@else
    @php($ctId = 'ct-'.$tenant->id.'-'.($misura ?? 'grande'))
    <span class="ct ct--{{ $misura ?? 'grande' }} @if ($ct['restano'] === 0) ct--finiti @elseif ($ct['usati_pct'] >= 80) ct--pochi @endif" style="--ct-usato: {{ $ct['usati_pct'] }}">
        <button type="button" class="ct__ring" aria-expanded="false" aria-controls="{{ $ctId }}"
            aria-label="{{ __('Token di Junior: ne restano :n su :tot', ['n' => $ct['restano'], 'tot' => $ct['capienza']]) }}"
            onclick="event.preventDefault();event.stopPropagation();var p=document.getElementById('{{ $ctId }}');p.hidden=!p.hidden;this.setAttribute('aria-expanded',String(!p.hidden))">
            {!! $avatar !!}
        </button>
        <span class="ct__pop" id="{{ $ctId }}" hidden role="dialog" aria-label="{{ __('Token di Junior') }}">
            <b class="ct__big">{{ $ct['restano'] }} <small>/ {{ $ct['capienza'] }}</small></b>
            <span class="ct__lbl">{{ __('Token di Junior rimasti') }}</span>
            <span class="ct__bar"><i style="width: {{ 100 - $ct['usati_pct'] }}%"></i></span>
            @if ($ct['regalo'] > 0)
                <span class="ct__row">🎁 {{ __(':n in regalo · scadono il :data', ['n' => $ct['regalo'], 'data' => $ct['scade_il']->timezone(config('app.timezone'))->format('d/m/Y')]) }}</span>
            @endif
            @if ($ct['pagati'] > 0)
                <span class="ct__row">✓ {{ __(':n pagati · non scadono', ['n' => $ct['pagati']]) }}</span>
            @endif
            @if ($ct['restano'] === 0)
                <span class="ct__row">{{ __('Token finiti: ora ti risponde Max automatico.') }}</span>
            @endif
            <span class="ct__row ct__muted">{{ \App\Support\TokenMaxJunior::ricaricheAttive() ? __('Ricarica dalla pagina Pagamenti.') : __('Ricariche: presto disponibili.') }}</span>
        </span>
    </span>
    @once
        <style>
            .ct { position: relative; display: inline-grid; flex: none; }
            .ct__ring { position: relative; display: grid; place-items: center; padding: 4px; border: 0; margin: 0; cursor: pointer; font: inherit; color: inherit;
                border-radius: 22px; background: conic-gradient(var(--ct-col, #6366f1) calc(var(--ct-usato) * 1%), color-mix(in srgb, var(--ct-col, #6366f1) 18%, #e2e8f0) 0); }
            .ct--piccolo .ct__ring { padding: 3px; border-radius: 15px; }
            .ct--pochi { --ct-col: #f59e0b; }
            .ct--finiti { --ct-col: #dc2626; }
            .ct__ring > * { box-shadow: 0 0 0 2px #fff; }
            .ct__pop { position: absolute; z-index: 60; top: calc(100% + 8px); left: 0; width: min(270px, calc(100vw - 32px)); display: grid; gap: 6px; padding: 14px 16px;
                background: #fff; color: #0f172a; border-radius: 16px; box-shadow: 0 14px 40px rgba(15,23,42,.22); text-align: left; font-size: .9rem; font-weight: 400; }
            .ct__pop[hidden] { display: none; }
            .ct__big { font-size: 1.7rem; line-height: 1; font-weight: 800; }
            .ct__big small { font-size: .95rem; color: #64748b; font-weight: 600; }
            .ct__lbl { color: #64748b; font-size: .82rem; }
            .ct__bar { height: 8px; border-radius: 4px; background: #e2e8f0; overflow: hidden; margin: 2px 0 4px; }
            .ct__bar i { display: block; height: 100%; background: var(--ct-col, #6366f1); border-radius: 4px; }
            .ct__muted { color: #94a3b8; font-size: .82rem; }
        </style>
        <script>
            document.addEventListener('click', function (e) {
                document.querySelectorAll('.ct__pop:not([hidden])').forEach(function (p) {
                    if (! p.parentNode.contains(e.target)) { p.hidden = true; var b = p.parentNode.querySelector('.ct__ring'); if (b) b.setAttribute('aria-expanded', 'false'); }
                });
            });
        </script>
    @endonce
@endif
