{{--
    The console, as the drawing has it (drawings/plane, servers/[id]/index.astro in design): the server's log, the line
    for commands at its foot, and under it what the server uses. LiveryProvider puts this ahead of Pelican v1.0.0's own
    view of its widget (resources/views/filament/components/server-console.blade.php), whose class still gives the
    connection, its key and who may send commands. What the page does is resources/js/console.js; when Pelican moves to a
    new version, see whether its view has learned a new event from Wings, and have ours hear it too.

    A new server's log is empty until it is first started, so QuackPlane says in it how it was set up (NewServer), and the
    picture of its state stands in the empty corner: the crane as it is set up, then the goose asleep by the dark rack.
    Under it stands what its first Start accepts (Eula). One whose software couldn't be put on has the way on there: to be
    set up again, at once, as nothing in it is its owner's yet, or with something else, chosen in Settings.

    A start that waits for a login to its game's maker (Login) asks for it at the log's foot, of whoever may start the
    server: what it needs, until when it waits, and the way to the maker's own page, in a new tab, so the log is there to come
    back to, where it says how the start goes on. Whoever may not is told whose it is to do. Under it stands that commands go
    in once it has started. A login whose account may not own the game is offered another where commands went, and the log
    says why the last start got no further.

    A storage that is almost full is said there too, as its machine stops the server once it is (Storage): with how much is
    in use, what comes of it when no more is, and the way to make room. It comes and goes as the server writes, with the
    Disk figure under it.

    One that runs and can't keep up says so there first, with what takes the most of its ticks and the press that does
    something about it (Livewire\KeepsUp). How long a tick takes is the first of its figures, where its game tells (Ticks).

    One that runs again after a crash says there why it had, once that is known, quietly, and what helps (Livewire\Recovered).

    What stands at the log's foot takes its room from the log, which keeps to its last lines, so nothing under it moves.

    Where something is known to be in the way of the next start of a server that is down, as after a crash whose cause its
    log says, what puts it right stands where commands went (Livewire\Mending), and the log says why.

    A machine sends the log of a server that runs, and of no other, so the last log of one that is down is drawn into the
    page. Where nothing comes from it any more, as the reader has no connection, that stands first at the log's foot, with since
    when, what it means for the server, which is nothing, and that the log goes on by itself.
    A suspended server's keeps no connection open at all, so QuackPlane's lines on its suspension come after it, and never why,
    as its staff read it too. Where commands went its owner reads what comes of it. One that has ended says so there, and where
    to download what is left, and until when; nothing runs on it, so it has no figures (Standing).
--}}
@php
    use App\Enums\ContainerStatus;
    use App\Enums\ServerState;
    use App\Enums\SubuserPermission;
    use App\Filament\Server\Pages\Settings;
    use App\Filament\Server\Resources\Backups\Pages\ListBackups;
    use App\Filament\Server\Resources\Files\Pages\ListFiles;
    use Livewire\Livewire;
    use QuackHost\Livery\Bill;
    use QuackHost\Livery\Eula;
    use QuackHost\Livery\Fix;
    use QuackHost\Livery\Held;
    use QuackHost\Livery\Login;
    use QuackHost\Livery\Newer;
    use QuackHost\Livery\NewServer;
    use QuackHost\Livery\Pages\ServerFiles;
    use QuackHost\Livery\Pages\ServerSettings;
    use QuackHost\Livery\People;
    use QuackHost\Livery\Power;
    use QuackHost\Livery\Recovery;
    use QuackHost\Livery\SetUpAgain;
    use QuackHost\Livery\Standing;
    use QuackHost\Livery\Storage;
    use QuackHost\Livery\Ticks;
    use QuackHost\Livery\Whose;

    $server = $this->server;
    $standing = Standing::of($server);
    $ended = (bool) $standing?->ended;
    $login = Login::of($server);
    $mayStart = (bool) user()?->can(SubuserPermission::ControlStart, $server);
    $maySend = $this->authorizeSendCommand();
    $running = $this->canSendCommand() && ! $login;
    $status = $server->retrieveStatus();
    $now = $server->retrieveResources();

    $down = ! $standing && $status->isStartable();
    $new = $down && NewServer::waits($server);
    // Its set-up has stopped: a new one's is tried again right here, any other's in Settings, where that is asked first.
    $unset = NewServer::stopped($server);
    $again = in_array($server->status, SetUpAgain::FAILED, true) && SetUpAgain::alone($server) && Whose::changes(user(), $server);
    $accepts = $down && $mayStart && Eula::asks($server);
    // One that stopped as nobody accepted the EULA has that to be told, and nothing to put right.
    $unaccepted = $accepts && ! $new && Eula::stopped($server) !== null;
    $fix = $down && ! $unaccepted && ! $server->isInConflictState() ? Fix::of($server) : null;
    // Why its last start got no further than its login, and what the next one goes by: with its storage full, none does.
    $logs = $down && $fix?->of !== 'full';
    $stuck = $logs ? Login::why($server) : null;
    $refused = $logs && $mayStart && Login::refused($server);
    $asks = $logs && $mayStart ? Login::next($server) : null;
    // In the page from the start, as it is the script that shows it once that much is in use.
    $fills = $server->disk > 0 && ! $standing && ! $server->isInConflictState() && $status !== ContainerStatus::Missing;
    $files = $fills ? Storage::files($server, user()) : null;
    $ticks = $ended ? null : Ticks::follow($server);
    // The page has it, and what is drawn of the console anew after that leaves the log alone.
    $last = $down && ! $new && $server->status === null && ! Livewire::isLivewireRequest() && user()?->can(SubuserPermission::WebsocketConnect, $server) ? Standing::lastLog($server) : null;
    // Something longer than a set-up has it, and says so in its own words.
    $held = Held::of($server);
    $picture = match (true) {
        $held !== null => null,
        $server->status === ServerState::Installing => 'setup',
        $new => 'stopped',
        default => null,
    };

    // What its figures say before their script does (console.js), in its words: the disk's, as its machine last had it, and of
    // a server that is down that the others are nothing.
    $offline = $standing !== null || ($server->status === null && $status->isOffline());
    $size = fn (int $bytes) => $bytes ? str_replace(' ', "\u{00A0}", ServerFiles::bytes($bytes)) : '0';
    $of = fn (int $used, int $mebibytes) => $size($used) . ($mebibytes ? ' of ' . $size($mebibytes * 1024 ** 2) : '');
    $says = $offline ? ['cpu' => '0%', 'memory' => $of(0, (int) $server->memory), 'network' => "0\u{00A0}bps"] : [];
    $used = (int) ($now['disk_bytes'] ?? 0);
    $share = $server->disk ? min(100, 100 * $used / ($server->disk * 1024 ** 2)) : 0;

    // Where Backups stays open meanwhile, it says how far a restore has got.
    $backups = $server->status === ServerState::RestoringBackup ? Standing::way(ListBackups::class) : null;

    // Settings says how far one that is set up again has got, or the screen that asked for what it is held for.
    $settings = in_array($server->status, SetUpAgain::STATES, true) && ! NewServer::comes($server) && ServerSettings::canAccess() ? Settings::getUrl() . '#software' : null;
    $followed = $server->status === ServerState::Installing && ! $held ? SetUpAgain::followed($server) ?? ($settings ? ['Settings', $settings] : null) : null;

    // What is left of an ended one, for its owner to download: each screen that has something of it.
    $worlds = $ended ? collect(filament()->getCurrentPanel()->getPages())->first(fn (string $page) => $page::getSlug() === 'worlds' && $page::canAccess()) : null;
    $left = $ended && $server->owner_id === user()?->id ? array_filter([
        'worlds' => $worlds ? $worlds::getUrl() : null,
        'files' => Standing::way(ListFiles::class),
        'backups' => Standing::backups($server),
    ]) : [];

    $why = match (true) {
        $ended => 'The server has ended.',
        $server->isSuspended() && $standing => 'The server is suspended' . ($maySend ? ', so it takes no commands.' : '.') . ($standing->told ? ' ' . People::name($server->user) . ' has been told why.' : ''),
        $held !== null => $held->foot,
        ! $maySend => People::name($server->user) . " hasn't let you send commands to {$server->name}.",
        $login !== null => 'Commands go in once the server has started.',
        NewServer::comes($server) => 'The server is being set up. Commands go in once it has started.',
        $server->status === ServerState::Installing => 'The server is being set up.' . ($followed ? '' : ' Commands go in once it has started.'),
        in_array($server->status, SetUpAgain::STATES, true) => "The server's software couldn't be put on." . ($again ? '' : ' ' . People::name($server->user) . ' can set it up again.'),
        $server->status === ServerState::RestoringBackup => 'The server is being restored.',
        $server->isSuspended() => 'The server is suspended, so it takes no commands.',
        $server->node->isUnderMaintenance() => 'The machine the server runs on is under maintenance.',
        $server->transfer !== null => 'The server is being moved to another machine.',
        $server->isInConflictState() => 'The server takes no commands right now.',
        $status === ContainerStatus::Stopping => 'The server is stopping.',
        $status === ContainerStatus::Missing => "Commands go in once the server's machine answers.",
        Power::crashed($server, $status) !== null => 'The server crashed, so it takes no commands.',
        default => 'The server is stopped, so it takes no commands.',
    };
