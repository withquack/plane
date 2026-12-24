{{-- Schedules (Pages/ServerSchedules), as the drawing's: every schedule on the left, the chosen one beside it, to change,
     in sight however long the list is (resources/js/beside.js).
     resources/js/schedules.js keeps what is being changed and asks the page's methods for the rest. What it draws is
     drawn here first (data-first-draw), so nothing moves as it starts. Below 1056px there is room for one panel: the
     chosen schedule takes the list's place. Once one is deleted, none is chosen: where it stood says so, or there the line
     over the list, in sight however far down that was (screens.css, .lv-went).

     Who may only read schedules sees what each does, with its fields out of use; the methods check it again. --}}
@php
    use QuackHost\Livery\Pages\ServerSchedules;
    use QuackHost\Livery\Schedules;

    $first = $list[0] ?? null;
    $every = $first['every'] ?? 'day';
    $data = ['list' => $list, 'may' => $may, 'most' => $most, 'keeps' => $nightly['keeps'] ?? 0, 'barred' => $barred, 'down' => $down];
    $often = [
        'day' => 'Every day',
        'week' => 'On days of the week',
        'month' => 'Every month',
        'hours' => 'Every few hours',
        'minutes' => 'Every few minutes',
        'custom' => 'Custom: a cron line',
    ];
    $timeName = ['clock' => 'At', 'past' => 'Past the hour', 'after' => 'Minutes in'][Schedules::timed($every)];
