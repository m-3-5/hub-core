@extends('layouts.admin')

@section('title', __('Ordini — :nome', ['nome' => $tenant->name]))

@section('content')
@php
    $eur = fn (int $cents) => number_format($cents / 100, 2, ',', '.').' €';
    $channelLabel = ['site' => __('Sito'), 'hub' => 'inm35.it'];
    $heldCents = (int) collect($orders->items())->filter->isHeld()->sum('amount_cents');
    $payoutLabel = ['held' => __('🛡️ Trattenuto'), 'released' => __('✓ Liberato'), 'frozen' => __('⏸ Segnalazione'), 'refunded' => __('↩ Rimborsato')];
@endphp
<div class="card">
    <div class="ph-row">
        <div>
            <h1 style="margin:0">{{ __('Ordini') }}</h1>
        </div>
        <div class="ph-act"><div class="chips">
        @if (in_array($tenant->type ?: 'azienda', ['azienda', 'ente'], true))
            <a class="btn btn-secondary" href="{{ route('admin.services.index', $tenant) }}">{{ __('← Servizi') }}</a>
        @else
            <a class="btn btn-secondary" href="{{ route('admin.classifieds.index', $tenant) }}">{{ __('← Annunci') }}</a>
        @endif
        </div></div>
    </div>

    <div style="display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));margin-bottom:28px">
        @foreach (['site' => __('Dal tuo sito'), 'hub' => __('Da inm35.it')] as $channel => $label)
            <div class="card" style="background:#fafafa;padding:18px">
                <h2 style="margin:0 0 8px;font-size:1rem">{{ $label }}</h2>
                <div style="font-size:1.5rem;font-weight:700">{{ $eur($summary[$channel]['total_cents']) }}</div>
                <div style="color:#666;font-size:.88rem">{{ __(':primo ordini in tutto · questo mese :secondo (:terzo)', ['primo' => $summary[$channel]['count'], 'secondo' => $eur($thisMonth[$channel]['total_cents']), 'terzo' => $thisMonth[$channel]['count']]) }}</div>
                @if ($channel === 'hub' && $commissionActive)
                    <div style="margin-top:8px;font-size:.88rem;color:#8a6100">{!! __('Commissione maturata: <strong>:primo</strong> · ancora da pagare: :secondo', ['primo' => e($eur($summary['hub']['commission_cents'])), 'secondo' => e($eur($summary['hub']['unpaid_cents']))]) !!}</div>
                @endif
            </div>
        @endforeach
    </div>

    @if ($heldCents > 0)
        <div style="background:#eef2ff;border:1px solid #c7d2fe;border-radius:12px;padding:12px 14px;margin-bottom:20px;font-size:.92rem;color:#3730a3">
            {!! __('🛡️ <strong>:n</strong> custoditi da Hub Core, in arrivo.', ['n' => e($eur($heldCents))]) !!} @include('layouts.partials.costs-link')
        </div>
    @endif

    @include('hub-payments::admin.orders.partials.tabs', ['active' => 'orders'])

    @if ($overview)
        <div style="display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));margin-bottom:20px">
            @foreach (['this_month' => __('Questo mese'), 'last_month' => __('Mese scorso'), 'this_year' => __('Quest\'anno'), 'all_time' => __('Dall\'inizio')] as $key => $label)
                <div style="background:#fafafa;border-radius:12px;padding:12px 14px">
                    <div style="color:#666;font-size:.82rem">{{ $label }}</div>
                    <div style="font-size:1.2rem;font-weight:700">{{ $eur($overview[$key]['paid_cents']) }}</div>
                    <div style="color:#666;font-size:.8rem">{{ __(':n pagamenti', ['n' => $overview[$key]['count']]) }}@if ($can('commissioni') && $overview[$key]['fee_cents']) · {{ __('Stripe −:n', ['n' => $eur($overview[$key]['fee_cents'])]) }}@endif</div>
                </div>
            @endforeach
            @if ($overview['problems_open'])
                <a href="{{ route('admin.orders.index', [$tenant, 'esito' => 'problems']) }}" style="background:#fef2f2;border-radius:12px;padding:12px 14px;color:#991b1b;text-decoration:none">
                    <div style="font-size:.82rem">{{ __('Da seguire') }}</div>
                    <div style="font-size:1.2rem;font-weight:700">{{ $overview['problems_open'] }}</div>
                    <div style="font-size:.8rem">{{ __(':n non incassati', ['n' => $eur($overview['problems_open_cents'])]) }}</div>
                </a>
            @endif
        </div>
        <p style="color:#888;font-size:.8rem;margin:-8px 0 16px">{{ __('Ultimo allineamento con Stripe: :d', ['d' => $overview['synced_at'] ? \Illuminate\Support\Carbon::parse($overview['synced_at'])->timezone(config('app.timezone'))->format('d/m/Y H:i') : __('mai')]) }}</p>
    @endif

    @if ($counts)
        <div class="chips" style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:12px">
            @foreach (['' => __('Tutti'), 'problems' => __('Da seguire'), 'paid' => __('Pagati'), 'failed' => __('Rifiutati'), 'expired' => __('Non completati'), 'pending' => __('In attesa'), 'refunded' => __('Rimborsati')] as $key => $label)
                <a href="{{ route('admin.orders.index', array_filter([$tenant, 'esito' => $key ?: null, 'q' => $search ?: null])) }}"
                   class="btn {{ (string) $filter === $key ? 'btn-primary' : 'btn-secondary' }}" style="padding:4px 12px;font-size:.85rem">{{ $label }} ({{ $key ? $counts[$key] : $counts['all'] }})</a>
            @endforeach
        </div>
        <form method="GET" action="{{ route('admin.orders.index', $tenant) }}" style="display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap">
            @if ($filter)<input type="hidden" name="esito" value="{{ $filter }}">@endif
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('Cerca per nome, email, telefono, articolo o n. ordine') }}" style="flex:1;min-width:220px">
            <button class="btn btn-secondary">{{ __('Cerca') }}</button>
            @if ($can('azioni'))
                </form><form method="POST" action="{{ route('admin.orders.refresh', $tenant) }}">@csrf<button class="btn btn-secondary">{{ __('🔄 Aggiorna da Stripe') }}</button>
            @endif
        </form>
    @endif

    @if ($orders->isEmpty())
        <p style="color:#666">{{ $counts ? __('Nessun pagamento con questi filtri.') : __('Nessun ordine pagato ancora.') }}</p>
    @else
        <div style="overflow-x:auto">
            <table class="rtable" style="width:100%;border-collapse:collapse;font-size:.92rem">
                <thead>
                    <tr style="text-align:left;border-bottom:2px solid #eee">
                        <th style="padding:8px">{{ __('Data') }}</th>
                        <th style="padding:8px">{{ __('Cosa') }}</th>
                        <th style="padding:8px">{{ __('Cliente') }}</th>
                        <th style="padding:8px">{{ __('Esito') }}</th>
                        <th style="padding:8px;text-align:right">{{ __('Importo') }}</th>
                        @if ($commissionActive)<th style="padding:8px;text-align:right">{{ __('Commissione') }}</th>@endif
                    </tr>
                </thead>
                <tbody>
                @foreach ($orders as $order)
                    @php $outcome = $order->outcome(); @endphp
                    <tr style="border-bottom:1px solid #f0f0f0;vertical-align:top">
                        <td data-label="{{ __('Data') }}" style="padding:8px;white-space:nowrap">
                            {{ ($order->paid_at ?? $order->created_at)?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}
                            <div style="color:#888;font-size:.78rem">n. {{ $order->id }} · {{ $channelLabel[$order->channel] ?? $order->channel }}@if ($order->source === 'stripe') · {{ __('da Stripe') }}@endif</div>
                        </td>
                        <td data-label="{{ __('Cosa') }}" style="padding:8px">
                            @foreach ((array) $order->items as $item)
                                <div>{{ ($item['quantity'] ?? 1) > 1 ? $item['quantity'].' × ' : '' }}{{ $item['title'] ?? 'Voce' }}@if (($item['type'] ?? '') === 'quote') <span style="color:#888">{{ __('(preventivo)') }}</span>@endif</div>
                            @endforeach
                            @if ($order->staff_note)<div style="color:#6b7280;font-size:.8rem;white-space:pre-line">📝 {{ $order->staff_note }}</div>@endif
                        </td>
                        <td data-label="{{ __('Cliente') }}" style="padding:8px">
                            {{ $order->customer_name ?: '—' }}
                            @if ($order->customer_email)<div style="color:#666;font-size:.85rem">{{ $order->customer_email }}</div>@endif
                            @if ($order->customer_phone)<div style="color:#666;font-size:.85rem">{{ $order->customer_phone }}</div>@endif
                        </td>
                        <td data-label="{{ __('Esito') }}" style="padding:8px">
                            <span style="display:inline-block;border-radius:999px;padding:2px 10px;font-size:.8rem;font-weight:600;{{ ['paid' => 'background:#dcfce7;color:#166534', 'refunded' => 'background:#f3f4f6;color:#374151', 'pending' => 'background:#fef9c3;color:#854d0e'][$outcome] ?? 'background:#fee2e2;color:#991b1b' }}">{{ __(\M35\HubPayments\Models\PayableOrder::OUTCOMES[$outcome]) }}</span>
                            @if ($order->methodLabel())<div style="color:#666;font-size:.8rem">{{ $order->methodLabel() }}</div>@endif
                            @if ($order->failure_reason && $outcome !== 'paid')<div style="color:#991b1b;font-size:.78rem;max-width:240px">{{ \Illuminate\Support\Str::limit($order->failure_reason, 140) }}</div>@endif
                            @if ($order->failed_attempts > 1)<div style="color:#666;font-size:.78rem">{{ __(':n tentativi', ['n' => $order->failed_attempts]) }}</div>@endif
                            @if ($order->resolved_at)<div style="color:#166534;font-size:.78rem">{{ __('✓ risolto') }}</div>@endif
                            @if ($order->receipt_url && $outcome === 'paid')<div><a href="{{ $order->receipt_url }}" target="_blank" rel="noopener" style="font-size:.8rem">{{ __('Ricevuta') }}</a></div>@endif
                            @if ($can('azioni'))
                                <details style="margin-top:4px;font-size:.82rem">
                                    <summary style="cursor:pointer;color:#2563eb">{{ __('Sistema') }}</summary>
                                    <div style="display:grid;gap:6px;margin-top:6px;min-width:220px">
                                        <form method="POST" action="{{ route('admin.orders.sync', [$tenant, $order->id]) }}">@csrf<button class="btn btn-secondary" style="padding:3px 10px;font-size:.8rem">{{ __('Controlla su Stripe') }}</button></form>
                                        @if (in_array($outcome, ['pending', 'failed', 'expired'], true) && ! $order->isProtected())
                                            <form method="POST" action="{{ route('admin.orders.link', [$tenant, $order->id]) }}">@csrf<button class="btn btn-secondary" style="padding:3px 10px;font-size:.8rem">{{ __('Crea un nuovo link di pagamento') }}</button></form>
                                        @endif
                                        @if ($order->stripe_payment_intent_id)
                                            <a href="https://dashboard.stripe.com/payments/{{ $order->stripe_payment_intent_id }}" target="_blank" rel="noopener">{{ __('Apri in Stripe (rimborsi, dettagli)') }}</a>
                                        @endif
                                        <form method="POST" action="{{ route('admin.orders.note', [$tenant, $order->id]) }}" style="display:grid;gap:4px">
                                            @csrf
                                            <textarea name="note" rows="2" maxlength="2000" placeholder="{{ __('Nota per il team') }}">{{ $order->staff_note }}</textarea>
                                            <label style="font-size:.8rem"><input type="checkbox" name="resolved" value="1" @checked($order->resolved_at)> {{ __('Risolto') }}</label>
                                            <button class="btn btn-secondary" style="padding:3px 10px;font-size:.8rem">{{ __('Salva') }}</button>
                                        </form>
                                    </div>
                                </details>
                            @endif
                        </td>
                        <td data-label="{{ __('Importo') }}" style="padding:8px;text-align:right;white-space:nowrap">
                            {{ $eur($order->amount_cents) }}
                            @if ($can('commissioni') && ! $order->isProtected() && $order->stripe_fee_cents)
                                <div style="font-size:.78rem;color:#6b7280">{{ __('Stripe −:n', ['n' => $eur($order->stripe_fee_cents)]) }}</div>
                            @endif
                            @if ($can('commissioni') && $order->refunded_cents)
                                <div style="font-size:.78rem;color:#6b7280">{{ __('rimborsati :n', ['n' => $eur($order->refunded_cents)]) }}</div>
                            @endif
                            @if ($order->isProtected())
                                <div style="font-size:.8rem;color:#4338ca">{{ $payoutLabel[$order->payout_status] ?? __('Protetto') }}@if ($order->isHeld() && $order->release_at) · {{ __('fino al :data', ['data' => $order->release_at->timezone(config('app.timezone'))->format('d/m')]) }}@endif</div>
                                @if ($order->payout_status === 'released')
                                    <div style="font-size:.78rem;color:#166534">{{ __('hai ricevuto :primo (Stripe −:secondo)', ['primo' => $eur($order->payout_cents), 'secondo' => $eur($order->stripe_fee_cents)]) }}</div>
                                @elseif ($order->payout_status === 'refunded')
                                    <div style="font-size:.78rem;color:#6b7280">{{ __('cliente rimborsato') }}</div>
                                @elseif ($order->status === 'paid')
                                    <div style="font-size:.78rem;color:#6b7280">{{ __('ricevi circa :primo', ['primo' => $eur($order->amount_cents - $order->commission_cents - \M35\HubPayments\Support\StripeFees::estimateCents($order->amount_cents))]) }}</div>
                                @endif
                                @if ($order->problem_message)
                                    <div style="font-size:.8rem;color:#b45309;max-width:260px;white-space:normal">{{ __('⚠ Il cliente segnala: «:primo». Rispondigli per sbloccare il pagamento.', ['primo' => \Illuminate\Support\Str::limit($order->problem_message, 140)]) }}</div>
                                @endif
                            @endif
                        </td>
                        @if ($commissionActive)
                            <td data-label="{{ __('Commissione') }}" style="padding:8px;text-align:right;white-space:nowrap">{{ $order->commission_cents ? $eur($order->commission_cents) : '—' }}</td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div style="margin-top:12px">{{ $orders->links() }}</div>
    @endif

    @if ($superAdmin)
        <form method="POST" action="{{ route('admin.orders.sections', $tenant) }}" style="margin-top:28px;border:1px dashed #c7d2fe;border-radius:12px;padding:14px">
            @csrf
            <h2 style="margin:0 0 6px;font-size:1rem">{{ __('Cosa vede questa attività (solo super admin)') }}</h2>
            <p style="margin:0 0 10px;color:#666;font-size:.85rem">{{ __('Vale qui nell\'hub e nell\'area titolari del suo sito. I dati sono sempre solo i suoi.') }}</p>
            @foreach (\M35\HubPayments\Support\PaymentsAccess::SECTIONS as $key => $label)
                <label style="display:block;font-size:.9rem"><input type="checkbox" name="sections[]" value="{{ $key }}" @checked(in_array($key, $sections, true))> {{ __($label) }}</label>
            @endforeach
            <button class="btn btn-primary" style="margin-top:10px">{{ __('Salva') }}</button>
        </form>
    @endif
</div>
@endsection
