{{-- The head of a server's screens (Livewire\ServerHead), as the drawing's: its name and its state, under them what it
     runs, where players join and since when, and beside them the buttons that start and stop it. The state's word is
     beside its color, so it is never said by color alone. --}}
<header
    class="lv-head"
    x-data="{
        {{-- Back on Force stop, where the question was asked: a button out of use for the moment of its request lets go of the focus. --}}
        back() { $nextTick(() => $el.querySelector('[data-force]')?.focus()) },
        wait() { $wire.keepWaiting().then(() => this.back()) },
    }"
    x-on:keydown.escape="$el.querySelector('#lv-force-stop') && wait()"
>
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
                    @include('livery::copy-link', ['text' => $address, 'what' => 'the address'])
                </span>
            @endif
            @if ($since)
                <span>{{ $since }}</span>
            @endif
            @if ($owner)
                <span>{{ $owner }}'s server</span>
            @endif
            @if ($playing !== '')
                <span>{{ $playing }}</span>
            @endif
        </p>
    </div>

    @if ($buttons)
        <div class="lv-head-power">
            @foreach ($buttons as $press => [$label, $on])
                @if ($press === 'stop' && $stopping)
                    <button type="button" class="lv-btn lv-btn-second" data-force x-on:click="$wire.askForce().then(() => back())" aria-expanded="{{ $forcing ? 'true' : 'false' }}" aria-controls="lv-force-stop">Force stop</button>
                @else
                    <button type="button" @class(['lv-btn', $press === 'start' ? 'lv-btn-main' : 'lv-btn-second', 'lv-head-spare' => $press === $spare]) wire:click="{{ $press }}" wire:loading.attr="disabled" @disabled(! $on)>{{ $label }}</button>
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
        <div id="lv-force-stop" class="lv-head-ask" role="alert" wire:key="force">
            <div>
                <p>Stop without saving? {{ $lost }} Backups stay as they are.</p>
                <p class="lv-secondary">{{ $wait }}</p>
            </div>
            <div class="lv-buttons">
                <button type="button" class="lv-btn lv-btn-sm lv-btn-main" wire:click="forceStop" wire:loading.attr="disabled">Stop without saving</button>
                <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" x-on:click="wait()">Keep waiting</button>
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
    @endif
</header>