@endphp
<x-filament-panels::page>
    @assets
        @vite('plugins/livery/resources/js/schedules.js')
    @endassets

    <div class="lv-screen lv-schedules" x-data="liverySchedules" x-opened="{ depth: chosen ? 1 : 0, back: () => close() }" wire:ignore data-answers>
        <script type="application/json" data-schedules>@json($data)</script>

        {{-- Every schedule --}}
        <section class="lv-panel" x-bind:class="{ 'lv-schedules-away': chosen }" aria-labelledby="schedules-title">
            <div class="lv-panel-head">
                <h2 id="schedules-title">Schedules</h2>
                @if ($may['create'])
                    <button type="button" class="lv-btn lv-btn-sm lv-btn-second" x-on:click="create()">New schedule</button>
                @endif
            </div>
            <p class="lv-went lv-went-narrow lv-told" role="status" x-says="chosen ? {} : answer"></p>
            <div class="lv-schedules-th" x-show="list.length" @if (! $first) style="display: none" @endif>
                <span>Name</span>
                <span>Next</span>
            </div>
            <div>
                @foreach ($list as $schedule)
                    <div class="lv-schedules-row lv-opens" data-first-draw>
                        <span>{{ $schedule['name'] }}</span>
                        <span class="lv-helper">{{ $schedule['next'] }}</span>
                        <span class="lv-helper">{{ $schedule['words'] }}</span>
                    </div>
                @endforeach
                <template x-for="schedule in list" :key="schedule.id">
                    <button type="button" class="lv-schedules-row lv-opens" aria-controls="chosen" x-bind:aria-current="chosen?.id === schedule.id ? 'true' : null" x-on:click="choose(schedule)">
                        <span x-text="schedule.name"></span>
                        <span class="lv-helper" x-text="schedule.next"></span>
                        <span class="lv-helper" x-text="schedule.words"></span>
                    </button>
                </template>
            </div>
            <p class="lv-panel-line" x-show="! list.length" @if ($first) style="display: none" @endif>{{ $may['create'] ? 'None yet. New schedule opens on a restart every morning, with a warning before it, to keep or to change into anything else.' : 'None yet.' }}</p>
            @if ($nightly)
                <p class="lv-schedules-nightly">
                    The nightly backup is {{ $nightly['at'] === null ? 'off. It is ' : '' }}set on <a href="backups" class="lv-link">Backups</a>{{ $nightly['at'] === null || $down ? '' : ", and runs at {$nightly['at']}" }}.
                </p>
            @endif
        </section>

        {{-- The chosen schedule --}}
        <section id="chosen" class="lv-panel lv-schedules-side" x-beside x-bind:class="{ 'lv-schedules-near': chosen }" aria-labelledby="schedule-title">
            <div class="lv-panel-head">
                @include('livery::back', ['to' => 'the schedules', 'press' => 'close()'])
                <h2 id="schedule-title" x-text="heading()">{{ $first['name'] ?? 'No schedule chosen' }}</h2>
            </div>

            {{-- Asked here, as what asks it is pressed in the list or in this head. --}}
            <div class="lv-schedules-leave" role="alert" x-show="asking === 'leave'" x-cloak x-question>
                <p x-bind:class="{ 'lv-wrong': answer.wrong }" x-says="puts(fresh ? 'The new schedule isn’t saved.' : `“${chosen?.name}” has changes that aren’t saved.`)"></p>
                <span class="lv-buttons">
                    <button type="button" class="lv-btn lv-btn-sm lv-btn-main" x-bind:aria-disabled="busy" x-on:click="saveAndGo()">Save and go on</button>
                    <button type="button" class="lv-btn lv-btn-sm lv-btn-second" x-on:click="go()" x-text="fresh ? 'Discard it' : 'Discard changes'">Discard changes</button>
                    <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" x-on:click="stay()">Cancel</button>
                </span>
            </div>

            <div class="lv-panel-body lv-secondary" x-show="! chosen" @if ($first) style="display: none" @endif>
                <p>A schedule is a timetable: a few steps, such as a warning and a restart, each at the time you choose.</p>
                <p class="lv-answer lv-answer-last" role="status" x-says="chosen ? {} : answer"></p>
            </div>

            <form class="lv-schedules-form" novalidate x-show="chosen" @if (! $first) style="display: none" @endif x-on:submit.prevent="save()">
                <fieldset class="lv-schedules-fields" x-bind:disabled="! mayChange()" @disabled(! $may['update'])>
                    <div class="lv-schedules-name">
                        <div>
                            <label for="schedule-name" class="lv-label">Name</label>
                            <input id="schedule-name" class="lv-field" value="{{ $first['name'] ?? '' }}" maxlength="40" autocomplete="off" x-model="draft.name" aria-describedby="schedule-name-fault" x-bind:aria-invalid="!! faults.name" x-on:input="faults.name = ''" />
                            <p id="schedule-name-fault" class="lv-hint lv-wrong" x-show="faults.name" x-cloak x-text="faults.name"></p>
                        </div>
                        <label class="lv-schedules-on"><input type="checkbox" class="lv-check" x-model="draft.on" @checked($first['on'] ?? true) /> On</label>
                    </div>

                    {{-- How often, and what each choice needs, and nothing else. Each field's name is above it, so they
                         stand side by side, level on their line, and wrap under each other where there is no room. --}}
                    <div class="lv-schedules-often">
                        <div class="lv-schedules-every">
                            <label for="schedule-every" class="lv-label">How often</label>
                            <select id="schedule-every" class="lv-field" x-model="draft.every" x-on:change="shape()">
                                @foreach ($often as $id => $name)
                                    <option value="{{ $id }}" @selected($id === $every)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <fieldset x-show="draft.every === 'week'" @if ($every !== 'week') style="display: none" @endif aria-describedby="schedule-days-fault">
                            <legend class="lv-label">Days</legend>
                            <div class="lv-schedules-days">
                                @foreach (Schedules::DAYS as $index => $day)
                                    <label><input type="checkbox" class="lv-check" @if ($index === 0) id="schedule-days" @endif value="{{ $index }}" x-model="days" @checked(in_array($index, $first['days'] ?? [], true)) x-on:change="faults.days = ''" /> {{ $day }}</label>
                                @endforeach
                            </div>
                            <p id="schedule-days-fault" class="lv-hint lv-wrong" x-show="faults.days" x-cloak x-text="faults.days"></p>
                        </fieldset>

                        <div x-show="draft.every === 'month'" @if ($every !== 'month') style="display: none" @endif>
                            <label for="schedule-day" class="lv-label">Day of the month, 1 to 28</label>
                            <input id="schedule-day" type="number" min="1" max="28" class="lv-field lv-schedules-number" autocomplete="off" value="{{ $first['day'] ?? 1 }}" x-model.number="draft.day" x-on:change="draft.day = within(draft.day, 1, 28)" />
                        </div>

                        <div x-show="draft.every === 'hours'" @if ($every !== 'hours') style="display: none" @endif>
                            <label for="schedule-hours" class="lv-label">Hours between runs</label>
                            <input id="schedule-hours" type="number" min="1" max="23" class="lv-field lv-schedules-number" autocomplete="off" value="{{ $first['n'] ?? 1 }}" x-model.number="draft.n" x-on:change="draft.n = within(draft.n, 1, 23)" />
                        </div>

                        <div x-show="draft.every === 'minutes'" @if ($every !== 'minutes') style="display: none" @endif>
                            <label for="schedule-minutes" class="lv-label">Minutes between runs</label>
                            <input id="schedule-minutes" type="number" min="1" max="59" class="lv-field lv-schedules-number" autocomplete="off" value="{{ $first['n'] ?? 1 }}" x-model.number="draft.n" x-on:change="draft.n = within(draft.n, 1, 59)" />
                        </div>

                        <div class="lv-schedules-cron" x-show="draft.every === 'custom'" @if ($every !== 'custom') style="display: none" @endif>
                            <label for="schedule-cron" class="lv-label">Cron line, such as 0 6 * * *</label>
                            <input id="schedule-cron" class="lv-field lv-mono" autocomplete="off" spellcheck="false" value="{{ $first['cron'] ?? '' }}" x-model="draft.cron" aria-describedby="schedule-cron-fault" x-bind:aria-invalid="!! faults.cron" x-on:input="faults.cron = ''" />
                            <p id="schedule-cron-fault" class="lv-hint lv-wrong" x-show="faults.cron" x-cloak x-text="faults.cron"></p>
                        </div>
                    </div>

                    {{-- The timetable --}}
                    <fieldset class="lv-schedules-steps">
                        <legend class="fi-sr-only">Steps</legend>
                        <div class="lv-schedules-step lv-schedules-step-th" aria-hidden="true">
                            <span x-text="timeName()">{{ $timeName }}</span>
                            <span>Step</span>
                        </div>
                        <ol>
                            @foreach ($first['steps'] ?? [] as $step)
                                <li class="lv-schedules-step" data-first-draw aria-hidden="true">
                                    <input class="lv-field" value="{{ Schedules::time($every, $step['at']) }}" tabindex="-1" />
                                    <select class="lv-field" tabindex="-1"><option>{{ ServerSchedules::KINDS[$step['kind']] ?? $step['label'] }}</option></select>
                                    @if ($step['kind'] === 'command')
                                        <span class="lv-schedules-more"><input class="lv-field lv-mono" value="{{ $step['text'] }}" tabindex="-1" /></span>
                                    @endif
                                    <span class="lv-btn lv-btn-sm lv-btn-quiet">Remove</span>
                                </li>
                            @endforeach
                            <template x-for="(step, index) in draft.steps" :key="step.key">
                                <li class="lv-schedules-step">
                                    <input
                                        class="lv-field"
                                        x-bind:id="`step-time-${step.key}`"
                                        x-bind:aria-label="`${timeName()}, step ${index + 1}`"
                                        x-bind:aria-invalid="!! faults[`time-${step.key}`]"
                                        x-bind:aria-describedby="`step-note-${step.key}`"
                                        x-model="step.time"
                                        autocomplete="off"
                                        maxlength="8"
                                        x-on:focus="$el.select()"
                                        x-on:input="faults[`time-${step.key}`] = ''"
                                        x-on:change="timeChanged(step)"
                                    />
                                    <select class="lv-field" x-bind:aria-label="`Step ${index + 1}`" x-model="step.kind" x-on:change="faults[`text-${step.key}`] = ''">
                                        @foreach (ServerSchedules::KINDS as $id => $name)
                                            <option value="{{ $id }}" @disabled(! isset($kinds[$id]))>{{ $name }}</option>
                                        @endforeach
                                        {{-- What this step was set to elsewhere, which can be kept and not added. --}}
                                        <option value="kept" x-bind:hidden="! step.label" x-bind:disabled="! step.label" x-text="step.label ?? ''"></option>
                                    </select>
                                    <span class="lv-schedules-more" x-show="step.kind === 'command' || stepSays(step)">
                                        <input
                                            x-show="step.kind === 'command'"
                                            class="lv-field lv-mono"
                                            x-bind:id="`step-text-${step.key}`"
                                            x-bind:aria-label="`Command for step ${index + 1}`"
                                            x-bind:aria-invalid="!! faults[`text-${step.key}`]"
                                            x-bind:aria-describedby="`step-note-${step.key}`"
                                            placeholder="say Hello"
                                            x-model="step.text"
                                            autocomplete="off"
                                            spellcheck="false"
                                            x-on:input="faults[`text-${step.key}`] = ''"
                                        />
                                        <span class="lv-helper" x-show="step.kind !== 'command'" x-text="stepSays(step)"></span>
                                    </span>
                                    <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" data-remove x-bind:aria-label="`Remove step ${index + 1}`" x-bind:aria-disabled="draft.steps.length === 1" x-on:click="removeStep(step)">Remove</button>
                                    <p
                                        class="lv-hint lv-schedules-note"
                                        x-bind:class="{ 'lv-wrong': stepFault(step), 'lv-schedules-note-text': faults[`text-${step.key}`] && ! faults[`time-${step.key}`] }"
                                        x-show="stepNote(step)"
                                        x-bind:id="`step-note-${step.key}`"
                                        x-text="stepNote(step)"
                                    ></p>
                                </li>
                            </template>
                        </ol>
                        {{-- One made in another time zone keeps its times; whose they are is said. --}}
                        <p class="lv-helper" x-show="chosen?.zone" @if (! ($first['zone'] ?? null)) style="display: none" @endif x-text="chosen?.zone">{{ $first['zone'] ?? '' }}</p>
                        <div class="lv-act">
                            <button type="button" class="lv-btn lv-btn-sm lv-btn-second" x-bind:aria-disabled="draft.steps.length >= most" x-on:click="addStep()">Add a step</button>
                            <p class="lv-helper" x-show="draft.steps.length >= most" x-cloak>{{ $most }} steps are the most a schedule can have</p>
                        </div>
                    </fieldset>

                    <div class="lv-schedules-only">
                        <label x-bind:class="{ 'lv-helper': starts() }">
                            <input type="checkbox" class="lv-check" @checked($first['onlyRunning'] ?? true) x-bind:checked="draft.onlyRunning && ! starts()" x-bind:disabled="starts()" x-on:change="draft.onlyRunning = $el.checked" />
                            Only while the server is running
                        </label>
                        <span class="lv-helper" x-show="starts()" x-cloak>Not for one that begins with Start</span>
                    </div>
                </fieldset>

                <dl class="lv-schedules-when">
                    <div>
                        <dt>Next</dt>
                        <dd x-text="next()">@if ($first){{ $first['running'] ? 'Running now' : (! $first['on'] ? 'Not while it is off' : ($down ? 'Not while the machine is down' : $first['coming'])) }}@endif</dd>
                    </div>
                    <div>
                        <dt>Last</dt>
                        <dd x-text="chosen?.last">{{ $first['last'] ?? '' }}</dd>
                    </div>
                </dl>

                {{-- What is done with it, and its one answer beside it. Delete asks in their place. --}}
                <div class="lv-act" x-show="asking !== 'delete'">
                    <span class="lv-schedules-do">
                        <button type="submit" class="lv-btn lv-btn-main" aria-disabled="true" x-show="mayChange()" x-bind:aria-disabled="! dirty() || busy" @if (! $may['update']) style="display: none" @endif>Save</button>
                        @if ($may['update'])
                            <button type="button" class="lv-btn lv-btn-quiet" x-show="! fresh" x-bind:aria-disabled="dirty() || busy || down" @if ($down) aria-disabled="true" @endif x-on:click="runNow()">Run now</button>
                        @endif
                        @if ($may['remove'])
                            <button type="button" class="lv-btn lv-btn-quiet" x-show="! fresh" x-on:click="askRemove()">Delete</button>
                        @endif
                        <button type="button" class="lv-btn lv-btn-quiet" x-show="fresh" x-cloak x-on:click="discard()">Discard</button>
                    </span>
                    <p class="lv-answer lv-answer-last" role="status" x-bind:class="{ 'lv-wrong': answer.wrong }" x-says="asking || (dirty() && ! answer.wrong && ! busy) ? {} : answer"></p>
                </div>
                <div class="lv-act" x-show="asking === 'delete'" x-cloak x-question role="alert">
                    <span class="lv-schedules-do">
                        <button type="button" class="lv-btn lv-btn-main" x-bind:aria-disabled="busy" x-on:click="remove()">Delete it</button>
                        <button type="button" class="lv-btn lv-btn-quiet" x-on:click="keep()">Keep it</button>
                    </span>
                    <p x-bind:class="{ 'lv-wrong': answer.wrong }" x-says="puts(`Delete “${chosen?.name}”? It stops running, and its steps are gone.`)"></p>
                </div>
            </form>
        </section>
    </div>
</x-filament-panels::page>
