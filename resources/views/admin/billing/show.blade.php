@extends('layouts.admin')

@section('title', __('Abbonamento — :nome', ['nome' => $tenant->name]))

@section('content')
<div class="card" style="max-width:720px">
    <h1 style="margin:0 0 8px">{{ __('Abbonamento Hub Core') }}</h1>
    <p style="margin:0 0 20px;color:#666">{{ __('Gestisci l\'abbonamento di :primo per continuare a usare Hub Core dopo la demo gratuita.', ['primo' => $tenant->name]) }}</p>

    @error('billing')
        <p class="error">{{ $message }}</p>
    @enderror

    @if (request('checkout') === 'success')
        <p class="alert">{{ __('Pagamento ricevuto! L\'abbonamento sarà attivo a breve (di solito pochi secondi).') }}</p>
    @elseif (request('checkout') === 'cancelled')
        <p class="alert alert-warning">{{ __('Pagamento annullato — nessun addebito effettuato.') }}</p>
    @endif

    <div style="background:#f6f7fb;border-radius:12px;padding:20px;margin-bottom:24px">
        @if ($tenant->hasActiveSubscription())
            <p style="margin:0;color:#2e7d32;font-weight:600">{{ __('✓ Abbonamento :primo attivo (:secondo)', ['primo' => $tiers[$tenant->tier()]['label'], 'secondo' => $tenant->billing_interval === 'year' ? 'annuale' : 'mensile']) }}</p>
        @elseif ($tenant->isFreeTier())
            <p style="margin:0;color:#2e7d32;font-weight:600">{{ __('✓ Piano gratuito Privato — nessuna scadenza') }}</p>
            <p style="margin:8px 0 0;font-size:.9rem;color:#666">
                {{ __('Incluse :primo promo al mese gratis (:secondo rimaste questo mese) — oltre la quota, ogni promo extra è a pagamento (vedi registro sotto).', ['primo' => \App\Support\TenantPromoQuota::includedLimit($tenant), 'secondo' => \App\Support\TenantPromoQuota::remaining($tenant)]) }}
            </p>
        @elseif ($tenant->onTrial())
            <p style="margin:0;font-weight:600">{{ __('Prova gratuita — :primo giorni rimasti (fino al :secondo)', ['primo' => $tenant->trialDaysRemaining(), 'secondo' => $tenant->trial_ends_at->format('d/m/Y')]) }}</p>
            <p style="margin:6px 0 0;font-size:.9rem;color:#666">{{ __('Non devi fare nulla ora. Alla fine ti chiediamo solo l\'euro di lancio per continuare.') }}</p>
        @else
            <p style="margin:0;color:#c62828;font-weight:600">{{ __('La prova gratuita è finita — attiva con :primo € per continuare', ['primo' => config('services.hub_billing.launch_offer_price_eur')]) }}</p>
        @endif
    </div>

    @if ($tenant->isFreeTier())
        {{-- Niente pulsanti abbonamento hub per i privati: il loro modello è a quota, non a canone fisso --}}
    @elseif ($androidApp ?? false)
        <p style="color:#666">{{ __('Questo pagamento non si può fare dall\'app Android.') }}</p>
    @elseif (! $configured)
        <p style="color:#666">{{ __('La fatturazione non è ancora attiva — contatta il team Hub Core.') }}</p>
    @elseif (! $tenant->hasActiveSubscription())
        <div style="background:linear-gradient(135deg,#eef2ff,#fdf2f8);border:2px solid #c7d2fe;border-radius:16px;padding:20px;margin-bottom:18px">
            <strong style="font-size:1.1rem">{{ __('🎉 Offerta di lancio: attiva con :primo €', ['primo' => config('services.hub_billing.launch_offer_price_eur')]) }}</strong>
            <p style="margin:6px 0 14px;color:#444;font-size:.92rem">{{ __('Paghi :primo € adesso (tutti i moduli inclusi). Poi hai :secondo giorni di prova e solo dopo parte il canone (da :terzo €/mese). Disdici quando vuoi.', ['primo' => config('services.hub_billing.launch_offer_price_eur'), 'secondo' => config('services.hub_billing.trial_days'), 'terzo' => $monthlyPrice]) }}</p>
            <form method="POST" action="{{ route('admin.billing.launch', $tenant) }}">
                @csrf
                <div style="display:grid;gap:10px;grid-template-columns:1fr 1fr;margin-bottom:12px">
                    @foreach ($tiers as $key => $t)
                        <label style="display:block;background:#fff;border:2px solid #c7d2fe;border-radius:14px;padding:12px;cursor:pointer">
                            <input type="radio" name="tier" value="{{ $key }}" @checked($tenant->tier() === $key) style="width:auto;margin:0 6px 0 0">
                            <strong>{{ $t['label'] }}</strong>
                            <span style="display:block;font-size:.85rem;color:#555;margin-top:4px">{{ __('€:primo/mese · €:secondo/anno', ['primo' => $t['monthly'], 'secondo' => $t['annual']]) }}</span>
                            <span style="display:block;font-size:.8rem;color:#777;margin-top:2px">{{ $key === 'premium' ? __('In più: sito web con Max, :n promo, assistenza prioritaria', ['n' => $t['promo_quota']]) : __('Tutto il necessario: :n promo, servizi, annunci', ['n' => $t['promo_quota']]) }}</span>
                        </label>
                    @endforeach
                </div>
                <button type="submit" class="btn" style="width:100%;border:0;cursor:pointer;font-size:1.05rem;padding:14px">{{ __('Attiva con :primo €', ['primo' => config('services.hub_billing.launch_offer_price_eur')]) }}</button>
            </form>
        </div>
        <p style="margin:0 0 10px;color:#666;font-size:.88rem">{{ __('Oppure scegli direttamente il canone:') }}</p>
        <form method="POST" action="{{ route('admin.billing.checkout', $tenant) }}">
            @csrf
            <div style="display:grid;gap:10px;grid-template-columns:1fr 1fr;margin-bottom:12px">
                @foreach ($tiers as $key => $t)
                    <label style="display:block;background:#f6f7fb;border:2px solid #e5e7f5;border-radius:14px;padding:10px;cursor:pointer">
                        <input type="radio" name="tier" value="{{ $key }}" @checked($tenant->tier() === $key) style="width:auto;margin:0 6px 0 0"><strong>{{ $t['label'] }}</strong>
                    </label>
                @endforeach
            </div>
            <div style="display:grid;gap:12px;grid-template-columns:1fr 1fr">
                <button type="submit" name="interval" value="month" class="btn" style="width:100%;border:0;cursor:pointer">{{ __('Mensile') }}</button>
                <button type="submit" name="interval" value="year" class="btn btn-secondary" style="width:100%;border:0;cursor:pointer">{{ __('Annuale (risparmi)') }}</button>
            </div>
        </form>
        <p style="margin-top:12px;font-size:.85rem;color:#666">{{ __('Pagamento sicuro tramite Stripe. Puoi disdire in qualsiasi momento.') }}</p>
    @endif

    <style>
        @media (max-width: 640px) {
            .mod-table td.mod-emoji { float: left; font-size: 1.6rem !important; margin-right: 10px; }
            .mod-table td.ract:not(:has(form)) { display: none !important; }
        }
    </style>
    <h2 style="margin:32px 0 6px;font-size:1.1rem">{{ __('Moduli') }}</h2>
    <p style="margin:0 0 16px;color:#666;font-size:.9rem">{{ __('Cosa è attivo per :primo, e cosa manca ancora da costruire.', ['primo' => $tenant->name]) }}</p>

    <table class="rtable mod-table" style="width:100%;border-collapse:collapse">
        <thead>
            <tr style="text-align:left;border-bottom:2px solid #eee">
                <th style="padding:8px"></th>
                <th style="padding:8px">{{ __('Modulo') }}</th>
                <th style="padding:8px">{{ __('Stato') }}</th>
                <th style="padding:8px">{{ __('Attivazione') }}</th>
                <th style="padding:8px"></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($modules as $module)
                <tr style="border-bottom:1px solid #f0f0f0">
                    <td class="mod-emoji" style="padding:8px;font-size:1.2rem">{{ $module['emoji'] }}</td>
                    <td style="padding:8px">
                        <strong>{{ __($module['label']) }}</strong>
                        <div style="color:#666;font-size:.82rem">{{ __($module['description']) }}</div>
                    </td>
                    <td style="padding:8px" data-label="{{ __('Stato') }}">
                        @if (! $module['buildable'])
                            <span style="color:#999">—</span>
                        @elseif ($module['enabled'])
                            <span style="color:#2e7d32;font-weight:600">{{ __('● Attivo') }}</span>
                        @else
                            <span style="color:#999;font-weight:600">{{ __('○ Disattivato') }}</span>
                        @endif
                    </td>
                    <td style="padding:8px" data-label="{{ __('Attivazione') }}">
                        @if (! $module['buildable'])
                            <span style="color:#999">{{ __('Prossimamente') }}</span>
                        @elseif ($module['activation_paid'] === true)
                            <span style="color:#2e7d32;font-weight:600">{{ __('✓ Pagato') }}</span>
                        @elseif ($module['activation_paid'] === false)
                            <span style="color:#c62828;font-weight:600">{{ __('Non pagato') }}</span>
                        @else
                            <span style="color:#999">—</span>
                        @endif
                    </td>
                    <td class="ract" style="padding:8px;text-align:right">
                        @if ($module['buildable'])
                            <form method="POST" action="{{ route('admin.billing.modules.toggle', [$tenant, $module['key']]) }}" style="display:inline">
                                @csrf
                                <button type="submit" class="btn btn-secondary">
                                    {{ $module['enabled'] ? __('Disattiva') : __('Attiva') }}
                                </button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p style="margin-top:12px">{!! __('<a href=":primo">Vedi registro costi e pagamenti dettagliato →</a>', ['primo' => e(route('admin.module-billing.show', $tenant))]) !!}</p>
</div>
@endsection
