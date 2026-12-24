{{-- Staff (Pages/ServerStaff), as the drawing's: a row a person, a column a permission; under it, the invites nobody has
     taken up yet and Activity, with inviting someone at their right. Below 1056px there is no room for the columns, and
     everyone's boxes under their names would be a page of boxes with the people lost in it: a person is one row, with
     what they may do in a line, and pressing it opens their boxes and Remove where they stand. The owner may do
     everything, so their row says that and opens nothing. What was done is said in the list's head, or over the invites,
     and stays in sight while it is (screens.css, .lv-told), as whom it was done to may be far down, or gone with it. --}}
@php
    use QuackHost\Livery\Invite;
    use QuackHost\Livery\Pages\ServerStaff;
    use QuackHost\Livery\Power;

    $people = $members->count() + 1;
    $initial = fn (string $name) => mb_strtoupper(mb_substr($name, 0, 1));
@endphp
<x-filament-panels::page>
    <div class="lv-screen" style="--lv-permissions: {{ count($permissions) }}">
        <section class="lv-panel" aria-labelledby="staff-title" x-data="{ opened: null }">
            <div @class(['lv-panel-head', 'lv-told' => $saved !== ''])>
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
                        <span><span>{{ $name }}</span><span class="lv-helper">{{ $member->user->email }}</span><span class="lv-helper lv-staff-mays">{{ ServerStaff::mays($member->permissions ?? []) }}</span></span>
                        @if ($self)
                            <span class="lv-tag lv-tag-gray">You</span>
                        @endif
                        {{ \QuackHost\Livery\Icon::of('chevron-down', class: 'lv-staff-more') }}
                        {{-- The whole of it is pressed. --}}
                        <button type="button" class="lv-staff-press" data-member="{{ $member->id }}" aria-label="What {{ $name }} may do" x-bind:aria-expanded="opened === {{ $member->id }}" x-on:click="opened = opened === {{ $member->id }} ? null : {{ $member->id }}; ($wire.removing !== null || $wire.saved) && $wire.askRemove(null)"></button>
                    </span>
                    @foreach ($permissions as $id => $one)
                        @php($has = ServerStaff::has($member->permissions ?? [], $one['of']))
                        <label class="lv-tick" wire:key="member-{{ $member->id }}-{{ $id }}-{{ $has }}">
                            <input type="checkbox" class="lv-check" aria-label="{{ $one['name'] }}: {{ $name }}{{ $has === 'some' ? ', some of it' : '' }}" @checked($has === 'on') @if ($has === 'some') x-init="$el.indeterminate = true" title="Some of it" @endif @disabled($self || ! $mayChange || ! isset($mayGive[$id])) wire:change="toggle({{ $member->id }}, '{{ $id }}', $event.target.checked)" />
                            <span>{{ $one['name'] }}</span>
                        </label>
                    @endforeach
                    <span class="lv-staff-end">@if ($mayRemove && ! $self && $removing !== $member->id)<button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" data-member="{{ $member->id }}" aria-label="Remove {{ $name }}" wire:click="askRemove({{ $member->id }})">Remove</button>@endif</span>
                    @if ($removing === $member->id)
                        <div class="lv-staff-ask" role="alert" x-question>
                            <p>Remove {{ $name }}? They lose access to {{ $server->name }} at once.</p>
                            <span class="lv-buttons">
                                <button type="button" class="lv-btn lv-btn-sm lv-btn-wraps lv-btn-main" wire:click="remove" wire:loading.attr="aria-disabled">Remove {{ $name }}</button>
                                <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" wire:click="askRemove(null)">Cancel</button>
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
                <section class="lv-panel" aria-labelledby="invites-title">
                    <div class="lv-panel-head">
                        <h2 id="invites-title">Invites sent</h2>
                        <span class="lv-helper">{{ $invites->count() }}</span>
                    </div>
                    <p @class(['lv-went lv-told', 'lv-wrong' => $canceled[1]]) role="status">{{ $canceled[0] }}</p>
                    @forelse ($invites as $one)
                        <div class="lv-row lv-invite-row" wire:key="invite-{{ $one->id }}">
                            <span>
                                <span>{{ $one->email }}</span>
                                <span class="lv-helper">{{ ServerStaff::mays($one->permissions, 'name') }}. Sent {{ Power::when($one->sent_at, 'today at ') }}</span>
                            </span>
                            <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" data-invite="{{ $one->id }}" aria-label="Cancel invite to {{ $one->email }}" wire:click="cancel({{ $one->id }})" wire:loading.attr="aria-disabled" wire:target="cancel({{ $one->id }})">Cancel invite</button>
                        </div>
                    @empty
                        <p class="lv-panel-line">None waiting.</p>
                    @endforelse
                </section>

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
                            <button type="submit" class="lv-btn lv-btn-main" wire:loading.attr="aria-disabled" wire:target="invite">Send invite</button>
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
                    <span hidden wire:poll.15s="look" wire:key="acts-look"></span>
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
