@extends('layouts.admin')

@section('title', __('Pagamenti — :nome', ['nome' => $tenant->name]))

@php $eur = fn (int $c) => \App\Support\PayPerUse::euro($c); @endphp

@section('content')
<style>
    .cr { max-width: 560px; margin: 0 auto; }
    .cr-hero { text-align: center; padding: 22px 16px; border-radius: 22px; color: #fff; background: linear-gradient(135deg, #4f46e5, #a855f7); margin-bottom: 18px; }
    .cr-hero b { display: block; font-size: 1.6rem; line-height: 1.2; }
    .cr-hero small { display: block; opacity: .9; margin-top: 6px; font-weight: 600; }
    .cr-wait { background: #fff7e6; border: 1px solid #fde4b0; border-radius: 16px; padding: 14px 16px; margin-bottom: 18px; }
    .cr-wait p { margin: 0; }
    .cr-cta { width: 100%; min-height: 56px; font-size: 1.05rem; }
    .cr-card { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 16px; border-radius: 16px; background: #f0fdf4; color: #166534; font-weight: 700; margin-bottom: 18px; }
    .cr-prices { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-bottom: 18px; text-align: center; }
    .cr-prices div { background: #f6f7fb; border-radius: 14px; padding: 10px 4px; }
    .cr-prices small { display: block; color: #64748b; font-size: .78rem; }
    .cr-prices b { font-size: 1.05rem; }
    .cr-log { list-style: none; margin: 0; padding: 0; }
    .cr-log li { display: flex; justify-content: space-between; gap: 10px; padding: 10px 0; border-bottom: 1px solid #f1f5f9; font-size: .92rem; }
    .cr-log b { white-space: nowrap; }
    .cr-top { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-bottom: 8px; }
    .cr-top .btn { width: 100%; min-height: 52px; font-size: 1.05rem; }
    .cr-custom { display: flex; gap: 8px; margin-bottom: 6px; }
    .cr-custom input, .cr-custom select { flex: 1; min-height: 48px; border: 2px solid #e2e3ea; border-radius: 12px; padding: 8px 12px; font-size: 1rem; min-width: 0; }
    .cr-note { color: #64748b; font-size: .85rem; margin: 0 0 14px; }
    .cr-more { background: #f6f7fb; border-radius: 16px; padding: 12px 14px; margin-bottom: 18px; }
    .cr-more summary { cursor: pointer; font-weight: 700; }
    .cr-more p { margin: 10px 0; }
    .cr-invito { background: #fdf4ff; border: 1px solid #f5d0fe; border-radius: 16px; padding: 14px 16px; margin-bottom: 18px; }
    .cr-invito h2 { font-size: 1.05rem; margin: 0 0 6px; }
    .cr-invito p { margin: 0 0 10px; }
    .cr-invito input { width: 100%; min-height: 48px; border: 2px solid #e2e3ea; border-radius: 12px; padding: 8px 12px; font-size: .95rem; margin-bottom: 8px; box-sizing: border-box; }
    .cr-invito-tasti { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
    .cr-invito-tasti .btn { min-height: 48px; width: 100%; display: flex; align-items: center; justify-content: center; }
    @media (max-width: 420px) { .cr-prices { grid-template-columns: repeat(2, 1fr); } }
</style>

<div class="card cr">
    <h1 style="margin:0 0 14px">{{ __('Pagamenti') }}</h1>

    @if (session('status'))<p class="alert">{{ session('status') }}</p>@endif
    @if (session('success'))<p class="alert">{{ session('success') }}</p>@endif
    @error('credit')<p class="error">{{ $message }}</p>@enderror

    {{-- Due saldi separati (Max 19/12/2026): euro per pubblicare, token per farsi aiutare da Max Junior --}}
    <p class="cr-label">{{ __('Credito € per pubblicare') }}</p>
    <div class="cr-hero" style="{{ $credit < 0 ? 'background:linear-gradient(135deg,#dc2626,#f97316)' : '' }}">
        <b>{{ $eur($credit) }}</b>
        <small>
            @if ($credit < 0)
                {{ __('Credito finito: stai usando il fido (:n rimasti). Ricarica per saldare.', ['n' => $eur($overdraft + $credit)]) }}
            @else
                {{ __('Il tuo credito · ogni cosa a 1 € si scala da qui') }}
            @endif
        </small>
    </div>

    <p class="cr-note">{{ __('I 15 € in regalo non scadono. Quando il credito finisce ricarichi da 5 €: quello che è già online resta online.') }}</p>

    <p class="cr-label">{{ __('Token Max Junior per farti aiutare') }}</p>
    <div class="cr-token" id="token-max-junior">
        <b>{{ number_format($token['totale'], 0, ',', '.') }} <small>{{ __('token') }}</small></b>
        @if ($token['regalo'] > 0)
            <span>🎁 {{ __(':n in regalo, scadono il :data', ['n' => $token['regalo'], 'data' => $token['scade_il']->translatedFormat('j F Y')]) }}</span>
        @endif
        @if ($token['pagati'] > 0)<span>{{ __(':n token pagati, senza scadenza', ['n' => $token['pagati']]) }}</span>@endif
        <small>{{ __('Prima di ogni lavoro Max Junior ti mostra quanti token servono al massimo; li scala solo quando ti consegna la bozza. Se finiscono si ferma solo il lavoro nuovo: quello che è online resta online.') }}</small>
        <div class="cr-token__packs">
            @foreach (\App\Support\TokenMaxJunior::pacchetti() as $euro => $quanti)
                <span class="{{ $euro === 50 ? 'is-hot' : '' }}"><b>{{ $quanti }}</b> {{ __('token') }} · {{ $euro }} €@if ($euro === 50)<em>{{ __('consigliata') }}</em>@endif</span>
            @endforeach
        </div>
        @unless (\App\Support\TokenMaxJunior::ricaricheAttive())
            <small>{{ __('Le ricariche dei token si apriranno dopo la verifica di IVA e fatturazione: per ora usi i token in regalo.') }}</small>
        @endunless
    </div>

    @if ($gameLocked > 0)
        <div class="cr-wait">
            <p>{!! __('🎮 Hai altri <strong>:primo</strong> vinti ai giochi di piramide35.com. Dei buoni dei giochi ne puoi usare :secondo subito: <strong>il resto si sblocca con una ricarica da :terzo</strong>.', ['primo' => e($eur($gameLocked)), 'secondo' => e($eur($gameFree)), 'terzo' => e($eur($topUpMin))]) !!}</p>
        </div>
    @endif

    @if ($pending)
        <div class="cr-wait">
            <p>{!! __('Per pubblicare <strong>«:primo»</strong>: <strong>:secondo</strong>.', ['primo' => e($pending['title']), 'secondo' => e($eur($pendingPrice))]) !!}</p>
            @if ($canPayPending)
                <form method="POST" action="{{ route('admin.credit.publish', $tenant) }}" style="margin-top:10px">@csrf
                    <button class="btn cr-cta" type="submit" data-busy="{{ __('Pubblico…') }}">{{ __('🚀 Pubblica ora') }}</button>
                </form>
            @else
                <p style="margin-top:6px">{{ __('Ricarica il credito qui sotto (da :primo): poi si pubblica da solo.', ['primo' => $eur($topUpMin)]) }}</p>
            @endif
        </div>
    @endif

    @if ($welcomeDenied)<p class="cr-note">{{ __('Il credito in regalo vale una volta per titolare: l\'hai già avuto con un\'altra attività. Se è un errore scrivi a :primo.', ['primo' => config('company.email')]) }}</p>@endif

    @if ($premiumOn)
        @php
            $premiumUntil = ! empty($premium['until']) ? \Illuminate\Support\Carbon::parse($premium['until'])->timezone(config('app.timezone'))->format('d/m/Y') : null;
            $perks = function (array $p) use ($eur) {
                $l = [__('<b>:n</b> promo, prodotti e servizi al mese', ['n' => e($p['items'])]), e(__('Sito web incluso'))];
                if ($p['addons']) $l[] = e(__('SEO, «Fatti trovare dall\'IA» e segnalazione a Google e Bing'));
                if ($p['langs'] >= 99) $l[] = e(__('Tutte le lingue del sito'));
                elseif ($p['langs'] > 0) $l[] = e(__(':n lingue del sito', ['n' => $p['langs']]));
                if (! empty($p['vetrina'])) $l[] = e(__('Vetrina del magazzino e fino a 5.000 prodotti'));
                if ($p['done_for_you']) $l[] = e(__('«Lo facciamo noi»: sito e prime promo'));
                if ($p['priority']) $l[] = e(__('Assistenza prioritaria'));
                return $l;
            };
        @endphp
        <style>
            .pk-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: 10px; margin-bottom: 18px; }
            .pk { border: 2px solid #fde4b0; background: #fffaf0; border-radius: 18px; padding: 14px; }
            .pk.best { border-color: #f59e0b; }
            .pk h3 { margin: 0; font-size: 1.1rem; }
            .pk .pr { font-size: 1.3rem; font-weight: 800; margin: 2px 0 6px; }
            .pk ul { margin: 0 0 10px 18px; padding: 0; font-size: .92rem; display: grid; gap: 3px; }
            .pk form { display: flex; gap: 8px; }
            .pk select { flex: 1; min-width: 0; min-height: 46px; border: 2px solid #e2e3ea; border-radius: 12px; padding: 6px 10px; font-size: .95rem; background: #fff; }
            .pk-on { border-radius: 18px; padding: 16px; margin-bottom: 18px; background: linear-gradient(135deg,#f59e0b,#f97316); color: #fff; }
        </style>

        @if ($package)
            <div class="pk-on">
                <b style="font-size:1.15rem">{{ __(':primo :secondo attivo fino al :terzo', ['primo' => $package['stars'], 'secondo' => $package['label'], 'terzo' => $premiumUntil]) }}</b>
                <p style="margin:6px 0">{!! __('Questo mese ti restano <b>:primo</b> pubblicazioni incluse su :secondo; dopo, :terzo l\'una.', ['primo' => e($packageItemsLeft), 'secondo' => e($package['items']), 'terzo' => e($eur($overCents))]) !!}</p>
                <form method="POST" action="{{ route('admin.credit.premium.renewal', $tenant) }}">@csrf
                    @if (! empty($premium['renew']))
                        <p style="margin:0 0 8px;font-size:.9rem">{{ __('Si rinnova da solo dal credito.') }}</p>
                        <button type="submit" class="btn btn-secondary" style="width:100%;min-height:46px">{{ __('Non rinnovare') }}</button>
                    @else
                        <input type="hidden" name="renew" value="1">
                        <p style="margin:0 0 8px;font-size:.9rem">{{ __('Non si rinnova: dopo il :primo paghi :secondo a pubblicazione per un mese, poi 1 €.', ['primo' => $premiumUntil, 'secondo' => $eur($exitCents)]) }}</p>
                        <button type="submit" class="btn btn-secondary" style="width:100%;min-height:46px">{{ __('Rinnova da solo') }}</button>
                    @endif
                </form>
            </div>
        @endif

        <details class="cr-more" @if (! $package) open @endif>
            <summary>⭐ {{ $package ? __('Cambia o allunga il pacchetto') : __('Pubblichi tanto? Scegli un pacchetto') }}</summary>
            <p class="cr-note" style="margin-top:8px">{{ __('Facoltativo: senza pacchetto paghi solo quello che pubblichi. Si paga solo con soldi ricaricati (adesso :n), non col credito in regalo o dei giochi. Si rinnova da solo e lo fermi quando vuoi. Più mesi insieme costano meno.', ['n' => $eur($recharged)]) }}@if ($package) {{ __('Se cambi pacchetto, la parte non usata di quello di adesso torna nel credito.') }}@endif</p>
            @if ($premiumExit)<p style="font-weight:700">{{ __('Adesso paghi :primo a pubblicazione (sei uscito da un pacchetto da poco).', ['primo' => $eur($exitCents)]) }}</p>@endif
            <div class="pk-grid">
                @foreach ($plans as $key => $p)
                    <div class="pk {{ $key === 'premium' ? 'best' : '' }}">
                        <h3>{{ $p['stars'] }} {{ $p['label'] }}</h3>
                        <div class="pr">{!! __(':primo <small style="font-size:.8rem;font-weight:600">al mese</small>', ['primo' => e($eur($p['cents']))]) !!}</div>
                        <ul>@foreach ($perks($p) as $perk)<li>{!! $perk !!}</li>@endforeach</ul>
                        <form method="POST" action="{{ route('admin.credit.premium', $tenant) }}">@csrf
                            <input type="hidden" name="plan" value="{{ $key }}">
                            <select name="months" aria-label="{{ __('Per quanti mesi') }}">
                                @foreach ($monthOptions as $m => $disc)
                                    <option value="{{ $m }}">{{ $m }} {{ $m === 1 ? __('mese') : __('mesi') }} · {{ $eur(\App\Support\Packages::priceCents($key, $m)) }}{{ $disc ? ' (−'.$disc.'%)' : '' }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn" data-busy="{{ __('Attivo…') }}">{{ __('Attiva') }}</button>
                        </form>
                    </div>
                @endforeach
            </div>
            <p class="cr-note">{{ __('Oltre le pubblicazioni del mese: :primo l\'una. Gli annunci sono sempre gratis.', ['primo' => $eur($overCents)]) }}</p>
        </details>
    @endif

    @if ($tenant->type !== 'privato')
        @php($sitoNoi = \App\Support\SitoFattoDaNoi::preso($tenant))
        <a href="{{ route('admin.sito-noi.show', $tenant) }}" class="cr-card" style="background:#ecfeff;color:#0f766e;text-decoration:none">
            <span>🛠️ {{ $sitoNoi ? __('Sito fatto da noi: rinnovo :data', ['data' => \App\Support\SitoFattoDaNoi::scade($tenant)?->timezone(config('app.timezone'))->format('d/m/Y')]) : __('Il sito te lo facciamo noi: :prezzo + IVA, con :regalo in regalo', ['prezzo' => $eur(\App\Support\SitoFattoDaNoi::nettoCents()), 'regalo' => $eur(\App\Support\SitoFattoDaNoi::regaloCents())]) }}</span><span aria-hidden="true">›</span>
        </a>
    @endif

    <h2 style="font-size:1rem;margin:0 0 8px">{{ __('Ricarica il credito') }}</h2>
    <div class="cr-top">
        @foreach ([5, 10, 20] as $amount)
            @if ($amount * 100 >= $topUpMin)
                <form method="POST" action="{{ route('admin.credit.topup', $tenant) }}">@csrf
                    <input type="hidden" name="amount" value="{{ $amount }}">
                    <button type="submit" class="btn" data-busy="{{ __('Apro…') }}">+ {{ $amount }} €</button>
                </form>
            @endif
        @endforeach
    </div>
    <form method="POST" action="{{ route('admin.credit.topup', $tenant) }}" class="cr-custom">@csrf
        <input type="number" name="amount" min="{{ $topUpMin / 100 }}" max="500" step="1" placeholder="Altro importo (da {{ $topUpMin / 100 }} €)" inputmode="numeric">
        <button type="submit" class="btn btn-secondary" data-busy="{{ __('Apro…') }}">{{ __('Ricarica') }}</button>
    </form>
    <p class="cr-note">{{ __('Paghi subito con la carta sulla pagina sicura di Stripe. Ricevuta per email a te e a noi.') }}</p>

    <form method="POST" action="{{ route('voucher.redeem') }}" class="cr-custom" style="margin-top:4px">@csrf
        <input type="hidden" name="attivita" value="{{ $tenant->slug }}">
        <input type="text" name="codice" maxlength="80" placeholder="{{ __('🎁 Hai un codice buono?') }}" autocapitalize="characters" autocomplete="off" spellcheck="false" required value="{{ old('codice') }}">
        <button type="submit" class="btn btn-secondary">{{ __('Usa') }}</button>
    </form>
    @error('codice')<p class="error">{{ $message }}</p>@enderror
    <p class="cr-note">{{ __('I buoni vinti ai giochi di piramide35.com diventano credito: :primo si usano subito, il resto dopo la prima ricarica da :secondo.', ['primo' => $eur($gameFree), 'secondo' => $eur($topUpMin)]) }}</p>

    <details class="cr-more" @if ($credit < 0) open @endif>
        <summary>{{ __('Altri modi per pagare') }}</summary>
        @if ($cardEnabled || $toBill > 0)
        <p>{!! __('<strong>💳 Carta salvata, paghi dopo:</strong> quando il credito finisce, quello che pubblichi lo paghi dopo :primo giorni, tutto insieme.', ['primo' => e($billDays)]) !!}</p>
        @if ($hasCard)
            <div class="cr-card"><span>💳 {{ ucfirst($card['brand'] ?? 'Carta') }} •••• {{ $card['last4'] ?? '' }}</span><span>✓</span></div>
            @if ($toBill > 0)
                <p>{!! __('Da pagare sulla carta: <strong>:primo</strong> il :secondo.', ['primo' => e($eur($toBill)), 'secondo' => e(\Illuminate\Support\Carbon::parse($nextBill)->timezone(config('app.timezone'))->format('d/m/Y'))]) !!}</p>
            @endif
        @endif
        @if (! empty($card['failed']))
            <p class="error">{{ __('L\'ultimo addebito non è andato a buon fine: aggiungi un\'altra carta.') }}</p>
        @endif
        @if ($cardEnabled)
        <form method="POST" action="{{ route('admin.credit.checkout', $tenant) }}" style="margin-bottom:12px">@csrf
            <button type="submit" class="btn btn-secondary" style="width:100%;min-height:48px" data-busy="{{ __('Apro…') }}">{{ $hasCard ? __('Cambia carta') : __('Salva la carta') }}</button>
        </form>
        @endif
        @endif
        <p>{!! __('<strong>🏦 Bonifico o contanti:</strong> scrivi a <a href="mailto::primo?subject=:secondo">:terzo</a> con il nome dell\'attività: segniamo noi la ricarica e ti arriva la ricevuta.', ['primo' => e(config('company.email')), 'secondo' => e(rawurlencode('Ricarica credito '.$tenant->name)), 'terzo' => e(config('company.email'))]) !!}</p>
        @if ($overdraft > 0)<p>{!! __('<strong>⏳ Credito finito?</strong> Puoi andare avanti lo stesso fino a :primo (fido): ti avvisiamo per email e saldi con la prossima ricarica.', ['primo' => e($eur($overdraft))]) !!}</p>@endif
    </details>

    @if (auth()->user()?->isSuperAdmin())
        <form method="POST" action="{{ route('admin.credit.manual', $tenant) }}" class="cr-custom" style="margin-top:12px">@csrf
            <input type="number" name="amount" min="1" max="5000" step="0.5" placeholder="{{ __('€ ricevuti') }}" required>
            <select name="method"><option value="bonifico">{{ __('Bonifico') }}</option><option value="contanti">{{ __('Contanti') }}</option><option value="regalo">{{ __('Regalo') }}</option></select>
            <button type="submit" class="btn btn-secondary">{{ __('Segna ricarica') }}</button>
        </form>
    @endif

    <div class="cr-prices" aria-label="{{ __('Quanto costa pubblicare adesso') }}">
        <div>{!! __('<small>Annuncio</small><b>Gratis</b>') !!}</div>
        @foreach (\App\Support\PayPerUse::KINDS as $kind => $label)
            <div><small>{{ ucfirst(__($label)) }}</small><b>{{ $prices[$kind] === 0 ? (\App\Support\Packages::active($tenant) ? __('Incluso nel pacchetto') : __('Gratis adesso')) : $eur($prices[$kind]) }}</b></div>
        @endforeach
    </div>

    <p style="margin:0 0 18px">@include('layouts.partials.costs-link')</p>

    @php($invitoLink = \App\Support\Invito::link($tenant))
    @php($invitoConto = \App\Support\Invito::conteggio($tenant))
    <div class="cr-invito" id="invita">
        <h2>{{ __('🎁 Invita un amico: :n a te', ['n' => $eur(\App\Support\Invito::premioCents())]) }}</h2>
        <p>{{ __('Manda il tuo link a un\'attività che conosci. Quando si fa il sito e fa la prima ricarica, ricevi :n di credito.', ['n' => $eur(\App\Support\Invito::premioCents())]) }}</p>
        <input type="text" readonly value="{{ $invitoLink }}" aria-label="{{ __('Il tuo link d\'invito') }}" onclick="this.select()">
        <div class="cr-invito-tasti">
            <a class="btn" href="https://wa.me/?text={{ rawurlencode(\App\Support\Invito::testoWhatsApp($tenant)) }}" target="_blank" rel="noopener">{{ __('Manda su WhatsApp') }}</a>
            <button type="button" class="btn btn-secondary" onclick="navigator.clipboard.writeText('{{ $invitoLink }}').then(() => { this.textContent = '{{ __('Copiato ✓') }}'; })">{{ __('Copia il link') }}</button>
        </div>
        @if ($invitoConto['invitati'] > 0)
            <p class="cr-note" style="margin:8px 0 0">{{ __('Amici arrivati dal tuo link: :a · premi ricevuti: :b', ['a' => $invitoConto['invitati'], 'b' => $invitoConto['premiati']]) }}</p>
        @endif
    </div>

    @if ($entries->isNotEmpty())
        <h2 style="font-size:1rem;margin:0 0 6px">{{ __('Movimenti') }}</h2>
        <ul class="cr-log">
            @foreach ($entries as $e)
                <li>
                    <span>{{ $e->description }}<br><small style="color:#94a3b8">{{ $e->created_at->timezone(config('app.timezone'))->format('d/m/Y') }}</small></span>
                    <b>
                        @if ($e->reason === 'included') {{ __('Incluso') }}
                        @elseif ($e->reason === 'premium') ⭐ Premium
                        @elseif (in_array($e->reason, ['topup', 'gift', 'voucher', 'premium_refund'], true)) <span style="color:#16a34a">+ {{ $eur($e->amount_cents) }}</span>
                        @elseif ($e->status === 'credit') − {{ $eur($e->amount_cents) }}
                        @elseif ($e->status === 'owed') − {{ $eur($e->amount_cents) }} <small>{{ __('(fido)') }}</small>
                        @elseif ($e->status === 'billed') ✓ {{ $eur($e->amount_cents) }}
                        @else {{ $eur($e->amount_cents) }} <small>{{ __('(carta)') }}</small>
                        @endif
                    </b>
                </li>
            @endforeach
        </ul>
    @endif
</div>
@endsection
