{{-- The head of a server's screens (Livewire\ServerHead), as the drawing's: its name and its state, under them what it
     runs, where players join and since when, and beside them the buttons that start and stop it. The state's word is
     beside its color, so it is never said by color alone. --}}
<header class="lv-head">
    <div class="lv-head-main">
        <div class="lv-head-name">
            <h1>{{ $server->name }}</h1>
            <span class="lv-tag lv-tag-{{ $color }}" role="status">{{ $word }}</span>
        </div>
        <p class="lv-head-line">
            <span class="lv-head-game">{{ $game }}</span>
            @if ($address)
                <span class="lv-head-address">
                    <span><span class="lv-mono">{{ $address }}</span>@if ($port), port {{ $port }}@endif</span>
                    @includeIsolated('livery::copy-link', ['text' => $address, 'what' => 'the address'])
                </span>
            @endif
            @if ($since)
                <span>{{ $since }}</span>
            @endif
            @if ($recalls)
                <a {{ \Filament\Support\generate_href_html(\App\Filament\Server\Pages\Console::getUrl(panel: 'server', tenant: $server)) }} class="lv-link">See why</a>
            @endif
            @if ($playing !== '')
                <span>{{ $playing }}</span>
            @elseif ($room)
                {{-- Its place from the first frame: on a phone it may have a line to itself, and all after it would move. --}}
                <span class="lv-head-room" aria-hidden="true">0 of 20 on</span>
            @endif
            @if ($owner)
                <span class="lv-head-owner"><span>{{ $owner }}</span>'s server</span>
            @endif
            {{-- What it leads to is long, and comes after all that. --}}
            @if ($lead)
                <a href="{{ $lead[1] }}" class="lv-link">{{ $lead[0] }}</a>
            @endif
            @if ($slow)
                <a {{ \Filament\Support\generate_href_html(\App\Filament\Server\Pages\Console::getUrl(panel: 'server', tenant: $server)) }} class="lv-link">Can't keep up: see why</a>
            @endif
            @if ($almost)
                <a href="{{ $almost }}" class="lv-link">Storage is almost full: make room</a>
            @endif
            @if ($accepts && ! $onConsole)
                <span>Starting it accepts the <a href="{{ \QuackHost\Livery\Eula::URL }}" class="lv-link">Minecraft EULA</a></span>
            @endif
            @if ($needs)
                <a {{ \Filament\Support\generate_href_html(\App\Filament\Server\Pages\Console::getUrl(panel: 'server', tenant: $server)) }} class="lv-link">Needs a {{ $needs }} login</a>
            @endif
            @if ($behind)
                @if ($behind[1])
                    <a {{ \Filament\Support\generate_href_html($behind[1]) }} class="lv-link">{{ $behind[0] }}</a>
                @else
                    <span>{{ $behind[0] }}</span>
                @endif
            @endif
            {{-- What this tab sends, on every screen but the one it is sent from, as the tab is to stay open for it: how far it is, and
                 once it is there, or some of it isn't, that, until that screen is opened (resources/js/sends.js). --}}
            @foreach ($sends as $from => $url)
                <a {{ \Filament\Support\generate_href_html($url) }} class="lv-link" wire:key="sends-{{ $from }}" wire:ignore x-data x-text="$store.liverySends.head('{{ $from }}', '{{ $server->uuid }}')"></a>
            @endforeach
            {{-- That nothing answers the page, and since when: all that is on it is from then (resources/js/still.js). The console says it
                 under its log, unless that has nothing more to come. --}}
            @if (! $onConsole || $standing !== '')
                <span class="lv-still" role="status" wire:key="still" wire:ignore x-data x-text="$store.liveryStill?.says()"></span>
            @endif
        </p>
    </div>

    @if ($buttons)
        <div class="lv-head-power">
            @foreach ($buttons as $press => [$label, $on])
                @if ($press === 'stop' && $stopping)
                    <button type="button" class="lv-btn lv-btn-second" wire:click="askForce" aria-expanded="{{ $forcing ? 'true' : 'false' }}" aria-controls="lv-force-stop">Force stop</button>
                @else
                    <button type="button" @class(['lv-btn', $press === 'start' && $main ? 'lv-btn-main' : 'lv-btn-second', 'lv-head-spare' => $press === $spare]) wire:click="{{ $press }}" wire:loading.attr="aria-disabled" @if (! $on) aria-disabled="true" @endif>{{ $label }}</button>
                @endif
            @endforeach
        </div>
    @endif

    {{-- An ended server's one way back, while its files are kept: where it is paid for again. Not in orange, as nothing here
         asks it of its owner: taking the world home is as good. --}}
    @if ($back)
        <a href="{{ $back }}" class="lv-btn lv-btn-second lv-head-back">Bring it back</a>
    @endif

    @if ($forcing)
        {{-- From 1056px its two lines stand beside its buttons, Keep waiting under Force stop, so a third press changes
             nothing; below that it is stacked, as every other question is. --}}
        <div id="lv-force-stop" class="lv-head-ask" role="alert" wire:key="force" x-question>
            <div>
                <p>Stop without saving? {{ $lost }} Backups stay as they are.</p>
                <p class="lv-secondary">{{ $wait }}</p>
            </div>
            <div class="lv-buttons">
                <button type="button" class="lv-btn lv-btn-sm lv-btn-main" wire:click="forceStop" wire:loading.attr="aria-disabled">Stop without saving</button>
                <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" wire:click="keepWaiting">Keep waiting</button>
            </div>
        </div>
    @endif

    @if ($fault)
        <p class="lv-head-band lv-wrong" role="alert" wire:key="fault">{{ $fault }}</p>
    @endif

    {{-- Asked once the page is there, as a game may take a second to say. --}}
    @if ($counts)
        <span wire:key="count" wire:init="count" hidden></span>
    @endif

    {{-- Asked again while something goes on. An element of its own, as Livewire only pauses a poll taken off one. A suspended
         server's owner pays in another window, so it is asked as they come back to this one, too. --}}
    @if ($look)
        <span wire:key="look-{{ $look }}" wire:poll.{{ $look }}="look" @if ($standing !== '') x-data x-on:visibilitychange.document="document.hidden || $wire.look()" @endif hidden></span>
    @elseif ($rests)
        <span wire:key="rests" wire:poll.15s="glance" hidden></span>
    @endif
</header>
