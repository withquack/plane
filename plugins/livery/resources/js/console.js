/*
 * The console (views/pelican/filament/components/server-console.blade.php): the server's log, the line for commands at
 * its foot and what the server uses under it, as the drawing has them, over the one connection to the server's machine
 * that Pelican opens (Wings' websocket).
 *
 * The log is the page's own text, so it is searched, selected and read aloud as any text is, and its links are links. It
 * follows its foot until the reader scrolls up to read; then it stays, and a button says how many lines came since. A
 * line is its stamp, quiet, then its words, in the color of its kind, or in the colors the game gave it. Servers write
 * their time in UTC: it is shown in the reader's.
 *
 * The log and the figures are one clock: a moment pointed at in a figure is marked in all three, and what the server
 * wrote then is lit in the log; pressed, the log goes there.
 */

/** How many lines are kept: more than anyone scrolls through, and few enough to stay quick. */
const LINES = 3000;
/** How long a figure's line goes back, in milliseconds. */
const KEPT = 5 * 60 * 1000;
/** How long a count of who is on is kept (the plugin that asks the game), in milliseconds. */
const COUNTED = 11000;
/** How near its foot the log counts as at it, in pixels. */
const FOOT = 8;

/* A line -------------------------------------------------------------------------------------------------------------- */

/** Carbon's Gray 100 for the sixteen colors a server prints by number; its black would be the log's own. */
const COLORS = ['#8d8d8d', '#ff8389', '#42be65', '#f1c21b', '#78a9ff', '#ff7eb6', '#33b1ff', '#c6c6c6', '#8d8d8d', '#ffb3b8', '#6fdc8c', '#fddc69', '#a6c8ff', '#ffafd2', '#82cfff', '#f4f4f4'];

/** What kind of line it is, for its color, the first that fits. */
const KINDS = [
    ['error', /[ /](ERROR|SEVERE|FATAL)\]/],
    ['warn', /[ /]WARN(ING)?\]/],
    ['chat', /\]:? <[^>]+> /],
    ['done', /Done \([0-9.,]+s\)|Server started\.?$|Game server connected/],
];

/** The stamp each software starts a line with: what is before the time, the time, and what is after it, with its level. */
const STAMPS = [
    /^(\[)(\d\d:\d\d:\d\d)( ([A-Z]+)\]:?) /,
    /^(\[)(\d\d:\d\d:\d\d)(\] \[[^\]]*\/([A-Z]+)\](?: \[[^\]]*\])?:) /,
    /^(\[\d{4}-\d\d-\d\d )(\d\d:\d\d:\d\d)(:\d{3} ([A-Z]+)\]) /,
    /^(\d\d\/\d\d\/\d{4} )(\d\d:\d\d:\d\d)(:)() /,
];

