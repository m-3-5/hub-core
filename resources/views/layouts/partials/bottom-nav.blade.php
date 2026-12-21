{{--
    Navigazione sempre visibile: barra laterale su computer (tutte le sezioni), barra in basso su telefono (le 5 principali).
    Stili in public/css/hub-ui.css. Per l'attività corrente usa $tenant; per l'amministratore senza attività mostra le sezioni di gestione.
--}}
@auth
@php
    $uiUser = auth()->user();
    $uiTenant = $tenant ?? null;
    $uiItems = [];   // [label, emoji, url, attivo, badge]
    $uiTabs = [];

    if ($uiTenant) {
        $uiActive = collect(app(\App\Support\HubModules::class)->forTenant($uiTenant))->where('active', true)->pluck('key')->all();
        $uiNew = (int) \App\Models\CustomerTicket::query()->where('tenant_id', $uiTenant->id)->where('status', 'new')->count();

        $uiItems[] = [__('Home'), 'home', route('app.home', $uiTenant), request()->routeIs('app.home')];
        if (in_array('promo', $uiActive, true)) $uiItems[] = [__('Promo'), 'promo', route('admin.promos.index', $uiTenant), request()->routeIs('admin.promos.*')];
        if (in_array('services', $uiActive, true)) $uiItems[] = [__('Servizi'), 'services', route('admin.services.index', $uiTenant), request()->routeIs('admin.services.*')];
        if (in_array('products', $uiActive, true)) $uiItems[] = [__('Prodotti'), 'products', route('admin.products.index', $uiTenant), request()->routeIs('admin.products.*')];
        if (in_array('magazzino', $uiActive, true)) $uiItems[] = [__('Magazzino'), 'archive', route('magazzino.index', $uiTenant), request()->routeIs('magazzino.*')];
        if (in_array('quotes', $uiActive, true)) $uiItems[] = [__('Preventivi'), 'quotes', route('admin.quotes.index', $uiTenant), request()->routeIs('admin.quotes.*')];
        if (in_array('classifieds', $uiActive, true)) $uiItems[] = [__('Annunci'), 'classifieds', route('admin.classifieds.index', $uiTenant), request()->routeIs('admin.classifieds.*')];
        if (in_array('website', $uiActive, true)) $uiItems[] = [__('Sito web'), 'globe', route('admin.sitebuilder.show', $uiTenant), request()->routeIs('admin.sitebuilder.*')];
        if (array_intersect(['services', 'products', 'quotes'], $uiActive)) $uiItems[] = [__('Ordini'), 'orders', route('admin.orders.index', $uiTenant), request()->routeIs('admin.orders.*')];
        $uiItems[] = [__('Messaggi'), 'messages', route('admin.customer-tickets.index', $uiTenant), request()->routeIs('admin.customer-tickets.*'), $uiNew];

        $uiMore = [];
        $uiMore[] = [__('Profilo'), 'user', route('admin.profile.edit', $uiTenant), request()->routeIs('admin.profile.*')];
        $uiMore[] = [__('Avvisi'), 'bell', route('admin.notifiche'), request()->routeIs('admin.notifiche')]; // la campanella (Max 21/12/2026)
        // Aiuto sempre raggiungibile (segnalazione di Max Junior, 19/12/2026): scrivi a Max, una persona vera
        $uiMore[] = [__('Aiuto e assistenza'), 'messages', route('admin.aiuto.show', $uiTenant), request()->routeIs('admin.aiuto.*')];
        // «Traduci» promo, servizi, prodotti e articoli (Max 16/12/2026)
        $uiMore[] = [__('Traduci'), 'globe', route('admin.traduzioni.index', $uiTenant), request()->routeIs('admin.traduzioni.*')];
        if (\App\Services\FacebookPages::enabled()) $uiMore[] = ['Facebook', 'globe', route('admin.facebook.show', $uiTenant), request()->routeIs('admin.facebook.*')];
        // Niente più «Abbonamento» (Max 28/11/2026): c'è solo «Pagamenti» (credito e Premium). I vecchi abbonati vanno alla loro pagina.
        if (\App\Support\PayPerUse::enabled() && ! $uiTenant->hasActiveSubscription()) $uiMore[] = [__('Pagamenti'), 'card', route('admin.credit.show', $uiTenant), request()->routeIs('admin.credit.*')];
        elseif (in_array('billing', $uiActive, true)) $uiMore[] = [__('Pagamenti'), 'card', route('admin.billing.show', $uiTenant), request()->routeIs('admin.billing.*') || request()->routeIs('admin.module-billing.*')];

        // Barra in basso: Home + le prime sezioni di lavoro + Messaggi (max 5)
        $work = collect($uiItems)->reject(fn ($i) => in_array($i[0], [__('Home'), __('Messaggi'), __('Ordini')], true))->take(3)->all();
        $uiTabs = array_merge([$uiItems[0]], $work, [collect($uiItems)->firstWhere(0, __('Messaggi'))]);
        $brandName = $uiTenant->name;
        $brandSub = ['azienda' => __('Azienda'), 'privato' => __('Privato'), 'ente' => __('Ente')][$uiTenant->type ?: 'azienda'] ?? __('Azienda');
        $brandLogo = app(\App\Services\TenantBrandManager::class)->logoUrl($uiTenant);
        $brandHome = route('app.home', $uiTenant);
        $uiPublic = [[__('Pagina pubblica'), 'external', route('promo.archive', $uiTenant), false]];
    } elseif ($uiUser->isSuperAdmin()) {
        $uiItems = [
            [__('Clienti'), 'users', route('admin.dashboard'), request()->routeIs('admin.dashboard') || request()->routeIs('admin.tenants.*')],
            [__('Ticket'), 'messages', route('admin.tickets.index'), request()->routeIs('admin.tickets.*')],
            [__('Richieste sito'), 'mail', route('admin.leads.index'), request()->routeIs('admin.leads.*')],
            [__('Pagamenti protetti'), 'shield', route('admin.protected-orders.index'), request()->routeIs('admin.protected-orders.*')],
            [__('Commissioni'), 'coins', route('admin.commissions.index'), request()->routeIs('admin.commissions.*')],
            [__('Attività'), 'chart', route('admin.activity.index'), request()->routeIs('admin.activity.*')],
            [__('Feedback'), 'messages', route('admin.feedback.index'), request()->routeIs('admin.feedback.*')],
            [__('Archivio siti'), 'archive', route('admin.site-archive.index'), request()->routeIs('admin.site-archive.*')],
            // Max Junior (operatori): bozze da approvare in evidenza
            ['Max Junior', 'check', route('admin.operatori.approvazioni'), request()->routeIs('admin.operatori.*'), (int) \App\Models\Operatore\OperatoreApprovazione::where('stato', 'in_attesa')->count()],
        ];
        $uiMore = [[__('Le mie attività'), 'home', route('app.index'), request()->routeIs('app.index')], [__('Avvisi'), 'bell', route('admin.notifiche'), request()->routeIs('admin.notifiche')]];
        $uiPublic = [[__('Listino prezzi'), 'external', route('pricing.show'), false]]; // si apre in un'altra scheda: l'admin resta aperto
        $uiTabs = array_slice($uiItems, 0, 4);
        $uiTabs[] = [__('Attività'), 'chart', route('admin.activity.index'), request()->routeIs('admin.activity.*')];
        $brandName = 'inm35.it';
        $brandSub = __('Amministrazione');
        $brandLogo = asset('images/logo-piramide-128.png');
        $brandHome = route('admin.dashboard');
    }
