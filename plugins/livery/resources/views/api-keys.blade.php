{{-- API keys (Pages/ApiKeys), as the drawing's: the reader's keys, a row each, and beside them the form one is made with,
     which the key has the place of once it is, this once: it is in this page alone, in what its script holds, and goes with
     it. What is deleted is said in the list's head, in the count's place, which stays in sight however far down the key stood
     (screens.css, .lv-told); what is done to one that stays is said in its own row. The list is looked at anew while it is in
     sight, as whoever has just put a key to use looks here whether it works. On a phone the list comes first, and in a row the
     words about a key are under its name. --}}
@use('QuackHost\Livery\Keys')
@use('QuackHost\Livery\Pages\ApiKeys')
@use('QuackHost\Livery\Pages\ApiRequests')
@php($over = $said[0] !== '' && $said[1] === null)
<x-filament-panels::page>
    @include('livery::still')
    <div
        class="lv-screen lv-keys"
        wire:poll.visible.15s
        x-data="{ made: null }"
        x-on:livery-key-made.window="made = $event.detail"
        x-on:livery-key-gone.window="if (made?.id === $event.detail.id) made = null"
    >
        <section class="lv-panel" aria-labelledby="keys-title">
            <div @class(['lv-panel-head', 'lv-keys-head', 'lv-told' => $over])>
                <h2 id="keys-title">Your keys</h2>
                <span class="lv-helper" role="status">{{ $over ? $said[0] : ($most ? "{$keys->count()} of $most" : $keys->count()) }}</span>
            </div>
            @forelse ($keys as $key)
                <div class="lv-row lv-key" wire:key="key-{{ $key['id'] }}">
                    <span>
                        <span>{{ $key['name'] }}</span>
                        <span class="lv-helper lv-mono">{{ $key['start'] }}</span>
                    </span>
                    <span class="lv-key-about lv-helper">
                        <span><span>{{ $key['made'] }}</span> <span>{{ $key['used'] }}</span></span>
                        <span>{{ $key['works'] }}</span>
                    </span>
                    <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" data-key="{{ $key['id'] }}" aria-label="Delete {{ $key['name'] }}" wire:click="ask({{ $key['id'] }})" wire:loading.attr="aria-disabled" wire:target="ask({{ $key['id'] }})">Delete</button>
                    @if ($key['turned'])
                        <div class="lv-key-more" wire:key="turned-{{ $key['id'] }}">
                            <p><span class="lv-wrong">{{ $key['turned'] }}</span> <span class="lv-secondary">{{ $key['means'] }}</span></p>
                            <p class="lv-buttons">
                                <button type="button" class="lv-btn lv-btn-sm lv-btn-wraps lv-btn-second" wire:click="letIn({{ $key['id'] }}, @js($key['place']))" wire:loading.attr="aria-disabled" wire:target="letIn, leaveOut">Let it in from {{ $key['place'] }}</button>
                                <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" wire:click="leaveOut({{ $key['id'] }}, @js($key['place']))" wire:loading.attr="aria-disabled" wire:target="letIn, leaveOut">Leave it out</button>
                            </p>
                        </div>
                    @endif
                    @if ($said[1] === $key['id'])
                        <p id="key-said" @class(['lv-key-more', isset($said[2]) ? 'lv-wrong' : 'lv-secondary']) wire:key="said-{{ $key['id'] }}">{{ $said[0] }}</p>
                    @endif
                    @if ($asking === $key['id'])
                        <div class="lv-key-ask" role="alert" x-question wire:key="ask-{{ $key['id'] }}">
                            <p>Delete the key “{{ $key['name'] }}”? Whatever uses it stops working at once.</p>
                            <span class="lv-buttons">
                                <button type="button" class="lv-btn lv-btn-sm lv-btn-main" wire:click="remove" wire:loading.attr="aria-disabled" wire:target="remove">Delete it</button>
                                <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" wire:click="ask(null)">Cancel</button>
                            </span>
                        </div>
                    @endif
                </div>
            @empty
                <p class="lv-keys-none lv-secondary">{{ $gone ?: ($closed ? 'None yet.' : 'None yet. A key lets a Discord bot, a script or anything else you write do what you do here: start a server, send it a command, take a backup.') }}</p>
            @endforelse
            <p class="lv-panel-line lv-panel-end">How to use one is in QuackVault: <a class="lv-link" href="https://vault.quack.host/quackplane/api/">Using the QuackPlane API</a>. Every request there is: <a class="lv-link" href="{{ ApiRequests::getUrl(panel: 'app') }}" wire:navigate.hover>What an API key can ask</a>.</p>
        </section>

        <section class="lv-panel" aria-labelledby="make-title">
            <div class="lv-panel-head">
                <h2 id="make-title" x-text="made ? 'Your new key' : 'Make a key'">Make a key</h2>
            </div>
            <div class="lv-panel-body" x-show="made" x-cloak>
                <p class="lv-key-for" x-text="made ? `This is the key for “${made.name}”, shown this once. Copy it to where it is used. If it gets lost, delete it and make another.` : ''"></p>
                <p class="lv-key-whole lv-mono" x-text="made?.key"></p>
                <p class="lv-buttons">
                    @includeIsolated('livery::copy-link', ['id' => 'key-copy', 'class' => 'lv-btn lv-btn-main', 'copies' => "made?.key ?? ''", 'says' => 'Copy the key'])
                    <button type="button" class="lv-btn lv-btn-quiet" x-on:click="made = null">Done</button>
                </p>
            </div>
            @if ($closed)
                <p class="lv-keys-none lv-secondary" wire:key="closed" x-show="! made">QuackHost closed on {{ $closed }}, so there is nothing left for a key to do, and none can be made.</p>
            @elseif (!$most || $keys->count() < $most)
                <form class="lv-panel-body" novalidate wire:submit="makeKey" wire:key="make" x-show="! made">
                    <p class="lv-secondary">A key can do all that you can, on every server {{ $everyones ? "here, everyone's" : 'in your list' }}, and so can whoever has it. Keep it out of what you share, such as code on GitHub.</p>
                    <div>
                        <label for="key-name" class="lv-label">What it is for, such as Discord bot</label>
                        <input id="key-name" type="text" class="lv-field" wire:model="name" maxlength="{{ ApiKeys::NAME }}" autocomplete="off" aria-describedby="key-name-note" x-bind:aria-invalid="$wire.nameFault ? 'true' : 'false'" x-on:input="$wire.nameFault = ''" />
                        <p id="key-name-note" class="lv-hint" x-bind:class="{ 'lv-wrong': $wire.nameFault }" x-text="$wire.nameFault || 'Only you see it, to tell your keys apart.'">Only you see it, to tell your keys apart.</p>
                    </div>
                    <div>
                        <label for="key-from" class="lv-label">Only from these IP addresses (optional)</label>
                        <textarea id="key-from" class="lv-field lv-mono" rows="2" wire:model="from" autocomplete="off" autocapitalize="off" spellcheck="false" aria-describedby="key-from-note" x-bind:aria-invalid="$wire.fromFault ? 'true' : 'false'" x-on:input="$wire.fromFault = ''"></textarea>
                        <p id="key-from-note" class="lv-hint" x-bind:class="{ 'lv-wrong': $wire.fromFault }" x-text="$wire.fromFault || 'One on each line, such as the address of the server your bot runs on. Leave it empty for something at home, where the address changes.'">One on each line, such as the address of the server your bot runs on. Leave it empty for something at home, where the address changes.</p>
                    </div>
                    <div class="lv-act">
                        <button type="submit" class="lv-btn lv-btn-main" wire:loading.attr="aria-disabled" wire:target="makeKey">Make key</button>
                        <p role="status" @class(['lv-answer', 'lv-wrong' => $refused !== '']) x-meanwhile:makeKey="'Making the key'">{{ $refused }}</p>
                    </div>
                </form>
            @else
                <p class="lv-keys-none lv-secondary" wire:key="most" x-show="! made">{{ $most }} keys are the most an account has. Delete one to make another.</p>
            @endif
        </section>
    </div>
</x-filament-panels::page>