const COLOR = /\u001b\[([0-9;]*)m/g;
/** Every other thing a terminal is told: to move, to clear, to name its window. */
const MOVES = /\u001b(?:\[[0-9;?]*[ -/]*[@-ln-~]|\][^\u0007\u001b]*(?:\u0007|\u001b\\)|[@-Z\\-_])/g;
const UNSEEN = /[\u0000-\u0008\u000b\u000c\u000e-\u001f\u007f]/g;
/** A web address, less what ends the sentence around it. */
const LINK = /https?:\/\/[^\s"'<>]*[^\s"'<>.,;:!?)\]]/g;

const plain = (words) => words.replace(MOVES, '').replace(COLOR, '').replace(UNSEEN, '');
const pad = (number) => String(number).padStart(2, '0');
const hms = (at) => `${pad(at.getHours())}:${pad(at.getMinutes())}:${pad(at.getSeconds())}`;

/** A color mixed by a server for a light page or a gray terminal, made light enough to read on black. */
const readable = (red, green, blue) => {
    const light = (0.2126 * red + 0.7152 * green + 0.0722 * blue) / 255;
    const lift = light < 0.45 ? (0.45 - light) / (1 - light) : 0;
    return `rgb(${[red, green, blue].map((one) => Math.round(one + (255 - one) * lift)).join(' ')})`;
};

/** One of a terminal's 256: the sixteen, a cube of six steps each way, then grays. */
const ofMany = (number) => {
    if (number < 16) return COLORS[number];
    if (number > 231) return readable(...Array(3).fill(8 + (number - 232) * 10));
    const step = (one) => (one ? 55 + one * 40 : 0);
    return readable(step(Math.floor((number - 16) / 36)), step(Math.floor((number - 16) / 6) % 6), step((number - 16) % 6));
};

/** The color after a code such as "0;33" or "38;2;255;170;0". */
const recolor = (color, code) => {
    const parts = code.split(';').map(Number);
    for (let at = 0; at < parts.length; at++) {
        const part = parts[at];
        if (part === 0 || part === 39) color = null;
        else if (part >= 30 && part <= 37) color = COLORS[part - 30];
        else if (part >= 90 && part <= 97) color = COLORS[part - 82];
        else if (part === 38 || part === 48) {
            const mixed = parts[at + 1] === 2;
            if (part === 38) color = mixed ? readable(...[2, 3, 4].map((by) => parts[at + by] || 0)) : ofMany(parts[at + 2] || 0);
            at += mixed ? 4 : 2;
        }
    }
    return color;
};

/** A line as its words and their colors. What a carriage return wrote over, as a download's progress does, is gone. */
const pieces = (raw) => {
    const words = raw.replace(MOVES, '').split('\r').filter((part) => plain(part).trim() !== '').at(-1) ?? '';
    const found = [];
    let color = null;
    let at = 0;
    const add = (text) => {
        const seen = text.replace(UNSEEN, '');
        if (seen) found.push({ text: seen, color });
    };
    for (const code of words.matchAll(COLOR)) {
        add(words.slice(at, code.index));
        color = recolor(color, code[1]);
        at = code.index + code[0].length;
    }
    add(words.slice(at));
    return found;
};

/** When a line was written, from its stamp in UTC. One without a date is today's, or yesterday's from before midnight. */
const writtenAt = (before, time) => {
    const [hours, minutes, seconds] = time.split(':').map(Number);
    const [, year, month, day] = before.match(/(\d{4})-(\d\d)-(\d\d)/) ?? [];
    const [, monthFirst, dayNext, yearLast] = before.match(/(\d\d)\/(\d\d)\/(\d{4})/) ?? [];
    if (year ?? yearLast) return new Date(Date.UTC(year ?? yearLast, (month ?? monthFirst) - 1, day ?? dayNext, hours, minutes, seconds));
    const now = new Date();
    const at = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth(), now.getUTCDate(), hours, minutes, seconds));
    if (at - now > 60 * 60 * 1000) at.setUTCDate(at.getUTCDate() - 1);
    return at;
};

/** What stands before a stamp's time, with its date, if it has one, in the reader's own time. */
const dated = (before, at) => before
    .replace(/\d{4}-\d\d-\d\d/, `${at.getFullYear()}-${pad(at.getMonth() + 1)}-${pad(at.getDate())}`)
    .replace(/\d\d\/\d\d\/\d{4}/, `${pad(at.getMonth() + 1)}/${pad(at.getDate())}/${at.getFullYear()}`);

const element = (name, className = '', text = '') => {
    const made = document.createElement(name);
    if (className) made.className = className;
    if (text) made.textContent = text;
    return made;
};

/** Words, with the web addresses in them as links. */
const write = (into, text) => {
    let at = 0;
    for (const link of text.matchAll(LINK)) {
        into.append(text.slice(at, link.index));
        into.append(Object.assign(element('a', 'lv-link', link[0]), { href: link[0], target: '_blank', rel: 'noopener noreferrer' }));
        at = link.index + link[0].length;
    }
    into.append(text.slice(at));
};

/** A line as the log draws it. One without a stamp is of the moment it came, where that is known. */
const drawLine = (raw, came) => {
    const parts = pieces(raw);
    const words = parts.map((part) => part.text).join('');
    const line = element('p', KINDS.find(([, rule]) => rule.test(words))?.[0] ?? '');
    const stamp = STAMPS.map((one) => words.match(one)).find(Boolean);
    let skip = 0;

    if (stamp) {
        const [all, before, time, after, level] = stamp;
        const at = writtenAt(before, time);
        const mark = element('span', 'lv-stamp');
        mark.append(element('i', '', dated(before, at)), hms(at), element('i', '', after), ' ');
        if (level && level !== 'INFO') mark.dataset.level = level;
        line.append(mark);
        line.dataset.at = at.getTime();
        skip = all.length;
    } else if (came) {
        line.dataset.at = came;
    }

    for (const part of parts) {
        const text = part.text.slice(skip);
        skip = Math.max(0, skip - part.text.length);
        if (!text) continue;
        if (!part.color) {
            write(line, text);
            continue;
        }
        const colored = element('span');
        colored.style.color = part.color;
        write(colored, text);
        line.append(colored);
    }
    if (!line.textContent) line.append('\u00a0');
    return line;
};

