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
            <span>{{ $game }}</span>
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
        </p>
    </div>

    @if ($buttons)
        <div class="lv-head-power">
            @foreach ($buttons as $press => [$label, $on])
                @if ($press === 'stop' && $stopping)
                    <button type="button" class="lv-btn lv-btn-second" wire:click="askForce" wire:loading.attr="disabled" aria-expanded="{{ $forcing ? 'true' : 'false' }}" aria-controls="lv-force-stop">Force stop</button>
                @else
                    <button type="button" @class(['lv-btn', $press === 'start' ? 'lv-btn-main' : 'lv-btn-second']) wire:click="{{ $press }}" wire:loading.attr="disabled" @disabled(! $on)>{{ $label }}</button>
                @endif
            @endforeach
        </div>
    @endif

    @if ($forcing)
        <div id="lv-force-stop" class="lv-head-band" role="alert" wire:key="force">
            <p>Force stop ends the server at once, without saving the world: what players did since its last save, a few minutes at most, is lost. Files and backups stay as they are.</p>
            <span class="lv-buttons">
                <button type="button" class="lv-btn lv-btn-sm lv-btn-main" wire:click="forceStop">Stop without saving</button>
                <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" wire:click="keepWaiting">Keep waiting</button>
            </span>
        </div>
    @endif

    @if ($fault)
        <p class="lv-head-band lv-wrong" role="alert" wire:key="fault">{{ $fault }}</p>
    @endif

    {{-- Asked again while something goes on. An element of its own, as Livewire only pauses a poll taken off one. --}}
    @if ($look)
        <span wire:key="look-{{ $look }}" wire:poll.{{ $look }}="look" hidden></span>
    @endif
</header>
