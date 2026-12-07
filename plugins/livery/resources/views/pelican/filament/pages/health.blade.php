{{--
    Pelican v1.0.0-rc.4's Health page (resources/views/filament/pages/health.blade.php), drawn as every list in
    QuackPlane is, where Pelican has rounded cards with colored circles: one box, its head saying what it is, how many
    checks need something done and when they last ran, a line under it saying what the checks are, then a row a check,
    the ones that need something first: its name, its state as a tag, and what it found. LiveryProvider puts this ahead
    of Pelican's own. When Pelican moves to a new version, compare its file and keep what it shows.
--}}
@php
    $results = collect($checkResults?->storedCheckResults ?? []);
    $order = ['failed' => 0, 'crashed' => 0, 'warning' => 1, 'ok' => 2, 'skipped' => 3];
    $results = $results->sortBy(fn ($result) => $order[$result->status] ?? 4)->values();
    $attention = $results->filter(fn ($result) => in_array($result->status, ['failed', 'crashed', 'warning'], true))->count();
    $states = ['failed' => ['Failed', 'danger'], 'crashed' => ['Crashed', 'danger'], 'warning' => ['Warning', 'warning'], 'ok' => ['Ok', 'success'], 'skipped' => ['Skipped', 'gray']];
    $stale = $lastRanAt && $lastRanAt->diffInMinutes() > 5;
@endphp
<x-filament-panels::page>
    <section class="lv-health" aria-labelledby="lv-health-title">
        {{-- The head, and the list's one button at its far end, as every list's: the checks run again, now (the page's
             own refresh, which Pelican puts over the box as a picture). --}}
        <div class="lv-health-top">
            <header class="lv-health-head">
                <h2 id="lv-health-title">Health</h2>
                @if ($results->isNotEmpty())
                    <span class="lv-count">{{ $attention === 0 ? 'All ' . $results->count() . ' fine' : $attention . ' of ' . $results->count() . ' need something done' }}</span>
                @endif
                @if ($lastRanAt)
                    <span @class(['lv-count', 'lv-health-stale' => $stale])>
                        Checked {{ $lastRanAt->diffForHumans() }}{{ $stale ? ': the scheduler, which checks every five minutes, is not running' : '' }}
                    </span>
                @endif
                <button type="button" class="lv-health-check" wire:click="refresh" wire:loading.attr="disabled" wire:target="refresh">Check now</button>
            </header>
            <p class="lv-health-about">
                What this panel checks on itself every five minutes: that its database, cache and queue work, that it and
                its nodes run versions that fit together, and that its disk has room.
            </p>
        </div>
        @foreach ($results as $result)
            @php
                [$state, $tone] = $states[$result->status] ?? [ucfirst($result->status), 'gray'];
                $found = filled($result->notificationMessage) ? $result->notificationMessage : $result->shortSummary;
            @endphp
            <div class="lv-health-row">
                <span class="lv-health-name">{{ trans('admin/health.results.' . preg_replace('/\s+/', '', mb_strtolower($result->label)) . '.label') }}</span>
                <span><x-filament::badge :color="$tone">{{ $state }}</x-filament::badge></span>
                {{-- What it found, unless that is only its state again ("Ok", "Skipped"). --}}
                <span class="lv-health-found">{{ strcasecmp(trim((string) $found), $state) === 0 ? '' : $found }}</span>
            </div>
        @endforeach
    </section>
</x-filament-panels::page>
