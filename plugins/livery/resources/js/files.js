/*
 * Files (Pages/ServerFiles, files.blade.php): the folder that is open, the file open beside it, and every press on
 * either, as the drawing has them. The page is drawn once; each folder and file after the first is asked of the page's
 * methods, which answer with it or with why not, in words.
 *
 * The address follows what was opened last, so it can be kept, sent or loaded again, and Back goes back through it, the
 * phone's own too, as does the arrow at the start of a panel's head where one panel takes the other's place. An
 * open file stays open while the reader looks in other folders; going anywhere it would be lost with changes in it asks
 * first. What is dropped on the folder goes up to it while the reader goes on, here or on another screen (uploads.js).
 *
 * The list is as its reader opened it, until they press something: nothing in it moves by itself. A file on its way up has its
 * row from the start, and what is there of it once it is, in the same place. The open one keeps its own where somebody else has
 * deleted it, or given it another name, for as long as that is said (rows).
 *
 * A row whose file or folder takes a second to open says so in the place of its size. What isn't answered is said where it was
 * pressed, and may be pressed again (unanswered.js): for a row, in the panel beside the list, where it would open. It may be
 * done all the same, so the folder, or the open file, is looked at soon after.
 *
 * A file of YAML or JSON with a mistake in it says so over its text as it is opened, and as it is saved, before a start
 * meets it: on which line, which is marked, what is wrong there, and what that comes to (mistakes.js). From then on it is
 * looked for as the reader types, until there is none. A server that can't start for one leads here from its console, and
 * whoever comes by the menu has it over the folder, as they have that the files take all of its storage, or almost, with
 * what takes the most, and that there is room again once enough is deleted. One that comes by itself while the page is open
 * moves nothing: the server's head says it first (comes.js).
 *
 * The open file has more than one who may change it, so it is looked at now and then, and as it is saved, and what has come of
 * it since is said under its text and put into it, without anything moving under the reader's eyes (news.js). It takes its room
 * from the last of the lines in sight. Only for somebody who types below 1056px it is over the text, as a phone's keyboard
 * covers what is further down, and the line they type in is held (steady).
 */

import { byItself, itself } from './comes.js';
import { mistakeIn } from './mistakes.js';
import { bothRows, joined, marksOf, merge, newsWords, onlyRemarks, placer, typedOn, useOther, useWords } from './news.js';
import { cover } from './opened.js';
import { inOrder, placed, withThem } from './order.js';
import { bytes, clock, counted } from './says.js';
import { asksOf, download as fetchDown } from './sends.js';
import { saysOf } from './silent.js';
import { under } from './unanswered.js';
import { uploads, wayOf } from './uploads.js';

/** Below this an open file takes the folder's place. */
const wide = matchMedia('(min-width: 66rem)');
/** Rows drawn at first, as ServerFiles::ROWS. */
const ROWS = 500;
/** How long after a server crashed the panel has read why, in milliseconds. */
const READ = 2500;
/** The editor's lines, in pixels, and the room over them. */
const LINE = 20;
const ROOM = 12;
/** The bar along the top of the page, in pixels. */
const BAR = 48;
/** How long a folder asked for as its row was pointed at is good for, in milliseconds. */
const FRESH = 5000;
/** How often the open file is looked at, how soon again where something is writing to it, how long an answer to that may take before it is asked again, and how long after its reader last did anything it isn't looked at any more. */
const LOOKS = 10000;
const SOON = 2000;
const LONG = 30000;
const AWAY = 10 * 60000;
/** How long after some of what goes up has landed its folder is read with it, while there is more to come. */
const LANDS = 4000;
/** How long after the last key what has come of it goes into the text, so that no word is broken off, and how long after it was last scrolled. */
const PAUSE = 1500;
const STILL = 300;
/** How long after Save has said why not another press of it was meant for the one before. */
const TWICE = 1000;

const quiet = () => ({ text: '', wrong: false });
const done = (text) => ({ text, wrong: false });
const refused = (text) => ({ text, wrong: true });
const same = (one, other) => one.length === other.length && one.every((step, at) => step === other[at]);

/** What is said over the text of a file that is right again: that it is, or what that came to for the server, which goes on with it. */
const RIGHT = 'That is right now.';
const CAN = 'The server can start again.';
const STARTS = 'The server is starting.';
const RUNS = 'The server is running.';
const DOWN = 'The server is down again.';
/** Why something wasn't done, where that isn't said at what was pressed: in words already, or by the number of an answer, 0 where there was none. */
const wordsOf = (why, unsaved) => (typeof why === 'number' ? saysOf(why, unsaved) : why);

