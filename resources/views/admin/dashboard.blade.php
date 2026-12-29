@extends('layouts.admin')

@section('title', __('Dashboard'))

@section('content')
@php
    $typeLabel = ['azienda' => 'Azienda', 'privato' => 'Privato', 'ente' => 'Ente'];
    $logos = app(\App\Services\TenantBrandManager::class);
@endphp
@php $eurA = fn (int $c) => \App\Support\PayPerUse::euro($c); @endphp
<div class="ad-oggi">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
        <h1>{{ __('Oggi') }}</h1>
        @if (auth()->user()?->isSuperAdmin())
            @php $mieAttivita = \App\Support\VistaCliente::attivitaDiMaxTutte(); @endphp
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                <span style="color:#64748b;font-size:.9rem">{{ __('Vista piattaforma') }} · {{ __('passa a:') }}</span>
                @forelse ($mieAttivita as $mia)
                    <form method="POST" action="{{ route('admin.vista-cliente.entra', $mia) }}">
                        @csrf
                        <button type="submit" class="btn" style="min-height:48px">👀 {{ $mia->name }}</button>
                    </form>
                @empty
                    <form method="POST" action="{{ route('admin.vista-cliente.entra') }}">
                        @csrf
                        <button type="submit" class="btn" style="min-height:48px">👀 {{ __('Passa alla tua attività') }}</button>
                    </form>
                @endforelse
            </div>
        @endif
    </div>
    @if (empty($oggi))
        <p class="ad-ok">✅ {{ __('Niente di urgente: tutto in ordine.') }}</p>
    @else
        <div class="ad-todo">
            @foreach ($oggi as [$ico, $label, $n, $url, $urgente])
                @if ($url)<a href="{{ $url }}" class="{{ $urgente ? 'is-hot' : '' }}">@else<div class="{{ $urgente ? 'is-hot' : '' }}">@endif
                    <span class="ad-todo__ico" aria-hidden="true">{{ $ico }}</span><b>{{ $n }}</b><span>{{ $label }}</span>
                @if ($url)</a>@else</div>@endif
            @endforeach
        </div>
    @endif

    <div class="ad-cols">
        <section class="ad-box">
            <h2>💶 {{ __('Soldi') }}</h2>
            <dl>
                <div><dt>{{ __('Credito dei clienti') }}</dt><dd>{{ $eurA($soldi['credito']) }}</dd></div>
                <div><dt>{{ __('Ricariche (30 giorni)') }}</dt><dd>{{ $eurA($soldi['ricariche_30']) }}</dd></div>
                <div><dt>{{ __('Rimborsi (30 giorni)') }}</dt><dd>{{ $eurA($soldi['rimborsi_30']) }}</dd></div>
                <div><dt>{{ __('«Te lo facciamo noi» da rinnovare (30 giorni)') }}</dt><dd>{{ $soldi['rinnovi_30'] }}</dd></div>
                <div><dt>{{ __('Token Max Junior dei clienti') }}</dt><dd>{{ number_format($soldi['token'], 0, ',', '.') }}</dd></div>
            </dl>
            <p class="ad-links"><a href="{{ route('admin.commissions.index') }}">{{ __('Commissioni') }}</a> · <a href="{{ route('admin.protected-orders.index') }}">{{ __('Pagamenti protetti') }}</a></p>
        </section>
        <section class="ad-box">
            <h2>🏪 {{ __('Attività') }}</h2>
            @foreach (['nuove' => __('Nuove (7 giorni)'), 'da_completare' => __('Da completare'), 'ferme' => __('Ferme da 30 giorni')] as $k => $titolo)
                <details @if ($k === 'nuove' && $gruppi[$k]->isNotEmpty()) open @endif>
                    <summary><b>{{ $gruppi[$k]->count() }}</b> {{ $titolo }}</summary>
                    <p>@forelse ($gruppi[$k]->take(20) as $t)<a href="{{ route('admin.tenants.show', $t) }}">{{ $t->name }}</a>@if (! $loop->last) · @endif @empty <span class="ad-muted">{{ __('Nessuna') }}</span> @endforelse</p>
                </details>
            @endforeach
        </section>
        <section class="ad-box">
            <h2>🤖 {{ __('Consensi Max Junior') }}</h2>
            <dl>
                <div><dt>{{ __('Hanno dato il consenso') }}</dt><dd>{{ $consensi['attivi']->count() }}</dd></div>
                <div><dt>{{ __('Hanno revocato') }}</dt><dd>{{ $consensi['revocati']->count() }}</dd></div>
                <div><dt>{{ __('Senza consenso') }}</dt><dd>{{ $consensi['senza'] }}</dd></div>
            </dl>
            @if ($consensi['attivi']->isNotEmpty())<p class="ad-muted">✅ {{ $consensi['attivi']->pluck('name')->take(10)->implode(' · ') }}</p>@endif
            @if ($consensi['revocati']->isNotEmpty())<p class="ad-muted">↩️ {{ $consensi['revocati']->pluck('name')->take(10)->implode(' · ') }}</p>@endif
            <p class="ad-links"><a href="{{ route('admin.operatori.index') }}">{{ __('Operatori e chiavi') }}</a> · <a href="{{ route('admin.operatori.approvazioni') }}">{{ __('Bozze da approvare') }}</a></p>
        </section>
    </div>
