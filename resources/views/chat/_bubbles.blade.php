{{--
    Messaggi della chat tra chi compra e chi vende.
    $ticket, $me ('cliente' | 'venditore' | 'max'), $names ['cliente' => ..., 'venditore' => ..., 'max' => ...]
    Gli avvisi gialli si vedono sui messaggi degli altri (Max li vede tutti).
--}}
<style>
    .ch-list{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:10px}
    .ch-list li{max-width:86%;padding:10px 14px;border-radius:18px;background:#fff;border:1px solid #e5e5ee;white-space:pre-line;overflow-wrap:anywhere;font-size:1rem;line-height:1.4}
    .ch-list li.io{align-self:flex-end;background:#e6f4f1;border-color:#cfe7e2}
    .ch-list li.max{align-self:center;background:#f3f1ff;border-color:#e0dbff}
    .ch-list small{display:block;color:#667;font-size:.75rem;margin-top:4px}
    .ch-warn{margin-top:8px;padding:8px 10px;border-radius:12px;background:#fff8db;border:1px solid #f5d76e;color:#6b4e00;font-size:.88rem;white-space:normal}
    .ch-warn b{display:block}
</style>
<ul class="ch-list">
    @foreach ($ticket->chatMessages() as $m)
        @php
            $mine = $m->sender === $me;
            $showWarn = $m->warnings && ($me === 'max' || ! $mine);
        @endphp
        <li class="{{ $m->sender === 'max' ? 'max' : ($mine ? 'io' : '') }}">{{ $m->body }}
            @if ($showWarn)
                <div class="ch-warn" role="note"><b>{{ __('⚠️ Attenzione') }}</b>
                    @foreach ($m->warnings as $w)<span style="display:block">{{ \App\Support\ScamCheck::label($w) }}</span>@endforeach
                </div>
            @endif
            <small>{{ $mine ? __('Tu') : ($names[$m->sender] ?? $m->sender) }} · {{ $m->created_at?->timezone('Europe/Rome')->format('d/m H:i') }}</small>
        </li>
    @endforeach
</ul>
<span id="fondo"></span>
