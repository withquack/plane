{{-- Staff (Pages/ServerStaff), as the drawing's: a row a person, a column a permission, and whoever is invited among them,
     with an outline for a color and since when under their address; under it, inviting someone, and Activity at its right.
     Below 1056px there is no room for the columns, and everyone's boxes under their names would be a page of boxes with the
     people lost in it: a person is one row, with what they may do in a line, and pressing it opens their boxes and Remove
     where they stand. The owner may do everything, so their row says that and opens nothing. What was done is said in the
     list's head, and stays in sight while it is (screens.css, .lv-told), as whom it was done to may be far down, or gone
     with it. --}}
@php
    use Illuminate\Support\HtmlString;
    use QuackHost\Livery\Invite;
    use QuackHost\Livery\Pages\ServerStaff;

    $initial = fn (string $name) => mb_strtoupper(mb_substr($name, 0, 1));
    // An address breaks before its @, where a line has no room for it.
    $halves = fn (string $text) => new HtmlString(str_replace('@', '<wbr>@', e($text)));
@endphp
<x-filament-panels::page>
    <div class="lv-screen" style="--lv-permissions: {{ count($permissions) }}">
        @if ($mayInvite || $acts !== null)
            <span hidden wire:poll.15s="look" wire:key="look"></span>
        @endif
        <section class="lv-panel" aria-labelledby="staff-title" x-data="{ opened: null }">
            <div @class(['lv-panel-head', 'lv-told' => $saved !== ''])>
                <h2 id="staff-title">Staff</h2>
                <span class="lv-helper" aria-live="polite">{{ $saved ?: $people }}</span>
            </div>
            <div class="lv-staff-head">
                <span>Person</span>
                @foreach ($permissions as $one)
                    <span>{{ $one['name'] }}</span>
                @endforeach
                <span></span>
            </div>

            <div class="lv-staff-row">
                <span class="lv-person">
                    <span class="lv-initial" style="background: {{ ServerStaff::tint($names[$server->user->id]) }}" aria-hidden="true">{{ $initial($names[$server->user->id]) }}</span>
                    <span><span>{{ $halves($names[$server->user->id]) }}</span><span class="lv-helper">{{ $halves($server->user->email) }}</span><span class="lv-helper lv-staff-mays">Everything</span></span>
                    <span class="lv-tag lv-tag-gray">Owner</span>
                </span>
                @foreach ($permissions as $one)
                    <label class="lv-tick"><input type="checkbox" class="lv-check" checked disabled /><span>{{ $one['name'] }}</span></label>
                @endforeach
                <span class="lv-staff-end"></span>
            </div>

            {{-- Each keeps its height as whoever was invited joins (x-room), so nothing under it moves. --}}
            @foreach ($mates as ['row' => $row, 'is' => $is, 'name' => $name, 'under' => $under, 'may' => $may, 'self' => $self, 'changes' => $changes, 'ends' => $ends])
                <div class="lv-staff-row" data-row x-room wire:ignore.self x-bind:class="{ 'lv-staff-open': opened === '{{ $row }}' }" wire:key="mate-{{ $row }}">
                    <span class="lv-person">
                        <span @class(['lv-initial', 'lv-initial-open' => $is !== 'on']) @style(['background: ' . ServerStaff::tint($name) => $is === 'on']) aria-hidden="true">{{ $initial($name) }}</span>
                        <span>
                            <span>{{ $halves($name) }}</span>
                            <span class="lv-helper">
                                {{ $halves($under) }}
                                @if ($is !== 'on')
                                    <x-livery::again class="lv-link" :$row :$name :$again />
                                @endif
                            </span>
                            <span class="lv-helper lv-staff-mays">{{ ServerStaff::mays($may) }}</span>
                        </span>
                        @if ($self)
                            <span class="lv-tag lv-tag-gray">You</span>
                        @endif
                        {{ \QuackHost\Livery\Icon::of('chevron-down', class: 'lv-staff-more') }}
                        {{-- The whole of it is pressed. --}}
                        <button type="button" class="lv-staff-press" data-mate="{{ $row }}" aria-label="What {{ $name }} may do" x-bind:aria-expanded="opened === '{{ $row }}'" x-on:click="opened = opened === '{{ $row }}' ? null : '{{ $row }}'; ($wire.removing || $wire.saved || $wire.again.said) && $wire.hush()"></button>
                    </span>
                    @foreach ($permissions as $id => $one)
                        @php($has = ServerStaff::has($may, $one['of']))
                        <label class="lv-tick" wire:key="mate-{{ $row }}-{{ $id }}-{{ $has }}">
                            <input type="checkbox" class="lv-check" aria-label="{{ $one['name'] }}: {{ $name }}{{ $has === 'some' ? ', some of it' : '' }}" @checked($has === 'on') @if ($has === 'some') x-init="$el.indeterminate = true" title="Some of it" @endif @disabled(! $changes || ! isset($mayGive[$id])) wire:change="toggle('{{ $row }}', '{{ $id }}', $event.target.checked)" />
                            <span>{{ $one['name'] }}</span>
                        </label>
                    @endforeach
                    <span class="lv-staff-end">
                        @if ($is !== 'on')
                            <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" data-mate="{{ $row }}" aria-label="{{ $is === 'ended' ? "Remove $name" : "Cancel the invite to $name" }}" wire:key="cancel-{{ $row }}-{{ $is }}" wire:click="cancel('{{ $row }}')" wire:loading.attr="aria-disabled" wire:target="cancel('{{ $row }}')"><span>{{ $is === 'ended' ? 'Remove' : 'Cancel' }}@if ($is !== 'ended')<span class="lv-staff-narrow"> invite</span>@endif</span></button>
                            <x-livery::again class="lv-btn lv-btn-sm lv-btn-quiet" :$row :$name :$again wire:key="again-{{ $row }}" />
                        @elseif ($ends && $removing !== $row)
                            <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" data-mate="{{ $row }}" aria-label="Remove {{ $name }}" wire:key="remove-{{ $row }}" wire:click="askRemove('{{ $row }}')">Remove</button>
                        @endif
                    </span>
                    @if ($removing === $row)
                        <div class="lv-staff-ask" role="alert" x-question>
                            <p>Remove {{ $name }}? They lose access to {{ $server->name }} at once.</p>
                            <span class="lv-buttons">
                                <button type="button" class="lv-btn lv-btn-sm lv-btn-wraps lv-btn-main" wire:click="remove" wire:loading.attr="aria-disabled">Remove {{ $name }}</button>
                                <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" wire:click="hush">Cancel</button>
                            </span>
                        </div>
                    @endif
                </div>
            @endforeach
            @if ($handOver)
                <p class="lv-panel-line lv-panel-end">You can <a class="lv-link" href="{{ $handOver }}">hand the server over</a> to anyone on its staff, in the Client Portal: it runs on as it is, and they pay for it from its next renewal.</p>
            @endif
        </section>

        <div @class(['lv-screen', 'lv-screen-two lv-staff-two' => $mayInvite])>
            @if ($mayInvite)
                <section class="lv-panel" aria-labelledby="invite-title">
                    <div class="lv-panel-head">
                        <h2 id="invite-title">Invite someone</h2>
                    </div>
                    <form class="lv-panel-body" novalidate wire:submit="invite">
                        <p class="lv-secondary">They log in with their own QuackHost account. They don't see the Client Portal, your bills or your other servers.</p>
                        <div>
                            <label for="invite-email" class="lv-label">Their email address</label>
                            <input id="invite-email" type="email" class="lv-field" wire:model="email" autocomplete="off" spellcheck="false" aria-describedby="invite-hint" aria-invalid="{{ $fault ? 'true' : 'false' }}" x-bind:aria-invalid="$wire.fault ? 'true' : 'false'" x-on:input="$wire.fault = ''" />
                            <p id="invite-hint" @class(['lv-hint', 'lv-wrong' => $fault]) x-bind:class="{ 'lv-wrong': $wire.fault }" x-text="$wire.fault || 'The invite is good for {{ Invite::DAYS }} days.'">{{ $fault ?: 'The invite is good for ' . Invite::DAYS . ' days.' }}</p>
                        </div>
                        <fieldset class="lv-grant">
                            <legend class="lv-label">What they may do</legend>
                            @foreach ($mayGive as $id => $one)
                                <label class="lv-tick"><input type="checkbox" class="lv-check" value="{{ $id }}" wire:model="grant" autocomplete="off" @checked(in_array($id, $grant)) /><span>{{ $one['name'] }}</span></label>
                            @endforeach
                        </fieldset>
                        <div class="lv-act">
                            {{-- A row comes over it, and it stays where it is (focus.js). --}}
                            <button type="submit" class="lv-btn lv-btn-main" data-stays wire:loading.attr="aria-disabled" wire:target="invite">Send invite</button>
                            <p role="status" @class(['lv-answer', 'lv-wrong' => $answer[1]]) x-meanwhile:invite="`Sending the invite to ${$wire.email.trim().toLowerCase()}`">{{ $answer[0] }}</p>
                        </div>
                    </form>
                </section>
            @endif

            @if ($acts !== null)
                <section class="lv-panel" id="activity" aria-labelledby="activity-title">
                    <div class="lv-panel-head">
                        <h2 id="activity-title">Activity</h2>
                        <x-livery::came of="$wire.news" show="show" to="Activity" />
                        <span class="lv-helper" x-bind:class="{ 'lv-came-wide': $wire.news }">You and your staff</span>
                    </div>
                    @forelse ($acts as $act)
                        <div class="lv-row lv-act-row" id="act-{{ $act['id'] }}" wire:key="act-{{ $act['id'] }}">
                            <span class="lv-initial" style="background: {{ ServerStaff::tint($act['by']) }}" aria-hidden="true">{{ $initial($act['by']) }}</span>
                            {{-- What was done is escaped where it is put into its sentence (ActivityLog::getLabel). --}}
                            <span>{{ $act['by'] }} {!! $act['did'] !!}</span>
                            <span class="lv-helper">{{ $act['when'] }}</span>
                        </div>
                    @empty
                        <p class="lv-panel-line">Nothing yet.</p>
                    @endforelse
                    @if ($more)
                        <div class="lv-panel-foot"><button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" wire:click="older" wire:loading.attr="aria-disabled">Show older</button></div>
                    @endif
                </section>
            @endif
        </div>
    </div>
</x-filament-panels::page>
