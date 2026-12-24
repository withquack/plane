{{-- Settings (Pages/ServerSettings), as the drawing's: on the left the name, the software and the ports, on the right the
     size, SFTP and the databases; below 1056px, one column in that order. Every answer has its line on the page, empty,
     from the first frame, in the place of a hint or beside its button, so nothing moves when it speaks. A button that
     works, or can't be pressed for now, is aria-disabled, as it keeps the focus then (focus.js). --}}
@php
    use App\Enums\StartupVariableType;
    use App\Enums\SubuserPermission as May;
    use QuackHost\Livery\Game;
    use QuackHost\Livery\Pages\ServerSettings;

    $answer = fn (string $part) => $said[$part] ?? ['', false];
    $fault = fn (string $field) => is_string($faults[$field] ?? '') ? ($faults[$field] ?? '') : '';
    $size = fn (int $mebibytes) => $mebibytes > 0 ? ($mebibytes % 1024 === 0 ? intdiv($mebibytes, 1024) . ' GiB' : number_format($mebibytes) . ' MiB') : 'Unlimited';
    $software = Game::software($server);
    $backs = (bool) $server->backup_limit;
    $hasFields = $variables->isNotEmpty() || count($images) > 1 || count($startups) > 1;
    // What the egg lets its owner set is all of Software, or what plugins' parts leave of that.
    $its = $part ? ($play['part'] ? 'rest' : 'game') : 'software';
    $sftp = [preg_replace('#//[^@/]*@#', '//', $server->getSftpUrl()), user()->username . '.' . $server->uuid_short];
@endphp
<x-filament-panels::page>
    <div class="lv-screen lv-screen-two">
        <div class="lv-column">
            @if ($may(May::SettingsRename))
                <section class="lv-panel" aria-labelledby="name-title">
                    <div class="lv-panel-head">
                        <h2 id="name-title">Name</h2>
                        <span role="status" class="lv-helper">{{ $answer('name')[0] }}</span>
                    </div>
                    <form class="lv-panel-body" novalidate wire:submit="rename">
                            <div class="lv-line">
                                <label for="server-name" class="fi-sr-only">Server name</label>
                                <input id="server-name" class="lv-field" wire:model="name" value="{{ $name }}" maxlength="{{ ServerSettings::NAME_LENGTH }}" autocomplete="off" aria-describedby="name-hint" aria-invalid="{{ $fault('name') ? 'true' : 'false' }}" />
                                <button type="submit" class="lv-btn lv-btn-main" x-data aria-disabled="{{ in_array(trim($name), ['', $server->name], true) ? 'true' : 'false' }}" x-bind:aria-disabled="! $wire.name.trim() || $wire.name.trim() === @js($server->name)" wire:loading.attr="aria-disabled" wire:target="rename">Save</button>
                            </div>
                        <p id="name-hint" @class(['lv-helper', 'lv-wrong' => $fault('name')])>{{ $fault('name') ?: 'Only you and your staff see it.' . ($play['seen'] !== '' ? " $play[seen] is under Game settings." : '') }}</p>
                    </form>
                </section>
            @endif

            @if ($part && ServerSettings::showsSoftware($server))
                @livewire($part, ['server' => $server], key('software'))
            @endif
            @if ($part && $play['part'] && $may(May::StartupRead))
                @livewire($play['part'], ['server' => $server], key('play'))
            @endif
            {{-- And, where those leave some of what its egg lets its owner set, that, under them. --}}
            @if ($part ? $under && $hasFields : ServerSettings::showsSoftware($server))
                <section class="lv-panel" id="{{ $its }}" aria-labelledby="{{ $its }}-title">
                    <div class="lv-panel-head">
                        <h2 id="{{ $its }}-title">{{ $part ? $play['rest'] : 'Software' }}</h2>
                    </div>
                    <form class="lv-panel-body" novalidate wire:submit="saveSoftware">
                        @if ($waiting)
                            <span hidden wire:poll.5s="follow" wire:key="software-follow"></span>
                        @endif
                        @unless ($part)
                            <dl class="lv-pairs">
                                <dt>Game</dt>
                                <dd>{{ Game::name($server) }}</dd>
                                @if ($software !== Game::name($server))
                                    <dt>Software</dt>
                                    <dd>{{ $software }}</dd>
                                @endif
                            </dl>
                        @endunless

                        @if ($hasFields)
                            <div class="lv-fields">
                                @if (count($images) > 1)
                                    <div>
                                        <label for="image" class="lv-label">{{ $imageName }}</label>
                                        <select id="image" class="lv-field" wire:model="image" @disabled(! $may(May::StartupDockerImage) || $waiting)>
                                            @foreach ($images as $name => $one)
                                                <option value="{{ $one }}" @selected($one === $image)>{{ $name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endif
                                @if (count($startups) > 1)
                                    <div>
                                        <label for="startup" class="lv-label">How it starts</label>
                                        <select id="startup" class="lv-field" wire:model="startup" @disabled(! $may(May::StartupUpdate) || $waiting)>
                                            @foreach ($startups as $name => $one)
                                                <option value="{{ $one }}" @selected($one === $startup)>{{ $name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endif
                                @foreach ($variables as $one)
                                    @php
                                        ['type' => $type, 'options' => $options] = $this->fieldOf($one);
                                        $id = "variable-$one->variable_id";
                                        $wrong = $faults['variables'][$one->variable_id] ?? '';
                                        $off = ! $this->editable($one) || $waiting;
                                        $value = $values[$one->variable_id] ?? '';
                                    @endphp
                                    <div wire:key="{{ $id }}">
                                        <label for="{{ $id }}" class="lv-label">{{ $one->variable->name }}</label>
                                        @if ($type === StartupVariableType::Select)
                                            <select id="{{ $id }}" class="lv-field" wire:model="values.{{ $one->variable_id }}" aria-describedby="{{ $id }}-hint" @disabled($off)>
                                                @foreach ($options as $option)
                                                    <option value="{{ $option }}" @selected((string) $option === $value)>{{ $option }}</option>
                                                @endforeach
                                            </select>
                                        @elseif ($type === StartupVariableType::Toggle)
                                            <select id="{{ $id }}" class="lv-field" wire:model="values.{{ $one->variable_id }}" aria-describedby="{{ $id }}-hint" @disabled($off)>
                                                <option value="1">On</option>
                                                <option value="0" @selected($value === '0')>Off</option>
                                            </select>
                                        @else
                                            <input id="{{ $id }}" class="lv-field" wire:model="values.{{ $one->variable_id }}" value="{{ $value }}" @if ($type === StartupVariableType::Number) inputmode="numeric" @endif placeholder="{{ $one->variable->default_value }}" autocomplete="off" spellcheck="false" aria-describedby="{{ $id }}-hint" aria-invalid="{{ $wrong ? 'true' : 'false' }}" @disabled($off) />
                                        @endif
                                        <p id="{{ $id }}-hint" @class(['lv-hint', 'lv-wrong' => $wrong])>{{ $wrong ?: $one->variable->description }}</p>
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        <div class="lv-act">
                            @if (! in_array($asking, ['again', 'change'], true))
                                {{-- A new server whose software couldn't be put on is set up as chosen, at once, by the one button. --}}
                                @if ($hasFields && ($may(May::StartupUpdate) || $may(May::StartupDockerImage)) && ! ($unset && $may(May::SettingsReinstall)))
                                    {{-- Out of use until something differs from what is saved. --}}
                                    @php($saved = [$server->image, $server->startup, $variables->sortBy('variable_id')->map(fn ($one) => (string) $one->variable_value)->values()->all()])
                                    <button type="submit" class="lv-btn lv-btn-main" x-data aria-disabled="{{ $waiting || [$image, $startup, collect($values)->sortKeys()->values()->all()] === $saved ? 'true' : 'false' }}" x-bind:aria-disabled="@js($waiting) || JSON.stringify([$wire.image, $wire.startup, Object.values($wire.values)]) === JSON.stringify(@js($saved))" wire:key="save-{{ md5(json_encode([$waiting, $server->image, $server->startup, $variables->pluck('variable_value', 'variable_id')])) }}">Save</button>
                                @endif
                                @if (! $part && $may(May::SettingsReinstall))
                                    <button type="button" @class(['lv-btn', $unset ? 'lv-btn-main' : 'lv-btn-second']) @if ($waiting) aria-disabled="true" @endif wire:click="askAgain" wire:loading.attr="aria-disabled" wire:target="askAgain">Set up again</button>
                                    @if (! $hasFields && $setUp[0] === '')
                                        <p class="lv-helper lv-swap">Puts the software's own files back as new</p>
                                    @endif
                                @endif
                                <p role="status" @class(['lv-answer', 'lv-wrong' => $setUp[1]])>{{ $setUp[0] }}</p>
                            @else
                                <div class="lv-ask" role="alert" wire:key="ask-again" x-question>
                                    <p>
                                        {{ $asking === 'change' ? "The change takes $software being set up again." : "Setting it up again puts $software's own files back as new." }}
                                        Worlds, plugins and your configs stay.
                                        @if ($backs)
                                            QuackPlane takes a backup first, then stops the server while it is set up{{ $runs ? ', and starts it again' : '' }}.
                                        @else
                                            This server keeps no backups, so none is taken first. It is stopped while it is set up{{ $runs ? ', then started again' : '' }}.
                                        @endif
                                    </p>
                                    <div class="lv-buttons">
                                        @if ($asking === 'change')
                                            <button type="button" class="lv-btn lv-btn-sm lv-btn-main" wire:click="saveSoftware(true)" wire:loading.attr="aria-disabled">{{ $backs ? 'Back up and change' : 'Change it' }}</button>
                                        @else
                                            <button type="button" class="lv-btn lv-btn-sm lv-btn-main" wire:click="setUpAgain" wire:loading.attr="aria-disabled">{{ $backs ? 'Back up and set up again' : 'Set up again' }}</button>
                                        @endif
                                        <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" wire:click="cancel">Cancel</button>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </form>
                </section>
            @endif

            {{-- Where Software is the page's own, how it runs comes under that. --}}
            @if (! $part && $play['part'] && $may(May::StartupRead))
                @livewire($play['part'], ['server' => $server], key('play'))
            @endif

            @if ($may(May::AllocationRead))
                <section class="lv-panel" id="ports" aria-labelledby="ports-title">
                    <div class="lv-panel-head">
                        <h2 id="ports-title">Ports</h2>
                        <span class="lv-helper">{{ $ports->count() }} of {{ max($ports->count(), (int) $server->allocation_limit) }}</span>
                    </div>
                    @foreach ($ports as $one)
                        <div class="lv-row" wire:key="port-{{ $one->id }}">
                            <span>
                                <span class="lv-mono">{{ $one->alias }}{{ $one->show_port ? ":$one->port" : '' }}</span>
                                <span class="lv-helper">{{ $one->id === $server->allocation_id ? Game::joined($server) . ($beside ? ", with $beside->port open beside it" : '') : ($one->notes ?: 'Not said what for') }}</span>
                            </span>
                            @if ($this->closable($one))
                                <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" aria-label="Close {{ $one->alias }}:{{ $one->port }}" wire:click="closePort({{ $one->id }})" wire:loading.attr="aria-disabled">Close</button>
                            @endif
                        </div>
                    @endforeach
                    @if (config('panel.client_features.allocations.enabled') && $server->allocation && $may(May::AllocationCreate) && $server->allocation_limit > 1)
                        {{-- Under the fields, what opening one takes; a fault in the port, or the answer to Open or Close, in its place. --}}
                        <form class="lv-panel-form" novalidate wire:submit="openPort">
                            <div class="lv-port-line">
                                <div>
                                    <label for="port-number" class="lv-label">Port</label>
                                    <input id="port-number" inputmode="numeric" class="lv-field" wire:model="port" autocomplete="off" aria-describedby="port-hint" aria-invalid="{{ $fault('port') ? 'true' : 'false' }}" />
                                </div>
                                <div>
                                    <label for="port-for" class="lv-label">What it is for (optional)</label>
                                    <input id="port-for" class="lv-field" maxlength="40" wire:model="portFor" autocomplete="off" />
                                </div>
                                <button type="submit" class="lv-btn lv-btn-second" @if ($ports->count() >= $server->allocation_limit) aria-disabled="true" @endif wire:loading.attr="aria-disabled" wire:target="openPort">Open</button>
                            </div>
                            <p id="port-hint" role="status" data-answer @class(['lv-hint', 'lv-wrong' => $fault('port') || $answer('ports')[1]])>{{ $fault('port') ?: ($answer('ports')[0] ?: 'A port takes traffic once the server has restarted.') }}</p>
                        </form>
                    @endif
                </section>
            @endif
        </div>

        <div class="lv-column">
            @if ($mine)
                <section class="lv-panel" id="size" aria-labelledby="size-title">
                    <div class="lv-panel-head">
                        <h2 id="size-title">Size</h2>
                    </div>
                    <div class="lv-panel-body">
                        <dl class="lv-pairs">
                            <dt>Memory</dt>
                            <dd>{{ $size((int) $server->memory) }}</dd>
                            <dt>Storage</dt>
                            <dd>{{ $size((int) $server->disk) }}</dd>
                        </dl>
                        {{-- The Client Portal gives each server it makes its order's number, as external_id. One made by hand,
                             such as one given to a community, has no order to change its size on. --}}
                        @if ($server->external_id)
                            <p class="lv-secondary">A size is changed in the Client Portal. The server restarts once to take the new size.</p>
                            <div>
                                <a href="{{ \QuackHost\Livery\Portal::size($server) }}" class="lv-btn lv-btn-second lv-btn-leaves">Change size
                                    {{ \QuackHost\Livery\Icon::of('arrow') }}
                                </a>
                            </div>
                        @else
                            <p class="lv-secondary"><a class="lv-link" href="mailto:howdy@quack.host?subject={{ rawurlencode("Change the size of $server->name") }}">Write to us to change its size</a>. The server restarts once to take the new size.</p>
                        @endif
                    </div>
                </section>
            @endif

            @if ($may(May::FileSftp))
                <section class="lv-panel" id="sftp" aria-labelledby="sftp-title">
                    <div class="lv-panel-head">
                        <h2 id="sftp-title">SFTP</h2>
                    </div>
                    <div class="lv-panel-body">
                        <p class="lv-secondary">For files too big for the browser: any SFTP program, such as FileZilla or WinSCP, reaches the server's files with these.</p>
                        <dl class="lv-pairs lv-pairs-long">
                            <dt>Address</dt>
                            <dd><span class="lv-mono">{{ $sftp[0] }}</span> @includeIsolated('livery::copy-link', ['text' => $sftp[0], 'what' => 'the SFTP address'])</dd>
                            <dt>Username</dt>
                            <dd><span class="lv-mono">{{ $sftp[1] }}</span> @includeIsolated('livery::copy-link', ['text' => $sftp[1], 'what' => 'the SFTP username'])</dd>
                            <dt>Password</dt>
                            <dd role="status">{{ ServerSettings::ownPassword() ? ServerSettings::passwordSet() : 'The one you log in to QuackPlane with' }}</dd>
                        </dl>
                        @if (ServerSettings::ownPassword() && $settingPassword)
                            <form novalidate wire:submit="setPassword" wire:key="sftp-form" x-question>
                                <label for="sftp-password" class="lv-label">New SFTP password</label>
                                <div class="lv-line">
                                    <input id="sftp-password" type="password" class="lv-field" autocomplete="new-password" wire:model="password" aria-describedby="sftp-hint" aria-invalid="{{ $fault('password') ? 'true' : 'false' }}" />
                                    <button type="submit" class="lv-btn lv-btn-main" wire:loading.attr="aria-disabled" wire:target="setPassword">Set</button>
                                    <button type="button" class="lv-btn lv-btn-quiet" wire:click="keepPassword">Cancel</button>
                                </div>
                                <p id="sftp-hint" @class(['lv-hint', 'lv-wrong' => $fault('password')])>{{ $fault('password') ?: 'At least 12 characters, of any kind. It is the same on every server you reach.' }}</p>
                            </form>
                        @elseif (ServerSettings::ownPassword())
                            <div wire:key="sftp-act">
                                <button type="button" class="lv-btn lv-btn-second" wire:click="askPassword">Set a password</button>
                            </div>
                        @endif
                    </div>
                </section>
            @endif

            @if ($may(May::DatabaseRead) && ($databases->isNotEmpty() || ($hasHosts && $server->database_limit > 0)))
                <section class="lv-panel" id="databases" aria-labelledby="databases-title">
                    <div class="lv-panel-head">
                        <h2 id="databases-title">Databases</h2>
                        <span class="lv-helper">{{ $databases->count() }} of {{ max($databases->count(), (int) $server->database_limit) }}</span>
                    </div>
                    @forelse ($databases as $one)
                        <div class="lv-row lv-row-two" wire:key="database-{{ $one->id }}">
                            <span>
                                <span class="lv-mono">{{ $one->database }}</span>
                                <span class="lv-helper">At {{ $one->address() }}, for {{ $one->username }}</span>
                            </span>
                            <span class="lv-buttons">
                                @if ($may(May::DatabaseUpdate) && $may(May::DatabaseViewPassword))
                                    <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" aria-label="New password for {{ $one->database }}" wire:click="askDatabase('password', {{ $one->id }})">New password</button>
                                @endif
                                @if ($may(May::DatabaseDelete))
                                    <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" aria-label="Delete {{ $one->database }}" wire:click="askDatabase('delete', {{ $one->id }})">Delete</button>
                                @endif
                            </span>
                        </div>
                        @if ($asking === "delete:$one->id")
                            <div class="lv-ask" role="alert" wire:key="ask-{{ $one->id }}" x-question>
                                <p>Delete {{ $one->database }} and everything in it? {{ ServerSettings::databaseKept($one) }}</p>
                                <div class="lv-buttons">
                                    <button type="button" class="lv-btn lv-btn-sm lv-btn-main" wire:click="deleteDatabase" wire:loading.attr="aria-disabled">Delete it</button>
                                    <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" wire:click="cancel">Cancel</button>
                                </div>
                            </div>
                        @elseif ($asking === "password:$one->id")
                            <div class="lv-ask" role="alert" wire:key="ask-{{ $one->id }}" x-question>
                                <p>Make a new password for {{ $one->database }}? The old one stops working at once, so whatever uses it needs the new one in its config.</p>
                                <div class="lv-buttons">
                                    <button type="button" class="lv-btn lv-btn-sm lv-btn-main" wire:click="newPassword" wire:loading.attr="aria-disabled">Make a new password</button>
                                    <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" wire:click="cancel">Cancel</button>
                                </div>
                            </div>
                        @endif
                    @empty
                        <p class="lv-panel-line">None yet. Plugins such as LuckPerms and CoreProtect can keep their data in one.</p>
                    @endforelse

                    @if ($made)
                        <div class="lv-ask" aria-live="polite" wire:key="made">
                            <p>{{ $made['password'] ? "Its details. The password is shown this once: keep it in the plugin's config now." : 'Its details.' }}</p>
                            <dl class="lv-pairs">
                                <dt>Host</dt>
                                <dd class="lv-mono">{{ $made['host'] }}</dd>
                                <dt>Database</dt>
                                <dd class="lv-mono">{{ $made['name'] }}</dd>
                                <dt>Username</dt>
                                <dd class="lv-mono">{{ $made['user'] }}</dd>
                                @if ($made['password'])
                                    <dt>Password</dt>
                                    <dd><span class="lv-mono">{{ $made['password'] }}</span> @includeIsolated('livery::copy-link', ['text' => $made['password'], 'what' => 'the database password'])</dd>
                                @endif
                            </dl>
                            <div class="lv-buttons"><button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" wire:click="closeDetails">Done</button></div>
                        </div>
                    @endif

                    @if ($hasHosts && $server->database_limit > 0 && $may(May::DatabaseCreate))
                        {{-- Under the field, what comes with one; a fault in the name, or the answer to a press, in its place. --}}
                        <form class="lv-panel-form" novalidate wire:submit="makeDatabase">
                            <label for="database-name" class="lv-label">Database name, such as coreprotect</label>
                            <div class="lv-line">
                                <span class="lv-mono lv-prefix">s{{ $server->id }}_</span>
                                <input id="database-name" class="lv-field lv-mono" wire:model="databaseName" autocomplete="off" spellcheck="false" aria-describedby="database-hint" aria-invalid="{{ $fault('database') ? 'true' : 'false' }}" />
                                <button type="submit" class="lv-btn lv-btn-second" @if ($databases->count() >= $server->database_limit) aria-disabled="true" @endif wire:loading.attr="aria-disabled" wire:target="makeDatabase">Make</button>
                            </div>
                            <p id="database-hint" role="status" data-answer @class(['lv-hint', 'lv-wrong' => $fault('database') || $answer('databases')[1]])>{{ $fault('database') ?: ($answer('databases')[0] ?: 'Its username and password are made with it, the password shown once.') }}</p>
                        </form>
                    @endif
                </section>
            @endif

            @if ($mounts)
                <p class="lv-helper">QuackHost offers this server <a class="lv-link" href="{{ \App\Filament\Server\Pages\Mounts::getUrl() }}">shared folders</a>.</p>
            @endif
        </div>
    </div>
</x-filament-panels::page>
