/*
 * The console (views/pelican/filament/components/server-console.blade.php): the server's log, the line for commands at
 * its foot and what the server uses under it, as the drawing has them, over the one connection to the server's machine
 * that Pelican opens (Wings' websocket).
 *
 * The log is the page's own text, so it is searched, selected and read aloud as any text is, and an address a server gives
 * its owner to open is a link (LINKED). It follows its foot until the reader scrolls up to read; then it stays, and a button
 * says how many lines came since. A line is its stamp, quiet, then its words, in the color of its kind, or in the colors
 * the game gave it. Its time is shown in the reader's own, whatever clock the server writes by (makeClock).
 *
 * The log and the figures are one clock: a moment pointed at in a figure is marked in all of them, and what the server
 * wrote then is lit in the log; pressed, the log goes there. A stretch dragged over fills them all, and the log goes to
 * what was written in it.
 *
 * How long a tick of the game takes comes by a connection of its own, as Wings knows nothing of it: from what asks the game,
 * beside Wings on the server's machine (makeTicks).
 *
 * Its machine sends the log of a server that runs, and of no other: the last one of a server that is down comes with the
 * page. A suspended server has no connection at all, and neither has one that has ended. A new server has no log until it
 * is first started: QuackPlane says in it how it was set up.
 *
 * Where nothing comes from its machine any more, as the reader has no connection, the log says so right under its last line,
 * and since when, and the figures have that time across from their names (makeConnection). It goes on by itself; and where
 * its machine no longer has all that was written meanwhile, a line says which part isn't here, and where it is. A command
 * given then isn't sent later, as whoever gave it has read that it wasn't: it is still in the line, to be sent again.
 *
 * A server that goes down by itself is started again once by its machine, which says so in words for whoever runs the
 * machine. QuackPlane says it in its own, in their place, and under the log's last line why the server crashed, or got no
 * further than its login, where that is known. Of one that runs again since it says why right under where that was said, or,
 * to whoever comes later, over the log (Livewire\Recovered). A line about that login has the part under the log drawn anew.
 * And under a start that Paper made without some of the plugins it says which and why, as Paper's own words of that are far
 * up in the log, for whoever made them.
 */
import { hms, pad } from './says.js';
import { saysOf } from './silent.js';
import { giveUp, isThere } from './still.js';
import { under } from './unanswered.js';

/** How many lines are kept: more than anyone scrolls through, and few enough to stay quick. */
const LINES = 3000;
/** How long a figure's line goes back, in milliseconds. */
const KEPT = 5 * 60 * 1000;
/** How long each number of its ticks is of, in milliseconds, as the server's machine tells them. */
const EACH = 5000;
/** How long that machine has to be heard from here, and how long a server that runs has to tell its first, before it has no such figure. */
const HEARD = 10000;
const TELLS_TICKS = 60000;
/** How far, in blocks, what holds a server back has to move before what is said of it is drawn anew. */
const MOVED = 48;
/** What stands in the place of the number while no tick is made on a server that runs. */
const RESTS = { paused: 'Paused while empty', frozen: 'Frozen by command' };
/** How long a count of who is on is kept (the plugin that asks the game), in milliseconds. */
const COUNTED = 11000;
/** The shortest stretch to zoom in on, in milliseconds: a hand that slips less than that as it presses still presses. */
const LEAST = 10 * 1000;
/** How near its foot the log counts as at it, in pixels. */
const FOOT = 8;
/** How much of the log's foot a new server's picture has for itself, in pixels: once lines reach it, it is gone. */
const CORNER = 240;
/**
 * What Paper writes right after its stamp, where no player's own words are: as it starts, with the Minecraft it runs; of a
 * plugin it goes on without, by its jar; and once it has started.
 */
const PAPER = '^\\[[^\\]]+\\](?: \\[[^\\]]+\\])?: ';
const STARTS = new RegExp(`${PAPER}Starting minecraft server version (\\S+)$`);
const LEAVES = new RegExp(`${PAPER}(?:\\[ModernPluginLoadingStrategy\\] )?Could not load (?:plugin )?'(?:plugins/)?([^'/]+)\\.jar' in (?:folder )?'plugins'$`);
const STARTED = new RegExp(`${PAPER}Done \\([\\d.,]+s\\)!`);
/** And on the line under such a plugin why: what it needs, in the words of now or of before, the Java it was made with, or that it is made for a later Minecraft. */
const LACKS = /^org\.bukkit\.plugin\.UnknownDependencyException: (?:Unknown\/missing dependency plugins: \[([^\]]+)\].* to run '([^']+)'|(\S+)$)/;
const NEWER = /^(?:org\.bukkit\.plugin\.InvalidPluginException: )?java\.lang\.UnsupportedClassVersionError: .*?\(class file version (\d+)/;
const LATER = /^org\.bukkit\.plugin\.InvalidPluginException: Unsupported API version /;
/** What a jar's name has beside its plugin's, at its end: its versions, and the software it is for. */
const BESIDE = [/[-_ ]+v?\d[\w.+-]*$/i, /[-_ +]+mc\d[\w.+-]*$/i, /[-_ ]+(bukkit|spigot|paper|purpur|folia|plugin)$/i];
/** How long after a start is done that is said here too, before what it was made without is, in milliseconds. */
const RUNS = 1000;
/** What Wings closes the connection to a suspended server with. */
const SUSPENDED = 4409;
/** How long its machine may leave without a word what it is asked for, and each try to reach it may take, in milliseconds. */
const SILENT = 10000;
/** How long nothing comes before it is asked for something, and how soon it is tried again at first. */
const QUIET = 5000;
const SOON = 2000;
/** How many of its last lines it sends. */
const SENT = 150;
/** How long after it is asked for the log is there, in milliseconds. */
const THERE = 1500;
/** What the script of a game that wants a login writes as it asks for one, and as that comes to something (Login.php). */
const ASKS = /^(?: {2}Waiting for authorization|\[auth\] |\[startup\] Launching)/;
/** How long after such a line its machine has it to read, and after which the panel is asked once more, should the first answer have been lost, in milliseconds. */
const WRITTEN = [300, 5000];
/** A sentence as a line of QuackPlane's own in the log, which ends in no full stop, unless there is another before it. */
const lineOf = (said) => (/\. /.test(said) ? said : said.replace(/\.$/, ''));
/** What a server's machine says in its log by itself, after its own name. */
const MACHINE = /^\[[^\]]+ Daemon\]: (.*)/;
/** What QuackPlane looks for on the server before its game starts says there, after ours; and where that keeps it from starting. */
const OURS = /^\[QuackPlane\]: (.*)/;
const HOLDS = /^The server isn't started: /;
/**
 * What Minecraft writes right after its stamp, where no player's own words are, as it is told to stop, by whom, with nobody
 * named where that came from the console, and Rcon where a tool said it from outside the game, all of it after "System chat: "
 * in Minecraft 26; as it ends in order; as it crashes, after which it may say that it stops too; and as it goes no further,
 * since nobody has accepted its EULA.
 */
const WRITES = '^\\[[^\\]]+\\](?: \\[[^\\]]+\\])*: ';
const TOLD = new RegExp(`${WRITES}(?:System chat: )?(?:\\[([^[\\]:<]+): Stopping the server\\]|Stopping the server)$`);
const ENDS = new RegExp(`${WRITES}Stopping server$`);
const BREAKS = new RegExp(`${WRITES}(?:Encountered an unexpected exception|This crash report has been saved to: |A single server tick took |The server has stopped responding!)`);
const ASKS_EULA = new RegExp(`${WRITES}You need to agree to the EULA in order to run the server\\.`);
/** How long its machine takes to say what it does about a crash, in milliseconds, and how long the last of that takes to come. */
const TELLS = 1500;
const LAST = 300;
/** And how long at most it takes to start the server again, before that is taken to have failed. */
const COMES = 20000;
/** How long after it went down the panel may still have why it did the time before, in ms: that is another crash's, and has its own. */
const PASSES_ON = 3000;

/* A line -------------------------------------------------------------------------------------------------------------- */

/** Carbon's Gray 100 for the sixteen colors a server prints by number; its black would be the log's own. */
const COLORS = ['#8d8d8d', '#ff8389', '#42be65', '#f1c21b', '#78a9ff', '#ff7eb6', '#33b1ff', '#c6c6c6', '#8d8d8d', '#ffb3b8', '#6fdc8c', '#fddc69', '#a6c8ff', '#ffafd2', '#82cfff', '#f4f4f4'];

/** What kind of line it is, for its color, the first that fits. */
const KINDS = [
    ['error', /[ /](ERROR|SEVERE|FATAL)\]/],
    ['warn', /[ /]WARN(ING)?\]/],
    ['chat', /\]:? <[^>]+> /],
    ['done', /Done \([0-9.,]+s\)|Server started\.?$|Game server connected|Server Booted!/],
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
/** A word too long to keep whole: longer than most of a phone's row. */
const LONG = /\S{25,}/g;
/**
 * The sites whose addresses are links where the log has one, with all that is under them: those a server and its plugins
 * write for whoever runs it to open, such as where Hytale's is logged in, LuckPerms' editor or a report of spark's. What
 * players say is in the log too, in whatever shape a chat plugin gives it, so a link is told by where it leads, never by who
 * seems to have written it. Any other address stays text, to copy.
 */
const LINKED = ['hytale.com', 'luckperms.net', 'spark.lucko.me', 'mclo.gs', 'papermc.io', 'modrinth.com', 'geysermc.org'];
/** Such an address, less what ends the sentence around it. */
const LINK = new RegExp(`https://(?:[\\w-]+\\.)*(?:${LINKED.join('|').replaceAll('.', '\\.')})(?![\\w:@-]|\\.\\w)(?:[/?#](?:[^\\s<>"]*[^\\s<>".,:;!?)\\]'])?)?`, 'g');

/**
 * What Geyser writes as someone on Bedrock Edition comes, with their gamertag, by its mark on Paper, Fabric and NeoForge: right
 * after the stamp, where no player's own words are. And how many lines back it may be from the one that turns them away.
 */
