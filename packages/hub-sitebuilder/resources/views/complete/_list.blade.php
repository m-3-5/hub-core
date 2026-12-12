{{-- La lista «Completa il tuo sito»: tasti grandi, ✓ quando la cosa è fatta. Variabile: $items (SiteCompletion::items). --}}
@once
<style>
    .cs-list { display: grid; gap: 10px; margin: 0; padding: 0; list-style: none; text-align: left; }
    .cs-item { display: flex; align-items: center; gap: 14px; min-height: 76px; padding: 12px 14px; border: 2px solid var(--line, #e2e2ec); border-radius: 20px; background: var(--paper, #fff); color: var(--ink, #16162a); text-decoration: none; }
    .cs-item:active { transform: scale(.99); }
    .cs-item .ci { flex: none; width: 48px; height: 48px; display: grid; place-items: center; font-size: 1.7rem; border-radius: 14px; background: var(--card, #f6f6fb); }
    .cs-item .ct { flex: 1; min-width: 0; }
    .cs-item b { display: block; font-size: 1.05rem; line-height: 1.25; }
    .cs-item small { display: block; color: var(--muted, #5e6072); font-size: .88rem; line-height: 1.3; }
    .cs-item .cp { display: inline-block; margin-top: 4px; font-size: .78rem; font-weight: 800; color: var(--c-dark, #4338ca); background: var(--c-soft, #eef0ff); border-radius: 99px; padding: 2px 9px; }
    .cs-item .cd { flex: none; width: 34px; height: 34px; border-radius: 50%; display: grid; place-items: center; font-weight: 900; border: 2px solid var(--line, #e2e2ec); color: transparent; }
    .cs-item.done { border-color: #86efac; }
    .cs-item.done .cd { background: #16a34a; border-color: #16a34a; color: #fff; }
    .cs-item .cg { flex: none; font-size: 1.3rem; color: var(--muted, #5e6072); }
</style>
@endonce
<ul class="cs-list">
    @foreach ($items as $item)
        <li>
            <a class="cs-item {{ $item['done'] ? 'done' : '' }}" href="{{ $item['url'] }}" data-part="{{ $item['key'] }}">
                <span class="ci" aria-hidden="true">{{ $item['icon'] }}</span>
                <span class="ct"><b>{{ $item['title'] }}</b><small>{{ $item['sub'] }}</small>@if ($item['price'])<span class="cp">{{ $item['price'] }}</span>@endif</span>
                @if ($item['key'] === 'max')
                    <span class="cg" aria-hidden="true">›</span>
                @else
                    <span class="cd" @if ($item['done']) aria-label="{{ __('Fatto') }}" @else aria-hidden="true" @endif>✓</span>
                @endif
            </a>
        </li>
    @endforeach
</ul>
