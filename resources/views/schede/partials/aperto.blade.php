{{-- «🟢 Aperto ora · chiude alle 13:00» / «🔴 Chiuso ora · apre alle 16:00»: in italiano con l'ora, nelle altre lingue solo aperto o chiuso --}}
@if (($stato['aperto'] ?? null) !== null)
    <small style="display:block;font-weight:700;color:{{ $stato['aperto'] ? '#15803d' : '#b91c1c' }}">{{ $stato['aperto'] ? '🟢' : '🔴' }}
        {{ app()->getLocale() === 'it' ? $stato['orario'] : ($stato['aperto'] ? __('Aperto ora') : __('Chiuso ora')) }}</small>
@endif
