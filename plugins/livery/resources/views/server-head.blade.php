{{-- The head of a server's screens (Livewire\ServerHead), as the drawing's: its name and its state, under them what it is,
     which is its game, where players join and whose it is, and how it is, and beside them the buttons that start and stop it.
     The state's word is beside its color, so it is never said by color alone. It is as tall in every state a server comes to
     by itself, so nothing under it moves for one (screens.css). --}}
@php($console = \Filament\Support\generate_href_html(\App\Filament\Server\Pages\Console::getUrl(panel: 'server', tenant: $server)))
<header class="lv-head" data-past="{{ json_encode($past) }}">
    <div class="lv-head-main">
        {{-- The name's room and an everyday state's, unseen, and that of what its bill has beside it: whether the buttons have room
             beside them is theirs to say, and never the state's there is, which has the gap to go into. --}}
        <span @class(['lv-head-wide', 'lv-head-wider' => $tags]) aria-hidden="true">{{ $server->name }}</span>
        <div class="lv-head-name">
            <h1>{{ $server->name }}</h1>
            <span class="lv-tag lv-tag-{{ $color }}" role="status">{{ $word }}</span>
            @foreach ($tags as [$beside, $its])
                <span class="lv-tag lv-tag-{{ $its }}">{{ $beside }}</span>
            @endforeach
        </div>
        {{-- What it is, and how it is: beside each other where the window has room for both, else under one another, whichever state
             it is in. --}}
        <div class="lv-head-line">
            <p class="lv-head-what">
                {{-- On a phone the state goes first here, under a name of any length, in the room of the widest everyday one, so the
                     address stays where it is as it changes. --}}
                <span class="lv-head-state">
                    <span class="lv-tag lv-tag-{{ $color }}" role="status">{{ $word }}</span>
                    @foreach ($tags as [$beside, $its])
                        <span class="lv-tag lv-tag-{{ $its }}">{{ $beside }}</span>
                    @endforeach
                </span>
                <span class="lv-head-game">{{ $game }}</span>
                @if ($address)
                    <span class="lv-head-address">
                        <span><span class="lv-mono">{{ $address }}</span>@if ($port), port {{ $port }}@endif</span>
                        @includeIsolated('livery::copy-link', ['text' => $address, 'what' => 'the address'])
                    </span>
                @endif
                @if ($owner)
                    <span class="lv-head-owner"><span>{{ $owner }}</span>'s server</span>
                @endif
            </p>
            {{-- One line of it in every state, with one thing to know or to do beyond since when and who is on: the first of those that
                 are so, in the order they stand in here, and once that is over, the next (screens.css, .lv-how). One that is suspended
                 or has ended says all there is, as that changes with a day and not by itself. --}}
            <div @class(['lv-how', 'lv-how-down' => $down, 'lv-how-all' => $standing !== ''])>
                @if ($since)
                    <span class="lv-how-since" wire:key="since">
                        <span>{{ $since }}</span>
                        @if ($recalls)
                            <a {{ $console }} class="lv-link lv-how-why">See why</a>
                        @endif
                    </span>
                @endif
                @if ($playing !== '')
                    <span class="lv-how-on" wire:key="on">{{ $playing }}</span>
                @elseif ($room)
                    {{-- Its place until its game has said. --}}
                    <span class="lv-how-on lv-head-room" aria-hidden="true" wire:key="on">0 of 20 on</span>
                @endif

                {{-- That nothing answers the page, and since when: all that is on it is from then (resources/js/still.js). The console says it
                     under its log, unless that has nothing more to come. --}}
                @if (! $onConsole || $standing !== '')
                    <span class="lv-still lv-how-thing" role="status" wire:key="still" wire:ignore x-data x-text="$store.liveryStill?.says()"></span>
                @endif
                {{-- That what its owner paid for it to be back is on its way. --}}
                @if ($also)
                    <span class="lv-how-thing" wire:key="also">{{ $also }}</span>
                @endif
                {{-- What keeps it down. What this screen says over its list, or at a form's foot, is said here where that came by itself:
                     a press shows it there, and until then it takes no room (resources/js/comes.js). --}}
                @foreach ($late['first'] ?? [] as $kind => $says)
                    @include('livery::late')
                @endforeach
                @if ($lead)
                    <a href="{{ $lead[1] }}" class="lv-link lv-how-thing" wire:key="lead">{{ $lead[0] }}</a>
                @endif
                @if ($needs)
                    <a {{ $console }} class="lv-link lv-how-thing" wire:key="needs">Needs a {{ $needs }} login</a>
                @endif
                @if ($accepts && ! $onConsole)
                    <span class="lv-how-thing" wire:key="accepts">Starting it accepts the <a href="{{ \QuackHost\Livery\Eula::URL }}" class="lv-link">Minecraft EULA</a></span>
                @endif
                {{-- What ends it. --}}
                @if ($owes)
                    @if ($owes[1])
                        <a {{ \Filament\Support\generate_href_html($owes[1]) }} class="lv-link lv-how-thing" wire:key="owes">{{ $owes[0] }}</a>
                    @else
                        <span class="lv-how-thing" wire:key="owes">{{ $owes[0] }}</span>
                    @endif
                @endif
                {{-- What this tab sends, on every screen but the one it is sent from, as the tab is to stay open for it: how far it is, and
                     once it is there, or some of it isn't, that, until that screen is opened (resources/js/sends.js). A name in it is what
                     a long one is cut short in, and never how far it is. --}}
                @foreach ($sends as $from => $url)
                    <a
                        {{ \Filament\Support\generate_href_html($url) }} class="lv-link lv-how-thing lv-how-named" wire:key="sends-{{ $from }}" wire:ignore hidden
                        x-data="{ get says() { const head = $store.liverySends.head('{{ $from }}', '{{ $server->uuid }}'); return Array.isArray(head) ? head : ['', head, '']; } }"
                        x-bind:hidden="! says[1]"
                    ><span x-text="says[0]"></span><span x-text="says[1]"></span><span x-text="says[2]"></span></a>
                @endforeach
                {{-- What would keep it from starting again. --}}
                @if ($ahead)
                    @if ($ahead[1] ?? null)
                        <a {{ \Filament\Support\generate_href_html($ahead[1]) }} class="lv-link lv-how-thing" wire:key="ahead">{{ $ahead[0] }}</a>
                    @else
                        <span class="lv-how-thing" wire:key="ahead">{{ $ahead[0] }}</span>
                    @endif
                @endif
                {{-- What holds it back. --}}
                @foreach ($late['then'] ?? [] as $kind => $says)
                    @include('livery::late')
                @endforeach
                @if ($almost)
                    <a href="{{ $almost }}" class="lv-link lv-how-thing" wire:key="almost">Storage is almost full: make room</a>
                @endif
                @if ($slow)
                    <a {{ $console }} class="lv-link lv-how-thing" wire:key="slow">Can't keep up: see why</a>
                @endif
                {{-- And what can wait. --}}
                @foreach ($late['last'] ?? [] as $kind => $says)
                    @include('livery::late')
                @endforeach
                @if ($left)
                    <a href="{{ $left[1] }}" class="lv-link lv-how-thing" wire:key="left">{{ $left[0] }}</a>
                @endif
                @if ($behind)
                    @if ($behind[1])
                        <a {{ \Filament\Support\generate_href_html($behind[1]) }} class="lv-link lv-how-thing lv-how-last" wire:key="behind">{{ $behind[0] }}</a>
                    @else
                        <span class="lv-how-thing lv-how-last" wire:key="behind">{{ $behind[0] }}</span>
                    @endif
                @endif
            </div>
        </div>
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

    {{-- The one thing that brings back a server that is suspended, in orange, or that has ended, while its files are kept: that
         isn't, as nothing here asks it of its owner: taking the world home is as good. --}}
    @if ($act)
        <a href="{{ $act[1] }}" class="lv-btn {{ $act[2] ? 'lv-btn-main' : 'lv-btn-second' }} lv-btn-leads lv-head-back">
            {{ $act[0] }}
            {{ \QuackHost\Livery\Icon::of('arrow') }}
        </a>
    @endif

    @if ($forcing || $went !== '')
        <div class="lv-head-ask" role="alert" wire:key="force">
            {{-- From 1056px its two lines stand beside its buttons, Keep waiting under Force stop, so a third press changes
                 nothing; below that it is stacked, as every other question is. While its machine doesn't answer it stays, with its
                 answer out of use, as that says nothing of the stop. Once the stop has ended meanwhile the question keeps its room,
                 unseen, so nothing under it moves until what came of the wait is closed. --}}
            <div @if ($forcing) id="lv-force-stop" x-question @else class="lv-head-asked" aria-hidden="true" @endif wire:key="{{ $forcing ? 'force-asks' : 'force-asked' }}">
                <div>
                    <p>Stop without saving? {{ $lost }} Backups stay as they are.</p>
                    <p class="lv-secondary">{{ $wait }}</p>
                </div>
                <div class="lv-buttons">
                    <button type="button" class="lv-btn lv-btn-sm lv-btn-main" wire:click="forceStop" wire:loading.attr="aria-disabled" @if ($away) aria-disabled="true" @endif>Stop without saving</button>
                    <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" wire:click="keepWaiting">Keep waiting</button>
                </div>
            </div>
            @if (! $forcing)
                <div wire:key="force-went">
                    <p>{{ $went }}</p>
                    <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet lv-head-close" wire:click="close">Close</button>
                </div>
            @endif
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