const GEYSER = /^\[\d\d:\d\d:\d\d(?:(?: INFO\]:|\] \[[^\]]*\/INFO\]:) (?:\[Geyser-\w+\]|\(geyser[\w-]*\))|\] \[[^\]]*\/INFO\] \[geyser[\w-]*\/[^\]]*\]:) Player connected with username ([\p{L}\p{N}](?:[\p{L}\p{N} ]{0,18}[\p{L}\p{N}])?) \(\w+\)$/iu;
const GEYSER_BEFORE = 30;

const plain = (words) => words.replace(MOVES, '').replace(COLOR, '').replace(UNSEEN, '');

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

const MINUTE = 60 * 1000;
const DAY = 24 * 60 * MINUTE;

/** Whether a stamp says its day, or its time alone. */
const hasDay = ({ before }) => /\d{2,4}[-/]/.test(before);

/** A stamp as a moment in UTC, were the server's clock so; one without a date, on the day that puts it nearest one. */
const stamped = ({ before, time }, nearest) => {
    const [hours, minutes, seconds] = time.split(':').map(Number);
    const [, year, month, day] = before.match(/(\d{4})-(\d\d)-(\d\d)/) ?? [];
    const [, monthFirst, dayNext, yearLast] = before.match(/(\d\d)\/(\d\d)\/(\d{4})/) ?? [];
    if (year ?? yearLast) return Date.UTC(year ?? yearLast, (month ?? monthFirst) - 1, day ?? dayNext, hours, minutes, seconds);
    const ofDay = ((hours * 60 + minutes) * 60 + seconds) * 1000;
    return ofDay + Math.round((nearest - ofDay) / DAY) * DAY;
};

/**
 * How far a server's clock is from UTC. Its log has no zone in it, and the same machine's containers differ: Java's write
 * by the machine's own zone, and one whose image knows no zones, as Bedrock's, by UTC. A line that comes as it is
 * written says so to the minute, and is remembered for the server in this browser. Until one does, it is told from the
 * line a start begins with, as the server is known to be up since then, or from a line that would be of the future. A
 * last log, of a server that has not run for days, tells nothing of it.
 */
