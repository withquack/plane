{{--
    Pelican v1.0.0-rc.4's console (resources/views/filament/components/server-console.blade.php), unchanged but where it
    is marked "livery": the drawing's colors, type and prompt, copy and download in words across the console's top,
    "Copied" said there rather than in a toast, xterm's plain renderer, graphs drawn as the drawing's lines over a longer
    time, and CPU as a share of the server's limit. LiveryProvider puts this ahead of Pelican's own. When Pelican moves
    to a new version, copy its file again and make the same changes.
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
        {{-- livery: copy and download in words, at the end of a strip across the console's top: with the lines they
             copy, not over them, where Pelican floated two pictures, nor in the prompt, where they read as the
             command's. --}}
        <div class="lv-console-tools">
            <button type="button" id="console-copy" class="lv-console-tool">Copy</button>
            <button type="button" id="console-download" class="lv-console-tool">Download</button>
        </div>
        <div id="terminal"></div>
    </div>

    @if ($this->authorizeSendCommand())
        {{-- livery: the drawing's prompt, a strip under the console, what is typed in line with the lines above it. --}}
        <div class="lv-prompt">
            <input
                id="send-command"
                class="lv-prompt-input"
                type="text"
                :readonly="{{ $this->canSendCommand() ? 'false' : 'true' }}"
                title="{{ $this->canSendCommand() ? '' : trans('server/console.command_blocked_title') }}"
                placeholder="{{ $this->canSendCommand() ? trans('server/console.command') : trans('server/console.command_blocked') }}"
                autocomplete="off"
                spellcheck="false"
            >
        </div>
    @endif

    @script
    <script>
        // livery: the drawing's console. Near-black, its text Carbon's secondary gray, and Carbon's Gray 100 colors
        // for what a server prints in color; a selection in the mascot's orange.
        let theme = {
            background: '#0b0b0b',
            foreground: '#c6c6c6',
            cursor: 'transparent',
            black: '#0b0b0b',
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

        // livery: IBM Plex Mono at 14px, with room between the lines, as in the drawing.
        let options = {
            fontSize: 14,
            fontFamily: '"IBM Plex Mono", monospace',
            lineHeight: 1.6,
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

        // livery: "Copied" said in the strip, beside the button, as the panel says what a click did (confirm.blade.php),
        // not in a toast; a failure stays a toast. Where the browser keeps the clipboard from the page (plain HTTP away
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
                    button.parentElement.querySelectorAll(':scope > .lv-done').forEach((old) => old.remove());
                    const done = Object.assign(document.createElement('span'), { className: 'lv-done', textContent: @js(trans('server/console.copied')) });
                    done.setAttribute('role', 'status');
                    button.before(done);
                    setTimeout(() => done.classList.add('lv-done-gone'), 2400);
                    setTimeout(() => done.remove(), 2800);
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

        // livery: the server's name as a JavaScript string, not HTML, so "Steve's world" is not printed "Steve&#039;s world".
        const TERMINAL_PRELUDE = '\u001b[1m\u001b[33m{{ $terminalPrelude }}@' + @js(\Filament\Facades\Filament::getTenant()->name) + ' ~ \u001b[0m';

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
            status === 'failure' && terminal.writeln(TERMINAL_PRELUDE + 'Transfer has failed.\u001b[0m');

        const handleDaemonErrorOutput = (line) =>
            terminal.writeln(TERMINAL_PRELUDE + '\u001b[1m\u001b[41m' + line.replace(/(?:\r\n|\r|\n)$/im, '') + '\u001b[0m');

        const handlePowerChangeEvent = (state) =>
            terminal.writeln(TERMINAL_PRELUDE + 'Server marked as ' + state + '...\u001b[0m');

        let socket;
        let reconnectAttempts = 0;
        let reconnectTimer = null;
        let tornDown = false;
        let authenticated = false;
        const pendingActions = [];

        window.ServerStats.configure({
            uuid: @js($this->server->uuid),
            binaryPrefix: @js((bool) config('panel.use_binary_prefix')),
            period: 300, // livery: some minutes in each graph, where Pelican shows 30 samples
            locale: @js(str_replace('_', '-', user()->language ?? 'en')),
            timezone: @js(user()->timezone ?? 'UTC'),
            offlineLabel: @js(\App\Enums\ContainerStatus::Offline->getLabel()),
            unknownLabel: @js(\App\Filament\Server\Widgets\ServerOverview::UNKNOWN),
            statusLabels: @js(collect(\App\Enums\ContainerStatus::cases())->mapWithKeys(fn ($case) => [$case->value => $case->getLabel()])),
        });

        let statusIsLive = @js($this->server->status === null);

        const setStatText = (id, value) => {
            const element = document.getElementById(id);

            if (element) {
                element.textContent = value;
            }
        };

        // livery: CPU is a share of what the server may use, 100% at most, however many threads that is. Without a
        // limit, it is a share of the node's threads. The limit is read from the part each time (data-cpu-limit).
        const cpuShare = (value) => Math.min(100, (Number(value) || 0) / (Number($wire.$el.dataset.cpuLimit) || 100) * 100);

        // livery: each graph as the drawing draws one, a straight 1.5px line with a faint fill under it and no marks,
        // in the design's colors: CPU cyan and memory purple, as the drawing has them; traffic in gold and read
        // or written in light blue.
        const asLines = (data, colors, scale = (value) => value) => ({
            ...data,
            datasets: data.datasets.map((dataset, index) => ({
                ...dataset,
                data: dataset.data.map(scale),
                borderColor: colors[index % colors.length],
                backgroundColor: colors[index % colors.length] + '2e',
                borderWidth: 1.5,
                pointRadius: 0,
                pointHoverRadius: 0,
                tension: 0,
                fill: index === 0 ? 'origin' : false,
            })),
        });

        // livery: bytes as the Files page writes them: "158 B", "1.2 KiB", "214 MiB", three figures at most.
        const bytes = (value) => {
            const units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
            let amount = Math.max(0, Number(value) || 0);
            let step = 0;
            while (amount >= 1024 && step < units.length - 1) {
                amount /= 1024;
                step++;
            }
            return `${step === 0 ? Math.round(amount) : amount.toFixed(amount < 100 ? 1 : 0)} ${units[step]}`;
        };

        // livery: each graph says what it counts on its axis: CPU against 100 %, memory in GiB, traffic in bytes.
        const memoryUnit = @js(config('panel.use_binary_prefix') ? 'GiB' : 'GB');
        const axisUnits = {
            [@js($componentName(\App\Filament\Server\Widgets\ServerCpuChart::class))]: { max: 100, tick: (value) => `${value} %` },
            [@js($componentName(\App\Filament\Server\Widgets\ServerMemoryChart::class))]: { tick: (value) => `${value} ${memoryUnit}` },
            [@js($componentName(\App\Filament\Server\Widgets\ServerNetworkChart::class))]: { atLeast: 1024, tick: (value) => `${bytes(value)}/s` },
            [@js($componentName(\App\Filament\Server\Widgets\ServerDiskIoChart::class))]: { atLeast: 1024, tick: (value) => `${bytes(value)}/s` },
        };
        const labelAxes = () => {
            for (const component of Livewire.all()) {
                const units = axisUnits[component.name];
                const holder = units && component.el?.querySelector('[x-data^="chart("]');
                const chart = holder && window.Alpine.$data(holder).getChart?.();
                if (!chart || chart.options.scales.y.ticks?.callback === units.tick) {
                    continue;
                }
                chart.options.scales.y.min = 0;
                chart.options.scales.y.max = units.max;
                // Idle traffic still has a scale worth reading: up to 1 KiB/s at least.
                chart.options.scales.y.suggestedMax = units.atLeast;
                chart.options.scales.y.ticks = { ...chart.options.scales.y.ticks, maxTicksLimit: 3, callback: units.tick };
                // livery: pointed at, a graph reads out the moment under the pointer: a thin line down the graph
                // there, and the value of each line, in its unit, in a small box beside it.
                chart.options.interaction = { mode: 'index', intersect: false };
                // A graph is there, not drawn in: no animation as it takes its readings.
                chart.options.animation = false;
                // The reading over the graph says which line is which, so the graph has no key of its own.
                // Set in place: Chart.js's options are linked to its defaults, and a copy loses the links.
                chart.options.plugins.legend.display = false;
                Object.assign(chart.options.plugins.tooltip, {
                    enabled: true,
                    mode: 'index',
                    intersect: false,
                    backgroundColor: '#393939',
                    titleColor: '#c6c6c6',
                    bodyColor: '#f4f4f4',
                    borderWidth: 0,
                    cornerRadius: 0,
                    padding: 8,
                    caretSize: 0,
                    boxWidth: 8,
                    boxHeight: 8,
                    boxPadding: 4,
                    titleFont: { family: 'IBM Plex Sans', size: 12, weight: '400' },
                    bodyFont: { family: 'IBM Plex Sans', size: 14, weight: '400' },
                });
                chart.options.plugins.tooltip.callbacks.label = (item) => `${readingNames[item.dataset.label] ?? ''}${readingNames[item.dataset.label] ? ' ' : ''}${units.tick(Math.round(item.parsed.y * 100) / 100)}`;
                chart.options.plugins.tooltip.callbacks.labelColor = (item) => ({ borderColor: item.dataset.borderColor, backgroundColor: item.dataset.borderColor, borderWidth: 0 });
                crosshair(holder);
                chart.update('none');
            }
        };
        const readingNames = { Inbound: 'In', Outbound: 'Out', Read: 'Read', Write: 'Written' };
        const crosshair = (holder) => {
            if (holder.dataset.lvCrosshair) {
                return;
            }
            holder.dataset.lvCrosshair = '1';
            const line = Object.assign(document.createElement('div'), { className: 'lv-crosshair', hidden: true });
            holder.style.position = 'relative';
            holder.append(line);
            holder.addEventListener('mousemove', (event) => {
                const chart = window.Alpine.$data(holder).getChart?.();
                const points = chart?.getElementsAtEventForMode(event, 'index', { intersect: false }, false) ?? [];
                if (!points.length) {
                    line.hidden = true;
                    return;
                }
                const canvas = chart.canvas;
                line.hidden = false;
                line.style.left = `${canvas.offsetLeft + points[0].element.x}px`;
                line.style.top = `${canvas.offsetTop + chart.chartArea.top}px`;
                line.style.height = `${chart.chartArea.bottom - chart.chartArea.top}px`;
            });
            holder.addEventListener('mouseleave', () => (line.hidden = true));
        };

        // livery: traffic and disk per second. Wings counts their bytes since the server started; the graphs draw
        // what changed from one reading to the next, so both are divided by the time between the two readings.
        let last = null;
        let before = null;
        const perSecond = (key) => before && last && last[key] != null && before[key] != null && last.t > before.t
            ? Math.max(0, last[key] - before[key]) / ((last.t - before.t) / 1000)
            : null;
        const readable = (amount) => amount == null ? '…' : `${bytes(amount)}/s`;
        const seconds = () => before && last && last.t > before.t ? (last.t - before.t) / 1000 : 1;

        const pushToWidgets = () => {
            const latest = window.ServerStats.latest();
            const state = window.ServerStats.state();

            if (latest && latest.t !== last?.t) {
                before = last;
                last = latest;
            }

            labelAxes();
            Livewire.dispatchTo(@js($componentName(\App\Filament\Server\Widgets\ServerCpuChart::class)), 'updateChartData', { data: asLines(window.ServerStats.cpuData(), ['#33b1ff'], cpuShare) });
            Livewire.dispatchTo(@js($componentName(\App\Filament\Server\Widgets\ServerMemoryChart::class)), 'updateChartData', { data: asLines(window.ServerStats.memoryData(), ['#be95ff']) });
            Livewire.dispatchTo(@js($componentName(\App\Filament\Server\Widgets\ServerNetworkChart::class)), 'updateChartData', { data: asLines(window.ServerStats.networkData(), ['#f1c21b', '#78a9ff'], (value) => value / seconds()) });
            Livewire.dispatchTo(@js($componentName(\App\Filament\Server\Widgets\ServerDiskIoChart::class)), 'updateChartData', { data: asLines(window.ServerStats.diskIoData(), ['#f1c21b', '#78a9ff'], (value) => value / seconds()) });

            if (latest) {
                // livery: each graph's reading under its name, as the drawing's gauges.
                const keyed = (pairs) => pairs.map(([color, words]) => `<span><i style="background:${color}"></i>${words}</span>`).join('');
                const setReading = (id, html) => {
                    const element = document.getElementById(id);
                    if (element) {
                        element.innerHTML = html;
                    }
                };
                setReading('server-network-heading', keyed([['#f1c21b', `In ${readable(perSecond('rx'))}`], ['#78a9ff', `Out ${readable(perSecond('tx'))}`]]));
                setReading('server-disk-io-heading', latest.read == null
                    ? window.ServerStats.unknownLabel()
                    : keyed([['#f1c21b', `Read ${readable(perSecond('read'))}`], ['#78a9ff', `Written ${readable(perSecond('write'))}`]]));
                for (const [name, words] of [
                    [@js($componentName(\App\Filament\Server\Widgets\ServerCpuChart::class)), `${window.ServerStats.formatNumber(cpuShare(latest.cpu), 0, 0)} %`],
                    [@js($componentName(\App\Filament\Server\Widgets\ServerMemoryChart::class)), window.ServerStats.bytesToReadable(latest.memory)],
                ]) {
                    const heading = Livewire.all().find((component) => component.name === name)?.el?.querySelector('.fi-section-header-heading');
                    if (!heading) {
                        continue;
                    }
                    let reading = heading.querySelector('.lv-reading');
                    if (!reading) {
                        reading = Object.assign(document.createElement('span'), { className: 'lv-reading' });
                        heading.append(reading);
                    }
                    reading.textContent = words;
                }
                setStatText('server-stat-disk', latest.disk === 0 ? window.ServerStats.unknownLabel() : window.ServerStats.bytesToReadable(latest.disk));
            }

            // An offline server shows just the label, like the old PHP did, without the limit.
            const setUsage = (id, format) => {
                const element = document.getElementById(id);

                if (!element) {
                    return;
                }

                if (state === 'offline') {
                    element.textContent = window.ServerStats.offlineLabel();

                    return;
                }

                const value = state === null || !latest ? window.ServerStats.unknownLabel() : format(latest);

                element.textContent = value + (element.dataset.limit ?? '');
            };

            // livery: as a share of the limit, against 100 %.
            const cpuStat = document.getElementById('server-stat-cpu');
            if (cpuStat) {
                cpuStat.dataset.limit = ' / 100 %';
            }
            setUsage('server-stat-cpu', (sample) => `${window.ServerStats.formatNumber(cpuShare(sample.cpu), 0, 0)} %`);
            setUsage('server-stat-memory', (sample) => window.ServerStats.bytesToReadable(sample.memory));

            if (statusIsLive) {
                setStatText('server-stat-status', window.ServerStats.statusText());
            }
        };

        // The widgets load lazily, usually after the socket's first frames, and render
        // placeholders until the next frame; replay the latest values as each one loads.
        const widgetNames = @js(collect([
            \App\Filament\Server\Widgets\ServerOverview::class,
            \App\Filament\Server\Widgets\ServerCpuChart::class,
            \App\Filament\Server\Widgets\ServerMemoryChart::class,
            \App\Filament\Server\Widgets\ServerNetworkChart::class,
            \App\Filament\Server\Widgets\ServerDiskIoChart::class,
        ])->map($componentName)->values());

        const stopReplayingOnWidgetLoad = Livewire.hook('commit', ({ component, succeed }) => {
            if (widgetNames.includes(component.name)) {
                succeed(() => setTimeout(pushToWidgets));
            }
        });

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
                        statusIsLive = true;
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
            stopReplayingOnWidgetLoad();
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
        // which took a moment and cleared the line when it came back. Wings still checks the permission to send it.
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

            prompt.addEventListener('keydown', (event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    const command = prompt.value;
                    if (!command.trim() || prompt.readOnly) {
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
