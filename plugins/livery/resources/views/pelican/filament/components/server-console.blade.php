{{--
    Pelican v1.0.0's console (resources/views/filament/components/server-console.blade.php), unchanged but where it
    is marked "livery": the drawing's colors, type and line for commands, copy and download in words on that line, xterm's
    plain renderer, QuackPlane's own lines in the log, and under the log what the server uses, as the drawing's four
    tiles, where Pelican has a chart each. LiveryProvider puts this ahead of Pelican's own. When Pelican moves to a new
    version, copy its file again and make the same changes.
--}}
{{-- livery: the CPU limit the figures are a share of, on the part itself, where each new drawing of it (fresh.blade.php)
     brings the limit as it is now; the script below runs once and would keep the one it started with. --}}
<x-filament::widget data-cpu-limit="{{ $this->server->cpu > 0 ? (int) $this->server->cpu : 100 * max(1, (int) ($this->server->node->systemInformation()['cpu_count'] ?? 1)) }}">
    @assets
    @php
        $userFont = (string) user()?->getCustomization(\App\Enums\CustomizationKey::ConsoleFont);
        $userFontSize = (int) user()?->getCustomization(\App\Enums\CustomizationKey::ConsoleFontSize);
        $userRows = (int) user()?->getCustomization(\App\Enums\CustomizationKey::ConsoleRows);

        $terminalPrelude = str(config('app.name'))->slug()->lower()->toString();

        $componentName = fn (string $class) => app('livewire.finder')->normalizeName($class);
    @endphp
    @if($userFont !== "monospace")
        <link rel="preload" href="{{ asset("storage/fonts/{$userFont}.ttf") }}" as="font" crossorigin>
        <style>
            @font-face {
                font-family: '{{ $userFont }}';
                src: url('{{ asset("storage/fonts/{$userFont}.ttf") }}');
            }
        </style>
    @endif
    @vite(['resources/js/console.js', 'resources/css/console.css'])
    @endassets

    <div class="console-wrapper" wire:ignore>
        <div id="terminal"></div>
    </div>

    {{-- livery: at the log's foot, where commands go in while the server runs, or why none do; then the log itself, to copy
         or save, as it is what support asks for. The line for commands stays in the page while it is not shown, as the
         script below listens to it. --}}
    @php
        $running = $this->canSendCommand();
        $why = match (true) {
            !$this->authorizeSendCommand() => $this->server->user->username . " hasn't let you send commands to " . $this->server->name . '.',
            $this->server->status === \App\Enums\ServerState::Installing => 'The server is being set up. Commands go in once it has started.',
            $this->server->status === \App\Enums\ServerState::RestoringBackup => 'The server is being restored.',
            $this->server->isSuspended() => 'The server is suspended, so it takes no commands.',
            $this->server->isInConflictState() => 'The server takes no commands right now.',
            default => match ($this->server->retrieveStatus()) {
                \App\Enums\ContainerStatus::Stopping => 'The server is stopping.',
                \App\Enums\ContainerStatus::Missing => "The machine the server runs on doesn't answer right now.",
                default => 'The server is stopped, so it takes no commands.',
            },
        };
    @endphp
    <div class="lv-prompt">
        @if ($this->authorizeSendCommand())
            <span @class(['lv-prompt-line', 'lv-prompt-off' => ! $running])>
                <span class="lv-prompt-mark" aria-hidden="true">»</span>
                <label for="send-command" class="fi-sr-only">Command</label>
                <input
                    id="send-command"
                    class="lv-prompt-input"
                    type="text"
                    @readonly(! $running)
                    placeholder="{{ trans('server/console.command') }}"
                    autocomplete="off"
                    autocapitalize="off"
                    spellcheck="false"
                >
                <button type="button" id="send-command-button" class="lv-btn lv-btn-quiet">Send</button>
            </span>
        @endif
        @unless ($running)
            <p>{{ $why }}</p>
        @endunless
        <span class="lv-prompt-log" wire:ignore>
            <button type="button" id="console-copy" class="lv-btn lv-btn-quiet"><span>Copy log</span></button>
            <button type="button" id="console-download" class="lv-btn lv-btn-quiet">Download log</button>
        </span>
    </div>

    {{-- livery: what the server uses, each figure once: processor, memory and network as a line over the last five
         minutes, with the value now under its name, and disk, which hardly moves, as a bar. Pointing at a line shows that
         moment's time and value over the name and the value, so nothing moves. --}}
    @php
        $now = $this->server->retrieveResources();
        $limits = ['memory' => (int) $this->server->memory * 1024 * 1024, 'disk' => (int) $this->server->disk * 1024 * 1024];
    @endphp
    <div class="lv-figures" data-memory="{{ $limits['memory'] }}" data-disk="{{ $limits['disk'] }}" data-disk-now="{{ (int) ($now['disk_bytes'] ?? 0) }}" wire:ignore>
        @foreach (['cpu' => 'Processor', 'memory' => 'Memory', 'network' => 'Network'] as $figure => $name)
            <figure data-figure="{{ $figure }}">
                <figcaption>
                    <span>{{ $name }}</span>
                    <span class="lv-figure-now">&nbsp;</span>
                </figcaption>
                <div class="lv-figure-line">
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
                    <span class="lv-figure-at" hidden></span>
                </div>
                <span class="lv-figure-reading" hidden></span>
            </figure>
        @endforeach
        <figure data-figure="disk">
            <figcaption>
                <span>Disk</span>
                <span class="lv-figure-now">&nbsp;</span>
            </figcaption>
            <div class="lv-figure-bar"><span><span></span></span></div>
        </figure>
    </div>

    @script
    <script>
        // livery: the drawing's console. Black, its text Carbon's secondary gray, and Carbon's Gray 100 colors
        // for what a server prints in color; a selection in the mascot's orange.
        let theme = {
            background: '#000000',
            foreground: '#c6c6c6',
            cursor: 'transparent',
            black: '#000000',
            red: '#ff8389',
            green: '#42be65',
            yellow: '#f1c21b',
            blue: '#78a9ff',
            magenta: '#ff7eb6',
            cyan: '#33b1ff',
            white: '#c6c6c6',
            brightBlack: '#8d8d8d',
            brightRed: '#ffb3b8',
            brightGreen: '#6fdc8c',
            brightYellow: '#fddc69',
            brightBlue: '#a6c8ff',
            brightMagenta: '#ffafd2',
            brightCyan: '#82cfff',
            brightWhite: '#f4f4f4',
            selectionBackground: '#ff9c20',
            selectionForeground: '#161616',
        };

        // livery: IBM Plex Mono at 14px on the drawing's 20px lines, at every scale of a display.
        let options = {
            fontSize: 14,
            fontFamily: '"IBM Plex Mono", monospace',
            lineHeight: 1.1,
            disableStdin: true,
            cursorStyle: 'underline',
            cursorInactiveStyle: 'underline',
            allowTransparency: false,
            rows: {{ $userRows }},
            theme: theme
        };

        const { Terminal, FitAddon, WebLinksAddon, SearchAddon, SearchBarAddon, WebglAddon } = window.Xterm;

        const terminal = new Terminal(options);
        const fitAddon = new FitAddon();
        const webLinksAddon = new WebLinksAddon();
        const searchAddon = new SearchAddon();
        const searchAddonBar = new SearchBarAddon({ searchAddon });
        const webglAddon = new WebglAddon();
        terminal.loadAddon(fitAddon);
        terminal.loadAddon(webLinksAddon);
        terminal.loadAddon(searchAddon);
        terminal.loadAddon(searchAddonBar);
        // livery: no WebGL renderer. xterm's own draws the text as text, in Plex Mono, the same in every browser.

        terminal.open(document.getElementById('terminal'));

        fitAddon.fit(); // Fixes SPA issues.

        // livery: the terminal measures its letters as it opens; once Plex Mono has loaded, it measures again.
        document.fonts.load('400 14px "IBM Plex Mono"').then(() => {
            terminal.options.fontFamily = 'monospace';
            terminal.options.fontFamily = '"IBM Plex Mono", monospace';
            fitAddon.fit();
        });

        window.addEventListener('load', () => {
            fitAddon.fit();
        });

        window.addEventListener('resize', () => {
            fitAddon.fit();
        });

        terminal.attachCustomKeyEventHandler((event) => {
            if ((event.ctrlKey || event.metaKey) && event.key === 'c') {
                navigator.clipboard.writeText(terminal.getSelection());
                return false;
            } else if ((event.ctrlKey || event.metaKey) && event.key === 'f') {
                event.preventDefault();
                searchAddonBar.show();
                return false;
            } else if (event.key === 'Escape') {
                searchAddonBar.hidden();
            }
            return true;
        });

        // The whole scrollback as plain text: xterm keeps the text without its color codes,
        // and a line the terminal wrapped to fit its width is joined back to the one before it.
        const consoleText = () => {
            const buffer = terminal.buffer.active;
            const lines = [];
            for (let i = 0; i < buffer.length; i++) {
                const line = buffer.getLine(i);
                if (!line) {
                    continue;
                }
                const text = line.translateToString(true);
                if (line.isWrapped && lines.length) {
                    lines[lines.length - 1] += text;
                } else {
                    lines.push(text);
                }
            }
            while (lines.length && lines[lines.length - 1] === '') {
                lines.pop();
            }
            return lines.join('\n') + '\n';
        };

        // livery: the button says "Copied" once it is, until something else is pressed, not a toast; a failure is one.
        // Where the browser keeps the clipboard from the page (plain HTTP away
        // from localhost), the older way copies it, as copy.blade.php does.
        document.getElementById('console-copy').addEventListener('click', (event) => {
            const button = event.currentTarget;
            const text = consoleText();
            (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject())
                .catch(() => {
                    const area = Object.assign(document.createElement('textarea'), { value: text, readOnly: true });
                    area.style.position = 'fixed';
                    area.style.opacity = '0';
                    document.body.append(area);
                    area.select();
                    const copied = document.execCommand('copy');
                    area.remove();
                    if (!copied) {
                        throw new Error('copy');
                    }
                })
                .then(() => {
                    const words = button.firstElementChild;
                    words.textContent = @js(trans('server/console.copied'));
                    setTimeout(() => document.addEventListener('pointerdown', () => (words.textContent = 'Copy log'), { once: true }));
                })
                .catch(() => new window.FilamentNotification().title(@js(trans('server/console.copy_failed'))).danger().send());
        });

        document.getElementById('console-download').addEventListener('click', () => {
            const now = new Date();
            const pad = (n) => String(n).padStart(2, '0');
            const stamp = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}_${pad(now.getHours())}-${pad(now.getMinutes())}-${pad(now.getSeconds())}`;
            const link = document.createElement('a');
            link.href = URL.createObjectURL(new Blob([consoleText()], { type: 'text/plain' }));
            link.download = `${@js(str(\Filament\Facades\Filament::getTenant()->name)->slug()->toString() ?: 'server')}-console-${stamp}.log`;
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 1000);
        });

        // livery: QuackPlane's own lines in the log, its name in blue before what it says, as in the drawing.
        const TERMINAL_PRELUDE = '\u001b[34mQuackPlane\u001b[39m ';

        // livery: a log read at a glance. A line the game has not colored itself gets its time and level in gray, a
        // warning yellow, an error red, "Done (8.550s)!", the server ready, green, and a link blue, as links are on every
        // page of the family, then the line's own color again.
        //
        // And its time in the reader's own: servers keep UTC (their containers' clock, the same for everyone), and a
        // line's "[17:52:56 INFO]" is shown as the browser's local time, as the panel's other times are.
        const ESC = '\u001b[';
        const localTime = (hms) => {
            const [hours, minutes, seconds] = hms.split(':').map(Number);
            const now = new Date();
            const at = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth(), now.getUTCDate(), hours, minutes, seconds));
            if (at.getTime() - now.getTime() > 60 * 60 * 1000) {
                at.setUTCDate(at.getUTCDate() - 1); // a line from before UTC's midnight
            }
            return at.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false });
        };
        // A web address, less what ends the sentence around it.
        const LINK = /https?:\/\/[^\s"'<>]*[^\s"'<>.,;:!?)\]]/g;
        const linked = (text, back = '39m') => text.replace(LINK, (link) => `${ESC}34m${link}${ESC}${back}`);
        const colorLine = (raw) => {
            // Paper ends its lines with a reset, which says nothing; a color code means the game colored the line. Its
            // colors stay, and its time is the reader's too, as on every other line.
            if (/\u001b\[[0-9;]*(3[0-7]|9[0-7]|38;)[0-9;]*m/.test(raw)) {
                return raw.replace(
                    /^((?:\u001b\[[0-9;]*m)*)\[([0-9]{2}:[0-9]{2}:[0-9]{2}) (INFO|WARN|WARNING|ERROR|SEVERE|FATAL)\]/,
                    (whole, codes, time, level) => `${codes}[${localTime(time)} ${level}]`,
                );
            }
            const line = raw.replace(/\u001b\[[0-9;]*m/g, '');
            const head = line.match(/^\[([0-9]{2}:[0-9]{2}:[0-9]{2}) (INFO|WARN|WARNING|ERROR|SEVERE|FATAL)\](:?)(.*)$/);
            if (!head) {
                return linked(line);
            }
            const [, time, level, colon, rest] = head;
            const body = /^(WARN|WARNING)$/.test(level) ? `${ESC}33m${linked(rest, '33m')}`
                : /^(ERROR|SEVERE|FATAL)$/.test(level) ? `${ESC}31m${linked(rest, '31m')}`
                : linked(rest).replace(/(Done \([0-9.]+s\)!)/, `${ESC}32m$1${ESC}39m`);
            return `${ESC}90m[${localTime(time)} ${level}]${colon}${ESC}39m${body}`;
        };

        const handleConsoleOutput = (line, prelude = false) =>
            terminal.writeln((prelude ? TERMINAL_PRELUDE : '') + colorLine(line.replace(/(?:\r\n|\r|\n)$/im, '')) + '\u001b[0m');

        const handleTransferStatus = (status) =>
            status === 'failure' && terminal.writeln(TERMINAL_PRELUDE + 'The move to another machine failed.\u001b[0m');

        const handleDaemonErrorOutput = (line) =>
            terminal.writeln(TERMINAL_PRELUDE + '\u001b[1m\u001b[41m' + line.replace(/(?:\r\n|\r|\n)$/im, '') + '\u001b[0m');

        const handlePowerChangeEvent = (state) =>
            terminal.writeln(TERMINAL_PRELUDE + ({
                starting: 'The server is starting',
                running: 'The server is running',
                stopping: 'The server is stopping',
                offline: 'The server has stopped',
            }[state] ?? `The server is ${state}`) + '\u001b[0m');

        let socket;
        let reconnectAttempts = 0;
        let reconnectTimer = null;
        let tornDown = false;
        let authenticated = false;
        const pendingActions = [];

        window.ServerStats.configure({
            uuid: @js($this->server->uuid),
            binaryPrefix: @js((bool) config('panel.use_binary_prefix')),
            period: 30,
            locale: @js(str_replace('_', '-', user()->language ?? 'en')),
            timezone: @js(user()->timezone ?? 'UTC'),
            offlineLabel: @js(\App\Enums\ContainerStatus::Offline->getLabel()),
            unknownLabel: @js(\App\Filament\Server\Widgets\ServerOverview::UNKNOWN),
            statusLabels: @js(collect(\App\Enums\ContainerStatus::cases())->mapWithKeys(fn ($case) => [$case->value => $case->getLabel()])),
        });

        // livery: the four tiles. Each sample is kept for five minutes, in this tab, so a line carries on from page to page;
        // processor is a share of what the server may use, 100% at most, however many threads that is.
        const cpuShare = (value) => Math.min(100, (Number(value) || 0) / (Number($wire.$el.dataset.cpuLimit) || 100) * 100);
        const tiles = $wire.$el.querySelector('.lv-figures');
        const limits = { memory: Number(tiles.dataset.memory) || 0, disk: Number(tiles.dataset.disk) || 0 };
        const KEPT = 5 * 60 * 1000;
        const historyKey = 'livery.figures.' + @js($this->server->uuid);
        let history = [];
        try {
            history = JSON.parse(sessionStorage.getItem(historyKey) ?? '[]').filter((one) => one.t > Date.now() - KEPT && one.t <= Date.now());
        } catch {}

        // "2.5 GiB", "386 MiB", "4 GiB": counted in 1024s; and traffic in bits a second, as a link's speed is.
        const inUnits = (value, size, units, most) => {
            let amount = Math.max(0, Number(value) || 0);
            let step = 0;
            while (amount >= size && step < units.length - 1) {
                amount /= size;
                step++;
            }
            const digits = step === 0 || amount >= most || Number.isInteger(Math.round(amount * 10) / 10) ? 0 : 1;
            return `${amount.toFixed(digits)} ${units[step]}`;
        };
        const bytes = (value) => inUnits(value, 1024, ['B', 'KiB', 'MiB', 'GiB', 'TiB'], 100);
        const speed = (value) => inUnits(value, 1000, ['bps', 'kbps', 'Mbps', 'Gbps'], 10);
        const ofLimit = (value, limit) => `${value ? bytes(value) : '0'}${limit ? ` of ${bytes(limit)}` : ''}`;

        const figures = {
            cpu: { top: () => 100, lines: ['cpu'], say: (one) => `${Math.round(one.cpu)}%` },
            memory: { top: () => limits.memory || Math.max(...history.map((one) => one.memory), 1), lines: ['memory'], say: (one) => ofLimit(one.memory, limits.memory) },
            network: { top: () => Math.max(100000, ...history.flatMap((one) => [one.in, one.out])) * 1.1, lines: ['in', 'out'], say: (one) => `In ${speed(one.in)}  Out ${speed(one.out)}` },
        };
        const NOTHING = { cpu: 0, memory: 0, in: 0, out: 0 };

        const drawFigures = () => {
            const end = history.at(-1)?.t ?? Date.now();
            const x = (one) => 100 - ((end - one.t) / KEPT) * 100;
            const stopped = window.ServerStats.state() === 'offline';
            const current = stopped ? NOTHING : history.at(-1);
            for (const [name, figure] of Object.entries(figures)) {
                const tile = tiles.querySelector(`[data-figure="${name}"]`);
                const top = figure.top();
                const points = (key) => history.map((one) => `${x(one).toFixed(2)},${(40 - Math.min(1, one[key] / top) * 40).toFixed(2)}`).join(' ');
                tile.querySelectorAll('polyline').forEach((line, index) => line.setAttribute('points', points(figure.lines[index])));
                if (history.length) {
                    tile.querySelector('polygon')?.setAttribute('points', `${x(history[0]).toFixed(2)},40 ${points(figure.lines[0])} 100,40`);
                }
                const now = tile.querySelector('.lv-figure-now');
                if (!current) {
                    now.textContent = '…';
                } else if (name === 'network') {
                    now.innerHTML = `<span><i></i><span>In</span>${speed(current.in)}</span><span><i class="lv-figure-out"></i><span>Out</span>${speed(current.out)}</span>`;
                } else {
                    now.textContent = figure.say(current);
                }
            }
        };

        const drawDisk = (used) => {
            const tile = tiles.querySelector('[data-figure="disk"]');
            const share = limits.disk ? Math.min(100, (used / limits.disk) * 100) : 0;
            tile.querySelector('.lv-figure-now').textContent = ofLimit(used, limits.disk);
            const bar = tile.querySelector('.lv-figure-bar > span > span');
            bar.style.width = `${share}%`;
            bar.className = share >= 90 ? 'lv-figure-full' : share >= 70 ? 'lv-figure-soon' : '';
        };

        for (const [name, figure] of Object.entries(figures)) {
            const tile = tiles.querySelector(`[data-figure="${name}"]`);
            const line = tile.querySelector('.lv-figure-line');
            const at = tile.querySelector('.lv-figure-at');
            const reading = tile.querySelector('.lv-figure-reading');
            line.addEventListener('pointermove', (event) => {
                if (!history.length) return;
                const box = line.getBoundingClientRect();
                const end = history.at(-1).t;
                const when = end - (1 - (event.clientX - box.left) / box.width) * KEPT;
                const one = history.reduce((near, sample) => (Math.abs(sample.t - when) < Math.abs(near.t - when) ? sample : near));
                at.style.left = `${100 - ((end - one.t) / KEPT) * 100}%`;
                reading.textContent = `${new Date(one.t).toLocaleTimeString('en-GB')}  ${figure.say(one)}`;
                at.hidden = reading.hidden = false;
            });
            line.addEventListener('pointerleave', () => (at.hidden = reading.hidden = true));
        }

        // Wings counts traffic in bytes since the server started, so what each sample shows is what came since the last.
        let last = null;
        const pushToWidgets = () => {
            const latest = window.ServerStats.latest();
            if (latest && latest.t !== last?.t && Date.now() - latest.t < 10000) {
                const seconds = last && latest.t - last.t < 10000 ? (latest.t - last.t) / 1000 : 0;
                const rate = (key) => (seconds ? (Math.max(0, latest[key] - last[key]) * 8) / seconds : (history.at(-1)?.[{ rx: 'in', tx: 'out' }[key]] ?? 0));
                history.push({ t: latest.t, cpu: cpuShare(latest.cpu), memory: latest.memory, in: rate('rx'), out: rate('tx') });
                history = history.filter((one) => one.t > latest.t - KEPT);
                last = latest;
                try {
                    sessionStorage.setItem(historyKey, JSON.stringify(history));
                } catch {}
                if (latest.disk) {
                    drawDisk(latest.disk);
                }
            }
            drawFigures();
        };
        if (@js($this->server->status === null && $this->server->retrieveStatus()->isOffline())) {
            window.ServerStats.setState('offline');
        }
        drawFigures();
        drawDisk(Number(tiles.dataset.diskNow));

        // send() throws while a reconnect attempt is still CONNECTING; a message
        // to a dead socket is dropped, exactly as it was before the retries.
        const sendToSocket = (payload) => {
            if (socket && socket.readyState === WebSocket.OPEN) {
                socket.send(JSON.stringify(payload));
            }
        };

        // Commands and power actions issued while reconnecting would be dropped
        // silently, so hold them until the new socket authenticates.
        const sendAction = (payload) => {
            if (authenticated && socket.readyState === WebSocket.OPEN) {
                sendToSocket(payload);
            } else {
                pendingActions.push(payload);
            }
        };

        const connect = () => {
            socket = new WebSocket("{{ $this->getSocket() }}");

            // A dropped socket would otherwise leave the page frozen at its last
            // values, so reconnect quietly and only raise the banner once that fails.
            socket.onclose = (event) => {
                authenticated = false;

                if (tornDown) {
                    return;
                }

                if (reconnectAttempts >= 5) {
                    $wire.dispatchSelf('websocket-error');

                    return;
                }

                reconnectAttempts++;
                reconnectTimer = setTimeout(connect, 2000);
            };

            socket.onmessage = function(websocketMessageEvent) {
                let { event, args } = JSON.parse(websocketMessageEvent.data);

                switch (event) {
                    case 'console output':
                    case 'install output':
                        handleConsoleOutput(args[0]);
                        break;
                    case 'install completed':
                        $wire.dispatch('refresh-sidebar');
                        $wire.dispatch('refresh-topbar');
                        $wire.dispatch('removeAlertBanner', { id: 'server_conflict' });
                        $wire.dispatch('console-status');
                        break;
                    case 'feature match':
                        Livewire.dispatch('mount-feature', { data: args[0] });
                        break;
                    case 'status':
                        handlePowerChangeEvent(args[0]);
                        window.ServerStats.setState(args[0]);
                        pushToWidgets();
                        $wire.dispatch('console-status', { state: args[0] });
                        break;
                    case 'transfer status':
                        handleTransferStatus(args[0]);
                        break;
                    case 'daemon error':
                        handleDaemonErrorOutput(args[0]);
                        break;
                    case 'stats':
                        if (window.ServerStats.push(args[0])) {
                            pushToWidgets();
                        }
                        break;
                    case 'auth success':
                        reconnectAttempts = 0;
                        authenticated = true;
                        sendToSocket({
                            'event': 'send logs',
                            'args': [null]
                        });
                        pendingActions.splice(0).forEach(sendToSocket);
                        break;
                    case 'token expiring':
                    case 'token expired':
                        $wire.dispatchSelf('token-request');
                        break;
                }
            };

            socket.onopen = (event) => {
                $wire.dispatchSelf('token-request');
            };
        };

        connect();

        const stopListeningForServerState = Livewire.on('setServerState', ({ state, uuid }) => {
            const serverUuid = "{{ $this->server->uuid }}";
            if (uuid !== serverUuid) {
                return;
            }

            sendAction({
                'event': 'set state',
                'args': [state]
            });
        });

        // wire:navigate swaps the page without unloading it, so close this server's
        // socket (and any pending reconnect) or it keeps feeding the next page's widgets.
        document.addEventListener('livewire:navigating', () => {
            tornDown = true;
            clearTimeout(reconnectTimer);
            stopListeningForServerState();
            socket?.close();
        }, { once: true });

        $wire.on('sendAuthRequest', ({ token }) => {
            sendToSocket({
                'event': 'auth',
                'args': [token]
            });
        });

        $wire.on('sendServerCommand', ({ command }) => {
            sendAction({
                'event': 'send command',
                'args': [command]
            });
        });

        // livery: a command is sent the moment Enter is pressed, from the page, over the console's own connection, and
        // the line is cleared at once, so what is typed next is not lost. Pelican sent it round by the panel first,
        // which took a moment and cleared the line when it came back. Wings still checks the permission to send it. One
        // typed with the slash a player types works too.
        // The commands sent are this browser's to go back through with the arrows, kept per server while the
        // tab is open.
        const prompt = document.getElementById('send-command');
        if (prompt) {
            const remembered = 'livery.commands.' + @js($this->server->uuid);
            let commands = [];
            try {
                commands = JSON.parse(sessionStorage.getItem(remembered) ?? '[]');
            } catch {}
            let at = -1;
            let typing = '';
            const show = (words) => {
                prompt.value = words;
                requestAnimationFrame(() => prompt.setSelectionRange(words.length, words.length));
            };

            const send = () => {
                const command = prompt.value.trim().replace(/^\//, '');
                if (!command || prompt.readOnly) {
                    return;
                }
                sendAction({ 'event': 'send command', 'args': [command] });
                if (commands[0] !== command) {
                    commands.unshift(command);
                    commands = commands.slice(0, 50);
                    try {
                        sessionStorage.setItem(remembered, JSON.stringify(commands));
                    } catch {}
                }
                at = -1;
                typing = '';
                prompt.value = '';
            };
            document.getElementById('send-command-button').addEventListener('click', () => {
                send();
                prompt.focus();
            });

            prompt.addEventListener('keydown', (event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    send();
                } else if (event.key === 'ArrowUp' && commands.length) {
                    event.preventDefault();
                    if (at === -1) {
                        typing = prompt.value;
                    }
                    at = Math.min(at + 1, commands.length - 1);
                    show(commands[at]);
                } else if (event.key === 'ArrowDown' && at > -1) {
                    event.preventDefault();
                    at -= 1;
                    show(at === -1 ? typing : commands[at]);
                }
            });
        }
    </script>
    @endscript
</x-filament::widget>
