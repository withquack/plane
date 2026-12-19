{{--
    livery's server card, in place of Pelican v1.0.0's (resources/views/livewire/server-entry.blade.php), which
    LiveryProvider finds this ahead of. Drawn as the head and gauges of QuackPlane's drawing (plane/plane-app.astro in
    land): the server's name and state, its address and uptime, and CPU, memory and disk as a figure over a meter.
    The whole card opens the server. CPU is a share of what the server may use, 100 % at most.
--}}
@php
    use App\Enums\ServerResourceType;

    $node = $server->node->systemInformation();
    $statistics = $server->node->statistics();

    $share = fn (float|int $used, float|int $limit) => $limit > 0 ? min(100, $used / $limit * 100) : 0;

    $cpuLimit = ServerResourceType::CPULimit->getResourceAmount($server) ?: 100 * max(1, (int) ($node['cpu_count'] ?? 1));
    $memoryLimit = ServerResourceType::MemoryLimit->getResourceAmount($server) ?: ($statistics['memory_total'] ?? 0);
    $diskLimit = ServerResourceType::DiskLimit->getResourceAmount($server) ?: ($statistics['disk_total'] ?? 0);

    $gauges = [
        ['CPU', $share(ServerResourceType::CPU->getResourceAmount($server), $cpuLimit), fn ($percent) => round($percent) . ' %'],
        ['Memory', $share(ServerResourceType::Memory->getResourceAmount($server), $memoryLimit), fn () => $server->formatResource(ServerResourceType::Memory) . ' / ' . $server->formatResource(ServerResourceType::MemoryLimit)],
        ['Disk', $share(ServerResourceType::Disk->getResourceAmount($server), $diskLimit), fn () => $server->formatResource(ServerResourceType::Disk) . ' / ' . $server->formatResource(ServerResourceType::DiskLimit)],
    ];
@endphp
<div wire:poll.15s
     class="lv-server"
     x-on:click="{{ $component->redirectUrl() }}"
     x-on:auxclick.prevent="if ($event.button === 1) {{ $component->redirectUrl(true) }}">
    <div class="lv-server-name">
        <span>{{ $server->name }}</span>
        <span class="lv-state lv-state-{{ $server->condition->getColor() }}">{{ $server->condition->getLabel() }}</span>
    </div>
    <div class="lv-server-meta">
        @if ($server->allocation)
            @include('livery::copy', ['text' => $server->allocation->display_address, 'class' => 'lv-mono'])
        @else
            <span class="lv-mono">{{ trans('server/dashboard.none') }}</span>
        @endif
        {{-- Only while it is up: for any other server Pelican gives its state here again, as "Uptime Offline". --}}
        @if (!$server->status && ServerResourceType::Uptime->getResourceAmount($server) > 0)
            <span>Uptime {{ $server->formatResource(ServerResourceType::Uptime) }}</span>
        @endif
        @if ($server->owner_id !== user()?->id)
            <span>Shared by {{ $server->user?->username }}</span>
        @endif
    </div>
    @if ($server->description)
        <p class="lv-server-description">{{ Str::limit($server->description, 80, preserveWords: true) }}</p>
    @endif
    <div class="lv-gauges">
        @foreach ($gauges as [$label, $percent, $value])
            <div class="lv-gauge">
                <span class="lv-gauge-label">{{ $label }}</span>
                <span class="lv-gauge-value">{{ $value($percent) }}</span>
                <span @class(['lv-meter', 'lv-meter-warning' => $percent >= 70 && $percent < 90, 'lv-meter-danger' => $percent >= 90])>
                    <span style="width: {{ round($percent, 1) }}%"></span>
                </span>
            </div>
        @endforeach
    </div>
</div>