</div>

<div class="card">
    <h1 style="margin:0 0 4px">Clienti</h1>
    <p style="color:#666;margin:0">Tocca un cliente per vedere tutto il suo lavoro: promo, servizi, prodotti, annunci, ordini e messaggi.</p>
    <div class="tiles">
        <a class="tile" href="{{ route('admin.tickets.index') }}"><span class="ti">🎫</span>Ticket clienti
            @if ($openTicketsCount > 0)<span class="tb">{{ $openTicketsCount }}</span>@endif
        </a>
        <a class="tile" href="{{ route('admin.activity.index') }}"><span class="ti">📊</span>Attività</a>
        <a class="tile" href="{{ route('admin.feedback.index') }}"><span class="ti">💬</span>Feedback</a>
        <a class="tile" href="{{ route('admin.commissions.index') }}"><span class="ti">💶</span>Commissioni</a>
        <a class="tile" href="{{ route('admin.protected-orders.index') }}"><span class="ti">🛡️</span>Pagamenti protetti</a>
        <a class="tile" href="{{ route('admin.leads.index') }}"><span class="ti">📩</span>Richieste sito</a>
        @php $adsToReview = \App\Models\ClassifiedAd::where('status', 'review')->count(); @endphp
        <a class="tile" href="{{ route('admin.classified-review.index') }}"><span class="ti">📋</span>Annunci da controllare
            @if ($adsToReview > 0)<span class="tb">{{ $adsToReview }}</span>@endif
        </a>
        @php $chatDaGuardare = \App\Models\CustomerTicket::whereNull('review_closed_at')->where(fn ($q) => $q->whereNotNull('reported_at')->orWhereNotNull('suspicious_at'))->count(); @endphp
        <a class="tile" href="{{ route('admin.segnalazioni.index') }}"><span class="ti">🚩</span>{{ __('Chat segnalate') }}
            @if ($chatDaGuardare > 0)<span class="tb">{{ $chatDaGuardare }}</span>@endif
        </a>
        <a class="tile" href="{{ route('admin.schede-ricerca.index') }}"><span class="ti">📍</span>Schede per la ricerca</a>
        <a class="tile" href="{{ route('admin.attivita-trovate.index') }}"><span class="ti">🧭</span>Attività trovate</a>
        <a class="tile" href="{{ route('admin.titolari.index') }}"><span class="ti">🔑</span>Sei il titolare?</a>
        <a class="tile" href="{{ route('admin.classifica-ricerche.index') }}"><span class="ti">📊</span>Parole più cercate</a>
        <a class="tile" href="{{ route('admin.campagne.index') }}"><span class="ti">📣</span>Campagne</a>
        @php $modificheDaVedere = \App\Models\ModificaTitolare::where('stato', 'in_attesa')->count() + \App\Models\SegnalazioneTitolare::where('stato', 'aperta')->count(); @endphp
        <a class="tile" href="{{ route('admin.modifiche.index') }}"><span class="ti">✏️</span>Modifiche titolari @if ($modificheDaVedere)({{ $modificheDaVedere }})@endif</a>
        <a class="tile" href="{{ route('admin.prenotazioni.index') }}"><span class="ti">🛒</span>Prenotazioni e chat@php $prAttesa = \App\Models\Prenotazione::where('stato', 'in_attesa')->count(); @endphp @if ($prAttesa) ({{ $prAttesa }})@endif</a>
        <a class="tile" href="{{ route('pricing.show') }}" target="_blank"><span class="ti">🏷️</span>Listino prezzi</a>
    </div>

    <div class="section-title"><h2>I tuoi clienti ({{ $tenants->count() }})</h2></div>

    @if ($tenants->isEmpty())
        <p class="empty-note">Nessun cliente ancora.</p>
    @else
        <div class="cgrid" style="margin-top:0">
            @foreach ($tenants as $t)
                @php
                    $s = $summaries[$t->id];
                    $logo = $logos->logoUrl($t);
                @endphp
                <a class="ccard" href="{{ route('admin.tenants.show', $t) }}">
                    <div class="head">
                        <span class="avatar" style="--av: {{ $t->primary_color ?: '#6366f1' }}">
                            @if ($logo)<img src="{{ $logo }}" alt="">@else{{ mb_strtoupper(mb_substr($t->name, 0, 1)) }}@endif
                        </span>
                        <div style="min-width:0">
                            <b>{{ $t->name }}</b>
                            <small>{{ $typeLabel[$t->type ?: 'azienda'] ?? 'Azienda' }}@if ($t->website) · {{ preg_replace('~^https?://~', '', $t->website) }}@endif</small>
                        </div>
                        <span class="go">›</span>
                    </div>

                    <div style="display:flex;gap:6px;flex-wrap:wrap">
                        <span class="chip {{ $s['badge']['tone'] }}">{{ $s['badge']['label'] }}</span>
                        @if ($s['connect'] === 'ready')<span class="chip ok">🛡️ Pagamenti protetti</span>@elseif ($s['connect'] === 'incomplete')<span class="chip warn">🛡️ Da completare</span>@endif
                        @if ($s['messages_new'] > 0)<span class="chip warn">📨 {{ $s['messages_new'] }} {{ $s['messages_new'] === 1 ? 'nuovo' : 'nuovi' }}</span>@endif
                        @if ($s['frozen_count'] > 0)<span class="chip warn">⏸ {{ $s['frozen_count'] }} {{ $s['frozen_count'] === 1 ? 'bloccato' : 'bloccati' }}</span>@endif
                    </div>

                    <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:6px;text-align:center">
                        <div title="Promo attive"><div style="font-size:1.25rem;font-weight:800">{{ $s['promos_active'] }}</div><div style="font-size:.72rem;color:#6b7280">✨ Promo</div></div>
                        <div title="Servizi e prodotti"><div style="font-size:1.25rem;font-weight:800">{{ $s['services'] + $s['products'] }}</div><div style="font-size:.72rem;color:#6b7280">🛍️ Offerte</div></div>
                        <div title="Annunci online"><div style="font-size:1.25rem;font-weight:800">{{ $s['ads_published'] }}</div><div style="font-size:.72rem;color:#6b7280">🏷️ Annunci</div></div>
                        <div title="Ordini pagati"><div style="font-size:1.25rem;font-weight:800">{{ $s['orders_count'] }}</div><div style="font-size:.72rem;color:#6b7280">🧾 Ordini</div></div>
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</div>
@endsection