const makeClock = (uuid, started, last) => {
    const key = `livery.clock.${uuid}`;
    const STARTS = /Starting (minecraft server version|Server)\b/;
    const step = (off, round = Math.round) => round(off / (15 * MINUTE)) * 15 * MINUTE;
    let known = false;
    let ahead = 0;
    try {
        const kept = localStorage.getItem(key);
        if (kept !== null && Number.isFinite(Number(kept))) [known, ahead] = [true, Number(kept)];
    } catch {}

    return {
        /** The moment a stamp says, which is never one to come. */
        at: (stamp) => {
            const now = Date.now();
            const at = stamped(stamp, now + ahead) - ahead;
            return !hasDay(stamp) && at > now + 5 * MINUTE ? at - DAY : at;
        },
        /** From a line as it is written. Whether that moved the clock, so what is drawn is to be drawn anew. */
        hear: (stamp) => {
            const off = stamped(stamp, Date.now()) - Date.now();
            const next = step(off);
            if (Math.abs(off - next) > 2 * MINUTE || (known && next === ahead)) return false;
            const moved = next !== ahead;
            [known, ahead] = [true, next];
            try {
                localStorage.setItem(key, String(ahead));
            } catch {}
            return moved;
        },
        /** From the lines a page opens with, where nothing better is known, or what is remembered can't be so: a clock moves
            with the summer, and a server to another machine. */
        guess: (lines) => {
            if (last) return false;
            const start = started ? lines.findLast((line) => STARTS.test(line.textContent)) : null;
            const newest = lines.at(-1).stamp;
            // How long after its container Minecraft says it starts, some minutes where it fetches itself first, and how far
            // the last line is from now, by the clock as it is thought to be.
            const after = start ? stamped(start.stamp, started + ahead) - started - ahead : 0;
            const later = stamped(newest, Date.now() + ahead) - Date.now() - ahead;
            // A stamp with no day in it may be yesterday's, when nobody was on since. So it says nothing against a clock that is
            // known, and moves one that isn't three hours at most: farther ahead than that, yesterday's is the likelier.
            const ofFuture = later > 2 * MINUTE && hasDay(newest);
            if (known && after > -2 * MINUTE && after < 20 * MINUTE && !ofFuture) return false;
            known = false;
            const moves = ofFuture || (later > 2 * MINUTE && later < 180 * MINUTE);
            const next = start ? step(after + ahead - MINUTE) : moves ? ahead + step(later, Math.ceil) : ahead;
            const moved = next !== ahead;
            ahead = next;
            return moved;
        },
    };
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

/**
 * Words, each whole on its row but the ones too long for that, such as a class's name or a list with no spaces in it:
 * those go on at the row's end, or they would go to the next whole and leave half a row empty.
 */
const spell = (into, text) => {
    let at = 0;
    for (const long of text.matchAll(LONG)) {
        into.append(text.slice(at, long.index), element('span', 'lv-long', long[0]));
        at = long.index + long[0].length;
    }
    into.append(text.slice(at));
};

/** The same, with such addresses in them as links, in a new tab, as the console stays where it is. */
const write = (into, text) => {
    let at = 0;
    for (const link of text.matchAll(LINK)) {
        spell(into, text.slice(at, link.index));
        into.append(Object.assign(element('a', 'lv-link lv-long', link[0]), { href: link[0], target: '_blank', rel: 'noopener noreferrer', ariaLabel: `${link[0]}, in a new tab` }));
        at = link.index + link[0].length;
    }
    spell(into, text.slice(at));
};

/** Puts a line's stamp on the reader's clock. */
const setTime = (line, clock) => {
    const at = new Date(clock.at(line.stamp));
    const [before, time] = line.firstElementChild.childNodes;
    before.textContent = dated(line.stamp.before, at);
    time.textContent = hms(at);
    line.dataset.at = at.getTime();
};

/** A line as the log draws it. One without a stamp is of the moment it came, where that is known. */
const drawLine = (raw, came, clock) => {
    const parts = pieces(raw);
    const words = parts.map((part) => part.text).join('');
    const line = element('p', KINDS.find(([, rule]) => rule.test(words))?.[0] ?? '');
    const stamp = STAMPS.map((one) => words.match(one)).find(Boolean);
    let skip = 0;

    if (stamp) {
        const [all, before, time, after, level] = stamp;
        const mark = element('span', 'lv-stamp');
        mark.append(element('i'), document.createTextNode(time), element('i', '', after), ' ');
        if (level && level !== 'INFO') mark.dataset.level = level;
        line.append(mark);
        line.stamp = { before, time };
        setTime(line, clock);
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

const makeLog = (root, clock) => {
    const log = root.querySelector('.lv-log');
    const button = root.querySelector('.lv-log-newest');
    let waiting = [];
    let timer = 0;
    let unseen = 0;
    let away = false;
    /** Whether it was at its foot when it last moved, and how tall it was when it was last put there. */
    let foot = true;
    let tall = 0;

    const atFoot = () => log.scrollHeight - log.scrollTop - log.clientHeight < FOOT;
    /** It keeps to its foot, unless it was scrolled from it, as the fonts arrive, and as the window or what stands under it takes room or gives it back. */
    const settle = () => {
        if (foot) log.scrollTop = log.scrollHeight;
        tall = log.clientHeight;
    };
    const fills = () => {
        const last = log.lastElementChild;
        log.classList.toggle('lv-log-long', !!last && last.offsetTop + last.offsetHeight > log.offsetHeight - CORNER);
    };
    new ResizeObserver(fills).observe(log);
    const say = () => {
        button.hidden = !unseen && !away;
        if (button.hidden) return;
        button.textContent = unseen ? (unseen === 1 ? '1 new line' : `${unseen.toLocaleString('en-US')} new lines`) : 'Newest lines';
    };
    const flush = () => {
        timer = 0;
        if (log.clientHeight !== tall) settle();
        const follow = atFoot();
        log.append(...waiting);
        if (!follow) unseen += waiting.length;
        waiting = [];
        // Read further up, the lines over what is read stay a while longer, or it would move under the reader.
        for (let over = log.childElementCount - (follow ? LINES : 2 * LINES); over > 0; over--) log.firstElementChild.remove();
        if (follow) log.scrollTop = log.scrollHeight;
        fills();
        say();
        self.onlines();
    };
    const add = (line) => {
        waiting.push(line);
        // A burst, such as the log a page opens with, is drawn at once.
        timer ||= setTimeout(flush, 16);
    };
    const withStamps = () => [...log.children, ...waiting].filter((line) => line.stamp);

    const self = {
        /** Told as lines have come, and as the reader goes back to the foot. */
        onlines: () => {},
        onleave: () => {},

        line: (raw, came) => {
            const line = drawLine(raw.replace(/(?:\r\n|\r|\n)$/, ''), came, clock);
            // One that comes as it is written says what the server's clock is; else the lines a page opens with may.
            const moved = line.stamp && (came ? clock.hear(line.stamp) : clock.guess([...withStamps(), line]));
            add(line);
            if (moved) withStamps().forEach((one) => setTime(one, clock));
            return line;
        },
        /** One of QuackPlane's own: what happened to the server, just now, or before the page was opened, as its words say. */
        own: (words, wrong = false, before = false) => {
            const line = element('p', wrong ? 'plane error' : 'plane', words);
            if (!before) line.dataset.at = Date.now();
            add(line);
            return line;
        },
        /** One of its own of an earlier moment, or of a stretch, where it belongs: under a line of the log's, unless that is gone,
            or over all of them. What is read stays where it is. */
        put: (words, at, under = null) => {
            clearTimeout(timer);
            flush();
            if (under && under.parentNode !== log) return null;
            const follow = atFoot();
            const read = follow || !log.scrollTop ? null : [...log.children].find((line) => line.offsetTop + line.offsetHeight > log.scrollTop);
            const was = read?.getBoundingClientRect().top;
            const line = element('p', 'plane', words);
            if (at) line.dataset.at = at;
            log.insertBefore(line, under ? under.nextSibling : log.firstChild);
            if (follow) log.scrollTop = log.scrollHeight;
            else if (read) log.scrollTop += read.getBoundingClientRect().top - was;
            fills();
            self.onlines();
            return line;
        },
        /** The last line so far. */
        last: () => waiting.at(-1) ?? log.lastElementChild,
        clear: () => {
            waiting = [];
            log.replaceChildren();
        },
        text: () => `${[...log.children].map((line) => (line.classList.contains('plane') ? 'QuackPlane ' : '') + line.textContent.replace(/\u00a0/g, ' ')).join('\n')}\n`,
        toFoot: () => {
            log.scrollTop = log.scrollHeight;
            unseen = 0;
            away = false;
            say();
        },

        /** Those written in the five seconds around a moment, or in a stretch and as much to either side. */
        at: (from, to = from) => (from === null ? [] : [...log.querySelectorAll('p[data-at]')].filter((line) => line.dataset.at >= from - 2500 && line.dataset.at <= to + 2500)),
        /** Whether a press took it from its foot. */
        away: () => away,
        light: (lines) => {
            log.querySelectorAll('.lit').forEach((line) => lines.includes(line) || line.classList.remove('lit'));
            lines.forEach((line) => line.classList.add('lit'));
        },
        /** Goes to lines that are out of sight, a third of the way down, on a whole line, or to the first of them, one line
            down, where there are more than fit under that. The page stays where it is. */
        goTo: (lines) => {
            if (!lines.length) return;
            const box = log.getBoundingClientRect();
            const first = lines[0].getBoundingClientRect().top - box.top;
            const last = lines.at(-1).getBoundingClientRect().bottom - box.top;
            if (first >= 0 && last <= log.clientHeight) return;
            const third = 20 * Math.floor(log.clientHeight / 60);
            log.scrollTop += first - (last - first + third > log.clientHeight ? 20 : third);
            away = !atFoot();
            say();
        },
    };

    log.addEventListener('scroll', () => {
        // A line that came is told of a frame later. Is the log of another height by then, it was what stands under it that
        // came or went, and nobody's scrolling: it keeps to its foot (settle).
        foot = atFoot() || (foot && log.clientHeight !== tall);
        if ((!unseen && !away) || !foot) return;
        unseen = 0;
        away = false;
        say();
    }, { passive: true });
    button.addEventListener('click', () => {
        self.toFoot();
        self.onleave();
    });

    new ResizeObserver(settle).observe(log);
    document.fonts?.ready.then(settle);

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
    return `${digits ? amount.toFixed(digits) : Math.round(amount).toLocaleString('en-US')}\u00a0${units[step]}`;
};
const bytes = (value) => inUnits(value, 1024, ['B', 'KiB', 'MiB', 'GiB', 'TiB'], 100);
const speed = (value) => inUnits(value, 1000, ['bps', 'kbps', 'Mbps', 'Gbps'], 10);
const ofLimit = (value, limit) => `${value ? bytes(value) : '0'}${limit ? ` of ${bytes(limit)}` : ''}`;
/** "33.1 of 36 GiB", as the panel has it (Storage::said): never all of it while some is left, nor more than there is. */
const inUse = (used, limit) => {
    const [size, unit] = bytes(limit).split('\u00a0');
    const all = Number(size.replace(',', ''));
    const amount = used / 1024 ** ['B', 'KiB', 'MiB', 'GiB', 'TiB'].indexOf(unit);
    return `${Math.round(10 * Math.min(amount, used > limit ? all : all - 0.1)) / 10} of ${size}\u00a0${unit}`;
};

/**
 * How long each tick of the game takes, for its tile and beside it whether the server keeps up: its machine says both, at an
 * address the panel signs for this page and for some minutes (Ticker). A number is of the five seconds before it, and is what
 * any moment of those has, so what is pointed at is always one that was told. Where none was, none was made: the world rested,
 * or the server was down. Once it isn't heard any more, the last number stays, and says from when it is.
 */
const makeTicks = (root, tile, { ticks: address, running, started }, changed) => {
    /** Each number, over the time it is of. */
    let spans = [];
    let of = 50;
    let state = tile.hidden ? 'none' : '';
    /** Since when the server runs, as far as is known here, or 0 while it doesn't. */
    let runs = running ? started ?? Date.now() : 0;
    const began = Date.now();
    let slow;
    let source = null;
    /** Since when it is followed at this address, and since when nothing is heard there, as its connection is lost, or as all of the page's is. */
    let opened = 0;
    let lost = 0;
    let stands = 0;
    /** When its state last changed: a number of before that isn't of now. */
    let turned = 0;
    let asks = 0;
    let wait = 0;

    const add = (to, ms) => {
        const last = spans.at(-1)?.to ?? 0;
        spans.push({ from: to - last < 2 * EACH ? last : to - EACH, to, ms });
    };
    /**
     * Now: the last number, for as long as the next can't have been told, or none while no tick is made. While it isn't heard,
     * the last there was, and when that was so.
     */
    const now = () => {
        const last = spans.at(-1);
        const from = stands || (lost && Date.now() - lost > 2 * EACH ? lost : 0);
        const since = from ? { from } : {};
        if (runs && RESTS[state]) return { ticks: 0, rests: RESTS[state], ...since };
        if (!runs || state === 'down' || state === 'starting') return { ticks: 0, ...since };
        if (!last || last.to < turned) return {};
        if (from) return { ticks: last.ms, from: stands || last.to };
        return Date.now() - last.to < 4 * EACH ? { ticks: last.ms } : {};
    };
    const shows = () => {
        if (!address || ['up', 'paused', 'frozen'].includes(state)) return true;
        if (!state) return Date.now() - began < HEARD;
        return !runs || (state !== 'none' && Date.now() - runs < TELLS_TICKS);
    };

    /** Whether what holds it back is another now, or by so much that what is said of it is no longer so: its numbers hold still until then. */
    const differs = (one, other) => !one !== !other || (!!one
        && (['cause', 'file', 'kind', 'world'].some((what) => one[what] !== other[what])
            || Math.abs(one.takes - other.takes) > one.takes / 4
            || ['x', 'z'].some((axis) => Math.abs((one[axis] ?? 0) - (other[axis] ?? 0)) > MOVED)));
    const tellSlow = (next) => {
        // What the page was drawn with may be some seconds old.
        if (slow === undefined ? next || root.querySelector('.lv-slow') : differs(slow, next)) window.Livewire.dispatch('livery-ticks');
        else if (slow) return;
        slow = next;
    };

    const ask = () => window.Livewire.dispatch('livery-ticks', { address: true });
    const heard = (said) => {
        wait = lost = 0;
        if (said.samples) {
            const before = spans;
            spans = [];
            said.samples.forEach(([ago, ms]) => add(Date.now() - ago * 1000, ms));
            const first = spans[0]?.from ?? Date.now();
            spans = [...before.filter((one) => one.to <= first), ...spans];
        }
        if (said.takes !== undefined) add(Date.now(), said.takes);
        of = said.of ?? of;
        if (said.state && said.state !== state) [state, turned] = [said.state, ['', 'none'].includes(state) ? 0 : Date.now()];
        if (said.samples || said.slow !== undefined) tellSlow(said.slow ?? null);
        // Its address runs out in some seconds: the panel has another, for whoever still may. One that ran out so soon would again.
        if (said.ends !== undefined && Date.now() - opened > 60000) ask();
        changed();
    };

    const open = (address) => {
        clearTimeout(asks);
        source?.close();
        opened = Date.now();
        source = new EventSource(address);
        source.onmessage = ({ data }) => heard(JSON.parse(data));
        // It comes back by itself, but where its address has run out meanwhile, as while the reader's computer slept.
        source.onerror = ({ target }) => {
            lost ||= Date.now();
            if (target.readyState !== EventSource.CLOSED) return;
            asks = setTimeout(ask, wait);
            wait = Math.min(60000, Math.max(EACH, 2 * wait));
        };
    };
    const deaf = window.Livewire.on('livery-follow', ({ address }) => {
        if (address) open(address);
        else asks = setTimeout(ask, 60000);
    });
    // Not heard by then, it isn't there.
    const unheard = setTimeout(changed, HEARD);
    if (address) open(address);

    return {
        of: () => of,
        shows,
        now,
        /** How the server is, as Wings has it. */
        power: (power) => {
            runs = power === 'running' ? runs || Date.now() : 0;
        },
        /** Nothing reaches the page since then, or again (0). */
        still: (since) => {
            stands = since;
        },
        /** At a moment: nothing where it isn't known. */
        at: (when) => {
            const one = spans.findLast(({ from }) => from < when);
            if (!spans.length || (one === spans.at(-1) && when > one.to)) return now();
            return one ? { ticks: when > one.to ? 0 : one.ms } : {};
        },
        /** The numbers of a stretch. */
        within: ([first, final]) => spans.filter(({ from, to }) => to > first && from < final).map(({ ms }) => ms),
        /** Its line until a time: from the middle of what each number is of to the next one's, and down where nothing ran in between. */
        points: (until) => {
            // One that has rested for longer than they are kept.
            if (!spans.length) return runs && RESTS[state] ? [[until - KEPT, 0], [until, 0]] : [];
            const drawn = [[spans[0].from, spans[0].ms]];
            spans.forEach(({ from, to, ms }, index) => {
                const before = spans[index - 1];
                if (before?.to < from) drawn.push([before.to, before.ms], [before.to, 0], [from, 0], [from, ms]);
                drawn.push([(from + to) / 2, ms]);
            });
            const last = spans.at(-1);
            const { ticks } = now();
            drawn.push([last.to, last.ms]);
            if (last.to < until && ticks !== undefined) drawn.push([last.to, ticks], [until, ticks]);
            return drawn;
        },
        /** The moments there are to point at, before a time. */
        times: (before) => (shows() ? spans.map(({ to }) => to).filter((to) => to < before) : []),
        forget: (oldest) => (spans = spans.filter(({ to }) => to > oldest)),
        leave: () => {
            source?.close();
            clearTimeout(asks);
            clearTimeout(unheard);
            deaf();
        },
    };
};

/** How far down a line is at a place across, by the points it is drawn through. */
const heightAt = (points, x) => {
    const next = points.findIndex((point) => point[0] >= x);
    if (next < 1) return (points[next] ?? points.at(-1))[1];
    const [[x0, y0], [x1, y1]] = points.slice(next - 1, next + 1);
    return x1 > x0 ? y0 + ((y1 - y0) * (x - x0)) / (x1 - x0) : y1;
};

const makeFigures = (root, log, about) => {
    const { uuid, cpuLimit, offline } = about;
    const tiles = root.querySelector('.lv-figures');
    // Nothing runs on a server that has ended, so it has none.
    if (!tiles) return { state: () => {}, still: () => {}, push: () => {}, leave: () => {} };
    const limits = { memory: Number(tiles.dataset.memory) || 0, disk: Number(tiles.dataset.disk) || 0 };
    // Each sample is kept for five minutes, in this tab, so a line carries on from page to page.
    const key = `livery.figures.${uuid}`;
    let history = [];
    let last = null;
    let stopped = offline;
    /** Since when nothing comes, or 0: what is shown is from then. */
    let stands = 0;
    /** The moment pointed at, as its sample's time, and the one last pressed, whose lines stay lit. */
    let moment = null;
    let kept = null;
    /** The stretch the figures are zoomed in on, by its times, so it holds still as new samples come; null for all five minutes. */
    let zoom = null;
    /** Where a drag began, and the stretch it is over: from there to where the pointer is, in either order. */
    let began = null;
    let chosen = null;
    try {
        history = JSON.parse(sessionStorage.getItem(key) ?? '[]').filter((one) => one.t > Date.now() - KEPT && one.t <= Date.now());
    } catch {}

    const NOTHING = { cpu: 0, memory: 0, in: 0, out: 0 };
    const tick = tiles.querySelector('[data-figure="ticks"]');
    const ticks = tick && makeTicks(root, tick, about, () => draw());
    const figures = [
        // What a tick has is halfway up, so what is over it is off the top once it is twice that.
        { name: 'ticks', top: () => 2 * ticks.of(), lines: ['ticks'], say: (one) => [one.rests ?? `${Math.round(one.ticks).toLocaleString('en-US')} of ${ticks.of()}\u00a0ms`] },
        { name: 'cpu', top: () => 100, lines: ['cpu'], say: (one) => [`${Math.round(one.cpu)}%`] },
        { name: 'memory', top: () => limits.memory || Math.max(...history.map((one) => one.memory), 1), lines: ['memory'], say: (one) => [ofLimit(one.memory, limits.memory)] },
        { name: 'network', top: () => Math.max(100000, ...history.flatMap((one) => [one.in, one.out])) * 1.1, lines: ['in', 'out'], say: (one) => [speed(one.in), speed(one.out)] },
    ].filter(({ name }) => name !== 'ticks' || tick).map((figure) => {
        const tile = tiles.querySelector(`[data-figure="${figure.name}"]`);
        const find = (what) => tile.querySelector(what);
        return {
            ...figure,
            tile,
            title: find('.lv-figure-title').firstChild.textContent.trim(),
            peak: find('.lv-figure-peak'),
            when: find('.lv-figure-when'),
            during: find('.lv-figure-during'),
            out: find('.lv-figure-zoomed'),
            values: [...tile.querySelectorAll('[data-value]')],
            line: find('.lv-figure-line'),
            at: find('.lv-figure-at'),
            band: find('.lv-figure-band'),
        };
    });

    const end = () => history.at(-1)?.t ?? Date.now();
    /** The times the figures are drawn between. */
    const range = () => zoom ?? [end() - KEPT, end()];
    const across = (when) => {
        const [first, final] = range();
        return (100 * (when - first)) / (final - first);
    };
    const within = ([first, final]) => history.filter((one) => one.t >= first && one.t <= final);
    /** The moments there are to point at: each sample's, and, before the first of those, the ones its machine has of its ticks. */
    const moments = () => [...(ticks?.times(history[0]?.t ?? Infinity) ?? []), ...history.map((one) => one.t)];
    const nearest = (times, when) => times.reduce((best, one) => (Math.abs(one - when) < Math.abs(best - when) ? one : best));
    const near = (when) => {
        const [first, final] = range();
        const all = moments();
        const seen = all.filter((one) => one >= first && one <= final);
        return nearest(seen.length ? seen : all, when);
    };
    /** All that is known of one of them. */
    const known = (when) => ({ ...history.find((one) => one.t === when), ...ticks?.at(when), t: when });
    const sorted = (stretch) => [Math.min(...stretch), Math.max(...stretch)];
    /** The stretch a tile tells of: the one dragged over, or the one zoomed in on while no moment in it is pointed at. */
    const told = () => (chosen ? sorted(chosen) : zoom && moment === null ? zoom : null);
    const words = (stretch) => stretch.map((when) => hms(new Date(when))).join(' to ');

    const draw = () => {
        const any = moments().length > 0;
        const then = moment === null || !any ? null : known(near(moment));
        const stretch = told();
        const now = { ...(stopped ? NOTHING : history.at(-1)), ...ticks?.now() };
        /** Across from a name, when what is under it was so, where that isn't now. */
        const from = (name) => (zoom || stretch ? 0 : name === 'ticks' ? now.from : stands);
        if (tick) tick.hidden = !ticks.shows();
        const lines = stretch && (chosen || kept === null) ? log.at(...stretch) : log.at(then ? then.t : kept);
        const written = !chosen && then !== null && lines.length > 0;
        log.light(lines);

        // What is drawn, with a sample past each side, over which the line goes on.
        const [first, final] = range();
        const start = Math.max(0, history.findIndex((one) => one.t >= first) - 1);
        const past = history.findIndex((one) => one.t > final);
        const seen = history.slice(start, past < 0 ? undefined : past + 1);
        const most = (name) => {
            const those = name === 'ticks' ? ticks.within(stretch) : within(stretch).map((one) => one[name]);
            return those.length ? Math.max(...those) : undefined;
        };
        const series = (name) => (name === 'ticks' ? ticks.points(end()) : seen.map((one) => [one.t, one[name]]));

        for (const figure of figures) {
            const { tile, title, peak, when, during, out, values, line, at, band } = figure;
            const top = figure.top();
            const drawn = figure.lines.map((name) => series(name).map(([when, value]) => [across(when), 40 - 40 * Math.min(1, value / top)]));
            const pairs = (points) => points.map((point) => point.map((one) => one.toFixed(2)).join()).join(' ');
            tile.querySelectorAll('polyline').forEach((path, index) => path.setAttribute('points', pairs(drawn[index])));
            if (drawn[0].length) tile.querySelector('polygon')?.setAttribute('points', pairs([[drawn[0][0][0], 40], ...drawn[0], [drawn[0].at(-1)[0], 40]]));

            // A value belongs to the time across from its name: a moment's, or the highest of a stretch, or now.
            const shown = stretch ? Object.fromEntries(figure.lines.map((name) => [name, most(name)])) : then ?? now;
            const there = (one) => figure.lines.every((name) => one[name] !== undefined);
            const said = there(shown) ? figure.say(shown) : figure.lines.map(() => '…');
            values.forEach((value, index) => (value.textContent = said[index]));
            // Red as its line is there: a tick that took longer than it has.
            tile.classList.toggle('lv-figure-over', figure.name === 'ticks' && Math.round(shown.ticks) > ticks.of());
            peak.hidden = !stretch;
            const since = then && !chosen ? then.t : from(figure.name);
            when.textContent = since ? hms(new Date(since)) : '';
            when.classList.toggle('lv-link', written);
            during.textContent = stretch ? words(stretch) : '';
            out.hidden = !zoom || chosen !== null;
            tile.classList.toggle('lv-figure-leads', written);
            tile.classList.toggle('lv-figure-chooses', chosen !== null);

            at.hidden = !then || !there(then) || chosen !== null;
            if (!at.hidden) {
                const [hair, ...squares] = at.children;
                hair.style.left = `${across(then.t)}%`;
                squares.forEach((square, index) => {
                    square.style.left = `${across(then.t)}%`;
                    square.style.top = `${2.5 * heightAt(drawn[index], across(then.t))}%`;
                });
            }
            band.hidden = !chosen;
            if (chosen) {
                const [left, right] = sorted(chosen).map(across);
                // Its right edge is where a moment's hairline would stand.
                Object.assign(band.style, { left: `${left}%`, width: `calc(${right - left}% + 1px)` });
            }

            const read = then?.t ?? end();
            line.setAttribute('aria-label', `${title}, ${zoom ? words(zoom) : 'the last five minutes'}`);
            line.setAttribute('aria-valuenow', Math.round(Math.min(100, Math.max(0, across(read)))));
            line.setAttribute('aria-valuetext', any ? `${stretch ? `Peak from ${words(stretch)}` : hms(new Date(read))}: ${said.length > 1 ? `In ${said[0]}, Out ${said[1]}` : said[0]}` : 'Nothing yet');
        }
    };

    const mark = (when) => {
        const next = when === null || !moments().length ? null : near(when);
        if (next === moment) return;
        moment = next;
        draw();
    };
    /** A moment pressed: its lines stay lit, and the log goes to them. Null lets go of it. */
    const keep = (when) => {
        const lines = log.at(when);
        kept = lines.length ? when : null;
        draw();
        log.goTo(lines);
    };
    const choose = (stretch) => {
        if (stretch?.join() === chosen?.join()) return;
        chosen = stretch;
        draw();
    };
    /** The stretch dragged over fills them all, and the log goes to its lines. */
    const zoomIn = () => {
        if (!chosen) return;
        zoom = sorted(chosen);
        chosen = kept = null;
        draw();
        log.goTo(log.at(...zoom));
    };
    /** All five minutes again, and the log at its foot if a press had taken it from there. */
    const zoomOut = () => {
        zoom = chosen = moment = null;
        history = history.filter((one) => one.t > end() - KEPT);
        if (log.away()) log.toFoot();
        keep(null);
    };
    /** From one time to another: a stretch once they are far enough apart to zoom in on, and until then a moment. */
    const drag = (first, when) => {
        const enough = Math.abs(when - first) >= LEAST;
        choose(enough ? [first, when] : null);
        mark(enough ? null : when);
        return enough;
    };

    for (const { tile, line, out } of figures) {
        /** Each finger or button down on the tile, and the time it went down on or has come to. */
        const held = new Map();
        /** Whether the press under way has become a drag, which is no press. */
        let dragged = false;
        const under = (event) => {
            const box = line.getBoundingClientRect();
            const share = Math.min(1, Math.max(0, (event.clientX - box.left) / box.width));
            const [first, final] = range();
            return moments().length ? near(first + share * (final - first)) : first;
        };
        const between = () => (dragged = drag(...held.values()) || dragged);
        const follow = (event) => {
            const when = under(event);
            if (held.has(event.pointerId)) held.set(event.pointerId, when);
            if (held.size === 2) between();
            else if (held.size && began !== null) dragged = drag(began, when) || dragged;
            else mark(when);
        };
        tile.addEventListener('pointermove', follow);
        // A mouse's or a pen's press may become a stretch. One finger follows the line, as it scrolls the page, and a second
        // one sets a stretch's other end.
        tile.addEventListener('pointerdown', (event) => {
            if (event.button > 0 || out.contains(event.target)) return;
            const when = under(event);
            if (!held.size) dragged = false;
            held.set(event.pointerId, when);
            tile.setPointerCapture(event.pointerId);
            began = event.pointerType === 'touch' ? null : when;
            if (held.size === 2) between();
            else mark(when);
        });
        tile.addEventListener('pointerup', (event) => {
            if (!held.delete(event.pointerId)) return;
            began = null;
            zoomIn();
        });
        // The browser took the pointer, to scroll the page.
        tile.addEventListener('pointercancel', (event) => {
            held.delete(event.pointerId);
            began = null;
            choose(null);
            mark(null);
        });
        // A finger's moment stays until it touches something else.
        tile.addEventListener('pointerleave', (event) => event.pointerType !== 'touch' && !held.size && mark(null));
        tile.addEventListener('click', (event) => {
            if (dragged || out.contains(event.target)) return;
            follow(event);
            keep(moment);
        });
        tile.addEventListener('selectstart', (event) => event.preventDefault());

        out.addEventListener('pointermove', (event) => {
            event.stopPropagation();
            mark(null);
        });
        out.addEventListener('click', () => {
            zoomOut();
            // The button it was on is gone.
            line.focus({ preventScroll: true });
        });

        line.addEventListener('focus', () => line.matches(':focus-visible') && mark(moment ?? range()[1]));
        line.addEventListener('blur', () => {
            mark(null);
            if (!held.size) choose(null);
        });
        line.addEventListener('keydown', (event) => {
            const [first, final] = range();
            const at = chosen ? chosen[1] : moment ?? final;
            const to = {
                ArrowLeft: at - 5000,
                ArrowDown: at - 5000,
                ArrowRight: at + 5000,
                ArrowUp: at + 5000,
                PageDown: at - 60000,
                PageUp: at + 60000,
                Home: first,
                End: final,
            }[event.key];
            if (to !== undefined) {
                if (!moments().length) return;
                // With Shift, a stretch from where it was first held, which Enter zooms in on.
                const when = near(Math.min(final, Math.max(first, to)));
                if (!event.shiftKey) began = null;
                else began ??= at;
                drag(event.shiftKey ? began : when, when);
            } else if (event.key === 'Shift') {
                if (!event.repeat && !chosen) began = null;
                return;
            } else if (event.key === 'Enter' || event.key === ' ') {
                began = null;
                if (chosen) zoomIn();
                else keep(at);
            } else if (event.key === 'Escape' && !chosen && !zoom) {
                mark(null);
                keep(null);
            } else return;
            event.preventDefault();
        });
    }

    const elsewhere = (event) => tiles.contains(event.target) || mark(null);
    // Escape lets go of a stretch being dragged over, then zooms out, wherever the focus is but in a field or an open menu.
    const escape = (event) => {
        if (event.key !== 'Escape' || event.defaultPrevented || (!chosen && !zoom)) return;
        if (event.target.closest?.('input, textarea, select, [contenteditable]') || document.querySelector('[aria-expanded="true"], .fi-modal-open')) return;
        began = null;
        if (chosen) choose(null);
        else zoomOut();
    };
    document.addEventListener('pointerdown', elsewhere);
    document.addEventListener('keydown', escape);

    const disk = tiles.querySelector('[data-figure="disk"]');
    const drawDisk = (used) => {
        const share = limits.disk ? Math.min(100, (used / limits.disk) * 100) : 0;
        disk.querySelector('[data-value]').textContent = ofLimit(used, limits.disk);
        const bar = disk.querySelector('.lv-figure-bar > span > span');
        bar.style.width = `${share}%`;
        bar.className = share >= 90 ? 'lv-figure-full' : share >= 70 ? 'lv-figure-soon' : '';
        // From where it turns red, what comes of that is said at the log's foot, until the server is stopped for it.
        const foot = root.querySelector('[data-almost-full]');
        if (!foot) return;
        foot.hidden = share < 90 || used > limits.disk;
        foot.querySelector('[data-in-use]').textContent = inUse(used, limits.disk);
    };
    drawDisk(Number(tiles.dataset.diskNow));

    // What the server writes, and where a press led, is lit as lines come and go.
    log.onlines = () => (moment !== null || kept !== null || zoom !== null) && draw();
    log.onleave = () => keep(null);
    draw();

    return {
        state: (state) => {
            stopped = state === 'offline';
            ticks?.power(state);
            draw();
        },
        /** Nothing comes since then, or it does again (0): what is there stays, with that time. */
        still: (since) => {
            stands = since;
            ticks?.still(since);
            disk.querySelector('.lv-figure-when').textContent = since ? hms(new Date(since)) : '';
            draw();
        },
        /** A sample as Wings sends it, every second or so. It counts traffic in bytes since the start: shown is what came since the last. */
        push: (frame, asked = false) => {
            let stats = null;
            try {
                stats = typeof frame === 'string' ? JSON.parse(frame) : frame;
            } catch {}
            if (!stats || typeof stats !== 'object') return;
            // Of one that is down it was only asked whether its machine is there: nothing runs, but its files may have changed.
            if (asked && stats.state === 'offline') {
                if (Number(stats.disk_bytes)) drawDisk(Number(stats.disk_bytes));
                return;
            }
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
            // Those zoomed in on stay while they are, though they pass five minutes.
            const oldest = Math.min(one.t - KEPT, zoom ? zoom[0] - LEAST : Infinity, chosen ? Math.min(...chosen) - LEAST : Infinity);
            history = history.filter((sample) => sample.t > oldest);
            ticks?.forget(oldest);
            last = one;
            try {
                sessionStorage.setItem(key, JSON.stringify(history));
            } catch {}
            if (typeof stats.state === 'string') {
                stopped = stats.state === 'offline';
                ticks?.power(stats.state);
            }
            if (Number(stats.disk_bytes)) drawDisk(Number(stats.disk_bytes));
            draw();
        },
        leave: () => {
            ticks?.leave();
            document.removeEventListener('pointerdown', elsewhere);
            document.removeEventListener('keydown', escape);
        },
    };
};

/* Commands ------------------------------------------------------------------------------------------------------------ */

/** `send(command, pressed, { went, lost })` says for itself, under what was pressed, that a command isn't sent. */
const makePrompt = (root, uuid, send) => {
    const input = root.querySelector('#send-command');
    if (!input) return;
    // Those sent are this browser's to go back through with the arrows, kept per server while the tab is open.
    const key = `livery.commands.${uuid}`;
    let commands = [];
    let at = -1;
    let typing = '';
    /** One waits for the connection. */
    let waits = false;
    try {
        commands = JSON.parse(sessionStorage.getItem(key) ?? '[]');
    } catch {}
    const before = root.querySelector('#command-before');
    before.hidden = !commands.length;
    const show = (words) => {
        input.value = words;
        requestAnimationFrame(() => input.setSelectionRange(words.length, words.length));
    };
    /** The one sent before this, as the up arrow brings it. */
    const back = () => {
        if (at === -1) typing = input.value;
        at = Math.min(at + 1, commands.length - 1);
        show(commands[at]);
    };
    const button = root.querySelector('#send-command-button');
    const go = () => {
        const written = input.value;
        // One typed with the slash a player types works too.
        const command = written.trim().replace(/^\//, '');
        if (!command || input.readOnly || waits) return;
        waits = true;
        send(command, button, {
            went: () => {
                waits = false;
                if (commands[0] !== command) {
                    commands = [command, ...commands].slice(0, 50);
                    try {
                        sessionStorage.setItem(key, JSON.stringify(commands));
                    } catch {}
                }
                before.hidden = !commands.length;
                // Written on while it waited, it stays.
                if (input.value !== written) return;
                at = -1;
                typing = '';
                input.value = '';
            },
            // It stays in the line, or is there again where it was sent and nothing came back, unless the next is by now.
            lost: () => {
                waits = false;
                if (!input.value) show(written);
            },
        });
    };
    // Neither takes a phone's keyboard away, which it would with the focus.
    for (const one of [button, before]) one.addEventListener('pointerdown', (event) => event.preventDefault());
    for (const one of [button, before]) one.addEventListener('mousedown', (event) => event.preventDefault());
    button.addEventListener('click', go);
    before.addEventListener('click', back);
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') go();
        else if (event.key === 'ArrowUp' && commands.length) back();
        else if (event.key === 'ArrowDown' && at > -1) {
            at--;
            show(at === -1 ? typing : commands[at]);
        } else return;
        event.preventDefault();
    });
};

/**
 * A player the whitelist turned away, offered in at the log's foot, as Minecraft turns it on for every new server, so
 * its owner is turned away on their first join. The name is read from the line that says so: letters, digits and "_"; only
 * such a name goes into a command. Minecraft up to 1.20.1 has the whole account there: GameProfile@18dd377a[id=…,name=PipSqueak,…].
 *
 * Someone on Bedrock Edition, who comes through Geyser, has no name in that line until they have been on: Geyser gave it as
 * they came (GEYSER), or it starts with ".", as Floodgate writes it. Minecraft can't look a gamertag up, so what lets them
 * in is Floodgate's own whitelist command.
 */
const makeOffer = (root, send, lines) => {
    const strip = root.querySelector('.lv-offer');
    if (!strip) return () => {};
    const letIn = strip.querySelector('[data-let]');
    let letsIn = '';
    const shows = (is) => () => (strip.hidden = !is);
    const answer = { went: shows(false), lost: shows(true) };
    letIn.addEventListener('click', () => send(letsIn, letIn, answer));
    strip.querySelector('[data-off]').addEventListener('click', ({ currentTarget }) => send('whitelist off', currentTarget, answer));
    strip.querySelector('[data-no]').addEventListener('click', answer.went);
    return (line) => {
        // "IP hidden", as a server that keeps addresses to itself has it, is nobody's name.
        const [, hidden, named = ''] = plain(line).match(/(?:^|\s)(IP )?(?:\S*GameProfile@\w+\[id=[^,]*,name=)?(\.?\w{1,32})(?:,.*\])?(?: \([^)]*\))? lost connection: you are not white-?listed/i) ?? [];
        const name = hidden ? '' : named;
        const gamertag = name ? name.match(/^\.(.+)/)?.[1].replaceAll('_', ' ') : lines().map((one) => plain(one).match(GEYSER)?.[1]).findLast(Boolean);
        const who = gamertag ?? name;
        letsIn = gamertag ? `fwhitelist add "${gamertag}"` : `whitelist add ${name}`;
        strip.querySelector('p').textContent = `The whitelist turned ${who || 'a player'} away.`;
        letIn.textContent = `Let ${who} in`;
        letIn.hidden = !who;
        strip.hidden = false;
    };
};

/* What Paper starts without ------------------------------------------------------------------------------------------- */

const listed = (names) => (names.length > 1 ? `${names.slice(0, -1).join(', ')} and ${names.at(-1)}` : names[0]);

/** A plugin's name, by its jar's: LuckPerms-Bukkit-5.4.141 is LuckPerms. */
const bareName = (jar) => {
    let [name, before] = [jar, ''];
    while (name && name !== before) {
        before = name;
        name = BESIDE.reduce((shorter, part) => shorter.replace(part, ''), name);
    }
    return name || before;
};

/** Which plugins a start was made without, and why, in a sentence: "GeeseHomes needs Java 25, so Paper started without it". */
const withoutWords = ({ minecraft, those }) => {
    const say = (some, one, more) => {
        const names = some.length > 3 ? `${some.length} of its plugins` : listed(some.map(({ name }) => name));
        return some.length > 0 && `${names} ${some.length === 1 ? one : more}`;
    };
    const old = those.filter(({ java }) => java);
    const java = Math.max(...old.map((one) => one.java));
    return `${[
        say(those.filter(({ later }) => later), `isn't made for Paper ${minecraft}`, `aren't made for Paper ${minecraft}`),
        say(old, `needs Java ${java}`, `need Java ${java}`),
        ...those.filter(({ needs }) => needs).map(({ name, needs }) => `${name} needs ${listed(needs)}`),
    ].filter(Boolean).join(', and ')}, so Paper started without ${those.length === 1 ? 'it' : 'them'}`;
};

/**
 * Hears of them line by line, and tells once the start is done. Of one that isn't all there, as the last lines a page opens
 * with may begin in the middle, some may be missing, so nothing is said.
 */
const makeWithout = (tell) => {
    let start = null;
    return (line, live) => {
        const minecraft = line.match(STARTS)?.[1];
        if (minecraft) start = { minecraft, jar: '', those: [] };
        if (!start) return;
        const { jar, those } = start;
        start.jar = line.match(LEAVES)?.[1] ?? '';
        if (jar) {
            const name = bareName(jar);
            const [lacks, all, its, one] = line.match(LACKS) ?? [];
            const java = Number(line.match(NEWER)?.[1] ?? 0) - 44;
            if (lacks) those.push({ name: its ?? name, needs: all?.split(', ') ?? [one] });
            else if (java > 0) those.push({ name, java });
            else if (LATER.test(line)) those.push({ name, later: true });
        }
        if (!STARTED.test(line)) return;
        if (those.length) tell(withoutWords(start), live);
        start = null;
    };
};

/* The connection ------------------------------------------------------------------------------------------------------- */

/**
 * The one to the server's machine. QuackPlane signs for it, so both have to be there for it, and so has the reader's own.
 *
 * It is opened for as long as the page is, however often it is lost: again after two seconds, and once the page has said that
 * nothing comes, every ten; and at once as the browser is back online, as the page is looked at again, as when a laptop is
 * opened, and as something is to be sent. Each try has ten seconds. One that is open may be dead all the same, as nothing
 * tells the browser that: where nothing has come for some seconds its machine is asked for the figures, which it has of a
 * server that is down as well, and one over which that isn't answered is opened anew. So is one whose key has run out, as
 * while QuackPlane wasn't there to sign the next: its machine sends nothing over it any more but that.
 *
 * Ten seconds without a word back, or at once where the browser knows that it is offline, `stands` is told why, as far as that
 * can be seen from here: 'offline'; 'none', as QuackPlane doesn't answer either; or 'machine', as that does; and since when.
 * And '' as soon as something comes. What was to be sent by then is lost, and so is what was sent and had no word back.
 * `look` is called where QuackPlane may know more: as the server is suspended, or for as long as its machine alone is silent.
 */
const makeConnection = (address, { signs, opens, hears, stands, look }) => {
    const left = new AbortController();
    const { signal } = left;
    let socket = null;
    /** Its machine has taken the key, so what comes is the server's. */
    let signed = false;
    /** When this try began; when something last came; and since when a word is waited for, or 0, and whether the figures were asked for. */
    let began = 0;
    let since = Date.now();
    let asked = 0;
    let asks = false;
    let why = '';
    let [looks, says, gives, retry] = [0, 0, 0, 0];
    /** What is to be sent once it is open, and what was sent since something last came. */
    const waiting = [];
    const unheard = [];

    const tell = (event, args = [null]) => socket?.readyState === WebSocket.OPEN && socket.send(JSON.stringify({ event, args }));
    const lose = (those) => those.splice(0).forEach(({ lost }) => lost?.(why === 'machine' ? "No answer from the server's machine yet. Try again." : saysOf()));

    const stand = (next) => {
        // It came meanwhile.
        if (!asked || signal.aborted) return;
        const before = why;
        why = navigator.onLine ? next : 'offline';
        if (why !== before) stands(why, since);
        lose(unheard);
        lose(waiting);
    };
    /** A word is to come. Whether QuackPlane is there is asked before it is said that none has: if that hasn't answered by then either, it isn't. */
    const waits = () => {
        if (asked) return;
        asked = Date.now();
        let there = false;
        looks = setTimeout(() => (there = isThere()), SILENT / 2);
        says = setTimeout(async () => stand((await Promise.race([there, false])) ? 'machine' : 'none'), SILENT);
    };
    const came = () => {
        since = Date.now();
        asked = 0;
        asks = false;
        unheard.length = 0;
        [looks, says].forEach((timer) => clearTimeout(timer));
        if (!why) return;
        why = '';
        stands('', since);
    };
    const probe = () => {
        asks = true;
        waits();
        tell('send stats');
    };

    const drop = () => {
        const old = socket;
        [socket, signed] = [null, false];
        old?.close();
        // What was sent over it since something last came has gone with it.
        lose(unheard);
    };
    const connect = () => {
        [gives, retry].forEach((timer) => clearTimeout(timer));
        drop();
        waits();
        began = Date.now();
        const mine = (socket = new WebSocket(address));
        const lost = ({ code } = {}) => {
            if (socket !== mine) return;
            clearTimeout(gives);
            drop();
            waits();
            if (code === SUSPENDED || why === 'machine') look();
            retry = setTimeout(connect, why ? Math.max(SOON, SILENT - (Date.now() - began)) : SOON);
            if (!why) return;
            // Said already, so nothing waits for the next try; and it may be for another reason by now.
            lose(waiting);
            isThere().then((there) => stand(there ? 'machine' : 'none'));
        };
        gives = setTimeout(lost, SILENT);
        mine.onclose = lost;
        mine.onopen = () => socket === mine && signs();
        mine.onmessage = ({ data }) => {
            if (socket !== mine) return;
            const { event, args } = JSON.parse(data);
            if (event === 'jwt error' || event === 'token expired') return signed && connect();
            if (event === 'token expiring') return signs();
            if (event === 'auth success') {
                const [again, before] = [signed, since];
                signed = true;
                clearTimeout(gives);
                came();
                // Said again each time its key is renewed.
                if (again) return;
                opens(before);
                waiting.splice(0).forEach(go);
                return;
            }
            if (!signed) return;
            const answers = asks;
            came();
            hears(event, args?.[0], answers);
        };
    };
    const go = (one) => {
        tell(one.event, one.args);
        unheard.push(one);
        waits();
        one.went?.();
    };

    const beat = setInterval(() => {
        if (!signed) return;
        // Not before it is said why, as what was sent is lost with it, in the same words.
        if (why && asked && Date.now() - asked >= SILENT) connect();
        else if (!asks && Date.now() - since >= QUIET) probe();
    }, SOON / 2);
    /** At once. What is still open may be long dead, so it has two seconds for a word. */
    const lookNow = () => {
        if (!signed || why) {
            if (Date.now() - began > SOON) connect();
        } else if (Date.now() - since >= QUIET) {
            probe();
            retry = setTimeout(() => asks && connect(), SOON);
        }
    };
    window.addEventListener('online', lookNow, { signal });
    document.addEventListener('visibilitychange', () => document.hidden || lookNow(), { signal });
    window.addEventListener('offline', () => {
        waits();
        stand('offline');
    }, { signal });

    return {
        connect,
        tell,
        /** Something that was pressed for: sent at once, or as soon as it is open, for ten seconds at most. `went` or `lost` is called, with what to say there. */
        send: (event, args, { went, lost } = {}) => {
            const one = { event, args, went, lost };
            if (signed && !why) return go(one);
            waiting.push(one);
            waits();
            if (!navigator.onLine) stand('offline');
            else if (why && Date.now() - began > SOON) connect();
        },
        leave: () => {
            left.abort();
            clearInterval(beat);
            [looks, says, gives, retry].forEach((timer) => clearTimeout(timer));
            [waiting, unheard].forEach((those) => (those.length = 0));
            drop();
        },
    };
};

/**
 * What the log says at its foot while nothing comes from the server's machine (server-console.blade.php), by why and since
 * when, and whether the server was up. Where nothing has come yet at all, it has no time.
 */
const standsStill = (why, since, up) => {
    const at = since && hms(new Date(since));
    if (why === 'offline') return at ? [`You're offline, so this log stops at ${at}.`, "That does nothing to the server. Its log goes on here by itself once you're back online."] : ["You're offline.", "The server's log comes here by itself once you're back online."];
    const who = why === 'none' ? 'QuackPlane' : "the server's machine";
    if (!at) return [`No answer from ${who} yet.`, 'What the server writes comes here by itself once there is an answer.'];
    const well = why === 'none' ? 'The server has a machine of its own, so it may well be up.' : 'The server may well be up still.';
    return [`No answer from ${who} since ${at}, so this log stops there.`, `${up ? `${well} Its log` : 'It'} goes on here by itself once there is an answer.`];
};

/* All of it ----------------------------------------------------------------------------------------------------------- */

window.LiveryConsole = ($wire, about) => {
    const root = $wire.$el.querySelector('.lv-console');
    const log = makeLog(root, makeClock(about.uuid, about.started, !!about.standing || !!about.last));
    const figures = makeFigures(root, log, { ...about, cpuLimit: () => Number($wire.$el.dataset.cpuLimit) });

    let gone = false;
    /** How the server is has been heard on this connection, so the next word of it is the next thing that happened. */
    let followed = false;
    /** A command stopped it, as its log says, in the game or not; it ends in order, as its log says too; it broke; it wants its EULA accepted; and QuackPlane kept it from starting. */
    let stopped = '';
    let ends = false;
    let broke = false;
    let unaccepted = false;
    let held = false;
    /** It went down by itself, which isn't said yet: when, whether for its memory, by which command, whether in order, whether for its EULA, and whether QuackPlane kept it from starting. */
    let fell = null;
    let fellAt = 0;
    let falling = 0;
    /** Whether a crash was said here before, or a stop for its EULA, and the states the last thing said tells of already. */
    let crashed = false;
    let refused = false;
    let said = [];
    /** What the log has of the last time it went down by itself, for why to go under it; and the last line from before a connection that was lost. */
    let fall = null;
    let before = null;
    const recovered = root.querySelector('.lv-recovered');
    /** When this connection's log was asked for: what comes a moment later is the server's as it writes. */
    let opened = Infinity;
    let counting = 0;
    let asking = 0;
    let asksAgain = 0;
    let known = null;
    /** The last line that says it is starting. */
    let starts = null;
    /** The last lines as they came, so those Wings sends again once a lost connection is back aren't drawn twice. */
    let recent = [];
    /** Those, as long as it sends them, with how many it has sent, the first of them that isn't here, and since when nothing came and whether the server was up then. */
    let again = null;
    let connection = null;

    /** Sends a command for what was pressed, which is out of use while that waits for the connection, and says under it where it isn't sent. */
    const send = (command, pressed, { went, lost }) => {
        const says = under(pressed);
        let over = false;
        const ends = (then, words = '') => {
            over = true;
            pressed.removeAttribute('aria-disabled');
            then?.();
            says(words);
        };
        log.toFoot();
        says();
        connection.send('send command', [command], { went: () => ends(went), lost: (words) => ends(lost, words) });
        if (!over) pressed.setAttribute('aria-disabled', 'true');
    };
    const offer = makeOffer(root, send, () => recent.slice(-GEYSER_BEFORE));
    // As the start is watched, it is said first that the server runs.
    const without = makeWithout((words, live) => (live ? setTimeout(() => gone || log.own(words), RUNS) : log.own(words, false, true)));
    makePrompt(root, about.uuid, send);

    /** Says that it went down by itself, once it is known what its machine does about that: "again", "stays", or nothing. */
    const sayFall = (then) => {
        clearTimeout(falling);
        if (!fell) return;
        const { at, memory, asked, ended, eula, kept } = fell;
        const all = Number(root.querySelector('.lv-figures')?.dataset.memory);
        const spent = !asked && memory && then === 'again';
        const what = asked ? `was stopped ${asked}` : spent ? `ran out of memory${all ? `, all ${bytes(all)} of it,` : ''}` : ended ? 'stopped by itself' : 'crashed';
        fell = null;
        said = then === 'again' ? ['starting'] : [];
        if (kept) {
            // Why is said already. Its machine takes it for a crash, and starts it once more, which ends the same way.
            if (then === 'again') log.own('Its machine starts it once more');
            return;
        }
        if (eula) {
            // Its machine starts it again once all the same.
            const next = then === 'again' ? ', and is started again' : about.starts ? '. Start accepts it' : '';
            log.own(`The server stopped${refused ? ' again' : ''}, as nobody has accepted the Minecraft EULA yet${next}`);
            refused = true;
            return;
        }
        const words = {
            again: `The server ${what} at ${at}, and is started again`,
            stays: asked ? `The server ${what} at ${at}, and stays down` : `${crashed ? 'It' : 'The server'} crashed again at ${at}, so it stays down`,
        }[then] || `The server ${asked ? what : 'crashed'} at ${at}`;
        fall = { line: log.own(words), whole: spent, not: recovered?.dataset.at, stays: then === 'stays' && !asked };
        crashed ||= !asked && !(ended && then === 'again');
    };
    const falls = (then, after) => {
        clearTimeout(falling);
        falling = setTimeout(() => sayFall(then), after);
    };

    /** What its machine says of a server that went down by itself, or that it stops: whether QuackPlane says it instead. */
    const ofMachine = (words) => {
        const [, memory] = words.match(/^Out of memory: (true|false)/) ?? [];
        if (memory) {
            fell ??= { at: hms(new Date()) };
            fell.memory = memory === 'true';
            // It would say in the same moment that it leaves it down.
            falls('again', LAST);
        } else if (/^Aborting automatic restart/.test(words)) {
            falls(/last crash/.test(words) ? 'stays' : '', LAST);
        } else if (/^Server is exceeding the assigned disk space limit/.test(words)) {
            const size = bytes(Number(root.querySelector('.lv-figures')?.dataset.disk)).split('\u00a0');
            log.own(`The server's storage is full, ${size[0]} of ${size.join(' ')}, so it was stopped at ${hms(new Date())}`);
            said = ['stopping', 'offline'];
        } else return /^-+ Detected server process in a crashed state|^Exit code: /.test(words);
        return true;
    };

    /** What was written while nothing came from its machine, and that no longer has: which lines, up to the first there is again, and where they are. */
    const misses = (to = null) => {
        const until = to && hms(new Date(Number(to.dataset.at)));
        again.whole = true;
        log.put(
            `The lines ${until ? `from ${again.since} to ${until}` : `after ${again.since}`} aren't here, as this page had no connection then${about.logs ? `: the folder ${about.logs}, on Files, has them` : ''}`,
            null,
            before,
        );
    };

    const came = (raw) => {
        const sends = again !== null && Date.now() < again.until;
        if (sends) again.sent += 1;
        if (sends && again.lines.get(raw) > 0) {
            again.lines.set(raw, again.lines.get(raw) - 1);
            again.whole = true;
            return;
        }
        recent.push(raw);
        if (recent.length > 400) recent = recent.slice(-300);
        const written = plain(raw).trimEnd();
        const [, words] = written.match(MACHINE) ?? [];
        if (words && ofMachine(words)) return;
        const live = Date.now() > opened + 3000;
        const [, ours] = written.match(OURS) ?? [];
        if (ours) {
            held ||= HOLDS.test(ours);
            log.own(lineOf(ours), false, !live);
            return;
        }
        const line = log.line(raw, live ? Date.now() : 0);
        // The first it sends isn't here yet, so there may be some before it, unless the log begins with that, as the server was down.
        if (sends && !again.whole && line.stamp) {
            again.first ??= line;
            if (again.up || again.sent >= SENT) misses(again.first);
        }
        without(written, live);
        const [told, by] = written.match(TOLD) ?? [];
        if (told) stopped = by && by !== 'Rcon' ? 'in the game' : 'by a command';
        ends ||= ENDS.test(written);
        broke ||= BREAKS.test(written);
        unaccepted ||= ASKS_EULA.test(written);
        // Someone came or went, so the server's head counts them again, once what it was told last is past its time.
        if (live && /: \S+ (joined|left) the game|Player (connected|disconnected): /.test(raw)) counting ||= setTimeout(() => {
            counting = 0;
            window.Livewire.dispatch('livery-players');
        }, COUNTED);
        // Its login is asked for, or given: the page asks the panel, which reads the log itself.
        if (about.login && known === 'starting' && ASKS.test(plain(raw))) asking ||= setTimeout(() => {
            const look = () => $wire.dispatch('console-status');
            asking = 0;
            look();
            clearTimeout(asksAgain);
            asksAgain = setTimeout(() => known === 'starting' && look(), WRITTEN[1]);
        }, WRITTEN[0]);
    };

    const heard = {
        'console output': came,
        'install output': came,
        'install completed': () => ['refresh-sidebar', 'refresh-topbar', 'console-status'].forEach((name) => $wire.dispatch(name)),
        'feature match': (data) => {
            const match = JSON.parse(data);
            if (match.key === 'whitelist') offer(match.line ?? '');
            else window.Livewire.dispatch('mount-feature', { data });
        },
        status: (state) => {
            // It runs after all, and its machine sends all of its log.
            if (about.last && known === null && state !== 'offline') {
                log.clear();
                [recent, again, about.last] = [[], null, null];
            }
            // It went down while nothing came, and its machine has the log of no server that is down.
            if (!followed && state === 'offline' && again?.up && known !== 'stopping') misses();
            // So all that comes from then on is new, as it is written, also what is as in the log before it.
            if (state === 'offline') [again, opened] = [null, 0];
            // Down with no stop before it, as every stop asked for here is said to be stopping first: it crashed, or
            // someone in the game stopped it.
            const alone = followed && state === 'offline' && ['starting', 'running'].includes(known);
            if (alone) {
                fellAt = Date.now();
                fell = { at: hms(new Date()), asked: stopped, ended: known === 'running' && ends && !broke, eula: unaccepted, kept: held };
                falls('', TELLS);
            } else if (fell) {
                sayFall(state === 'starting' ? 'again' : '');
            }
            // Told with every sign-in too: said when it has changed, as the server's head says how it is.
            if (known !== null && known !== state && !alone && !said.includes(state)) {
                const line = log.own({
                    starting: 'The server is starting',
                    running: 'The server is running',
                    stopping: 'The server is stopping',
                    offline: 'The server has stopped',
                }[state] ?? `The server is ${state}`);
                if (state === 'starting') starts = line;
            }
            if (!said.includes(state) || state === 'offline') said = [];
            known = state;
            followed = true;
            stopped = '';
            ends = broke = unaccepted = held = false;
            figures.state(state);
            if (!alone) {
                $wire.dispatch('console-status', { state });
                return;
            }
            // The panel is told of it beside this, so the page asks the panel once that has come, unless the server is on its
            // way up again by then, as its machine starts it once by itself; and once more, should it be late.
            for (const after of [1000, 5000]) {
                setTimeout(() => !gone && known === 'offline' && (after > 1000 || !said.includes('starting')) && $wire.dispatch('console-status', { state }), after);
            }
        },
        'transfer status': (status) => status === 'failure' && log.own('The move to another machine failed', true),
        'daemon error': (words) => log.own(plain(words), true),
        stats: figures.push,
    };

    const foot = root.querySelector('[data-still]');
    /** Whether anything has come yet at all. */
    let reached = false;
    /** The head asks how the server is, as QuackPlane has it: suspended, or out of its reach as well. */
    const look = () => window.Livewire.dispatch('livery-look');
    connection = about.standing ? null : makeConnection(about.socket, {
        // QuackPlane signs for each. What that was asked for before and hasn't come would hold this back.
        signs: () => {
            giveUp([$wire.__instance], QUIET);
            $wire.dispatchSelf('token-request');
        },
        opens: (since) => {
            before = log.last();
            again = recent.length ? {
                until: Date.now() + 3000,
                lines: recent.reduce((all, line) => all.set(line, (all.get(line) ?? 0) + 1), new Map()),
                sent: 0,
                whole: false,
                since: hms(new Date(since)),
                up: known !== null && known !== 'offline',
            } : null;
            opened = Date.now();
            followed = false;
            reached = true;
            connection.tell('send logs');
        },
        hears: (event, data, answers) => heard[event]?.(data, answers),
        stands: (why, since) => {
            const [says, then] = why ? standsStill(why, reached && since, known === null ? about.running : ['starting', 'running'].includes(known)) : ['', ''];
            const [first, second] = foot.querySelectorAll('p');
            first.textContent = says;
            second.firstElementChild.textContent = then;
            // Whose fault it is, unless it is the reader's own connection that is gone.
            second.querySelectorAll('[data-fault]').forEach((one) => (one.hidden = why === 'offline'));
            foot.hidden = !why;
            figures.still(why && reached ? since : 0);
            if (why === 'machine') look();
        },
        look,
    });
    let ready;
    if (about.began) {
        log.own(about.began, false, true);
        // That it is set up, or why it isn't, is on the part itself once the panel has heard so, and drawn it anew: said once
        // for each time it is.
        let last = '';
        const isReady = (_, watching) => {
            const words = $wire.$el.dataset.ready;
            if (!words || words === last) return;
            last = words;
            log.own(words, false, !watching);
        };
        isReady();
        ready = new MutationObserver(isReady);
        ready.observe($wire.$el, { attributes: true, attributeFilter: ['data-ready'] });
    }

    about.last?.forEach(came);
    // That it is back from a suspension, or from its last day, stands before what it does since.
    about.back.forEach((words) => log.own(words, false, true));

    // Why the server is down is on the part at the log's foot, once that is known: said once for each time it went down,
    // under the log, so not before that is there, nor before it is said that it did. Of the first of two crashes it isn't
    // said, as the server is on its way up again.
    let told = '';
    let telling = 0;
    const why = () => root.querySelector('.lv-mending')?.dataset ?? {};
    const tellWhy = (_, watching) => {
        const { of, cause } = why();
        if (!cause || told === of) return;
        told = of;
        const until = Date.now() + COMES;
        const say = () => {
            telling = 0;
            if (fell || (!about.last && Date.now() < opened + THERE) || (said.includes('starting') && Date.now() < until) || Date.now() < fellAt + PASSES_ON) telling = setTimeout(say, 250);
            else if (why().of === of) log.own(lineOf(cause), false, !watching);
        };
        say();
    };
    const watcher = new MutationObserver(tellWhy);
    watcher.observe(root.querySelector('.lv-prompt'), { childList: true, subtree: true, attributes: true, attributeFilter: ['data-cause'] });
    tellWhy();

    // Why a server that runs again had crashed is on a part at the log's foot, with when that was (recovered.blade.php). The
    // log has it where it happened: under what was said then, to whoever watched; else over all of it, as each start begins
    // it anew, or under what came before a connection that was lost, with that it had crashed first.
    const sayBack = () => {
        const { at, line, why, whole } = recovered.dataset;
        if (!at || at === fall?.not) return;
        if (fall && !fall.at) fall.at = at;
        if (fall?.at !== at) fall = { at, line: log.put(line, at, before) ?? log.put(line, at), whole: whole !== '' };
        if (!why || fall.whole) return;
        fall.whole = true;
        log.put(lineOf(why), at, fall.line);
    };
    const recalls = new MutationObserver(sayBack);
    if (recovered) {
        recalls.observe(recovered, { attributes: true, attributeFilter: ['data-at', 'data-line', 'data-why'] });
        sayBack();
    }

    // What stands at the log's foot goes once it is done with, and its button with it, as someone has logged in or pressed what
    // puts the server right: the log goes on, so it has the focus then, and is followed from such a press.
    root.querySelector('.lv-prompt').addEventListener('click', ({ target }) => target.closest('.lv-mend button') && log.toFoot());
    const unhook = window.Livewire.hook('morph.removing', ({ el }) => {
        if (el.matches?.('.lv-log-foot, .lv-mending, .lv-mend') && root.contains(el) && el.contains(document.activeElement)) root.querySelector('.lv-log').focus({ preventScroll: true });
    });

    if (about.standing) {
        const { log: lines, says } = about.standing;
        if (lines) lines.forEach((line) => log.line(line, 0));
        else log.own('The machine the server is on doesn\u2019t answer right now, so its last log isn\u2019t here', false, true);
        says.forEach((words) => log.own(words, false, true));
    } else connection.connect();

    $wire.on('sendAuthRequest', ({ token }) => connection?.tell('auth', [token]));
    // Only Pelican's own page asks for these two, and has no place to say that they weren't sent.
    $wire.on('sendServerCommand', ({ command }) => connection?.send('send command', [command]));
    const deaf = window.Livewire.on('setServerState', ({ state, uuid }) => uuid === about.uuid && connection?.send('set state', [state]));
    // What a press in the server's head did beside what was pressed, such as accepting Minecraft's EULA; or, once something that
    // held the server is over, what was done to it. That is known a moment after its start has begun, which it was done before.
    // Where it was done as the server crashed twice, that no longer stays down of it, and the line that says so ends in this.
    const mute = window.Livewire.on('livery-says', ({ words, over = false, fell: instead = null }) => {
        if (instead && fall?.stays) fall.line.textContent = fall.line.textContent.replace(/, so it stays down$/, `, and ${instead}`);
        const above = over && ['starting', 'running'].includes(known) ? starts?.previousElementSibling : null;
        if (!above || !log.put(words, starts.dataset.at, above)) log.own(words);
    });

    // Another page is put in this one's place without unloading it, so the connection ends with the console.
    document.addEventListener('livewire:navigating', () => {
        gone = true;
        clearTimeout(counting);
        clearTimeout(asking);
        clearTimeout(asksAgain);
        clearTimeout(telling);
        clearTimeout(falling);
        watcher.disconnect();
        recalls.disconnect();
        unhook();
        ready?.disconnect();
        deaf();
        mute();
        figures.leave();
        connection?.leave();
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
                // The older way takes the focus along, and so does Pelican's stand-in for the clipboard over plain HTTP (its app.js).
                words.parentElement.focus({ preventScroll: true });
                words.textContent = said;
                setTimeout(() => document.addEventListener('click', () => (words.textContent = 'Copy log'), { once: true }));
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
