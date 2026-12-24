{{-- While QuackHost closes, over the list of servers (Pages/ServerList), as the drawing's: until when the reader's run, and a
     backup of each to take along, with the way to them. One that ends sooner, or doesn't run, says when by itself. To someone
     with none of their own, until when the servers here run. Once it has closed, that their backups are all that is left. --}}
@php($names = array_column($runs, 0))
@php($all = count($runs) === $own)
@php($many = count($runs) > 1)
<section class="lv-notice lv-notice-warning" role="status" wire:key="closing">
    <h2>QuackHost {{ $day->over ? 'closed' : 'closes' }} on {{ $day->day() }}</h2>
    @if ($day->over && $ended)
        <p>
            {{ $day->says }} {{ $ended > 1 ? 'Your servers were backed up as they ended. Open one' : 'Your server was backed up as it ended. Open it' }}
            to download its backups, by {{ $day->kept() }}, when they are deleted, which can't be undone.
        </p>
    @elseif ($own)
        <p>
            {{ $day->says }}
            @if ($runs)
                {{ $all ? ($many ? 'Your servers' : 'Your server') : \Illuminate\Support\Arr::join($names, ', ', ' and ') }} {{ $many ? 'run' : 'runs' }} until
                {{ $day->on->copy()->utc()->format('H:i') }} UTC that day, and
                {{ $many ? 'are backed up as they end. To take one with you, download a backup of it' : 'is backed up as it ends. To take it with you, download a backup of it' }}
                by {{ $day->kept() }}, when they are deleted, which can't be undone.
            @else
                QuackPlane closes on {{ $day->kept() }}.
            @endif
        </p>
        @if ($runs)
            <ul>
                @foreach ($runs as [$name, $backups])
                    <li><a {{ \Filament\Support\generate_href_html($backups) }} class="lv-link">Backups of {{ $name }}</a></li>
                @endforeach
            </ul>
        @endif
    @else
        <p>{{ $day->says }} The servers here run until {{ $day->on->copy()->utc()->format('H:i') }} UTC that day. What is on one, its owner can download until {{ $day->kept() }}.</p>
    @endif
</section>
