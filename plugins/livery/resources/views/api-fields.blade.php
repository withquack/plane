{{-- What a request takes, or what comes back, by name: what each is, and of one that is sent its kind, where it goes and whether
     it can be left out (Requests). --}}
@use('QuackHost\Livery\Requests')
<dl class="lv-request-pairs">
    @foreach ($fields as $field)
        <div>
            <dt>@if ($field->name === '')The body @else<span class="lv-mono">{{ $field->name }}</span>@endif</dt>
            <dd>{{ Requests::words($field->words) }} @isset($field->kind)<span class="lv-helper">{{ Requests::kind($field) }}</span>@endisset</dd>
        </div>
    @endforeach
</dl>
