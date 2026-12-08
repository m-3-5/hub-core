{{--
    Orari di apertura, uguali in tre posti (percorso dal QR, creazione guidata, «Completa il tuo sito»).
    Spunta «Stesso orario tutti i giorni» (accesa all'inizio): giorni + mattina/pomeriggio una volta sola.
    Tolta la spunta: una riga per giorno, ognuna con i suoi orari o «Chiuso». Il blocco nascosto è disattivato (non si invia).
    Variabili: $schedule (orario salvato o null), $ids (true = id in-open1… per la creazione guidata).
--}}
@php
    $sch = $schedule ?? null;
    $week = \M35\HubSitebuilder\Services\SiteContent::weekly($sch);
    $same = (string) old('same_hours', empty($sch['week']) ? '1' : '0') !== '0';
    $selDays = array_map('intval', (array) old('days', $sch['days'] ?? []));
    $r = $sch['ranges'] ?? [];
    $oldWeek = (array) old('week', []);
    $labels = [1 => __('Lun'), 2 => __('Mar'), 3 => __('Mer'), 4 => __('Gio'), 5 => __('Ven'), 6 => __('Sab'), 7 => __('Dom')];
    $ids = $ids ?? false;
@endphp
@once
<style>
    .hrs { --h-c: var(--c, #6366f1); --h-line: var(--line, #e2e2ec); --h-paper: var(--paper, #fff); --h-ink: var(--ink, #16162a); --h-soft: var(--c-soft, #eef0ff); }
    .hrs-same { display: flex; align-items: center; gap: 12px; min-height: 60px; padding: 10px 16px; border: 2px solid var(--h-c); border-radius: 18px; background: var(--h-soft); font-weight: 800; font-size: 1.05rem; cursor: pointer; margin: 0 0 16px; }
    .hrs-same input { width: 26px; height: 26px; accent-color: var(--h-c); flex: none; margin: 0; }
    .hrs-days { display: flex; flex-wrap: wrap; gap: 8px; margin: 0 0 16px; }
    .hrs-days label { flex: 1 0 calc(25% - 8px); position: relative; }
    .hrs-days input { position: absolute; opacity: 0; }
    .hrs-days span { display: flex; align-items: center; justify-content: center; min-height: 52px; border: 2px solid var(--h-line); border-radius: 14px; font-weight: 800; cursor: pointer; }
    .hrs-days input:checked + span { background: var(--h-c); border-color: var(--h-c); color: #fff; }
    .hrs-days input:focus-visible + span { box-shadow: 0 0 0 4px var(--h-soft); }
    .hrs-times { display: grid; grid-template-columns: auto 1fr 1fr; gap: 8px 10px; align-items: center; margin: 0 0 8px; }
    .hrs-times span { font-weight: 700; }
    .hrs input[type=time] { width: 100%; min-width: 0; font: inherit; font-size: 1.05rem; padding: 12px 8px; border: 2px solid var(--h-line); border-radius: 14px; background: var(--h-paper); color: var(--h-ink); }
    .hrs-day { border: 2px solid var(--h-line); border-radius: 18px; padding: 10px 12px; margin: 0 0 10px; }
    .hrs-day-top { display: flex; align-items: center; justify-content: space-between; gap: 10px; min-height: 44px; cursor: pointer; }
    .hrs-day-top b { font-size: 1.1rem; }
    .hrs-day-top input { width: 24px; height: 24px; accent-color: var(--h-c); margin: 0; }
    .hrs-day-top em { font-style: normal; font-weight: 700; color: var(--muted, #5e6072); margin-left: auto; }
    .hrs-day .hrs-times { margin: 8px 0 0; }
    .hrs-day:not(:has(.hrs-open:checked)) .hrs-times { display: none; }
    .hrs-day:has(.hrs-open:checked) em { display: none; }
    .hrs-day:has(.hrs-open:checked) { border-color: var(--h-c); }
</style>
@endonce
<div class="hrs" data-hrs>
    <input type="hidden" name="same_hours" value="{{ $same ? '1' : '0' }}" data-hrs-val>
    <label class="hrs-same"><input type="checkbox" data-hrs-same @checked($same)> <span>{{ __('Stesso orario tutti i giorni') }}</span></label>

    <div data-hrs-one @unless ($same) hidden @endunless>
        <div class="hrs-days">
            @foreach ($labels as $n => $label)
                <label><input type="checkbox" name="days[]" value="{{ $n }}" @checked(in_array($n, $selDays, true)) @disabled(! $same)><span>{{ $label }}</span></label>
            @endforeach
        </div>
        <div class="hrs-times">
            <span>{{ __('Mattina') }}</span>
            <input type="time" name="open1" @if ($ids) id="in-open1" @endif aria-label="{{ __('Mattina') }}" value="{{ old('open1', $r[0][0] ?? '') }}" @disabled(! $same)>
            <input type="time" name="close1" @if ($ids) id="in-close1" @endif aria-label="{{ __('Mattina') }}" value="{{ old('close1', $r[0][1] ?? '') }}" @disabled(! $same)>
            <span>{{ __('Pomeriggio') }}</span>
            <input type="time" name="open2" @if ($ids) id="in-open2" @endif aria-label="{{ __('Pomeriggio') }}" value="{{ old('open2', $r[1][0] ?? '') }}" @disabled(! $same)>
            <input type="time" name="close2" @if ($ids) id="in-close2" @endif aria-label="{{ __('Pomeriggio') }}" value="{{ old('close2', $r[1][1] ?? '') }}" @disabled(! $same)>
        </div>
    </div>

    <div data-hrs-week @if ($same) hidden @endif>
        @foreach ($labels as $n => $label)
            @php
                $row = $oldWeek[$n] ?? null;
                $dr = $week[$n] ?? [];
                $isOpen = $row !== null ? (string) ($row['open'] ?? '0') === '1' : isset($week[$n]);
            @endphp
            <div class="hrs-day" data-day="{{ $n }}">
                <label class="hrs-day-top">
                    <b>{{ $label }}</b><em>{{ __('Chiuso') }}</em>
                    <input type="hidden" name="week[{{ $n }}][open]" value="0" @disabled($same)>
                    <input type="checkbox" class="hrs-open" name="week[{{ $n }}][open]" value="1" aria-label="{{ __('Aperto') }} {{ $label }}" @checked($isOpen) @disabled($same)>
                </label>
                <div class="hrs-times">
                    <span>{{ __('Mattina') }}</span>
                    <input type="time" name="week[{{ $n }}][open1]" aria-label="{{ __('Mattina') }}" value="{{ $row['open1'] ?? ($dr[0][0] ?? '') }}" @disabled($same)>
                    <input type="time" name="week[{{ $n }}][close1]" aria-label="{{ __('Mattina') }}" value="{{ $row['close1'] ?? ($dr[0][1] ?? '') }}" @disabled($same)>
                    <span>{{ __('Pomeriggio') }}</span>
                    <input type="time" name="week[{{ $n }}][open2]" aria-label="{{ __('Pomeriggio') }}" value="{{ $row['open2'] ?? ($dr[1][0] ?? '') }}" @disabled($same)>
                    <input type="time" name="week[{{ $n }}][close2]" aria-label="{{ __('Pomeriggio') }}" value="{{ $row['close2'] ?? ($dr[1][1] ?? '') }}" @disabled($same)>
                </div>
            </div>
        @endforeach
    </div>
</div>
@once
<script>
(function () {
    // Spunta «Stesso orario tutti i giorni»: mostra un blocco, disattiva l'altro (così non si invia).
    // Togliendola, ogni giorno parte con i giorni e gli orari già scritti sopra.
    document.querySelectorAll('[data-hrs]').forEach(function (box) {
        var same = box.querySelector('[data-hrs-same]'), val = box.querySelector('[data-hrs-val]');
        var one = box.querySelector('[data-hrs-one]'), week = box.querySelector('[data-hrs-week]');
        var set = function (on) {
            val.value = on ? '1' : '0';
            one.hidden = !on; week.hidden = on;
            one.querySelectorAll('input').forEach(function (i) { i.disabled = !on; });
            week.querySelectorAll('input').forEach(function (i) { i.disabled = on; });
        };
        same.addEventListener('change', function () {
            if (!same.checked) {
                var t = ['open1', 'close1', 'open2', 'close2'].map(function (k) { return one.querySelector('[name="' + k + '"]').value; });
                var days = [].map.call(one.querySelectorAll('[name="days[]"]:checked'), function (c) { return c.value; });
                var empty = ![].some.call(week.querySelectorAll('input[type=time]'), function (i) { return i.value; });
                if (empty && (t[0] || t[2])) {
                    week.querySelectorAll('[data-day]').forEach(function (row) {
                        var on = days.indexOf(row.dataset.day) !== -1;
                        row.querySelector('.hrs-open').checked = on;
                        if (on) ['open1', 'close1', 'open2', 'close2'].forEach(function (k, i) { row.querySelector('[name$="[' + k + ']"]').value = t[i]; });
                    });
                }
            }
            set(same.checked);
        });
    });
})();
</script>
@endonce