@endphp
{{-- The processor the figures are a share of, and that a new server is set up, or why it isn't, on the part itself, where
     each new drawing of it (fresh.blade.php) brings them as they are now. --}}
<x-filament::widget data-ready="{{ match (true) { $new => NewServer::ready($server), $unset => NewServer::failed($server), default => '' } }}" data-cpu-limit="{{ $server->cpu > 0 ? (int) $server->cpu : 100 * max(1, (int) ($server->node->systemInformation()['cpu_count'] ?? 1)) }}">
    @assets
        @vite('plugins/livery/resources/js/console.js')
    @endassets

    <div @class(['lv-console', 'lv-console-last' => $ended])>
        <section class="lv-console-box" aria-label="Console">
            <div class="lv-log-box">
                <div class="lv-log-part">
                    <div class="lv-log" role="log" tabindex="0" aria-label="Server log" wire:ignore></div>

                    @if ($picture)
                        @include('livery::picture', ['name' => $picture, 'class' => 'lv-scene lv-log-picture', 'width' => 192])
                    @endif

                    {{-- Back to the log's foot: past lines that came meanwhile, or from a moment a figure led to. --}}
                    <button type="button" class="lv-btn lv-btn-sm lv-btn-main lv-log-newest" hidden wire:ignore>Newest lines</button>
                </div>

                @unless ($standing)
                    {{-- Its words are the script's, as nothing else is there to have them then. --}}
                    <div role="status" wire:ignore>
                        <div class="lv-log-foot" data-still hidden>
                            <div>
                                <p></p>
                                <p class="lv-secondary"><span></span>@if ($where = config('livery.status_url'))<span data-fault> <a href="{{ $where }}" class="lv-link">Service Status</a> says whether the fault is ours.</span>@endif</p>
                            </div>
                        </div>
                    </div>
                @endunless

                @if ($ticks && ! $standing)
                    @livewire('livery-keeps-up', ['server' => $server], key('keeps-up'))
                @endif

                @if (Recovery::known() && ! $standing)
                    @livewire('livery-recovered', ['server' => $server], key('recovered'))
                @endif

                @if (Newer::known() && ! $standing)
                    @livewire('livery-behind', ['server' => $server], key('behind'))
                @endif

                @if (Login::asks($server))
                    {{-- There before it speaks, so that it is read aloud as it does. --}}
                    <div role="status">
                        @if ($login)
                            <div class="lv-log-foot">
                                <div>
                                    <p>To finish starting, this server needs a {{ $login->to }} login{{ $mayStart ? ', with an account that owns the game' : '' }}. Nobody can join until it has one.</p>
                                    @if ($mayStart)
                                        <p class="lv-secondary">The server waits until {{ Power::when($login->until) }}. {{ $login->another ? "If your browser is still logged in to {$login->to} with the other account, log out there first." : "Later starts don't ask, unless the last was more than {$login->days} days ago." }}</p>
                                    @else
                                        <p class="lv-secondary">{{ People::name($server->user) }} can log it in.</p>
                                    @endif
                                </div>
                                @if ($mayStart)
                                    <a href="{{ $login->link }}" target="_blank" rel="noopener noreferrer" class="lv-btn lv-btn-sm lv-btn-main lv-btn-leads" aria-label="Log in to {{ $login->to }}, in a new tab">Log in to {{ $login->to }} {{ \QuackHost\Livery\Icon::of('arrow') }}</a>
                                @endif
                            </div>
                        @endif
                    </div>
                @endif

                @if ($fills)
                    <div role="status">
                        <div class="lv-log-foot" data-almost-full @if (Storage::room($server) !== 'little') hidden @endif>
                            <div>
                                <p>Its storage is almost full: <span data-in-use>{{ Storage::said($server) }}</span> in use.</p>
                                {{-- A server that goes down by itself has the shorter one in the room of the longer: the log's last lines stay where they are. --}}
                                <p class="lv-files-swap lv-secondary">
                                    <span>Once it is full, the server {{ $down ? '' : 'is stopped, and ' }}can't start until there is room.{{ $files ? '' : ' ' . People::name($server->user) . ' can make some.' }}</span>
                                    @if ($down)
                                        <span class="lv-files-unsaid" aria-hidden="true">Once it is full, the server is stopped, and can't start until there is room.{{ $files ? '' : ' ' . People::name($server->user) . ' can make some.' }}</span>
                                    @endif
                                </p>
                            </div>
                            @if ($files)
                                <a href="{{ $files }}" @class(['lv-btn lv-btn-sm', $down ? 'lv-btn-second' : 'lv-btn-main'])>Make room on Files</a>
                            @endif
                        </div>
                    </div>
                @endif

                @if ($maySend && ! $standing)
                    {{-- A player turned away by the whitelist, offered in. --}}
                    <div class="lv-offer" role="alert" hidden wire:ignore>
                        <p></p>
                        <span class="lv-buttons">
                            <button type="button" class="lv-btn lv-btn-sm lv-btn-main" data-let></button>
                            <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet lv-offer-wide" data-off>Turn the whitelist off</button>
                            <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" data-no>Not now</button>
                        </span>
                    </div>
                @endif
            </div>

            {{-- Where commands go in while the server runs, or why none do. The line for them stays in the page while it is
                 not shown, as the script listens to it. --}}
            <div class="lv-prompt">
                @if ($maySend && ! $standing)
                    <span @class(['lv-prompt-line', 'lv-prompt-off' => ! $running])>
                        <span class="lv-prompt-mark" aria-hidden="true">»</span>
                        <label for="send-command" class="fi-sr-only">Command</label>
                        <input id="send-command" class="lv-prompt-input" type="text" @readonly(! $running) placeholder="Command, without /" autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="send" />
                        {{-- A phone's keyboard has no up arrow to bring the last one back with. --}}
                        <button type="button" id="command-before" class="lv-btn lv-btn-quiet lv-prompt-before" aria-label="The command before" hidden wire:ignore>
                            {{ \QuackHost\Livery\Icon::of('chevron-up') }}
                        </button>
                        <button type="button" id="send-command-button" class="lv-btn lv-btn-quiet">Send</button>
                    </span>
                @endif
                @if ($standing?->foot)
                    <p>{{ $standing->foot }}</p>
                @elseif ($left)
                    <p>Download your {!! collect($left)->map(fn (string $url, string $what) => '<a href="' . e($url) . '" class="lv-link">' . $what . '</a>')->join(', ', ' or ') !!} before {{ $standing->until }}.</p>
                @elseif ($stuck || $asks)
                    <div class="lv-mending" data-of="{{ $stuck['of'] ?? '' }}" data-cause="{{ $stuck['says'] ?? '' }}">
                        @if ($refused)
                            <div class="lv-mend">
                                <p>Start tries the same account again.</p>
                                <span class="lv-buttons">
                                    <button type="button" class="lv-btn lv-btn-sm lv-btn-wraps lv-btn-main" wire:click="$dispatch('livery-other-login')">Log in with another account</button>
                                </span>
                            </div>
                        @else
                            <p>{{ $asks ?? $why }}</p>
                        @endif
                    </div>
                @elseif ($again)
                    <div class="lv-mending">
                        <div class="lv-mend lv-mend-short">
                            <p>The server's software couldn't be put on.</p>
                            <span class="lv-buttons">
                                @if ($unset)
                                    <button type="button" class="lv-btn lv-btn-sm lv-btn-wraps lv-btn-main" wire:click="$dispatch('livery-again')">Set up again</button>
                                    @if (ServerSettings::chooses($server))
                                        <a href="{{ $settings }}" class="lv-btn lv-btn-sm lv-btn-wraps lv-btn-quiet">Change its software</a>
                                    @endif
                                @else
                                    <a href="{{ $settings }}" class="lv-btn lv-btn-sm lv-btn-wraps lv-btn-main">Set it up again</a>
                                @endif
                            </span>
                        </div>
                    </div>
                @elseif ($fix)
                    @livewire('livery-mending', ['server' => $server, 'else' => $why, 'accepts' => $accepts], key("mending-$fix->of"))
                @elseif ($accepts)
                    <p>{{ $unaccepted ? 'The server stopped, as nobody has accepted the' : ($new ? 'It has never run.' : $why) . ' Starting it the first time accepts the' }} <a href="{{ Eula::URL }}" class="lv-link">Minecraft EULA</a>{{ $unaccepted ? ' yet. Start accepts it.' : '.' }}</p>
                @elseif (! $running)
                    <p>{{ $why }}@if ($maySend && $backups) <a href="{{ $backups }}" class="lv-link">Backups</a> says how far it has got.@endif @if ($maySend && $followed)<a href="{{ $followed[1] }}" class="lv-link">{{ $followed[0] }}</a> says how far it has got.@endif</p>
                @endif
                <span class="lv-prompt-log" wire:ignore>
                    <button type="button" id="console-copy" class="lv-btn lv-btn-quiet"><span aria-live="polite">Copy log</span></button>
                    <button type="button" id="console-download" class="lv-btn lv-btn-quiet">Download log</button>
                </span>
            </div>
        </section>

        {{-- What the server uses, each figure once: processor, memory and network as a line over the last five minutes, with
             the value now under its name, and disk, which hardly moves, as a bar. A moment pointed at is marked in them
             all, its value in the place of the value now, so nothing moves; a stretch dragged over fills them all, its peak
             there. Before them, where the game tells it, how long a tick takes, as that says whether the server keeps up,
             which none of the others does: what a tick has is halfway up, with a hairline there, and its line is red over
             it. The tile is there but hidden while nothing is known of them, as the script shows it once something is. --}}
        @unless ($ended)
        <div
            class="lv-figures"
            data-memory="{{ (int) $server->memory * 1024 * 1024 }}"
            data-disk="{{ (int) $server->disk * 1024 * 1024 }}"
            data-disk-now="{{ $used }}"
            wire:ignore
        >
            @foreach (($ticks ? ['ticks' => 'Tick time'] : []) + ['cpu' => 'Processor', 'memory' => 'Memory', 'network' => 'Network'] as $figure => $name)
                <figure data-figure="{{ $figure }}" @if ($figure === 'ticks' && ! $ticks['known']) hidden @endif>
                    <figcaption>
                        <span class="lv-figure-name">
                            <span class="lv-figure-title">{{ $name }} <span class="lv-figure-peak" hidden>peak</span></span>
                            <span class="lv-figure-when"></span>
                            <span class="lv-figure-during"></span>
                            {{-- Its words where they fit beside the name and a time, and an icon where they don't. --}}
                            <button type="button" class="lv-figure-zoomed" hidden>
                                <span>Zoom out</span>
                                {{ \QuackHost\Livery\Icon::of('zoom-out', 16) }}
                            </button>
                        </span>
                        <span class="lv-figure-now">
                            @if ($figure === 'network')
                                <span><i></i><span>In</span><span data-value>{{ $says[$figure] ?? '…' }}</span></span>
                                <span><i class="lv-figure-out"></i><span>Out</span><span data-value>{{ $says[$figure] ?? '…' }}</span></span>
                            @else
                                <span data-value>{{ $says[$figure] ?? '…' }}</span>
                            @endif
                        </span>
                    </figcaption>
                    <div class="lv-figure-line" tabindex="0" role="slider" aria-label="{{ $name }}, the last five minutes" aria-describedby="figures-keys" aria-valuemin="0" aria-valuemax="100" aria-valuenow="100">
                        <svg viewBox="0 0 100 40" preserveAspectRatio="none" aria-hidden="true">
                            <line x1="0" x2="100" y1="40" y2="40"></line>
                            @if ($figure === 'ticks')
                                <line class="lv-figure-limit" x1="0" x2="100" y1="20" y2="20"></line>
                                <linearGradient id="lv-ticks" gradientUnits="userSpaceOnUse" x1="0" x2="0" y1="0" y2="40">
                                    <stop offset="0.5" stop-color="#fa4d56"></stop>
                                    <stop offset="0.5" stop-color="#1192e8"></stop>
                                </linearGradient>
                            @endif
                            {{-- The color of the line for ticks is here, as Safari looks for one by its name in the stylesheet otherwise. --}}
                            @if ($figure !== 'network')
                                <polygon @if ($figure === 'ticks') style="fill: url(#lv-ticks)" @endif></polygon>
                            @endif
                            <polyline @if ($figure === 'ticks') style="stroke: url(#lv-ticks)" @endif></polyline>
                            @if ($figure === 'network')
                                <polyline class="lv-figure-out"></polyline>
                            @endif
                        </svg>
                        <span class="lv-figure-band" hidden></span>
                        <span class="lv-figure-at" hidden>
                            <span></span>
                            <i></i>
                            @if ($figure === 'network')
                                <i class="lv-figure-out"></i>
                            @endif
                        </span>
                    </div>
                </figure>
            @endforeach
            <figure data-figure="disk">
                <figcaption>
                    <span class="lv-figure-name"><span class="lv-figure-title">Disk</span> <span class="lv-figure-when"></span></span>
                    <span class="lv-figure-now"><span data-value>{{ $of($used, (int) $server->disk) }}</span></span>
                </figcaption>
                <div class="lv-figure-bar"><span><span @class(['lv-figure-full' => $share >= 90, 'lv-figure-soon' => $share >= 70 && $share < 90]) style="width: {{ $share }}%"></span></span></div>
            </figure>
            <p id="figures-keys" class="fi-sr-only">Shift and the arrow keys select a stretch. Enter zooms in on it, and Escape zooms out.</p>
        </div>
        @endunless
    </div>

    @script
        <script>
            window.LiveryConsole($wire, {
                uuid: @js($server->uuid),
                socket: @js($this->getSocket()),
                file: @js(str($server->name)->slug()->toString() ?: 'server'),
                login: @js(Login::asks($server)),
                starts: @js($mayStart),
                ticks: @js($standing ? null : ($ticks['address'] ?? null)),
                offline: @js($offline),
                running: @js(! $standing && $status === ContainerStatus::Running),
                logs: @js(user()?->can(SubuserPermission::FileRead, $server) && user()->can(SubuserPermission::FileReadContent, $server) ? config("livery.games.{$server->egg->uuid}.logs") : null),
                started: @js(! $standing && ($now['uptime'] ?? 0) > 0 ? (int) now()->subMillis((int) $now['uptime'])->valueOf() : null),
                last: @js($last ?: null),
                standing: @js($standing ? ['log' => Standing::lastLog($server), 'says' => $standing->log] : null),
                back: @js($standing ? [] : Bill::of($server, user())->log),
                began: @js(! $standing && ! $held && NewServer::untouched($server) ? NewServer::began($server) : null),
            });
        </script>
    @endscript
</x-filament::widget>
