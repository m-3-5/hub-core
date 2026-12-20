{{-- Prima/dopo di una proposta di Max Junior su una promo o un sito già online (20/12/2026). Variabile: $a (OperatoreApprovazione). --}}
@php $righe = \App\Support\Operatore\Proposte::differenze($a); @endphp
@if ($righe)
<style>
    .pd { display: grid; gap: 10px; margin: 8px 0 10px; }
    .pd-r { border: 1px solid #e5e7eb; border-radius: 12px; padding: 10px; background: #fff; }
    .pd-r > b { display: block; font-size: .85rem; color: #6b7280; margin-bottom: 6px; }
    .pd-c { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
    .pd-c > div { min-width: 0; }
    .pd-c small { display: block; font-weight: 700; font-size: .75rem; margin-bottom: 4px; }
    .pd-prima small { color: #9ca3af; }
    .pd-dopo small { color: #059669; }
    .pd-prima p { color: #6b7280; text-decoration: line-through; text-decoration-color: #d1d5db; }
    .pd-c p { margin: 0; white-space: pre-line; overflow-wrap: anywhere; font-size: .92rem; }
    .pd-dopo p { font-weight: 600; }
    .pd-img { display: flex; flex-wrap: wrap; gap: 4px; }
    .pd-img img { width: 100%; max-width: 140px; aspect-ratio: 4 / 3; object-fit: cover; border-radius: 8px; }
    .pd-prima .pd-img img { opacity: .6; }
    @media (max-width: 420px) { .pd-img img { max-width: 100%; } }
</style>
<div class="pd">
    @foreach ($righe as $r)
        <div class="pd-r">
            <b>{{ $r['etichetta'] }}</b>
            <div class="pd-c">
                @foreach (['prima' => __('Adesso online'), 'dopo' => __('Proposta di Junior')] as $k => $titolo)
                    <div class="pd-{{ $k }}">
                        <small>{{ $a->stato === 'approvata' && $k === 'prima' ? __('Prima') : ($a->stato === 'approvata' ? __('Dopo') : $titolo) }}</small>
                        @if ($r['immagine'])
                            <div class="pd-img">
                                @forelse ($r[$k] as $u)<img src="{{ $u }}" alt="" loading="lazy">@empty<p>—</p>@endforelse
                            </div>
                        @else
                            <p>{{ $r[$k] !== '' ? $r[$k] : '—' }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
@endif