/* The log ------------------------------------------------------------------------------------------------------------- */

const makeLog = (root) => {
    const log = root.querySelector('.lv-log');
    const button = root.querySelector('.lv-log-newest');
    let waiting = [];
    let timer = 0;
    let unseen = 0;
    let away = false;
    let touched = false;

    const atFoot = () => log.scrollHeight - log.scrollTop - log.clientHeight < FOOT;
    const say = () => {
        button.hidden = !unseen && !away;
        if (button.hidden) return;
        button.textContent = unseen ? (unseen === 1 ? '1 new line' : `${unseen.toLocaleString('en-US')} new lines`) : 'Newest lines';
    };
    const flush = () => {
        timer = 0;
        const follow = atFoot();
        log.append(...waiting);
        if (!follow) unseen += waiting.length;
        waiting = [];
        // Read further up, the lines over what is read stay a while longer, or it would move under the reader.
        for (let over = log.childElementCount - (follow ? LINES : 2 * LINES); over > 0; over--) log.firstElementChild.remove();
        if (follow) log.scrollTop = log.scrollHeight;
        say();
        self.onlines();
    };
    const add = (line) => {
        waiting.push(line);
        // A burst, such as the log a page opens with, is drawn at once.
        timer ||= setTimeout(flush, 16);
    };

    const self = {
        /** Told as lines have come, and as the reader goes back to the foot. */
        onlines: () => {},
        onleave: () => {},

        line: (raw, came) => add(drawLine(raw.replace(/(?:\r\n|\r|\n)$/, ''), came)),
        /** One of QuackPlane's own: what happened to the server. */
        own: (words, wrong = false) => {
            const line = element('p', wrong ? 'plane error' : 'plane', words);
            line.dataset.at = Date.now();
            add(line);
        },
        text: () => `${[...log.children].map((line) => (line.classList.contains('plane') ? 'QuackPlane ' : '') + line.textContent.replace(/\u00a0/g, ' ')).join('\n')}\n`,
        toFoot: () => {
            log.scrollTop = log.scrollHeight;
            unseen = 0;
            away = false;
            say();
        },

        /** Those written in the five seconds around a moment. */
        at: (moment) => (moment === null ? [] : [...log.querySelectorAll('p[data-at]')].filter((line) => Math.abs(line.dataset.at - moment) <= 2500)),
        light: (lines) => {
            log.querySelectorAll('.lit').forEach((line) => lines.includes(line) || line.classList.remove('lit'));
            lines.forEach((line) => line.classList.add('lit'));
        },
        /** Goes to lines that are out of sight, a third of the way down, on a whole line. The page stays where it is. */
        goTo: (lines) => {
            const box = log.getBoundingClientRect();
            const first = lines[0].getBoundingClientRect().top - box.top;
            if (first >= 0 && lines.at(-1).getBoundingClientRect().bottom - box.top <= log.clientHeight) return;
            log.scrollTop += first - 20 * Math.floor(log.clientHeight / 60);
            away = !atFoot();
            say();
        },
    };

    log.addEventListener('scroll', () => {
        if ((!unseen && !away) || !atFoot()) return;
        unseen = 0;
        away = false;
        say();
    }, { passive: true });
    button.addEventListener('click', () => {
        self.toFoot();
        self.onleave();
    });

    // It opens at its foot, and stays there while the fonts arrive, until it is scrolled.
    for (const name of ['wheel', 'touchstart', 'keydown']) log.addEventListener(name, () => (touched = true), { once: true, passive: true });
    new ResizeObserver(() => touched || (log.scrollTop = log.scrollHeight)).observe(log);

    return self;
};

/* What the server uses ------------------------------------------------------------------------------------------------ */