const isFolder = ({ kind }) => kind === 'folder';
/** What a row goes by: its name, a folder's with a slash at its end. */
const rowOf = (entry) => `${entry.name}${isFolder(entry) ? '/' : ''}`;
const escape = (text) => text.replace(/[&<>]/g, (mark) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' })[mark]);

/** "Today, 01:19" as a sentence has it: "today at 01:19"; "Saturday, 18:20", "on Saturday at 18:20". */
const inSentence = (when) => {
    const [day, time] = when.split(/, (?=\d\d:\d\d$)/);
    const said = /^(Today|Yesterday)$/.test(day) ? day.toLowerCase() : `on ${day}`;
    return time ? `${said} at ${time}` : said;
};

/** A log, which is read from its end, where what was written last is; and what has no keys, whatever colons are in it: a log, and a page of notes. */
const LOG = /\.log$/i;
const PLAIN = /\.(?:log|md)$/i;

/** A line of a config, colored: a comment, or a key, its = or :, and its value. */
const colored = (line) => {
    if (line.length > 2000) return escape(line);
    if (/^\s*(#|\/\/)/.test(line)) return `<span class="lv-c">${escape(line)}</span>`;
    const match = line.match(/^(\s*-?\s*)("[^"]*"|[^=:\s][^=:]*?)(\s*[=:])(\s?)(.*)$/);
    if (!match) return escape(line);
    const [, lead, key, mark, space, value] = match;
    return `${escape(lead)}<span class="lv-k">${escape(key)}</span><span class="lv-p">${escape(mark)}</span>${space}<span class="lv-v">${escape(value)}</span>`;
};

/** A text as a textarea has it, and how its lines end on the server. */
const taken = (text) => {
    const windows = (text.match(/\r\n/g) ?? []).length;
    return { text: text.replace(/\r\n?/g, '\n'), end: windows * 2 > (text.match(/\n/g) ?? []).length ? '\r\n' : '\n' };
};

/** What a line with a mistake begins with, where that is a tab, which can't be seen: the tab, marked. */
const tab = (line) => line.match(/^( *)(\t+)/)?.slice(1) ?? ['', ''];

/** What is in a dropped folder, however deep: its files, each with the folders it was in, and the folders with nothing in them. */
const walk = async (entry, path, files, directories) => {
    if (entry.isFile) {
        files.push({ file: await new Promise((resolve, reject) => entry.file(resolve, reject)), path });
        return;
    }
    const here = path ? `${path}/${entry.name}` : entry.name;
    const reader = entry.createReader();
    const inside = [];
    // The browser hands them over a hundred at a time.
    for (;;) {
        const some = await new Promise((resolve, reject) => reader.readEntries(resolve, reject));
        if (!some.length) break;
        inside.push(...some);
    }
    if (!inside.length) directories.push(here);
    await Promise.all(inside.map((one) => walk(one, here, files, directories)));
};

const files = () => {
    // What Alpine need not watch, as none of it is drawn by it.
    const quietly = { list: null, peeked: new Map(), places: new Map(), press: undefined, rows: {}, given: {}, hovering: 0, anew: 0, landing: 0, pending: null, leaving: false, starts: false, off: new AbortController(), depth: 0, of: null, lines: [], looked: null, asked: 0, lost: new Set() };
    // The open file, as it may be another by now: the text as it was before what was typed last, the look that is under way and
    // what it found, which waits until the reader pauses, and since when they have, and when they last did anything at all.
    // And what was saved, for as long as it isn't known whether it is.
    Object.assign(quietly, { tries: { texts: [], says: null }, last: '', glances: 0, glancing: 0, waits: null, waiting: 0, rests: 0, holds: false, composes: false, here: Date.now(), up: false, found: 0, steadies: 0, still: false, said: null });

    return {
        about: {},
        base: '',
        may: {},
        path: [],
        entries: [],
        shown: ROWS,
        /** Why the folder couldn't be read. */
        trouble: '',
        /** When the open folder was last changed, where the folder it is in has said so. */
        changed: [],
        open: null,
        draft: '',
        savedAt: '',
        asking: null,
        creating: null,
        newName: '',
        nameFault: '',
        renaming: false,
        renamed: '',
        renameFault: '',
        dragging: false,
        /** What the strip says of files on their way up (uploads.js), in place of what it says until then, and what the rows of a folder do (of), by what each goes by. */
        ups: {},
        coming: { of: '', rows: {} },
        /** The answer to a press in the panel on the right, and what came of a file that has closed since. */
        here: quiet(),
        /** Whether there is room for one panel alone. */
        narrow: !wide.matches,
        /** What of the files keeps the server from starting: one with a mistake in it (path, line, why), or that they take all of its storage (full). */
        amiss: null,
        /** Whether the open file has a mistake in it as it was opened or saved: from then on it is looked for as the file is typed in. */
        faulty: false,
        /** How near its storage is to full (ServerFiles::storage). */
        storage: { room: '', said: '', free: null, whole: null, down: false, starts: false },
        /** What takes the most of it, in words, or null while that is asked for, and how much each large folder does, by the way to it. */
        most: null,
        sizes: {},
        /** What came of putting either right here: said over the text, and over the folder. */
        mended: '',
        roomy: '',
        /** What has come of the open file since it was opened, until it is saved or left (news.js), which of the lines the other changed the button leads to next, and whether it is said over the text, as it came while its reader typed where the page scrolls. */
        news: null,
        went: 0,
        onTop: false,
        /** What each side is waiting for: whether its buttons are out of use, and once that takes a while, what it says, or the row that does (its way from the top). */
        left: { turn: 0, busy: false, says: '', row: '' },
        right: { turn: 0, busy: false, says: '', row: '' },

        init() {
            const about = JSON.parse(this.$root.querySelector('[data-files]').textContent);
            Object.assign(this, { about, base: about.base, may: about.may, amiss: about.amiss, storage: about.storage });
            Object.assign(this, { most: about.most?.says ?? null, sizes: about.most?.sizes ?? {} });
            if (about.storage.room && !about.most) this.weigh();
            this.path = about.first.path;
            this.entries = about.first.entries ?? [];
            this.trouble = about.first.trouble ?? '';
            if (about.first.missing) this.closed(refused(about.first.missing));
            if (about.first.open) this.put(about.first.open);
            this.$root.querySelectorAll('[data-first-draw]').forEach((one) => one.remove());
            // Kept, as $refs is looked for from what was pressed, which may be a row that is gone by then.
            quietly.list = this.$refs.list;

            const signal = quietly.off.signal;
            const on = (target, name, act, options = {}) => target.addEventListener(name, act, { signal, ...options });

            // Ahead of Livewire's own, which would put back the page as it was first drawn.
            on(window, 'popstate', (event) => {
                // One made by a script asks for the page itself, anew (fresh.blade.php).
                if (!event.isTrusted || (location.pathname !== this.base && !location.pathname.startsWith(`${this.base}/`))) return;
                event.stopImmediatePropagation();
                this.arrive();
            }, { capture: true });
            on(window, 'beforeunload', (event) => {
                if (this.dirty() && !quietly.leaving) asksOf(event);
            });
            on(document, 'livewire:navigate', (event) => {
                if (!this.dirty() || quietly.leaving) return;
                event.preventDefault();
                const { url } = event.detail;
                this.leave(() => {
                    quietly.leaving = true;
                    window.Livewire.navigate(url.href ?? url);
                });
            });
            on(window, 'livery-files-again', () => this.again());
            on(window, 'livery-uploaded', ({ detail }) => detail.server === about.server && this.uploaded(detail));
            on(wide, 'change', () => {
                this.narrow = !wide.matches;
                cover(this.narrow && !!this.open);
            });
            on(this.$root, 'click', () => this.past(), { capture: true });
            for (const name of ['click', 'input', 'keydown']) on(document, name, ({ key }) => (name !== 'keydown' || key === 'Escape') && this.elsewhere(), { capture: true });

            // Files are taken wherever on the page they are dropped: let go of a little beside the strip, the browser would
            // open them in the page's place.
            const carries = (event) => [...(event.dataTransfer?.types ?? [])].includes('Files');
            on(window, 'dragenter', (event) => carries(event) && (this.dragging = ++quietly.depth > 0));
            on(window, 'dragleave', (event) => carries(event) && (this.dragging = --quietly.depth > 0));
            on(window, 'dragover', (event) => carries(event) && event.preventDefault());
            on(window, 'drop', (event) => carries(event) && this.dropped(event));

            this.$watch('draft', () => this.$nextTick(() => this.paint()));
            this.$watch('amiss', () => this.$nextTick(() => this.paint()));
            const sized = new ResizeObserver(() => this.paint());
            sized.observe(this.$refs.editor);
            signal.addEventListener('abort', () => sized.disconnect());

            const looks = setInterval(() => this.glance(), LOOKS);
            signal.addEventListener('abort', () => clearInterval(looks));
            on(document, 'visibilitychange', () => this.glance());
            on(window, 'focus', () => this.glance());
            for (const name of ['pointermove', 'pointerdown', 'keydown', 'wheel']) on(window, name, () => this.present(), { capture: true, passive: true });
            on(this.$refs.text, 'pointerdown', () => (quietly.holds = true));
            for (const name of ['pointerup', 'pointercancel', 'blur']) on(window, name, () => (quietly.holds = false), { capture: true });
            on(this.$refs.text, 'compositionstart', () => (quietly.composes = true));
            on(this.$refs.text, 'compositionend', () => (quietly.composes = false));

            // Watched, as one effect that sets what another reads is missed where the other has had its turn by then.
            this.$watch(() => uploads().said(about.server), (said) => (this.ups = said));
            this.$watch(() => this.rising(), (up) => this.rise(up));
            this.$watch(() => `${uploads().landed(about.server, this.where())} ${this.where()}`, () => this.lands());
            uploads().link();
            uploads().see(about.server);
            // Those the page came with have their own rows from the first frame.
            const there = new Map(this.entries.map((entry) => [rowOf(entry), entry]));
            uploads().read(about.server, this.where(), ({ size }, row) => there.has(row) && (isFolder(there.get(row)) || there.get(row).size === bytes(size)));
            this.ups = uploads().said(about.server);
            this.rise(this.rising());
            this.lands();

            // A page brought back with Back is drawn as it first was, at the address it was left at.
            const { path, file } = this.address();
            const opened = about.first.open?.name ?? null;
            if (!about.first.missing && (!same(path, this.path) || file !== opened)) this.arrive();
        },

        destroy() {
            quietly.off.abort();
            clearTimeout(quietly.landing);
            uploads().leaveMany();
            document.documentElement.removeAttribute('data-opened');
        },

        /**
         * Asks the page for something, for one side of the screen. Its buttons are out of use until the answer. After a second
         * it says what it is doing: a row in the place of its size, anything else in its side's head. After ten, or at once
         * where none can come, it says where it was pressed that there is no answer (from), and may be pressed again. What may
         * take longer than that says what it is doing until it is done (long). What the page asks for by itself says nothing, has
         * every button in use, and is let go as one of them is pressed.
         */
        async ask(side, doing, call, { long = false, from = {} } = {}) {
            const lane = this[side];
            const turn = ++lane.turn;
            const mine = () => lane.turn === turn;
            const over = (why = '') => {
                Object.assign(lane, { busy: false, says: '', row: '' });
                from.says?.(why, this.dirty());
            };
            Object.assign(lane, { busy: !!from.says, says: '', row: '' });
            quietly.rows[side] = from.row;
            // What was found of the open file is found again after, if it is still open and still so.
            if (side === 'right') quietly.waits = null;
            const timers = from.says ? [setTimeout(() => mine() && Object.assign(lane, from.row ? { row: from.row } : { says: doing }), 1000)] : [];
            const giveUp = () => {
                if (!mine()) return;
                over(0);
                // It may still come, until its reader does something else.
                if (from.says) quietly.given[side] = turn;
            };
            if (!long) timers.push(setTimeout(giveUp, 10000));
            let told;
            let why = '';
            try {
                told = await call();
            } catch (error) {
                told = { unanswered: true };
                why = error?.status ?? 0;
            }
            timers.forEach(clearTimeout);
            if (mine()) {
                over(why);
                if (told.unanswered) quietly.given[side] = turn;
            }
            return { ...told, late: !mine() };
        },

        /**
         * The same for what changes a folder (dir). Where no answer comes it may be done all the same, so the folder is looked
         * at until that is answered, at once when the page is there again. Once it shows that it is done, all goes on as if this
         * had been, unless its reader has done something else by then: that is asked once, for the list.
         */
        async change(side, doing, call, dir, isDone, options) {
            const told = await this.ask(side, doing, call, options);
            if (!told.unanswered) return told;
            const { turn } = this[side];
            const waits = () => !told.late && this[side].turn === turn;
            const isIt = ({ entries }) => !!entries && waits() && isDone(entries.map((one) => one.name));
            // The open file isn't looked at meanwhile, or this would be found as done on another page.
            const mine = { looks: null };
            quietly.lost.add(mine);
            quietly.glances += 1;
            let found;
            let next = SOON;
            do {
                await new Promise((looks) => {
                    mine.looks = looks;
                    setTimeout(looks, next);
                });
                if (quietly.off.signal.aborted) return told;
                found = await this.$wire.look(this.where(dir)).catch(() => ({}));
                next = LOOKS;
            } while (!found.entries && !found.gone && waits());
            const came = isIt(found) && (await this.$wire.changed().catch(() => ({})));
            quietly.lost.delete(mine);
            if (!came || !waits()) {
                this.take(found.entries, dir);
                return told;
            }
            options.from?.says('');
            return { ...came, entries: found.entries, late: false };
        },

        /** The reader does something else: what was said of a press goes with that, and so does the press. */
        elsewhere() {
            for (const side of ['left', 'right']) {
                if (quietly.given[side] === this[side].turn) this[side].turn += 1;
            }
        },

        /** What is being pressed, if anything is: a row by its name, and what says something of it where it is (unanswered.js). */
        pressed(row = '') {
            const says = under();
            return says ? { says, row: row && `${this.where()}${row}` } : undefined;
        },

        /** Whether this row says that it is being opened. */
        isOpening(name) {
            return [this.left.row, this.right.row].includes(`${this.where()}${name}`);
        },

        /** What it says of that to whoever hears the page, as nothing inside a button is heard as it changes. */
        opening() {
            const name = (this.left.row || this.right.row).split('/').at(-1);
            return name && `Opening ${name === '..' ? 'the folder it is in' : name}`;
        },

        /* The folder --------------------------------------------------------------------------------------------------- */

        where(path = this.path) {
            return `/${path.map((step) => `${step}/`).join('')}`;
        },

        count() {
            if (this.left.says) return this.left.says;
            // Below 1056px, at the top, the panel on the right isn't there to say it.
            if (this.narrow && !this.open && !this.path.length && this.right.says) return this.right.says;
            if (this.headed()) return this.here.text;
            return this.trouble && !this.entries.length ? '' : counted(this.entries.length, 'item');
        },

        /** Whether what came of a file is said in the head: below 1056px, for whoever has no strip to say it in. */
        headed() {
            return !this.about.unzips && !!this.told();
        },

        /**
         * The rows of the list: what the folder has, and what is on its way up to it or didn't arrive there, each where its name puts
         * it. And the open file, which keeps its row and its place while it is said of it that somebody else has deleted it (gone),
         * and under another name (as, the one it had).
         */
        rows() {
            const { entries, news } = this;
            const open = this.open && same(this.open.dir, this.path) ? this.open : null;
            const gone = !!open && !!news?.gone;
            const coming = this.coming.of === this.where() ? Object.keys(this.coming.rows) : [];
            if (!coming.length && !gone && !open?.as) return entries;
            const has = new Set(entries.map(rowOf));
            const there = new Set([...has, ...coming]);
            const more = coming.filter((row) => !has.has(row)).map((row) => ({ name: row.replace(/\/$/, ''), kind: row.endsWith('/') ? 'folder' : 'text', size: '', modified: '', coming: true }));
            const as = open?.as && !there.has(open.as) ? open.as : undefined;
            if (gone && !there.has(open.name)) more.push({ name: open.name, kind: open.kind, size: open.size, modified: open.modified, gone, as });
            const own = as && entries.find((entry) => rowOf(entry) === open.name);
            if (own) more.push({ ...own, as });
            return withThem(own ? entries.filter((entry) => entry !== own) : entries, more);
        },

        /** What a row goes by as the list is drawn again. The open file's is the same one under another name. */
        keyOf(entry) {
            return entry.as ?? rowOf(entry);
        },

        isOpen(entry) {
            return !!this.open && this.open.name === entry.name && !isFolder(entry) && same(this.open.dir, this.path);
        },

        title() {
            return this.open ? this.open.name : this.path.length ? `${this.path.at(-1)}/` : 'Server files';
        },

        /** What is being done, without the name of what that is done to where it stands beside these words already. */
        doing() {
            return this.right.says.replace(` ${this.title()}`, '');
        },

        /** Asks for a folder a moment after its row is pointed at, so it is often there when pressed. */
        near(entry) {
            clearTimeout(quietly.hovering);
            if (isFolder(entry) && !entry.coming) quietly.hovering = setTimeout(() => this.peek(this.where([...this.path, entry.name])), 80);
        },

        far() {
            clearTimeout(quietly.hovering);
        },

        peek(where) {
            const kept = quietly.peeked.get(where);
            if (kept && Date.now() - kept.at < FRESH) return kept.found;
            const found = this.$wire.look(where);
            found.catch(() => quietly.peeked.delete(where));
            quietly.peeked.set(where, { at: Date.now(), found });
            return found;
        },

        /** Whether it is open now. What is said of it where nothing was pressed, as with the browser's own Back, stands over the list. */
        async goTo(path, { push = true, changed = [], instead = false, from: press = { says: (why = '', unsaved = false) => (this.trouble = wordsOf(why, unsaved)) } } = {}) {
            this.creating = null;
            const from = this.path;
            const found = await this.ask('left', `Opening ${this.where(path)}`, () => this.peek(this.where(path)), { from: press });
            const { at = 0 } = quietly.peeked.get(this.where(path)) ?? {};
            quietly.peeked.clear();
            if (found.late || found.unanswered) return false;
            if (!found.entries) {
                press.says(found.trouble);
                return false;
            }
            this.bringIn(path, from);
            Object.assign(this, { path, changed, entries: found.entries, trouble: '', here: quiet() });
            this.isRead(at);
            if (!this.open) Object.assign(this, { renaming: false, asking: null });
            if (push) this.remember(false, instead);
            if (path.length < from.length && same(path, from.slice(0, path.length))) this.onRow(from[path.length], true);
            return true;
        },

        /**
         * Another folder is read from its first row, and one the reader comes back to stands where they left it, with as many
         * rows, or has the one they come from in sight. A list scrolls by itself beside the other panel, and with the page
         * below 1056px.
         */
        bringIn(path, from) {
            const { list, places } = quietly;
            places.set(this.where(from), { top: this.narrow ? window.scrollY : list.scrollTop, shown: this.shown });
            const back = path.length < from.length && same(path, from.slice(0, path.length));
            const { top, shown = ROWS } = (back && places.get(this.where(path))) || {};
            this.shown = shown;
            this.$nextTick(() =>
                requestAnimationFrame(() => {
                    const head = list.closest('section');
                    if (!this.narrow) list.scrollTop = top ?? 0;
                    else if (top !== undefined) window.scrollTo({ top, behavior: 'instant' });
                    else if (head.getBoundingClientRect().top < BAR) head.scrollIntoView({ block: 'start', behavior: 'instant' });
                    if (back && top === undefined) list.querySelectorAll('.lv-opens')[this.rowAt(from[path.length], true)]?.scrollIntoView({ block: 'nearest', behavior: 'instant' });
                }),
            );
        },

        /** Up from a folder, or out of a file, the focus is on the row of the one the reader comes from, if that is still there. */
        onRow(name, folder = false) {
            const at = this.rowAt(name, folder);
            this.shown = Math.max(this.shown, at + 1);
            if (at < 0) this.onNext(name, folder);
            else window.Livery.giveNth(quietly.list, '.lv-opens', at);
        },

        rowAt(name, folder) {
            return this.rows().findIndex((entry) => entry.name === name && isFolder(entry) === folder);
        },

        /** Where the row it was on has gone, it is on the one that has its place now, or on the last. */
        onNext(name, folder = false) {
            const rows = this.rows();
            const here = placed({ name, kind: folder ? 'folder' : 'text' });
            const next = rows.findIndex((entry) => inOrder(placed(entry), here) > 0);
            window.Livery.giveNth(quietly.list, '.lv-opens', next < 0 ? rows.length - 1 : next);
        },

        choose(entry) {
            if (entry.coming || entry.gone) return;
            const from = this.pressed(entry.name);
            // Pressed again, it is on its way already.
            if (this.isAsked(from)) return;
            if (entry.kind === 'folder') return this.goTo([...this.path, entry.name], { changed: [...this.changed, entry.modified], from });
            if (!this.isOpen(entry)) this.leave(() => this.show(entry, { from }));
        },

        up() {
            const from = this.pressed('..');
            if (!this.isAsked(from)) this.goTo(this.path.slice(0, -1), { changed: this.changed.slice(0, -1), from });
        },

        /** Whether what is being pressed is a row that is being opened as it is. */
        isAsked({ row } = {}) {
            return ['left', 'right'].some((side) => this[side].busy && !!row && quietly.rows[side] === row);
        },

        /** The folder as it is now, and the open file, a log only without changes: after Try again, and for a copy of the page. */
        async again() {
            const from = this.pressed();
            const later = () => (quietly.anew = setTimeout(() => quietly.off.signal.aborted || this.again(), LOOKS));
            this.glance(true);
            // A folder on its way is as it is now already.
            if (this.left.busy) return;
            // Try again is for the one the address leads to, where Back led there and it wasn't answered.
            if (from && !same(this.address().path, this.path)) return this.arrive(from);
            clearTimeout(quietly.anew);
            // What had no answer is looked for first, now that there may be one.
            if (!from && quietly.lost.size) {
                quietly.lost.forEach(({ looks }) => looks());
                later();
                return;
            }
            quietly.peeked.clear();
            const path = this.path;
            const at = Date.now();
            const found = await this.ask('left', `Opening ${this.where()}`, () => this.$wire.look(this.where()), { from });
            if (found.late || !same(path, this.path)) return;
            if (found.unanswered) {
                // The page asks again for what it asked for by itself.
                if (!from) later();
                return;
            }
            if (found.entries) {
                this.entries = found.entries;
                this.isRead(at);
            }
            this.trouble = found.trouble ?? '';
            if (found.gone && path.length) await this.goTo([], { push: true });
            if (this.isText() && !this.shared() && !this.dirty() && !this.right.busy) await this.reread();
        },

        /** What came back from a change in a folder, if that folder is still the one open. */
        take(entries, path) {
            quietly.peeked.clear();
            if (entries && same(path, this.path)) Object.assign(this, { entries, trouble: '' });
        },

        /** The same for these rows alone, by what they go by, where the change came by itself. What else is another in the folder by now, by somebody else, its reader sees as they open it again. */
        renew(entries, rows) {
            quietly.peeked.clear();
            const names = new Set(rows);
            const those = (entry) => names.has(rowOf(entry));
            this.entries = withThem(this.entries.filter((entry) => !those(entry)), entries.filter(those));
        },

        create(kind) {
            // Its field has the focus as it opens (x-question), and still when the other of the two is made instead.
            if (this.creating) this.$refs.newName.focus();
            Object.assign(this, { creating: kind, newName: '', nameFault: '' });
            this.$refs.list.scrollTop = 0;
        },

        stopCreating() {
            Object.assign(this, { creating: null, nameFault: '' });
        },

        async make() {
            const folder = this.creating === 'folder';
            const typed = this.newName;
            const name = typed.trim().replace(/\/$/, '');
            const path = [...this.path];
            const from = this.pressed();
            const had = this.entries.some((one) => one.name === name);
            const made = await this.change('left', `Making ${name}`, () => this.$wire.add(this.where(path), name, folder), path, (names) => !had && names.includes(name), { from });
            // Its reader may be at another name by then.
            const asks = this.creating && this.newName === typed;
            if (made.unanswered) return;
            if (!made.entries) {
                if (asks) this.nameFault = made.fault ?? made.trouble;
                return;
            }
            this.take(made.entries, path);
            this.settle(made);
            if (asks) this.creating = null;
            const entry = made.entries.find((one) => one.name === name);
            if (!folder && !made.late && entry && this.may.read && same(path, this.path)) this.leave(() => this.show(entry, { from }));
        },

        /* The file ----------------------------------------------------------------------------------------------------- */

        isText() {
            return this.open?.text !== undefined;
        },

        full(name = this.open?.name, dir = this.open?.dir) {
            return `${this.where(dir)}${name}`;
        },

        /** What is said of it where nothing was pressed, as with the browser's own Forward, is said as of one that has closed. */
        async show(entry, { push = true, dir = [...this.path], from = { says: (why = '', unsaved = false) => why !== '' && this.closed(refused(wordsOf(why, unsaved))) } } = {}) {
            this.here = quiet();
            let file = { ...entry, dir };
            if (entry.kind === 'text') {
                const read = await this.ask('right', `Opening ${entry.name}`, () => this.$wire.read(this.full(entry.name, dir)), { from });
                if (read.late || read.unanswered) return;
                if (read.gone) {
                    this.closed(refused(read.trouble));
                    await this.again();
                    if (document.activeElement?.matches('body, .lv-opens') && !this.entries.some((one) => one.name === entry.name)) this.onNext(entry.name);
                    return;
                }
                if (read.trouble) {
                    from.says(read.trouble);
                    return;
                }
                // Its reader went back to the open one meanwhile, and typed in it: that stays.
                if (this.dirty()) return;
                file = { ...file, ...(read.kind ? { kind: read.kind } : { text: read.text, comes: read.comes, mark: read.mark }) };
            }
            this.put(file);
            if (push) this.remember(true);
        },

        /** Puts a file in the panel. Its lines end as the server has them when it is saved, as a textarea ends them its own way. */
        put(file) {
            if (!wide.matches) cover(true);
            const dir = file.dir ?? this.path;
            const { modified = '' } = (same(dir, this.path) && this.entries.find((one) => one.name === file.name)) || {};
            this.open = { name: file.name, kind: file.kind, size: file.size, modified, into: file.into, dir };
            if (file.text !== undefined) Object.assign(this.open, taken(file.text), { comes: file.comes, mark: file.mark ?? '' });
            Object.assign(this, { draft: this.open.text ?? '', savedAt: '', mended: '', renaming: false, renameFault: '', asking: null, here: quiet(), news: null, went: 0 });
            Object.assign(quietly, { last: this.draft, waits: null, up: false, tries: { texts: [], says: null } });
            this.$refs.editor.style.removeProperty('--lv-room');
            this.faulty = this.hasMistake();
            this.$nextTick(() => {
                Object.assign(this.$refs.text, { scrollTop: LOG.test(file.name) ? this.$refs.text.scrollHeight : this.above(), scrollLeft: 0 });
                this.paint();
            });
        },

        /** Opens a file by its way from the top, in the folder it is in. */
        openAt(way) {
            const path = way.split('/');
            const name = path.pop();
            const from = this.pressed();
            this.leave(async () => {
                if (!same(path, this.path) && !(await this.goTo(path, { from }))) return;
                const entry = this.entries.find((one) => one.name === name);
                if (entry) await this.show(entry, { from });
                else this.closed(refused(`${way} is not there any more.`));
            });
        },

        async reread() {
            const { name, dir } = this.open;
            const read = await this.ask('right', `Opening ${name}`, () => this.$wire.read(this.full()));
            if (read.late || read.text === undefined || this.dirty() || this.open?.name !== name || !same(this.open.dir, dir)) return;
            const { text } = taken(read.text);
            if (text !== this.open.text) Object.assign(this, { draft: text, open: { ...this.open, text } });
            this.faulty = this.hasMistake();
        },

        dirty() {
            return this.isText() && this.draft !== this.open.text;
        },

        /** Whether there is something to save: what was typed, or a file that somebody else has deleted. */
        savable() {
            return this.dirty() || !!this.news?.gone;
        },

        /**
         * Saves it, and says whether it is. Where somebody else has saved it since the page had it, it is saved with what they
         * changed in it as well, and that is said then. It isn't saved yet where both changed the same line, or it was deleted:
         * that is said first, or it would be gone unseen, and Save once more does it. Where no answer comes, it may be saved all
         * the same, so it is looked at soon after.
         */
        async save() {
            if (!this.savable() || !this.may.update || this.right.busy) return false;
            if (this.news?.asSaved === 'not yet' && performance.now() - quietly.found < TWICE) return false;
            const from = this.pressed();
            const file = this.open;
            let found = null;
            for (;;) {
                const text = found ? merge(file.text, this.draft, taken(found.text).text).text : this.draft;
                const { mark } = found ?? file;
                const { end } = found ? taken(found.text) : file;
                quietly.tries.texts.push(text);
                quietly.tries.says = from?.says;
                const saved = await this.ask('right', `Saving ${file.name}`, () => this.$wire.save(this.full(file.name, file.dir), text.replaceAll('\n', end), this.shared() ? mark : ''), { from });
                if (this.open !== file) return false;
                const news = saved.text !== undefined || saved.gone || saved.named;
                if (saved.trouble || saved.unanswered || news) {
                    // What was found before is said without having been saved.
                    if (found) this.bring(found);
                    found = null;
                }
                if (saved.unanswered) {
                    setTimeout(() => this.glance(true), SOON);
                    return false;
                }
                if (saved.trouble) {
                    this.here = refused(saved.trouble);
                    if (saved.mark !== undefined) file.mark = saved.mark;
                    return false;
                }
                if (!news) {
                    this.kept(file, text, { ...saved, at: `at ${saved.at}` }, found);
                    return true;
                }
                if (this.isOurs(saved)) {
                    Object.assign(file, { text: taken(saved.text).text, mark: saved.mark });
                    continue;
                }
                if (saved.gone || (saved.text !== undefined && merge(file.text, this.draft, taken(saved.text).text).both.length)) {
                    this.bring(saved, 'not yet');
                    return false;
                }
                // Under its new name, or with what is in it by now.
                if (saved.named) this.bring({ ...saved, text: undefined });
                if (saved.text !== undefined) found = saved;
            }
        },

        /** Whether what is on the server by now is just what was saved here, though no answer to that came. */
        isOurs({ text, named, gone }) {
            return text !== undefined && !named && !gone && quietly.tries.texts.includes(taken(text).text);
        },

        /** It is saved, with what somebody else had saved in it, if anything was found as it was (found). */
        kept(file, text, saved, found) {
            const { news } = this;
            quietly.tries.says?.('');
            quietly.tries = { texts: [], says: null };
            if (found) this.bring(found, 'both');
            else if (news) this.steady(() => (this.news = null));
            Object.assign(file, { text, mark: saved.mark, as: found || byItself() ? file.as : '' });
            // Nothing is left to ask about.
            if (this.asking === 'leave' && !this.dirty()) this.stay();
            this.faulty = this.hasMistake();
            this.savedAt = `Saved ${saved.at}`;
            this.here = quiet();
            this.rowSays(file, saved);
            this.settle(saved);
            // It is in its folder again.
            if (news?.gone) this.again();
        },

        /** Its row in the list, if its folder is the one that is open. It has one again where it was gone from there. */
        rowSays(file, { size, modified }) {
            const { name, dir } = Object.assign(file, { size, modified });
            if (!same(dir, this.path)) return;
            const entry = this.entries.find((one) => one.name === name);
            if (entry) Object.assign(entry, { size, modified });
            else this.entries = withThem(this.entries, [{ name, kind: 'text', size, modified }]);
        },

        /* What has come of it since it was opened (news.js) ------------------------------------------------------------ */

        /** Whether it is looked at for that. A log isn't, as it is written to all the time, and the console has it as it comes. */
        shared() {
            return this.isText() && !LOG.test(this.open.name);
        },

        /** The reader is here. After a while in which they weren't, the open file is looked at again at once. */
        present() {
            const away = Date.now() - quietly.here > AWAY;
            quietly.here = Date.now();
            if (away) this.glance();
        },

        /** Looks at the open file as the server has it: now and then while the page is in sight, and at once as it is again, or as something has gone up to its folder (at once). */
        async glance(atOnce = false) {
            const { open } = this;
            if (quietly.off.signal.aborted || quietly.lost.size || !this.shared() || document.hidden || this.right.busy) return;
            if (!atOnce && (Date.now() - quietly.glancing < LONG || Date.now() - quietly.here > AWAY)) return;
            const glance = ++quietly.glances;
            const { mark } = open;
            quietly.glancing = Date.now();
            const told = await this.$wire.meanwhile(this.full(), mark).catch(() => ({}));
            if (glance !== quietly.glances) return;
            quietly.glancing = 0;
            // Saved or left meanwhile, or it is being saved, which looks itself.
            if (this.open !== open || open.mark !== mark || this.right.busy) return;
            if (told.busy) {
                setTimeout(() => this.glance(), SOON);
                return;
            }
            const { up } = quietly;
            quietly.up = false;
            if (told.text === undefined && !told.gone && !told.named) {
                if (told.mark) open.mark = told.mark;
                return;
            }
            if (this.isOurs(told)) {
                this.changes(() => this.kept(open, taken(told.text).text, told));
                return;
            }
            quietly.waits = up && told.text !== undefined ? { ...told, by: '', you: false, how: 'upload' } : told;
            this.comesIn();
        },

        /** What was found goes in once nothing is moved under the reader's hands by it: they have paused in what they type, and neither hold the pointer on the text nor scroll it. */
        comesIn() {
            clearTimeout(quietly.waiting);
            const { waits, holds, composes, rests } = quietly;
            if (!waits || quietly.off.signal.aborted) return;
            const left = holds || composes ? STILL : rests - performance.now();
            if (left > 0) {
                quietly.waiting = setTimeout(() => this.comesIn(), left);
                return;
            }
            quietly.waits = null;
            this.changes(() => this.bring(waits));
        },

        /**
         * Something of the file, or of the server, changes by itself: nothing moves for it. A line over the text stays then once it is
         * over, with what became of it.
         */
        changes(change) {
            itself(() => {
                const [held, said] = [this.holds(), !!this.faultWords()];
                if (this.isText()) this.steady(change);
                else change();
                if (said && !this.faultWords()) this.mended = !held || this.amiss ? RIGHT : this.storage.down ? CAN : STARTS;
            });
        },

        /**
         * What has come of it goes into the page: that it is gone, its new name, or what somebody else has saved in it, beside what
         * its reader has typed. It is said, but for remarks that nobody is known to have changed, such as the date that Minecraft
         * puts in its settings each time it starts.
         */
        bring({ by, you, how, at, mark, gone, named, text, ...told }, asSaved) {
            const { open, news: old } = this;
            const { name: was } = open;
            const none = { by, you, how, at, marked: [], less: 0, both: [] };
            quietly.found = performance.now();
            this.steady(() => {
                open.mark = mark;
                let news = old;
                if (named) {
                    const { name, dir, comes, ...renamed } = named;
                    if (renamed.was.endsWith('/') && same(this.path, open.dir)) this.path = dir;
                    Object.assign(open, { name, dir, comes, as: renamed.was.includes('/') ? open.as : open.as || was });
                    news = { ...(old && !old.gone ? old : none), named: renamed };
                }
                if (gone) news = { ...none, gone, asSaved };
                if (text !== undefined) {
                    const [was, before, { text: theirs, end }] = [open.text, this.draft, taken(text)];
                    const { text: after, ...what } = merge(was, before, theirs);
                    const said = (what.marked.length || what.less || what.both.length) && !(!by && !you && !how && !what.both.length && onlyRemarks(was, theirs));
                    news = joined(news, said ? { by, you, how, at, ...what, asSaved } : null, { was, before, after, theirs });
                    Object.assign(open, { text: theirs, end });
                    this.draft = after;
                    this.rowSays(open, told);
                }
                // Not looked into by Alpine, as a whole file's lines may be in it.
                this.news = news && Object.freeze(news);
                this.went = 0;
                this.faulty = this.hasMistake() || (this.faulty && this.dirty());
                // Of the list only its own row is another by it.
                if (told.entries && same(this.path, open.dir)) this.renew(told.entries, [was, open.name]);
                if (named) this.remember(true, true);
                this.settle(told);
            });
        },

        /** What is said of it, but over the text while something is asked there. */
        said() {
            const { news, open, asking, onTop } = this;
            if (!news || !open || (asking && onTop)) return null;
            const of = [news, this.dirty()];
            if (!quietly.said?.of.every((one, at) => one === of[at])) quietly.said = { of, words: newsWords(news, { typed: of[1], saves: this.may.update }) };
            return quietly.said.words;
        },

        /** Both of each line that both changed, and what takes the other's. */
        both() {
            return this.said() ? bothRows(this.news, this.lines()) : [];
        },

        uses() {
            return this.news ? useWords(this.news) : '';
        },

        /** The line the button leads to: of those that the other changed one stretch after another, as it scrolls the text alone and can be pressed again. */
        nextMark() {
            const marks = this.news ? marksOf(this.news) : [];
            return marks[this.went % marks.length] ?? 0;
        },

        goToMark() {
            this.$refs.text.scrollTop = this.above(this.nextMark());
            this.went += 1;
            this.paint();
        },

        /** The lines both changed, as the other has them. */
        useTheirs() {
            const { text, news } = useOther(this.news, this.draft);
            this.steady(() => Object.assign(this, { draft: text, news: Object.freeze(news), went: 0 }));
        },

        /** Something is typed: what is said of the lines goes with them. */
        typed() {
            quietly.rests = performance.now() + PAUSE;
            const news = this.news && typedOn(this.news, quietly.last, this.draft);
            if (news !== this.news) this.steady(() => (this.news = news && Object.freeze(news)));
            quietly.last = this.draft;
        },

        scrolled() {
            quietly.rests = Math.max(quietly.rests, performance.now() + STILL);
            this.paint();
        },

        /**
         * Something is said over the text or under it, or goes from there, or lines come into it: what its reader looks at stays where
         * it was, in each frame. Where they type, that is the line with the cursor, for which the text gets as much room under it as it
         * takes, and which only moves out from under what is said. Otherwise it is the first line in sight.
         */
        steady(change) {
            // What is changed in one go is on the page in one.
            if (quietly.still) {
                change();
                quietly.last = this.draft;
                return;
            }
            const { text, editor } = this.$refs;
            const root = document.documentElement;
            const was = this.draft;
            const { scrollTop, selectionStart, selectionEnd } = text;
            const { top } = text.getBoundingClientRect();
            const typing = document.activeElement === text;
            const lineOf = (offset) => was.slice(0, offset).split('\n').length - 1;
            const [first, last] = [scrollTop - ROOM, scrollTop - ROOM + text.clientHeight].map((down) => Math.floor(down / LINE));
            const cursor = lineOf(selectionEnd);
            const types = typing && cursor >= first && cursor <= last;
            const line = types ? cursor : Math.max(0, first);
            const steady = ++quietly.steadies;
            quietly.still = true;
            // The browser would keep something else in its place.
            root.style.overflowAnchor = 'none';
            if (!this.news) this.onTop = typing && this.narrow;
            change();
            quietly.last = this.draft;
            let place = null;
            const settles = () => {
                const now = place(line);
                const down = scrollTop + (now - line) * LINE + text.getBoundingClientRect().top - top;
                const [least, most] = [ROOM + (now + 1) * LINE - text.clientHeight, ROOM + now * LINE];
                const to = Math.max(0, types ? Math.min(Math.max(down, least), most) : down);
                const long = 2 * ROOM + this.lines().length * LINE;
                editor.style.setProperty('--lv-room', `${to && Math.max(0, to + text.clientHeight - long)}px`);
                text.scrollTop = to;
                this.paint();
            };
            // Once Alpine has it on the page, which it does as soon as this press or this answer is done with, before any of it is drawn.
            queueMicrotask(() =>
                queueMicrotask(() => {
                    quietly.still = false;
                    if (steady !== quietly.steadies || !this.isText()) return;
                    place = placer(was, this.draft);
                    if (typing && this.draft !== was) {
                        const lines = this.lines();
                        const [from, to] = [selectionStart, selectionEnd].map((offset) => {
                            const at = place(lineOf(offset));
                            const along = offset - (was.lastIndexOf('\n', offset - 1) + 1);
                            return lines.slice(0, at).reduce((sum, one) => sum + one.length + 1, 0) + Math.min(along, lines[at]?.length ?? 0);
                        });
                        text.setSelectionRange(from, to);
                    }
                    settles();
                    // What was asked over it goes as the frame is drawn (x-show).
                    requestAnimationFrame(() => {
                        if (steady !== quietly.steadies) return;
                        if (this.isText()) settles();
                        root.style.overflowAnchor = '';
                    });
                }),
            );
        },

        /* What is wrong in a file, and what keeps the server from starting --------------------------------------------- */

        /** What a change to its files came to for that, and for its storage. What came of it is said over the text, or over the list, where it was made here: by itself, nothing new is. */
        settle({ amiss, disk, storage }) {
            if (!storage) return;
            const alone = byItself();
            const was = { held: !!this.amiss?.path, disk: this.about.disk, room: this.storage.room };
            Object.assign(this, { amiss, storage });
            this.about.disk = disk;
            if (was.held && !amiss && !alone) this.mended = CAN;
            const short = (room) => ['', 'little', 'none'].indexOf(room);
            if (alone) {
                if (this.roomy && short(storage.room) > short(was.room)) this.roomy = `Its storage is ${storage.room === 'none' ? '' : 'almost '}full again: ${storage.said} in use.`;
            } else if (short(storage.room) < short(was.room)) {
                if (!storage.room) this.roomy = `There is room again: ${storage.said} in use.${storage.starts ? ' The server can start.' : ''}`;
                else if (storage.starts) this.roomy = 'There is room for the server to start again.';
            } else if (storage.room) {
                this.roomy = '';
            }
            // The server's head says it too, and may have Start in use by it.
            if (storage.room !== was.room) window.Livewire.dispatch('livery-mends');
            const other = disk !== was.disk;
            // The sizes in the list are as they were before, also where there is room again.
            if (storage.room ? other || !was.room : other && Object.keys(this.sizes).length) this.weigh();
        },

        /** Which of the two is said over the folder, the most pressing first: a file that keeps the server from starting, and how near its storage is to full. */
        keeps() {
            return [this.amiss?.path && 'cause', (this.amiss?.full || this.storage.room) && 'room'].filter(Boolean);
        },

        /** Asks what takes the most of a storage that is full, or almost is. */
        async weigh() {
            const asked = ++quietly.asked;
            this.most = null;
            const { says, sizes } = await this.$wire.most().catch(() => ({ says: '', sizes: {} }));
            if (asked === quietly.asked) itself(() => Object.assign(this, { most: says, sizes }));
        },

        /**
         * What a row says in the place of its size: how much of it is here while it is on its way up, or that it isn't. What that goes
         * over is as it was until then, and where it doesn't arrive. A folder's size is known where it takes much of a storage that is
         * full, or almost is.
         */
        sizeOf(entry) {
            if (this.isOpening(entry.name)) return 'Opening';
            if (entry.gone) return 'Deleted';
            const up = this.coming.rows[rowOf(entry)];
            if (up && (entry.coming || !up.lost)) return up.says;
            return entry.size || (this.sizes[`${[...this.path, entry.name].join('/')}/`] ?? '');
        },

        /** The server was started or stopped here, so what was said of its next start is past. */
        powered() {
            this.mended = quietly.starts ? STARTS : '';
            this.roomy = '';
            this.amiss = null;
            if (this.here.starts) this.here = quiet();
        },

        /** How that ended, or that it went down or came up by itself. One that is down again may have met the next mistake, and one that is up has none in its way. */
        settled({ running }) {
            this.changes(() => {
                // It is up with the file that kept it down as it is, though what was wrong in that isn't known here.
                if (running && this.holds() && !this.faulty) this.mended = STARTS;
                this.storage.down = !running;
                if (running) this.amiss = null;
                if (this.mended && this.mended !== RIGHT) this.mended = running ? RUNS : this.mended === CAN ? CAN : DOWN;
            });
            if (!running || this.storage.room) setTimeout(() => quietly.off.signal.aborted || this.looksAgain(), READ);
        },

        /** What its files come to by now, asked for with nothing pressed. */
        looksAgain() {
            this.$wire.changed().then((said) => this.changes(() => this.settle(said)), () => {});
        },

        /** The open file by its way from the top. */
        openPath() {
            return this.open ? [...this.open.dir, this.open.name].join('/') : '';
        },

        /** Whether it is what keeps the server from starting. */
        holds() {
            return !!this.open && this.amiss?.path === this.openPath();
        },

        /** Whether the open file has a mistake in it as it is saved. */
        hasMistake() {
            return this.isText() && !!mistakeIn(this.open.name, this.open.text);
        },

        /**
         * What is wrong in the open file as it is now, if anything: on which line, or 0 where that isn't known, and what is
         * wrong there, as a clause. It is worked out once for each change, as it is asked for with every line drawn.
         */
        mistake() {
            if (!this.open) return null;
            const of = [this.draft, this.open.text, this.openPath(), this.faulty, this.amiss];
            if (!quietly.looked?.of.every((one, at) => one === of[at])) quietly.looked = { of, found: this.faulty ? mistakeIn(this.open.name, this.draft) : this.logged() };
            return quietly.looked.found;
        },

        /**
         * What the server's log says of it, where no mistake is found in it: on the line it was saved on, or as many further as
         * were put in over it, for as long as it is as it was. Whether what is typed in its place is right, the next start says.
         */
        logged() {
            if (!this.holds()) return null;
            const { line, why } = this.amiss;
            // One that is no text any more, as when it was damaged, has no lines to show.
            if (!line || !this.isText()) return { line: 0, why };
            const lines = this.lines();
            const saved = this.open.text.split('\n');
            const now = [line, line + lines.length - saved.length].find((one) => lines[one - 1] === saved[line - 1]);
            return now ? { line: now, why } : null;
        },

        /** What is said over the text: what is wrong in it, that it is right before that is saved, or what came of saving it. */
        faultWords() {
            if (!this.open) return '';
            const wrong = this.mistake();
            const held = this.holds();
            if (wrong) return `${wrong.line ? `Line ${wrong.line} ${wrong.why}` : 'There is a mistake in it'}, ${held ? "so the server can't start with it" : this.open.comes}.`;
            if (!this.faulty) return this.mended;
            return `That is right now. Save it${held ? ', and the server can start again' : ''}.`;
        },

        /** How far down the text is scrolled for a line, the one with the mistake or another, to be seen with some over it: not at all for one that is anyway. */
        above(line = this.mistake()?.line ?? 0) {
            const { clientHeight } = this.$refs.text;
            return line * LINE < clientHeight - 2 * LINE ? 0 : (line - 1) * LINE - Math.round(clientHeight / 3);
        },

        /** The cursor at the start of the line, and the line in sight. */
        goToLine() {
            const { line } = this.mistake();
            const { text } = this.$refs;
            const at = this.lines().slice(0, line - 1).reduce((sum, one) => sum + one.length + 1, 0);
            text.focus({ preventScroll: true });
            text.setSelectionRange(at, at);
            text.scrollTop = this.above();
        },

        /** The server's own Start, for a phone, where an open file has the place of its head, so what comes of it is said here. */
        async start() {
            const [head] = window.Livewire.getByName('livery-server-head');
            quietly.starts = true;
            const told = await this.ask('right', 'Starting the server', () => head.start().then(() => ({ trouble: head.fault })), { from: this.pressed() });
            quietly.starts = false;
            if (!told.unanswered) this.here = told.trouble ? refused(told.trouble) : quiet();
        },

        /** Goes somewhere the open file would be lost, asking first if it has changes. */
        leave(then) {
            if (!this.dirty()) return then();
            Object.assign(this, { asking: 'leave', renaming: false });
            quietly.pending = then;
        },

        go() {
            const then = quietly.pending;
            this.stay();
            then?.();
        },

        stay() {
            this.asking = null;
            quietly.pending = null;
        },

        async saveAndGo() {
            const then = quietly.pending;
            // Typed in meanwhile, it is asked of again.
            if ((await this.save()) && !this.dirty()) then?.();
            // What was found is said over the text, in the question's place.
            else if (this.news?.asSaved === 'not yet') this.stay();
        },

        discardAndGo() {
            this.draft = this.open?.text ?? '';
            this.go();
        },

        close() {
            this.leave(() => {
                this.putDown();
                this.here = quiet();
                this.remember(false, true);
            });
        },

        /** Takes the open file away, and gives the folder back the place it had, where it was scrolled to. */
        lift() {
            cover(false);
            Object.assign(this, { open: null, news: null });
            quietly.waits = null;
        },

        /** The same, as the reader goes back to the folder it is in. */
        putDown() {
            const { name, dir } = this.open ?? {};
            this.lift();
            if (name && same(dir, this.path)) this.onRow(name);
        },

        /**
         * One step back, by the arrow: the step in that was opened here last is the browser's last entry too, so it is the
         * same step as the phone's own Back, and that one never leads to it again. A file or a folder the page was opened on
         * has none. Neither has one that the address has left already, for a step that wasn't answered.
         */
        back() {
            const from = this.pressed();
            const { path, file } = this.address();
            const here = same(path, this.path) && !!file === !!this.open;
            if (!here && this.left.busy) return;
            this.leave(() => {
                if (here && history.state?.liveryFiles) {
                    quietly.press = from;
                    history.back();
                } else if (this.open) this.close();
                else this.goTo(this.path.slice(0, -1), { changed: this.changed.slice(0, -1), instead: true, from });
            });
        },

        startRename() {
            Object.assign(this, { renaming: true, renameFault: '', renamed: this.open ? this.open.name : this.path.at(-1) });
            // A file keeps its ending unless the reader means to change it.
            const dot = this.open ? this.renamed.lastIndexOf('.') : -1;
            this.$nextTick(() => this.$refs.rename.setSelectionRange(0, dot > 0 ? dot : this.renamed.length));
        },

        stopRenaming() {
            Object.assign(this, { renaming: false, renameFault: '' });
        },

        async rename() {
            const file = this.open;
            const dir = file ? file.dir : this.path.slice(0, -1);
            const from = file ? file.name : this.path.at(-1);
            const to = this.renamed.trim().replace(/\/$/, '');
            const isDone = (names) => names.includes(to) && (to === from || !names.includes(from));
            const told = await this.change('right', `Renaming ${from}`, () => this.$wire.rename(this.where(dir), from, to, !file), dir, isDone, { from: this.pressed() });
            if (told.unanswered) return;
            if (!this.isAt(file, [...dir, from])) {
                this.take(told.entries, dir);
                this.settle(told);
                return;
            }
            if (!told.entries) {
                this.renameFault = told.fault ?? told.trouble;
                return;
            }
            this.renaming = false;
            if (file) {
                Object.assign(file, { name: to, as: '', comes: told.comes ?? file.comes });
                this.faulty = this.hasMistake();
                // Another ending may make it something else to open: an archive, or not one.
                const entry = told.entries.find((one) => one.name === to);
                if (entry && file.text === undefined) Object.assign(file, { kind: entry.kind, into: entry.into });
                this.take(told.entries, dir);
            } else {
                this.path = [...dir, to];
                quietly.peeked.clear();
            }
            this.settle(told);
            this.remember(!!file, true);
        },

        async remove() {
            const file = this.open;
            const dir = file ? file.dir : this.path.slice(0, -1);
            const name = file ? file.name : this.path.at(-1);
            const told = await this.change('right', `Deleting ${name}`, () => this.$wire.remove(this.where(dir), name), dir, (names) => !names.includes(name), { from: this.pressed() });
            // The question stays, to be answered again.
            if (told.unanswered) return;
            if (!this.isAt(file, [...dir, name])) {
                this.take(told.entries, dir);
                this.settle(told);
                return;
            }
            this.asking = null;
            if (!told.entries) {
                this.here = refused(told.trouble);
                return;
            }
            this.lift();
            if (!file) {
                this.bringIn(dir, this.path);
                Object.assign(this, { path: dir, changed: this.changed.slice(0, -1) });
            }
            this.take(told.entries, dir);
            this.mended = '';
            this.settle(told);
            // Beside the list, the title over the words has the focus by itself (focus.js).
            if (this.narrow) this.onNext(name, !file);
            // What was wrong in it may be all that kept the server from starting.
            this.closed({ ...done(`Deleted ${name}${file ? '' : '/'} at ${clock()}.${this.mended && ` ${this.mended}`}`), starts: !!this.mended });
            this.remember(false, true);
        },

        /** Whether the reader is still at what something was done to, the open file or the folder. Gone on to something else, they stay there. */
        isAt(file, path) {
            return this.open === file && (!!file || same(path, this.path));
        },

        async download() {
            if (!this.open) {
                const where = this.where();
                const packed = await this.ask('right', `Packing ${this.title()} into a .zip file`, () => this.$wire.pack(this.where(this.path.slice(0, -1)), this.path.at(-1)), { long: true, from: this.pressed() });
                if (packed.unanswered) return;
                this.here = packed.url ? done(`Downloading ${where} as a .zip file.`) : refused(packed.trouble);
                if (packed.url) fetchDown(packed.url);
                return;
            }
            // With changes, or gone from the server, what is downloaded is what is on the screen.
            if (this.savable()) {
                const link = document.createElement('a');
                link.href = URL.createObjectURL(new Blob([this.draft.replaceAll('\n', this.open.end)], { type: 'text/plain' }));
                link.download = this.open.name;
                link.click();
                URL.revokeObjectURL(link.href);
                return;
            }
            if (!this.isText()) this.here = done(`Downloading ${this.open.name}, ${this.open.size}.`);
            fetchDown(`${this.about.download.replace(/-\/?$/, '')}${[...this.open.dir, this.open.name].map(encodeURIComponent).join('/')}`);
        },

        async unzip() {
            const { name, dir, into } = this.open;
            // Where no answer comes, its folder in the list doesn't say that all of it is there.
            const told = await this.change('right', `Unzipping ${name}`, () => this.$wire.unzip(this.where(dir), name), dir, () => false, { long: true, from: this.pressed() });
            if (told.unanswered) return;
            if (!told.said) {
                this.here = refused(told.trouble);
                return;
            }
            this.take(told.entries, dir);
            if (this.open?.name === name && same(this.open.dir, dir)) {
                this.lift();
                this.remember(false, true);
            }
            this.settle(told);
            this.closed(done(told.said));
        },

        /**
         * Says what came of a file that has closed. Below 1056px that is said over the list, in the place of what came of an
         * upload, until something else is done: one that didn't arrive is said again then, as it is still to be put right.
         */
        closed(said) {
            this.here = { ...said, closed: true };
            if (this.narrow) uploads().giveWay(this.about.server);
        },

        /** That, where it is said over the list. */
        told() {
            return this.narrow && this.here.closed ? this.here : null;
        },

        past() {
            if (this.told()) this.here = quiet();
        },

        /* What the panel on the right says ------------------------------------------------------------------------------ */

        /** Its answers, but for what is said over the list. */
        aside() {
            return this.told() ? quiet() : this.here;
        },

        facts() {
            if (this.trouble && !this.entries.length) return '';
            if (!this.path.length) return `${counted(this.entries.length, 'item')} at the top.${this.about.disk ? ` ${this.about.disk}` : ''}`;
            const folders = this.entries.filter((entry) => entry.kind === 'folder').length;
            const inside = [folders && counted(folders, 'folder'), this.entries.length - folders && counted(this.entries.length - folders, 'file')].filter(Boolean);
            const changed = this.changed.length === this.path.length ? this.changed.at(-1) : '';
            return `${inside.length ? inside.join(' and ') : 'Nothing'} in it.${changed ? ` Changed ${inSentence(changed)}.` : ''}`;
        },

        tells() {
            if (!this.open) return '';
            const { name, size, kind, into } = this.open;
            if (kind === 'big') return `${name} is ${size}. The editor opens text up to ${this.about.editLimit}, so download it to read it.`;
            if (kind !== 'archive' && kind !== 'sealed') return `${name} is not text, so it can't be opened here. It is ${size}.`;
            const what = `${name} is an archive of ${size}.`;
            if (!this.about.unzips) return what;
            if (kind === 'sealed') return `${name} can't be unzipped here, as QuackPlane opens .zip and .tar.gz files. Unzip it on your computer, and upload it as a .zip. It is ${size}.`;
            return `${what} Unzipped, ${into[1] ? `${into[0]} stands beside it.` : `what is in it stands in ${into[0]}/, beside it.`}`;
        },

        /** Whether what is open is of the server's own software, or holds some of it (Game::startsBy). */
        itself() {
            const way = this.open ? this.openPath() : this.path.join('/');
            return way !== '' && this.about.starts.some((one) => `${one}/`.startsWith(`${way}/`));
        },

        question() {
            if (this.asking === 'leave') return `${this.open?.name} has changes that aren't saved.`;
            if (this.itself()) return `Delete ${this.title()}? It is the server's own software, and the server can't start without it. ${this.about.again}`;
            if (this.open) return `Delete ${this.open.name}? It is gone for good, unless a backup has it.`;
            const count = this.entries.length;
            return count
                ? `Delete ${this.where()} and the ${counted(count, 'thing')} in it? They are gone for good, unless a backup has them.`
                : `Delete ${this.where()}? It is empty.`;
        },

        /* The address -------------------------------------------------------------------------------------------------- */

        /** What the address leads to: a folder, or a file and the folder it is in. */
        address() {
            const steps = location.pathname.slice(this.base.length).split('/').filter(Boolean).map(decodeURIComponent);
            if (steps[0] !== 'edit' || steps.length === 1) return { path: steps, file: null };
            return { path: steps.slice(1, -1), file: steps.at(-1) };
        },

        /** Writes it, for a file or for the folder; in place of the last one for a file opened from another. */
        remember(file, instead = false) {
            const steps = (file ? [...this.open.dir, this.open.name] : this.path).map(encodeURIComponent).join('/');
            const url = file ? `${this.base}/edit/${steps}/` : steps ? `${this.base}/${steps}` : this.base;
            if (instead || (file && this.address().file)) history.replaceState(history.state, '', url);
            else if (url !== location.pathname) history.pushState({ liveryFiles: true }, '', url);
        },

        /** Shows what the address leads to now, after Back or Forward, or the press that led there (from). */
        arrive(from = quietly.press) {
            const { path, file } = this.address();
            quietly.press = undefined;
            if (this.open && file === this.open.name && same(path, this.open.dir)) return same(path, this.path) || this.goTo(path, { push: false, from });
            // Asked first, the address is the open file's again until it is answered.
            if (this.dirty()) {
                const there = location.pathname;
                this.remember(true);
                return this.leave(() => {
                    this.draft = this.open.text;
                    history.replaceState(history.state, '', there);
                    this.arrive(from);
                });
            }
            this.leave(async () => {
                this.putDown();
                if (!same(path, this.path) && !(await this.goTo(path, { push: false, from }))) return;
                const entry = file && this.entries.find((one) => one.name === file);
                if (entry) await this.show(entry, { push: false, from });
            });
        },

        /* Uploads ------------------------------------------------------------------------------------------------------ */

        chosen(event) {
            this.send([...event.target.files].map((file) => ({ file, path: '' })));
            event.target.value = '';
        },

        async dropped(event) {
            event.preventDefault();
            quietly.depth = 0;
            this.dragging = false;
            if (!this.may.create) return;
            const files = [];
            const directories = [];
            const entries = [...event.dataTransfer.items].map((item) => item.webkitGetAsEntry?.()).filter(Boolean);
            if (entries.length) await Promise.all(entries.map((entry) => walk(entry, '', files, directories)));
            else files.push(...[...event.dataTransfer.files].map((file) => ({ file, path: '' })));
            this.send(files, directories);
        },

        /** Into the folder that is open. */
        async send(files, directories = []) {
            if (!files.length && !directories.length) return;
            this.past();
            const path = this.path;
            const basePath = this.where().replace(/(.)\/$/, '$1');
            await this.sends(files.map((one) => ({ ...one, basePath })), directories.map((one) => ({ path: one, basePath })));
            if (directories.length && same(path, this.path)) this.again();
        },

        /** Where there seems to be no room for them, that is asked once more first: some of what was there may have gone since. */
        async sends(files, directories = []) {
            const { server, uploadLimit: limit } = this.about;
            if (!uploads().fits(server, files, { limit, free: this.storage.free })) await this.$wire.changed().then((said) => this.settle(said), () => {});
            const { free, whole } = this.storage;
            await uploads().send(server, files, directories, { limit, free, whole });
        },

        /** Those that didn't arrive, once more. Its press goes with it, so the focus is on what stops them. */
        sendAgain() {
            this.sends(uploads().past[this.about.server].rest);
            window.Livery.giveNext(() => this.$root.querySelector('.lv-files-send > button'));
        },

        /** Some have come, or haven't, which the strip says: those in this folder are in its list then, one too whose answer was lost and not the file. One over the open file has what is new in it come into the text. */
        uploaded({ came, rest }) {
            uploads().see(this.about.server);
            this.past();
            if (came.length) this.looksAgain();
            quietly.up = !!this.open && came.some((one) => wayOf(one) === this.full());
            if ([...came, ...rest].some((one) => wayOf(one).startsWith(this.where()))) this.lands(true);
            if (!quietly.up) return;
            if (this.shared()) this.glance(true);
            else if (this.isText() && !this.dirty() && !this.right.busy) this.reread();
        },

        /** What is on its way up to the open folder, or didn't arrive there, as its rows say it. */
        rising() {
            const of = this.where();
            return { of, rows: uploads().rows(this.about.server, of) };
        },

        /** Of that only what is another by now is set, as each row has its own, and the list may be long. */
        rise({ of, rows }) {
            if (this.coming.of !== of) this.coming = { of, rows: {} };
            const { rows: now } = this.coming;
            for (const row of Object.keys(now)) if (!rows[row]) delete now[row];
            for (const [row, one] of Object.entries(rows)) if (now[row]?.says !== one.says) now[row] = one;
        },

        /** The open folder was read, from then on: what had landed by then has a row like any other. */
        isRead(at) {
            uploads().read(this.about.server, this.where(), ({ landed }) => landed < at);
            this.rise(this.rising());
        },

        /**
         * Some of what goes up has landed in the open folder, or further in, so that is read again, and each has the row of what is
         * there now: at once where all that went up together is over (all), and until then every few seconds. Asked for with nothing
         * pressed, it changes no other row.
         */
        lands(all = false, wait = all ? 0 : LANDS) {
            const { server } = this.about;
            if (!all && (quietly.landing || !uploads().landed(server, this.where()))) return;
            clearTimeout(quietly.landing);
            const mine = (quietly.landing = setTimeout(async () => {
                const { path } = this;
                const at = Date.now();
                const { entries } = document.hidden && !all ? {} : await this.$wire.look(this.where(path)).catch(() => ({}));
                if (quietly.off.signal.aborted || quietly.landing !== mine) return;
                quietly.landing = 0;
                if (entries && same(path, this.path)) {
                    this.renew(entries, Object.keys(uploads().rows(server, this.where())));
                    this.isRead(at);
                }
                this.lands(all && !entries, entries ? LANDS : LOOKS);
            }, wait));
        },

        /* The editor --------------------------------------------------------------------------------------------------- */

        /** The lines of the open file as they are now, taken apart once for each change. */
        lines() {
            if (quietly.of !== this.draft) Object.assign(quietly, { of: this.draft, lines: this.draft.split('\n') });
            return quietly.lines;
        },

        /**
         * Draws the lines in sight, colored, and their numbers, where the textarea under them has them. Only those, with a
         * few to either side, as a log of half a mebibyte has thousands, and each letter typed draws them again. The marks of
         * a mistake and of the lines somebody else changed are under the textarea, so the cursor and what is selected are seen
         * on them.
         */
        paint() {
            const text = this.$refs.text;
            if (!this.isText() || !text?.clientHeight) return;
            const lines = this.lines();
            const wrong = this.mistake()?.line;
            const { paint, gutter, mark, theirs } = this.$refs;
            const from = Math.max(0, Math.floor((text.scrollTop - ROOM) / LINE) - 5);
            const to = Math.min(lines.length, from + Math.ceil(text.clientHeight / LINE) + 11);
            const top = ROOM + from * LINE - text.scrollTop;
            text.parentElement.style.setProperty('--lv-digits', Math.max(0, String(lines.length).length - 3));
            paint.innerHTML = lines.slice(from, to).map(PLAIN.test(this.open.name) ? escape : colored).join('\n');
            paint.style.transform = `translate(${-text.scrollLeft}px, ${top}px)`;
            const marked = (this.news?.marked ?? []).filter(({ line, count }) => line <= to && line + count > from);
            theirs.innerHTML = marked.map(({ line, count }) => `<i style="top: ${ROOM + (line - 1) * LINE - text.scrollTop}px; height: ${count * LINE}px"></i>`).join('');
            const isTheirs = (number) => marked.some(({ line, count }) => number >= line && number < line + count);
            gutter.innerHTML = Array.from({ length: to - from }, (_, at) => from + at + 1)
                .map((line) => (line === wrong ? `<b>${line}</b>` : isTheirs(line) ? `<i>${line}</i>` : line))
                .join('\n');
            gutter.style.transform = `translateY(${top}px)`;
            mark.hidden = !wrong;
            if (!wrong) return;
            const [spaces, tabs] = tab(lines[wrong - 1]);
            mark.style.transform = `translateY(${ROOM + (wrong - 1) * LINE - text.scrollTop}px)`;
            mark.firstElementChild.innerHTML = tabs && `${spaces}<i>${tabs}</i>`;
            mark.firstElementChild.style.transform = `translateX(${-text.scrollLeft}px)`;
        },
    };
};

const register = () => window.Alpine.data('liveryFiles', files);
if (window.Alpine) register();
else document.addEventListener('alpine:init', register);

// Back to an address Files wrote, from a screen Livewire has put in its place: it knows nothing of that address.
window.addEventListener('popstate', (event) => {
    if (event.state?.liveryFiles && !event.state.alpine && !document.querySelector('.lv-files')) window.location.reload();
});
