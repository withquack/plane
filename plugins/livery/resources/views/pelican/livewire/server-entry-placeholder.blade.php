{{--
    livery's stand-in while a server's card loads, in place of Pelican v1.0.0's
    (resources/views/livewire/server-entry-placeholder.blade.php): the card itself, as server-entry.blade.php draws it,
    with what is not known yet left empty, so nothing moves when the figures arrive.
--}}
<div class="lv-server"
     x-on:click="{{ $component->redirectUrl() }}"
     x-on:auxclick.prevent="if ($event.button === 1) {{ $component->redirectUrl(true) }}">
    <div class="lv-server-name">
        <span>{{ $server->name }}</span>
        <span class="lv-state">{{ trans('server/dashboard.loading') }}</span>
    </div>
    <div class="lv-server-meta">
        <span class="lv-mono">{{ $server->allocation?->display_address ?? trans('server/dashboard.none') }}</span>
        <span>&nbsp;</span>
    </div>
    @if ($server->description)
        <p class="lv-server-description">{{ Str::limit($server->description, 80, preserveWords: true) }}</p>
    @endif
    <div class="lv-gauges">
        @foreach (['CPU', 'Memory', 'Disk'] as $label)
            <div class="lv-gauge">
                <span class="lv-gauge-label">{{ $label }}</span>
                <span class="lv-gauge-value">&nbsp;</span>
                <span class="lv-meter"><span style="width: 0"></span></span>
            </div>
        @endforeach
    </div>
</div>