/** "2.5 GiB", "386 MiB", "4 GiB": counted in 1024s; and traffic in bits a second, as a link's speed is. */
const inUnits = (value, size, units, most) => {
    let amount = Math.max(0, Number(value) || 0);
    let step = 0;
    while (amount >= size && step < units.length - 1) {
        amount /= size;
        step++;
    }
    const digits = step === 0 || amount >= most || Number.isInteger(Math.round(amount * 10) / 10) ? 0 : 1;
    return `${amount.toFixed(digits)}\u00a0${units[step]}`;
};
const bytes = (value) => inUnits(value, 1024, ['B', 'KiB', 'MiB', 'GiB', 'TiB'], 100);
const speed = (value) => inUnits(value, 1000, ['bps', 'kbps', 'Mbps', 'Gbps'], 10);
const ofLimit = (value, limit) => `${value ? bytes(value) : '0'}${limit ? ` of ${bytes(limit)}` : ''}`;

const makeFigures = (root, log, { uuid, cpuLimit, offline }) => {
    const tiles = root.querySelector('.lv-figures');
    const limits = { memory: Number(tiles.dataset.memory) || 0, disk: Number(tiles.dataset.disk) || 0 };
    // Each sample is kept for five minutes, in this tab, so a line carries on from page to page.
    const key = `livery.figures.${uuid}`;
    let history = [];
    let last = null;
    let stopped = offline;
    /** The moment pointed at, as its sample's time, and the one last pressed, whose lines stay lit. */
    let moment = null;
    let kept = null;
    try {
        history = JSON.parse(sessionStorage.getItem(key) ?? '[]').filter((one) => one.t > Date.now() - KEPT && one.t <= Date.now());
    } catch {}

    const NOTHING = { cpu: 0, memory: 0, in: 0, out: 0 };
    const figures = [
        { name: 'cpu', top: () => 100, lines: ['cpu'], say: (one) => [`${Math.round(one.cpu)}%`] },
        { name: 'memory', top: () => limits.memory || Math.max(...history.map((one) => one.memory), 1), lines: ['memory'], say: (one) => [ofLimit(one.memory, limits.memory)] },
        { name: 'network', top: () => Math.max(100000, ...history.flatMap((one) => [one.in, one.out])) * 1.1, lines: ['in', 'out'], say: (one) => [speed(one.in), speed(one.out)] },
    ].map((figure) => {
        const tile = tiles.querySelector(`[data-figure="${figure.name}"]`);
        return {
            ...figure,
            tile,
            when: tile.querySelector('.lv-figure-when'),
            values: [...tile.querySelectorAll('[data-value]')],
            line: tile.querySelector('.lv-figure-line'),
            at: tile.querySelector('.lv-figure-at'),
        };
    });

    const end = () => history.at(-1)?.t ?? Date.now();
    const across = (one) => Math.max(0, 100 - ((end() - one.t) / KEPT) * 100);
    const near = (when) => history.reduce((best, one) => (Math.abs(one.t - when) < Math.abs(best.t - when) ? one : best), history[0]);

    const draw = () => {
        const then = moment === null || !history.length ? null : near(moment);
        const now = stopped ? NOTHING : history.at(-1);
        const lines = log.at(then ? then.t : kept);
        const written = then !== null && lines.length > 0;
        log.light(lines);

        for (const figure of figures) {
            const { tile, values, when, line, at } = figure;
            const top = figure.top();
            const height = (one, name) => Math.min(1, one[name] / top);
            const points = (name) => history.map((one) => `${across(one).toFixed(2)},${(40 - height(one, name) * 40).toFixed(2)}`).join(' ');
            tile.querySelectorAll('polyline').forEach((path, index) => path.setAttribute('points', points(figure.lines[index])));
            if (history.length) tile.querySelector('polygon')?.setAttribute('points', `${across(history[0]).toFixed(2)},40 ${points(figure.lines[0])} 100,40`);

            const shown = then ?? now;
            const said = shown ? figure.say(shown) : figure.lines.map(() => '…');
            values.forEach((value, index) => (value.textContent = said[index]));

            when.textContent = then ? hms(new Date(then.t)) : '';
            when.classList.toggle('lv-link', written);
            tile.classList.toggle('lv-figure-leads', written);
            at.hidden = !then;
            if (then) {
                const [hair, ...squares] = at.children;
                hair.style.left = `${across(then)}%`;
                squares.forEach((square, index) => {
                    square.style.left = `${across(then)}%`;
                    square.style.top = `${100 - 100 * height(then, figure.lines[index])}%`;
                });
            }

            const read = then ?? history.at(-1);
            line.setAttribute('aria-valuenow', read ? Math.round(across(read)) : 100);
            const words = read ? figure.say(read) : [];
            line.setAttribute('aria-valuetext', read ? `${hms(new Date(read.t))}: ${words.length > 1 ? `In ${words[0]}, Out ${words[1]}` : words[0]}` : 'Nothing yet');
        }
    };

    const mark = (when) => {
        const next = when === null || !history.length ? null : near(when).t;
        if (next === moment) return;
        moment = next;
        draw();
    };
    /** A moment pressed: its lines stay lit, and the log goes to them. Null lets go of it. */
    const keep = (when) => {
        const lines = log.at(when);
        kept = lines.length ? when : null;
        draw();
        if (lines.length) log.goTo(lines);
    };

    for (const { tile, line } of figures) {
        const follow = (event) => {
            const box = line.getBoundingClientRect();
            const share = Math.min(1, Math.max(0, (event.clientX - box.left) / box.width));
            mark(end() - (1 - share) * KEPT);
        };
        tile.addEventListener('pointermove', follow);
        tile.addEventListener('pointerdown', follow);
        // A finger's moment stays until it touches something else.
        tile.addEventListener('pointerleave', (event) => event.pointerType !== 'touch' && mark(null));
        tile.addEventListener('click', () => keep(moment));
        line.addEventListener('focus', () => line.matches(':focus-visible') && mark(moment ?? end()));
        line.addEventListener('blur', () => mark(null));
        line.addEventListener('keydown', (event) => {
            const from = moment ?? end();
            const to = {
                ArrowLeft: from - 5000,
                ArrowDown: from - 5000,
                ArrowRight: from + 5000,
                ArrowUp: from + 5000,
                PageDown: from - 60000,
                PageUp: from + 60000,
                Home: 0,
                End: end(),
            }[event.key];
            if (to !== undefined) mark(to);
            else if (event.key === 'Enter' || event.key === ' ') keep(from);
            else if (event.key === 'Escape') {
                mark(null);
                keep(null);
            } else return;
            event.preventDefault();
        });
    }
    const elsewhere = (event) => tiles.contains(event.target) || mark(null);
    document.addEventListener('pointerdown', elsewhere);

    const drawDisk = (used) => {
        const tile = tiles.querySelector('[data-figure="disk"]');
        const share = limits.disk ? Math.min(100, (used / limits.disk) * 100) : 0;
        tile.querySelector('[data-value]').textContent = ofLimit(used, limits.disk);
        const bar = tile.querySelector('.lv-figure-bar > span > span');
        bar.style.width = `${share}%`;
        bar.className = share >= 90 ? 'lv-figure-full' : share >= 70 ? 'lv-figure-soon' : '';
    };
    drawDisk(Number(tiles.dataset.diskNow));

    // What the server writes, and where a press led, is lit as lines come and go.
    log.onlines = () => (moment !== null || kept !== null) && draw();
    log.onleave = () => keep(null);
    draw();

    return {
        state: (state) => {
            stopped = state === 'offline';
            draw();
        },
        /** A sample as Wings sends it, every second or so. It counts traffic in bytes since the start: shown is what came since the last. */
        push: (frame) => {
            let stats = null;
            try {
                stats = typeof frame === 'string' ? JSON.parse(frame) : frame;
            } catch {}
            if (!stats || typeof stats !== 'object') return;
            const one = { t: Date.now(), rx: Number(stats.network?.rx_bytes) || 0, tx: Number(stats.network?.tx_bytes) || 0 };
            const seconds = last && one.t - last.t < 10000 ? (one.t - last.t) / 1000 : 0;
            const rate = (counter, name) => (seconds ? (Math.max(0, one[counter] - last[counter]) * 8) / seconds : (history.at(-1)?.[name] ?? 0));
            history.push({
                t: one.t,
                // A share of what the server may use, 100% at most, however many threads that is.
                cpu: Math.min(100, ((Number(stats.cpu_absolute) || 0) / (cpuLimit() || 100)) * 100),
                memory: Number(stats.memory_bytes) || 0,
                in: rate('rx', 'in'),
                out: rate('tx', 'out'),
            });
            history = history.filter((sample) => sample.t > one.t - KEPT);
            last = one;
            try {
                sessionStorage.setItem(key, JSON.stringify(history));
            } catch {}
            if (typeof stats.state === 'string') stopped = stats.state === 'offline';
            if (Number(stats.disk_bytes)) drawDisk(Number(stats.disk_bytes));
            draw();
        },
        leave: () => document.removeEventListener('pointerdown', elsewhere),
    };
};

