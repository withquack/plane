{{-- Staff (Pages/ServerStaff), as the drawing's: a row a person, a column a permission; under it, Activity on the left and
     inviting someone on the right. Below 1056px there is no room for the columns, and everyone's boxes under their names
     would be a page of boxes with the people lost in it: a person is one row, with what they may do in a line, and
     pressing it opens their boxes and Remove where they stand. The owner may do everything, so their row says that and
     opens nothing. --}}
@php
    use QuackHost\Livery\Pages\ServerStaff;

    $people = $members->count() + 1;
    $initial = fn (string $name) => mb_strtoupper(mb_substr($name, 0, 1));
@endphp
<x-filament-panels::page>
    <div class="lv-screen" style="--lv-permissions: {{ count($permissions) }}">
        <section class="lv-panel" aria-labelledby="staff-title" x-data="{ opened: null }">
            <div class="lv-panel-head">
                <h2 id="staff-title">Staff</h2>
                <span class="lv-helper" aria-live="polite">{{ $saved ?: ($people === 1 ? '1 person' : "$people people") }}</span>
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
                    <span><span>{{ $names[$server->user->id] }}</span><span class="lv-helper">{{ $server->user->email }}</span><span class="lv-helper lv-staff-mays">Everything</span></span>
                    <span class="lv-tag lv-tag-gray">Owner</span>
                </span>
                @foreach ($permissions as $one)
                    <label class="lv-tick"><input type="checkbox" class="lv-check" checked disabled /><span>{{ $one['name'] }}</span></label>
                @endforeach
                <span class="lv-staff-end"></span>
            </div>

            @foreach ($members as $member)
                @php
                    $self = $member->user_id === user()?->id;
                    $name = $names[$member->user->id];
                @endphp
                <div class="lv-staff-row" x-bind:class="{ 'lv-staff-open': opened === {{ $member->id }} }" wire:key="member-{{ $member->id }}">
                    <span class="lv-person">
                        <span class="lv-initial" style="background: {{ ServerStaff::tint($name) }}" aria-hidden="true">{{ $initial($name) }}</span>
                        <span><span>{{ $name }}</span><span class="lv-helper">{{ $member->user->email }}</span><span class="lv-helper lv-staff-mays">{{ ServerStaff::mays($member) }}</span></span>
                        @if ($self)
                            <span class="lv-tag lv-tag-gray">You</span>
                        @endif
                        <svg class="lv-staff-more" viewBox="0 0 32 32" width="20" height="20" fill="currentColor" aria-hidden="true"><path d="M16 22 6 12 7.4 10.6 16 19.2 24.6 10.6 26 12z"/></svg>
                        {{-- The whole of it is pressed. --}}
                        <button type="button" class="lv-staff-press" aria-label="What {{ $name }} may do" x-bind:aria-expanded="opened === {{ $member->id }}" x-on:click="opened = opened === {{ $member->id }} ? null : {{ $member->id }}; $wire.removing !== null && $wire.askRemove(null)"></button>
                    </span>
                    @foreach ($permissions as $id => $one)
                        @php($has = ServerStaff::has($member, $one['of']))
                        <label class="lv-tick" wire:key="member-{{ $member->id }}-{{ $id }}-{{ $has }}">
                            <input type="checkbox" class="lv-check" aria-label="{{ $one['name'] }}: {{ $name }}{{ $has === 'some' ? ', some of it' : '' }}" @checked($has === 'on') @if ($has === 'some') x-init="$el.indeterminate = true" title="Some of it" @endif @disabled($self || ! $mayChange || ! isset($mayGive[$id])) wire:change="toggle({{ $member->id }}, '{{ $id }}', $event.target.checked)" />
                            <span>{{ $one['name'] }}</span>
                        </label>
                    @endforeach
                    <span class="lv-staff-end">@if ($mayRemove && ! $self && $removing !== $member->id)<button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" aria-label="Remove {{ $name }}" wire:click="askRemove({{ $member->id }})">Remove</button>@endif</span>
                    @if ($removing === $member->id)
                        <div class="lv-staff-ask" role="alert" x-question>
                            <p>Remove {{ $name }}? They lose access to {{ $server->name }} at once.</p>
                            <span class="lv-buttons">
                                <button type="button" class="lv-btn lv-btn-sm lv-btn-main" wire:click="remove" wire:loading.attr="aria-disabled">Remove {{ $name }}</button>
                                <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" wire:click="askRemove(null)">Cancel</button>
                            </span>
                        </div>
                    @endif
                </div>
            @endforeach
        </section>

        <div @class(['lv-screen', 'lv-screen-two' => $acts !== null && $mayInvite])>
            @if ($acts !== null)
                <section class="lv-panel" id="activity" aria-labelledby="activity-title">
                    <div class="lv-panel-head">
                        <h2 id="activity-title">Activity</h2>
                        <span class="lv-helper">You and your staff</span>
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

            @if ($mayInvite)
                <section class="lv-panel" aria-labelledby="invite-title">
                    <div class="lv-panel-head">
                        <h2 id="invite-title">Invite someone</h2>
                    </div>
                    <form class="lv-panel-body" novalidate wire:submit="invite">
                        <p class="lv-secondary">They log in with their own QuackHost account. They don't see the Client Portal, your bills or your other servers.</p>
                        <div>
                            <label for="invite-email" class="lv-label">Their email address</label>
                            <input id="invite-email" type="email" class="lv-field" wire:model="email" autocomplete="off" spellcheck="false" aria-describedby="invite-hint" aria-invalid="{{ $fault ? 'true' : 'false' }}" />
                            <p id="invite-hint" @class(['lv-hint', 'lv-wrong' => $fault])>{{ $fault ?: 'The address of the account they have, or will make.' }}</p>
                        </div>
                        <fieldset class="lv-grant">
                            <legend class="lv-label">What they may do</legend>
                            @foreach ($mayGive as $id => $one)
                                <label class="lv-tick"><input type="checkbox" class="lv-check" value="{{ $id }}" wire:model="grant" /><span>{{ $one['name'] }}</span></label>
                            @endforeach
                        </fieldset>
                        <div class="lv-act">
                            <button type="submit" class="lv-btn lv-btn-main" wire:loading.attr="aria-disabled" wire:target="invite">Send invite</button>
                            <p role="status" @class(['lv-answer', 'lv-wrong' => $answer[1]])>{{ $answer[0] }}</p>
                        </div>
                    </form>
                </section>
            @endif
        </div>
    </div>
</x-filament-panels::page>
