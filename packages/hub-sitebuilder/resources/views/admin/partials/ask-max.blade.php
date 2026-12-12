{{-- «Chiedi modifiche a Max»: i campi usano form="f-ask", che sta FUORI dal modulo principale (mai moduli annidati). --}}
@php $askOpen = $errors->has('change_message') || old('change_message') !== null; @endphp
<div class="box ask">
    <p>{!! __('<b>✋ Vuoi qualcosa di speciale?</b> · Altre foto, colori, testi o una struttura diversa: te lo sistema Max:primo', ['primo' => e($site->isPublished() ? '.' : __(', poi lo guardi e lo pubblichi.'))]) !!}</p>
    <button type="button" class="btn alt" style="width:100%" id="ask-open" @if ($askOpen) hidden @endif>{{ __('Chiedi modifiche a Max') }}</button>
    <div id="ask-body" @unless ($askOpen) hidden @endunless>
        <div class="chips">
            @foreach (\M35\HubSitebuilder\Http\Controllers\Admin\SiteReviewController::TOPICS as $topic)
                <label class="chip"><input type="checkbox" form="f-ask" name="topics[]" value="{{ $topic }}" @checked(in_array($topic, (array) old('topics', []), true))>{{ $topic }}</label>
            @endforeach
        </div>
        <textarea class="field" form="f-ask" name="change_message" id="in-ask" maxlength="1500" style="min-height:110px" placeholder="{{ __('Es. Vorrei il verde al posto del blu e una foto del laboratorio in alto.') }}">{{ old('change_message') }}</textarea>
        <div class="err">{{ $errors->first('change_message') }}</div>
        <button type="submit" form="f-ask" class="btn main" style="width:100%" data-once="{{ __('Invio…') }}">{{ __('Invia a Max') }}</button>
    </div>
</div>