/* Commands ------------------------------------------------------------------------------------------------------------ */

const makePrompt = (root, uuid, send) => {
    const input = root.querySelector('#send-command');
    if (!input) return;
    // Those sent are this browser's to go back through with the arrows, kept per server while the tab is open.
    const key = `livery.commands.${uuid}`;
    let commands = [];
    let at = -1;
    let typing = '';
    try {
        commands = JSON.parse(sessionStorage.getItem(key) ?? '[]');
    } catch {}
    const show = (words) => {
        input.value = words;
        requestAnimationFrame(() => input.setSelectionRange(words.length, words.length));
    };
    const go = () => {
        // One typed with the slash a player types works too.
        const command = input.value.trim().replace(/^\//, '');
        if (!command || input.readOnly) return;
        send(command);
        if (commands[0] !== command) {
            commands = [command, ...commands].slice(0, 50);
            try {
                sessionStorage.setItem(key, JSON.stringify(commands));
            } catch {}
        }
        at = -1;
        typing = '';
        input.value = '';
    };
    root.querySelector('#send-command-button').addEventListener('click', () => {
        go();
        input.focus();
    });
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') go();
        else if (event.key === 'ArrowUp' && commands.length) {
            if (at === -1) typing = input.value;
            at = Math.min(at + 1, commands.length - 1);
            show(commands[at]);
        } else if (event.key === 'ArrowDown' && at > -1) {
            at--;
            show(at === -1 ? typing : commands[at]);
        } else return;
        event.preventDefault();
    });
};

