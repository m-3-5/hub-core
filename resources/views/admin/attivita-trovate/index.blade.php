@extends('layouts.admin')

@section('title', 'Attività trovate')

@section('content')
@php
    $statoLab = ['nascosta' => ['da verificare', '#f4f4f8', '#555'], 'esiste' => ['verificata', '#e8f8ef', '#14653a'], 'non_esiste' => ['non esiste', '#fde8e8', '#8a1c1c'], 'rimossa' => ['tolta da chi l\'ha chiesto', '#fff4e5', '#8a5a00']];
@endphp
@php
    $richieste = \App\Models\RichiestaTitolare::with(['tenant', 'user'])->where('stato', 'in_attesa')
        ->whereIn('attivita_trovata_id', $gruppi->flatten()->pluck('id'))->latest()->get()->groupBy('attivita_trovata_id');
    $aperteTutte = \App\Models\RichiestaTitolare::where('stato', 'in_attesa')->count();
@endphp
<div class="card" style="max-width:860px;margin:0 auto">
    <h1 style="margin:0 0 6px">🧭 Attività trovate</h1>
    @if ($aperteTutte)<a class="btn" href="{{ route('admin.titolari.index') }}" style="min-height:48px;display:inline-grid;place-items:center;margin:0 0 10px">🔑 Sei il titolare? {{ $aperteTutte }} {{ $aperteTutte == 1 ? 'richiesta da decidere' : 'richieste da decidere' }}</a>@endif
    <p style="color:#666;margin:0 0 14px">Le attività che la ricerca nel paese ha trovato sulla mappa libera e sul web. Sono <strong>offline</strong>: non pubbliche e non iscritte,
        ma escono nelle ricerche dei cittadini. Il magazzino generico (macro e reparti) viene dal loro tipo. Email e telefono servono per l'invito futuro: da qui non parte nessuna email. «📣 Contatta» prepara il messaggio con i numeri veri del paese e i tasti WhatsApp, Facebook e Instagram: lo mandi tu, uno a uno.</p>

    <form method="GET" style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px">
        <select name="comune" style="min-height:44px;padding:8px 10px;border:1px solid #d9d9e3;border-radius:12px;font:inherit" onchange="this.form.submit()">
            @foreach ($comuni as $nome => $n)<option value="{{ $nome }}" @selected($nome === $comune)>{{ $nome }} ({{ $n }})</option>@endforeach
        </select>
        <input name="q" value="{{ $q }}" placeholder="Cerca nome o categoria" style="flex:1;min-width:160px;min-height:44px;padding:8px 10px;border:1px solid #d9d9e3;border-radius:12px;font:inherit">
        <button class="btn" type="submit" style="min-height:44px">Cerca</button>
        <a class="btn btn-secondary" style="min-height:44px;display:inline-grid;place-items:center" href="{{ route('admin.attivita-trovate.csv', ['comune' => $comune, 'q' => $q ?: null]) }}">⬇️ Excel</a>
    </form>

    @forelse (\App\Support\CatalogoGenerico::TIPI as $tipo => $titolo)
        @continue(! $gruppi->has($tipo))
        <details open style="border:1px solid #e5e5ee;border-radius:16px;padding:10px 14px;margin-bottom:12px">
            <summary style="cursor:pointer;font-weight:800;min-height:32px">{{ $titolo }} ({{ $gruppi[$tipo]->count() }})</summary>
            @foreach ($gruppi[$tipo] as $a)
                @php
                    $voce = \App\Support\CatalogoGenerico::voce($a->categoria_chiave);
                    [$sl, $sb, $sc] = $statoLab[$a->stato] ?? [$a->stato, '#f4f4f8', '#555'];
                @endphp
                <div style="padding:10px 0;border-top:1px solid #f0f0f4">
                    <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center">
                        <strong>{{ $a->nome }}</strong>
                        @if ($a->pubblica())<span style="font-size:.78rem;padding:2px 8px;border-radius:99px;background:#e8f8ef;color:#14653a">pubblica · libera</span>@elseif (! $a->tenant_id)<span style="font-size:.78rem;padding:2px 8px;border-radius:99px;background:#eef;color:#446">offline · non pubblica</span>@endif
                        <span style="font-size:.78rem;padding:2px 8px;border-radius:99px;background:{{ $sb }};color:{{ $sc }}">{{ $sl }}</span>
                        @if ($a->volte_trovata)<span style="font-size:.78rem;color:#777">trovata {{ $a->volte_trovata }} volte</span>@endif
                        @if ($a->feedback_si || $a->feedback_no)<span style="font-size:.78rem;color:#777">👍 {{ $a->feedback_si }} · 👎 {{ $a->feedback_no }}</span>@endif
                    </div>
                    <div style="color:#555;font-size:.9rem">{{ implode(' · ', array_filter([$a->categoria, $a->indirizzo, $a->telefono, $a->email])) }}
                        @if ($a->link()) · <a href="{{ $a->link() }}" target="_blank" rel="noopener">sito/social</a>@endif
                        · <a href="{{ $a->mappa() }}" target="_blank" rel="noopener">mappa</a></div>
                    @if ($voce)<div style="color:#777;font-size:.85rem">📦 {{ $voce['macro'] }} → {{ implode(', ', array_keys($voce['reparti'])) }}</div>@endif
                    @foreach ((array) $a->prodotti as $i => $p)
                        <form method="POST" action="{{ route('admin.attivita-trovate.prodotto', $a) }}" style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;font-size:.85rem;margin-top:4px">@csrf
                            <input type="hidden" name="i" value="{{ $i }}">
                            <span>🛒 {{ $p['cosa'] }} <small style="color:#777">({{ $p['conferme'] ?? 1 }} {{ ($p['conferme'] ?? 1) == 1 ? 'cliente' : 'clienti' }})</small></span>
                            @if (($p['stato'] ?? '') === 'confermato')
                                <span style="color:#14653a;font-weight:700">confermato</span>
                            @else
                                <span style="color:#8a6d00">da confermare</span>
                                <button name="azione" value="conferma" class="btn" type="submit" style="min-height:30px;padding:2px 10px">✅</button>
                            @endif
                            <button name="azione" value="togli" class="btn btn-secondary" type="submit" style="min-height:30px;padding:2px 10px">🗑️</button>
                        </form>
                    @endforeach
                    @foreach ($richieste->get($a->id, []) as $rt)
                        <a href="{{ route('admin.titolari.show', $rt) }}" style="display:block;margin-top:6px;padding:8px 12px;border-radius:12px;background:#fff4e5;color:#8a5a00;text-decoration:none;font-size:.9rem;font-weight:700">
                            🔑 Sei il titolare? {{ $rt->created_at->timezone('Europe/Rome')->format('d/m H:i') }} · {{ implode(', ', $rt->tasti()) ?: 'sito' }} ·
                            {{ $rt->registrata() ? $rt->tenant->name.' ('.($rt->user?->email ?: '—').')' : ($rt->user ? 'registrazione non finita · '.$rt->user->email : 'anonimo, non registrato') }} → Collega / Rifiuta / Contatta
                        </a>
                    @endforeach
                    @if ($a->cose_cercate)<div style="color:#777;font-size:.85rem">🔎 {{ implode(' · ', array_slice((array) $a->cose_cercate, 0, 5)) }}</div>@endif
                    {{-- Fase 4: bozza del sito per chi ha detto sì; il link privato lo manda Max --}}
                    @php($bozza = \App\Support\BozzaSito::di($a))
                    @if ($a->tenant_id)
                        <div style="font-size:.85rem;color:#14653a;margin-top:6px">✅ Iscritta: ha preso il suo sito.</div>
                    @elseif ($bozza)
                        <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:6px">
                            <a class="btn" href="{{ route('site.public.show', $bozza) }}" target="_blank" rel="noopener" style="min-height:36px;padding:4px 12px">👀 Vedi la bozza</a>
                            <input readonly value="{{ \App\Support\BozzaSito::link($bozza) }}" id="bozza-{{ $a->id }}" style="flex:1;min-width:180px;font-size:.8rem" aria-label="Link privato della bozza">
                            <button type="button" class="btn btn-secondary" style="min-height:36px;padding:4px 12px" onclick="navigator.clipboard.writeText(document.getElementById('bozza-{{ $a->id }}').value);this.textContent='✅ Copiato'">📋 Copia il link per il titolare</button>
                            @if ($cell = \App\Support\QuantoTiCercano::cellulare($a->telefono))
                                <a class="btn btn-secondary" href="https://wa.me/{{ $cell }}?text={{ rawurlencode('Ecco la bozza del vostro sito, la vedete solo voi: '.\App\Support\BozzaSito::link($bozza).' Se vi piace, la confermate con Google o con la vostra email e va online.') }}" target="_blank" rel="noopener" style="min-height:36px;padding:4px 12px">💬 Manda su WhatsApp</a>
                            @endif
                        </div>
                    @else
                        <form method="POST" action="{{ route('admin.attivita-trovate.bozza', $a) }}" style="margin-top:6px">@csrf
                            <button class="btn btn-secondary" type="submit" style="min-height:36px;padding:4px 12px">🌐 Ha detto sì: prepara la bozza del sito</button>
                        </form>
                    @endif
                    {{-- Fase 2: messaggio e tasti pronti; li manda Max a mano, da qui non parte niente --}}
                    <details style="margin-top:6px"><summary style="cursor:pointer;font-weight:700;min-height:32px">📣 Contatta (messaggio pronto)</summary>
                        <textarea readonly rows="7" style="width:100%;margin-top:6px;font-size:.85rem" id="msg-{{ $a->id }}">{{ \App\Support\QuantoTiCercano::messaggio($a) }}</textarea>
                        <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:6px">
                            @foreach (\App\Support\QuantoTiCercano::tasti($a) as [$etichetta, $url])
                                <a class="btn" href="{{ $url }}" target="_blank" rel="noopener" style="min-height:36px;padding:4px 12px">{{ $etichetta }}</a>
                            @endforeach
                            <button type="button" class="btn btn-secondary" style="min-height:36px;padding:4px 12px" onclick="navigator.clipboard.writeText(document.getElementById('msg-{{ $a->id }}').value);this.textContent='✅ Copiato'">📋 Copia il messaggio</button>
                            <a class="btn btn-secondary" href="{{ \App\Support\QuantoTiCercano::link($a) }}" target="_blank" rel="noopener" style="min-height:36px;padding:4px 12px">👀 La sua pagina</a>
                        </div>
                    </details>
                    <form method="POST" action="{{ route('admin.attivita-trovate.stato', $a) }}" style="display:flex;gap:6px;margin-top:6px">@csrf
                        <button name="stato" value="esiste" class="btn" type="submit" style="min-height:36px;padding:4px 12px">✅ Esiste</button>
                        <button name="stato" value="non_esiste" class="btn btn-secondary" type="submit" style="min-height:36px;padding:4px 12px">❌ Non esiste</button>
                    </form>
                </div>
            @endforeach
        </details>
    @empty
    @endforelse
    @if ($gruppi->isEmpty())<p style="color:#777">Nessuna attività per questo paese. Si riempie da sola con le ricerche, oppure con <code>php artisan ricerca:popola {{ $comune ?: 'Senise' }}</code>.</p>@endif
</div>
@endsection
