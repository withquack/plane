{{--
    The console, as the drawing has it (drawings/plane, servers/[id]/index.astro in design): the server's log, the line
    for commands at its foot, and under it what the server uses. LiveryProvider puts this ahead of Pelican v1.0.0's own
    view of its widget (resources/views/filament/components/server-console.blade.php), whose class still gives the
    connection, its key and who may send commands. What the page does is resources/js/console.js; when Pelican moves to a
    new version, see whether its view has learned a new event from Wings, and have ours hear it too.
--}}
@php
    use App\Enums\ContainerStatus;
    use App\Enums\ServerState;
    use App\Filament\Server\Resources\Backups\Pages\ListBackups;

    $server = $this->server;
    $maySend = $this->authorizeSendCommand();
    $running = $this->canSendCommand();
    $status = $server->retrieveStatus();
    $now = $server->retrieveResources();

    // Where Backups stays open meanwhile, it says how far a restore has got.
    $backups = $server->status === ServerState::RestoringBackup && get_class(app(ListBackups::class))::canAccess() ? ListBackups::getUrl() : null;
    $why = match (true) {
        ! $maySend => "{$server->user->username} hasn't let you send commands to {$server->name}.",
        $server->status === ServerState::Installing => 'The server is being set up. Commands go in once it has started.',
        $server->status === ServerState::RestoringBackup => 'The server is being restored.',
        $server->isSuspended() => 'The server is suspended, so it takes no commands.',
        $server->isInConflictState() => 'The server takes no commands right now.',
        $status === ContainerStatus::Stopping => 'The server is stopping.',
        $status === ContainerStatus::Missing => "The machine the server runs on doesn't answer right now.",
        default => 'The server is stopped, so it takes no commands.',
    };
@endphp
{{-- The processor the figures are a share of, on the part itself, where each new drawing of it (fresh.blade.php) brings it
     as it is now. --}}
<x-filament::widget data-cpu-limit="{{ $server->cpu > 0 ? (int) $server->cpu : 100 * max(1, (int) ($server->node->systemInformation()['cpu_count'] ?? 1)) }}">
    @assets
        @vite('plugins/livery/resources/js/console.js')
    @endassets

    <div class="lv-console">
        <section class="lv-console-box" aria-label="Console">
            <div class="lv-log" role="log" tabindex="0" aria-label="Server log" wire:ignore></div>

            @if ($maySend)
                {{-- A player turned away by the whitelist, offered in, over the log's foot. --}}
                <div class="lv-offer" role="alert" hidden wire:ignore>
                    <p></p>
                    <span class="lv-buttons">
                        <button type="button" class="lv-btn lv-btn-sm lv-btn-main" data-let></button>
                        <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet lv-offer-wide" data-off>Turn the whitelist off</button>
                        <button type="button" class="lv-btn lv-btn-sm lv-btn-quiet" data-no>Not now</button>
                    </span>
                </div>
            @endif

            {{-- Back to the log's foot: past lines that came meanwhile, or from a moment a figure led to. --}}
            <button type="button" class="lv-btn lv-btn-sm lv-btn-main lv-log-newest" hidden wire:ignore>Newest lines</button>

            {{-- Where commands go in while the server runs, or why none do. The line for them stays in the page while it is
                 not shown, as the script listens to it. --}}
            <div class="lv-prompt">
                @if ($maySend)
                    <span @class(['lv-prompt-line', 'lv-prompt-off' => ! $running])>
                        <span class="lv-prompt-mark" aria-hidden="true">»</span>
                        <label for="send-command" class="fi-sr-only">Command</label>
                        <input id="send-command" class="lv-prompt-input" type="text" @readonly(! $running) placeholder="Command, without the /" autocomplete="off" autocapitalize="off" spellcheck="false" />
                        <button type="button" id="send-command-button" class="lv-btn lv-btn-quiet">Send</button>
                    </span>
                @endif
                @unless ($running)
                    <p>{{ $why }}@if ($maySend && $backups) <a href="{{ $backups }}" class="lv-link">Backups</a> says how far it has got.@endif</p>
                @endunless
                <span class="lv-prompt-log" wire:ignore>
                    <button type="button" id="console-copy" class="lv-btn lv-btn-quiet"><span aria-live="polite">Copy log</span></button>
                    <button type="button" id="console-download" class="lv-btn lv-btn-quiet">Download log</button>
                </span>
            </div>
        </section>

        {{-- What the server uses, each figure once: processor, memory and network as a line over the last five minutes, with
             the value now under its name, and disk, which hardly moves, as a bar. A moment pointed at is marked in all
             three, its value in the place of the value now, so nothing moves. --}}
        <div
            class="lv-figures"
            data-memory="{{ (int) $server->memory * 1024 * 1024 }}"
            data-disk="{{ (int) $server->disk * 1024 * 1024 }}"
            data-disk-now="{{ (int) ($now['disk_bytes'] ?? 0) }}"
            wire:ignore
        >
            @foreach (['cpu' => 'Processor', 'memory' => 'Memory', 'network' => 'Network'] as $figure => $name)
                <figure data-figure="{{ $figure }}">
                    <figcaption>
                        <span class="lv-figure-name"><span>{{ $name }}</span><span class="lv-figure-when"></span></span>
                        <span class="lv-figure-now">
                            @if ($figure === 'network')
                                <span><i></i><span>In</span><span data-value>…</span></span>
                                <span><i class="lv-figure-out"></i><span>Out</span><span data-value>…</span></span>
                            @else
                                <span data-value>…</span>
                            @endif
                        </span>
                    </figcaption>
                    <div class="lv-figure-line" tabindex="0" role="slider" aria-label="{{ $name }}, the last five minutes" aria-valuemin="0" aria-valuemax="100" aria-valuenow="100">
                        <svg viewBox="0 0 100 40" preserveAspectRatio="none" aria-hidden="true">
                            <line x1="0" x2="100" y1="40" y2="40"></line>
                            @if ($figure !== 'network')
                                <polygon></polygon>
                            @endif
                            <polyline></polyline>
                            @if ($figure === 'network')
                                <polyline class="lv-figure-out"></polyline>
                            @endif
                        </svg>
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
                    <span class="lv-figure-name"><span>Disk</span></span>
                    <span class="lv-figure-now"><span data-value>…</span></span>
                </figcaption>
                <div class="lv-figure-bar"><span><span></span></span></div>
            </figure>
        </div>
    </div>

    @script
        <script>
            window.LiveryConsole($wire, {
                uuid: @js($server->uuid),
                socket: @js($this->getSocket()),
                file: @js(str($server->name)->slug()->toString() ?: 'server'),
                offline: @js($server->status === null && $status->isOffline()),
            });
        </script>
    @endscript
</x-filament::widget>