/**
 * A player the whitelist turned away, offered in over the log's foot, as Minecraft turns it on for every new server, so
 * its owner is turned away on their first join. The name is read from the line that says so: letters, digits and "_",
 * or one through Geyser, which starts with "."; only such a name goes into a command.
 */
const makeOffer = (root, send) => {
    const strip = root.querySelector('.lv-offer');
    if (!strip) return () => {};
    const letIn = strip.querySelector('[data-let]');
    let who = '';
    const answer = (command) => {
        if (command) send(command);
        strip.hidden = true;
        root.classList.remove('lv-offering');
    };
    letIn.addEventListener('click', () => answer(`whitelist add ${who}`));
    strip.querySelector('[data-off]').addEventListener('click', () => answer('whitelist off'));
    strip.querySelector('[data-no]').addEventListener('click', () => answer());
    return (line) => {
        who = plain(line).match(/(?:^|\s)(\.?\w{1,32})(?: \([^)]*\))? lost connection: you are not white-?listed/i)?.[1] ?? '';
        strip.querySelector('p').textContent = `The whitelist turned ${who || 'a player'} away.`;
        letIn.textContent = `Let ${who} in`;
        letIn.hidden = !who;
        strip.hidden = false;
        root.classList.add('lv-offering');
    };
};

/* All of it ----------------------------------------------------------------------------------------------------------- */