@endphp
@if (! empty($uiItems))
<aside class="ui-side" aria-label="{{ __('Menu principale') }}">
    <a class="ui-side__brand" href="{{ $brandHome }}">
        <span class="ui-side__logo">@if (! empty($brandLogo))<img src="{{ $brandLogo }}" alt="">@else{{ mb_strtoupper(mb_substr($brandName, 0, 1)) }}@endif</span>
        <span><b>{{ $brandName }}</b><small>{{ $brandSub }}</small></span>
    </a>

    @if ($uiTenant && $uiUser->lavoraPer($uiTenant) && ! $uiTenant->isGuestPending())
        <a class="ui-side__crea" href="{{ route('admin.aiuto.show', $uiTenant) }}" data-mj-crea>✨ {{ __('Crea con Max Junior') }}</a>
    @endif
    @foreach ($uiItems as $it)
        <a class="ui-side__item {{ $it[3] ? 'is-active' : '' }}" href="{{ $it[2] }}" @if($it[3]) aria-current="page" @endif>
            <span class="ui-side__ico">@include('layouts.partials.icon', ['name' => $it[1], 'size' => 19])</span>{{ $it[0] }}
            @if (! empty($it[4]))<span class="ui-side__badge">{{ $it[4] }}</span>@endif
        </a>
    @endforeach

    <div class="ui-side__sep"></div>
    @foreach (array_merge($uiMore ?? [], $uiPublic ?? []) as $it)
        <a class="ui-side__item {{ $it[3] ? 'is-active' : '' }}" href="{{ $it[2] }}" @if($it[1] === 'external') target="_blank" rel="noopener" @endif>
            <span class="ui-side__ico">@include('layouts.partials.icon', ['name' => $it[1], 'size' => 19])</span>{{ $it[0] }}
        </a>
    @endforeach
    @if ($uiTenant && $uiUser->isSuperAdmin())
        <a class="ui-side__item" href="{{ route('admin.dashboard') }}"><span class="ui-side__ico">@include('layouts.partials.icon', ['name' => 'back', 'size' => 19])</span>{{ __('Tutti i clienti') }}</a>
    @endif

    <div class="ui-side__foot">
        @include('layouts.partials.lingue', ['tipo' => 'riga'])
        <form method="POST" action="{{ route('admin.logout') }}">
            @csrf
            <button type="submit" class="ui-side__item"><span class="ui-side__ico">@include('layouts.partials.icon', ['name' => 'logout', 'size' => 19])</span>{{ __('Esci') }}</button>
        </form>
    </div>
</aside>

<nav class="ui-tabbar" aria-label="{{ __('Menu principale') }}">
    @foreach ($uiTabs as $it)
        <a class="ui-tab {{ $it[3] ? 'is-active' : '' }}" href="{{ $it[2] }}" @if($it[3]) aria-current="page" @endif>
            <span class="ui-tab__ico">@include('layouts.partials.icon', ['name' => $it[1], 'size' => 23])</span>
            <span class="ui-tab__label">{{ $it[0] }}</span>
            @if (! empty($it[4]))<span class="ui-tab__badge">{{ $it[4] }}</span>@endif
        </a>
    @endforeach
</nav>
@endif
@endauth
@include('partials.conferma-prezzo')
@include('partials.max-junior-crea', ['tenant' => $tenant ?? null])
@include('partials.chat-junior', ['tenant' => $tenant ?? null])
