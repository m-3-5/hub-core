{{-- Dati ufficiali del progetto e della società (config/company.php), uguali a quelli di piramide35.com. In breve: una riga + «Dati societari» a scomparsa. --}}
@php($co = config('company'))
<span class="co-foot">
    <span class="co-foot__line"><b>{{ $co['name'] }}</b> · P.IVA {{ $co['vat'] }} · {{ $co['seat']['city'] }} ({{ $co['seat']['province'] }}) · <a href="mailto:{{ $co['email'] }}">{{ $co['email'] }}</a> · <a href="{{ route('privacy') }}">{{ __('Privacy') }}</a> · <a href="{{ route('privacy') }}#cookie">{{ __('Cookie') }}</a></span>
    <details class="co-foot__more">
        <summary>{{ __('Dati societari') }}</summary>
        <span>{!! __('<strong>Hub Core</strong> è un progetto :progetto a brevetto di :inventore.', ['progetto' => '<a href="'.e($co['project_url']).'" target="_blank" rel="noopener">'.e($co['project']).'</a>', 'inventore' => e($co['inventor'])]) !!}<br>
        {{ __($co['seat']['label']) }}: {{ $co['seat']['street'] }}, {{ $co['seat']['zip'] }} {{ $co['seat']['city'] }} ({{ $co['seat']['province'] }}) · PEC {{ $co['pec'] }} · {{ __('Tel.') }} {{ $co['phone'] }}</span>
    </details>
</span>