window.LiveryConsole = ($wire, about) => {
    const root = $wire.$el.querySelector('.lv-console');
    const log = makeLog(root);
    const figures = makeFigures(root, log, { ...about, cpuLimit: () => Number($wire.$el.dataset.cpuLimit) });

    let socket;
    let tries = 0;
    let retry = 0;
    let gone = false;
    let signed = false;
    /** When this connection's log was asked for: what comes a moment later is the server's as it writes. */
    let opened = Infinity;
    const waiting = [];
    let counting = 0;
    let known = null;
    /** The last lines as they came, so those Wings sends again once a lost connection is back aren't drawn twice. */
    let recent = [];
    let again = null;

    const tell = (event, args) => socket?.readyState === WebSocket.OPEN && socket.send(JSON.stringify({ event, args }));
    // While it connects again, what was pressed waits until it has.
    const ask = (event, args) => (signed && socket?.readyState === WebSocket.OPEN ? tell(event, args) : waiting.push([event, args]));
    const send = (command) => {
        log.toFoot();
        ask('send command', [command]);
    };
    const offer = makeOffer(root, send);
    makePrompt(root, about.uuid, send);

    const came = (raw) => {
        if (again && Date.now() < again.until && again.lines.get(raw) > 0) {
            again.lines.set(raw, again.lines.get(raw) - 1);
            return;
        }
        recent.push(raw);
        if (recent.length > 400) recent = recent.slice(-300);
        const live = Date.now() > opened + 3000;
        log.line(raw, live ? Date.now() : 0);
        // Someone came or went, so the server's head counts them again, once what it was told last is past its time.
        if (live && /: \S+ (joined|left) the game|Player (connected|disconnected): /.test(raw)) counting ||= setTimeout(() => {
            counting = 0;
            window.Livewire.dispatch('livery-players');
        }, COUNTED);
    };

    const heard = {
        'console output': came,
        'install output': came,
        'install completed': () => {
            for (const name of ['refresh-sidebar', 'refresh-topbar', 'console-status']) $wire.dispatch(name);
            $wire.dispatch('removeAlertBanner', { id: 'server_conflict' });
        },
        'feature match': (data) => {
            const match = JSON.parse(data);
            if (match.key === 'whitelist') offer(match.line ?? '');
            else window.Livewire.dispatch('mount-feature', { data });
        },
        status: (state) => {
            // Told with every sign-in too: said when it has changed, as the server's head says how it is.
            if (known !== null && known !== state) {
                log.own({
                    starting: 'The server is starting',
                    running: 'The server is running',
                    stopping: 'The server is stopping',
                    offline: 'The server has stopped',
                }[state] ?? `The server is ${state}`);
            }
            known = state;
            figures.state(state);
            $wire.dispatch('console-status', { state });
        },
        'transfer status': (status) => status === 'failure' && log.own('The move to another machine failed.', true),
        'daemon error': (words) => log.own(plain(words), true),
        stats: figures.push,
        'auth success': () => {
            tries = 0;
            // Said again each time the key to the connection is renewed: the log is asked for once for each connection.
            if (!signed) {
                again = recent.length ? { until: Date.now() + 3000, lines: recent.reduce((all, line) => all.set(line, (all.get(line) ?? 0) + 1), new Map()) } : null;
                opened = Date.now();
                tell('send logs', [null]);
            }
            signed = true;
            waiting.splice(0).forEach(([event, args]) => tell(event, args));
        },
        'token expiring': () => $wire.dispatchSelf('token-request'),
        'token expired': () => $wire.dispatchSelf('token-request'),
    };

    const connect = () => {
        socket = new WebSocket(about.socket);
        socket.onopen = () => $wire.dispatchSelf('token-request');
        socket.onmessage = (message) => {
            const { event, args } = JSON.parse(message.data);
            heard[event]?.(args?.[0]);
        };
        // Lost, it is opened again, and only said once that fails.
        socket.onclose = () => {
            signed = false;
            if (gone) return;
            if (tries >= 5) {
                $wire.dispatchSelf('websocket-error');
                return;
            }
            tries++;
            retry = setTimeout(connect, 2000);
        };
    };
    connect();

    $wire.on('sendAuthRequest', ({ token }) => tell('auth', [token]));
    $wire.on('sendServerCommand', ({ command }) => ask('send command', [command]));
    const deaf = window.Livewire.on('setServerState', ({ state, uuid }) => uuid === about.uuid && ask('set state', [state]));

    // Another page is put in this one's place without unloading it, so the connection ends with the console.
    document.addEventListener('livewire:navigating', () => {
        gone = true;
        clearTimeout(retry);
        clearTimeout(counting);
        deaf();
        figures.leave();
        socket?.close();
    }, { once: true });

    /* The log, to copy or to save, as it is what support asks for. */

    root.querySelector('#console-copy').addEventListener('click', (event) => {
        const words = event.currentTarget.firstElementChild;
        const text = log.text();
        // Where the browser keeps the clipboard from the page (plain HTTP away from localhost), the older way copies it.
        (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject())
            .catch(() => {
                const area = Object.assign(document.createElement('textarea'), { value: text, readOnly: true });
                area.style.cssText = 'position: fixed; opacity: 0';
                document.body.append(area);
                area.select();
                const copied = document.execCommand('copy');
                area.remove();
                if (!copied) throw new Error('copy');
            })
            .then(() => 'Copied', () => 'Not copied')
            .then((said) => {
                words.textContent = said;
                setTimeout(() => document.addEventListener('pointerdown', () => (words.textContent = 'Copy log'), { once: true }));
            });
    });
    root.querySelector('#console-download').addEventListener('click', () => {
        const now = new Date();
        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([log.text()], { type: 'text/plain' }));
        link.download = `${about.file}-console-${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}_${hms(now).replaceAll(':', '-')}.log`;
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 1000);
    });
};
