/*
 * Files (Pages/ServerFiles, files.blade.php): the folder that is open, the file open beside it, and every press on
 * either, as the drawing has them. The page is drawn once; each folder and file after the first is asked of the page's
 * methods, which answer with it or with why not, in words.
 *
 * The address follows what was opened last, so it can be kept, sent or loaded again, and Back goes back through it, the
 * phone's own too, as does the arrow at the start of a panel's head where one panel takes the other's place. An
 * open file stays open while the reader looks in other folders; going anywhere it would be lost with changes in it asks
 * first. Uploads go through Pelican's own uploader, which outlives the page, with its window left out: the drop strip
 * says how far it has got.
 *
 * A file of YAML or JSON with a mistake in it says so over its text as it is opened, and as it is saved, before a start
 * meets it: on which line, which is marked, what is wrong there, and what that comes to (mistakes.js). From then on it is
 * looked for as the reader types, until there is none. A server that can't start for one leads here from its console, and
 * whoever comes by the menu has it over the folder, as they have that the files take all of its storage, or almost, with
 * what takes the most, and that there is room again once enough is deleted.
 */

import { mistakeIn } from './mistakes.js';
import { cover } from './opened.js';
import { saysOf } from './silent.js';
import { under } from './unanswered.js';

/** Below this an open file takes the folder's place. */
const wide = matchMedia('(width >= 66rem)');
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

const quiet = () => ({ text: '', wrong: false });
const done = (text) => ({ text, wrong: false });
const refused = (text) => ({ text, wrong: true });
const same = (one, other) => one.length === other.length && one.every((step, at) => step === other[at]);
const counted = (count, one, many = `${one}s`) => `${count.toLocaleString('en-US')} ${count === 1 ? one : many}`;
/** How a folder's rows are in order, as ServerFiles::listing has them. */
const byName = new Intl.Collator('en', { numeric: true, sensitivity: 'base' }).compare;
const escape = (text) => text.replace(/[&<>]/g, (mark) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' })[mark]);
const clock = () => new Date().toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });

/** "Today, 01:19" as a sentence has it: "today at 01:19"; "Saturday, 18:20", "on Saturday at 18:20". */
const inSentence = (when) => {
    const [day, time] = when.split(/, (?=\d\d:\d\d$)/);
    const said = /^(Today|Yesterday)$/.test(day) ? day.toLowerCase() : `on ${day}`;
    return time ? `${said} at ${time}` : said;
};

/** A size in words, as ServerFiles::bytes. */
const bytes = (size) => {
    const units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
    let step = 0;
    while (size >= 1024 && step < units.length - 1) {
        size /= 1024;
        step += 1;
    }
    return `${step && size < 100 && size.toFixed(1) !== `${Math.round(size)}.0` ? size.toFixed(1) : Math.round(size)} ${units[step]}`;
};

/** A line of a config, colored: a comment, or a key, its = or :, and its value. */
const colored = (line) => {
    if (line.length > 2000) return escape(line);
    if (/^\s*(#|\/\/)/.test(line)) return `<span class="lv-c">${escape(line)}</span>`;
    const match = line.match(/^(\s*-?\s*)("[^"]*"|[^=:\s][^=:]*?)(\s*[=:])(\s?)(.*)$/);
    if (!match) return escape(line);
    const [, lead, key, mark, space, value] = match;
    return `${escape(lead)}<span class="lv-k">${escape(key)}</span><span class="lv-p">${escape(mark)}</span>${space}<span class="lv-v">${escape(value)}</span>`;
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
    const quietly = { list: null, peeked: new Map(), tops: new Map(), press: null, hovering: 0, pending: null, leaving: false, off: new AbortController(), depth: 0, of: null, lines: [], looked: null, asked: 0 };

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
        /** Whether Pelican's uploader is there to be asked: on a page just loaded, it starts after this does. */
        linked: false,
        /** The drop strip's answer to an upload, in place of what it says until then. */
        upload: quiet(),
        /** The answer to a press in the panel on the right, and what came of a file that has closed since. */
        here: quiet(),
        /** Whether there is room for one panel alone, and the row that is being opened there, once that takes a while. */
        narrow: !wide.matches,
        opening: '',
        /** What of the files keeps the server from starting: one with a mistake in it (path, line, why), or that they take all of its storage (full). */
        amiss: null,
        /** Whether the open file has a mistake in it as it was opened or saved: from then on it is looked for as the file is typed in. */
        faulty: false,
        /** How near its storage is to full (ServerFiles::storage). */
        storage: { room: '', said: '', down: false, starts: false },
        /** What takes the most of it, in words, or null while that is asked for, and how much each large folder does, by the way to it. */
        most: null,
        sizes: {},
        /** What came of putting either right here: said over the text, and over the folder. */
        mended: '',
        roomy: '',
        /** What each side is waiting for: whether its buttons are out of use, and what it says once that takes a while. */
        left: { turn: 0, busy: false, says: '' },
        right: { turn: 0, busy: false, says: '' },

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
            this.$root.querySelector('[data-first-draw]')?.remove();
            // Kept, as $refs is looked for from what was pressed, which may be a row that is gone by then.
            quietly.list = this.$refs.list;

            const signal = quietly.off.signal;
            const on = (target, name, act, options = {}) => target.addEventListener(name, act, { signal, ...options });

            // Ahead of Livewire's own, which would put back the page as it was first drawn.
            on(window, 'popstate', (event) => {
                if (location.pathname !== this.base && !location.pathname.startsWith(`${this.base}/`)) return;
                event.stopImmediatePropagation();
                this.arrive();
            }, { capture: true });
            on(window, 'beforeunload', (event) => {
                if (this.dirty() && !quietly.leaving) event.preventDefault();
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
            on(wide, 'change', () => {
                this.narrow = !wide.matches;
                cover(this.narrow && !!this.open);
            });
            on(this.$root, 'click', () => this.past(), { capture: true });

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

            setTimeout(() => (this.linked = true));

            // A page brought back with Back is drawn as it first was, at the address it was left at.
            const { path, file } = this.address();
            const opened = about.first.open?.name ?? null;
            if (!about.first.missing && (!same(path, this.path) || file !== opened)) this.arrive();
        },

        destroy() {
            quietly.off.abort();
            document.documentElement.removeAttribute('data-opened');
        },

        /**
         * Asks the page for something, for one side of the screen. Its buttons are out of use until the answer; after a
         * second the side says what it is doing, and after ten that there is no answer yet, and may be pressed again. What was
         * pressed where that side isn't in sight says so itself (from).
         */
        async ask(side, doing, call, { long = false, from = {} } = {}) {
            const lane = this[side];
            const turn = ++lane.turn;
            const mine = () => lane.turn === turn;
            const over = (says = '') => {
                Object.assign(lane, { busy: false, says: from.under ? '' : says });
                if (this.opening === from.row) this.opening = '';
                from.under?.(says);
            };
            Object.assign(lane, { busy: true, says: '' });
            const timers = [setTimeout(() => mine() && (from.row ? (this.opening = from.row) : (lane.says = doing)), 1000)];
            if (!long) timers.push(setTimeout(() => mine() && over(saysOf()), 10000));
            try {
                return { ...(await call()), late: !mine() };
            } catch (error) {
                return { trouble: saysOf(error?.status, this.dirty()), late: !mine() };
            } finally {
                timers.forEach(clearTimeout);
                if (mine()) over();
            }
        },

        /**
         * What is being pressed, to open a file or a folder. Below 1056px the panel that says how that goes isn't there yet, and
         * the head of a long list is out of sight: a row says there that it is being opened, in the place of its size, and why it
         * can't be stands under what was pressed, as everywhere else.
         */
        pressed(row = '') {
            return this.narrow ? { row, under: under() } : {};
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

        isOpen(entry) {
            return !!this.open && this.open.name === entry.name && same(this.open.dir, this.path);
        },

        title() {
            return this.open ? this.open.name : this.path.length ? `${this.path.at(-1)}/` : 'Server files';
        },

        /** Asks for a folder a moment after its row is pointed at, so it is often there when pressed. */
        near(entry) {
            clearTimeout(quietly.hovering);
            if (entry.kind === 'folder') quietly.hovering = setTimeout(() => this.peek(this.where([...this.path, entry.name])), 80);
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

        async goTo(path, { push = true, changed = [], instead = false, from: press = {} } = {}) {
            this.creating = null;
            const from = this.path;
            const found = await this.ask('left', `Opening ${this.where(path)}`, () => this.peek(this.where(path)), { from: press });
            quietly.peeked.clear();
            if (found.late) return false;
            if (!found.entries) {
                if (press.under) press.under(found.trouble);
                else this.trouble = found.trouble;
                return false;
            }
            this.bringIn(path, from);
            Object.assign(this, { path, changed, entries: found.entries, shown: ROWS, trouble: '', here: quiet() });
            if (!this.open) Object.assign(this, { renaming: false, asking: null });
            this.$refs.list.scrollTop = 0;
            if (push) this.remember(false, instead);
            if (path.length < from.length && same(path, from.slice(0, path.length))) this.onRow(from[path.length]);
            return true;
        },

        /**
         * Below 1056px, where the page scrolls and not the list: another folder is read from its first row, and one the reader
         * comes back to is where it was, or has the row they come from in sight.
         */
        bringIn(path, from) {
            if (!this.narrow) return;
            quietly.tops.set(this.where(from), window.scrollY);
            const back = path.length < from.length && same(path, from.slice(0, path.length));
            const top = back ? quietly.tops.get(this.where(path)) : undefined;
            const name = from[path.length];
            this.$nextTick(() =>
                requestAnimationFrame(() => {
                    const head = quietly.list.closest('section');
                    if (top !== undefined) window.scrollTo({ top, behavior: 'instant' });
                    else if (head.getBoundingClientRect().top < BAR) head.scrollIntoView({ block: 'start', behavior: 'instant' });
                    if (back && top === undefined) [...quietly.list.querySelectorAll('.lv-opens')][this.entries.findIndex((entry) => entry.name === name)]?.scrollIntoView({ block: 'nearest', behavior: 'instant' });
                }),
            );
        },

        /** Up from a folder, or out of a file, the focus is on the row of the one the reader comes from. */
        onRow(name) {
            window.Livery.giveNth(this.$refs.list, '.lv-opens', this.entries.findIndex((entry) => entry.name === name));
        },

        /** Where the row it was on has gone, it is on the one that has its place now, or on the last. */
        onNext(name, folder = false) {
            const next = this.entries.findIndex((entry) => (entry.kind === 'folder' ? folder && byName(entry.name, name) > 0 : folder || byName(entry.name, name) > 0));
            window.Livery.giveNth(quietly.list, '.lv-opens', next < 0 ? this.entries.length - 1 : next);
        },

        choose(entry) {
            const from = this.pressed(entry.name);
            if (entry.kind === 'folder') return this.goTo([...this.path, entry.name], { changed: [...this.changed, entry.modified], from });
            if (!this.isOpen(entry)) this.leave(() => this.show(entry, { from }));
        },

        up() {
            return this.goTo(this.path.slice(0, -1), { changed: this.changed.slice(0, -1) });
        },

        /** The folder as it is now, and the open file, unless it has changes: after Try again, and for a copy of the page. */
        async again() {
            // A folder on its way is as it is now already.
            if (this.left.busy) return;
            quietly.peeked.clear();
            const path = this.path;
            const found = await this.ask('left', `Opening ${this.where()}`, () => this.$wire.look(this.where()), { from: this.pressed() });
            if (found.late || !same(path, this.path)) return;
            if (found.entries) this.entries = found.entries;
            this.trouble = found.trouble ?? '';
            if (found.gone && path.length) await this.goTo([], { push: true });
            if (this.isText() && !this.dirty()) await this.reread();
        },

        /** What came back from a change in a folder, if that folder is still the one open. */
        take(entries, path) {
            quietly.peeked.clear();
            if (entries && same(path, this.path)) Object.assign(this, { entries, trouble: '' });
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
            const name = this.newName.trim().replace(/\/$/, '');
            const path = [...this.path];
            const made = await this.ask('left', `Making ${name}`, () => this.$wire.add(this.where(path), name, folder));
            if (!made.entries) {
                this.nameFault = made.fault ?? made.trouble;
                return;
            }
            this.take(made.entries, path);
            this.settle(made);
            this.creating = null;
            const entry = made.entries.find((one) => one.name === name);
            if (!folder && entry && this.may.read && same(path, this.path)) this.leave(() => this.show(entry));
        },

        /* The file ----------------------------------------------------------------------------------------------------- */

        isText() {
            return this.open?.text !== undefined;
        },

        full(name = this.open?.name, dir = this.open?.dir) {
            return `${this.where(dir)}${name}`;
        },

        async show(entry, { push = true, dir = [...this.path], from = {} } = {}) {
            this.here = quiet();
            let file = { ...entry, dir };
            if (entry.kind === 'text') {
                const read = await this.ask('right', `Opening ${entry.name}`, () => this.$wire.read(this.full(entry.name, dir)), { from });
                if (read.late) return;
                if (read.gone) {
                    this.closed(refused(read.trouble));
                    await this.again();
                    if (document.activeElement?.matches('body, .lv-opens') && !this.entries.some((one) => one.name === entry.name)) this.onNext(entry.name);
                    return;
                }
                if (read.trouble) {
                    if (from.under) from.under(read.trouble);
                    else this.here = refused(read.trouble);
                    return;
                }
                file = { ...file, ...(read.kind ? { kind: read.kind } : { text: read.text, comes: read.comes }) };
            }
            this.put(file);
            if (push) this.remember(true);
        },

        /** Puts a file in the panel. Its lines end as the server has them when it is saved, as a textarea ends them its own way. */
        put(file) {
            const text = file.text;
            const windows = (text?.match(/\r\n/g) ?? []).length;
            if (!wide.matches) cover(true);
            this.open = { name: file.name, kind: file.kind, size: file.size, into: file.into, dir: file.dir ?? this.path };
            if (text !== undefined) {
                this.open.end = windows * 2 > (text.match(/\n/g) ?? []).length ? '\r\n' : '\n';
                this.open.text = text.replace(/\r\n?/g, '\n');
                this.open.comes = file.comes;
            }
            Object.assign(this, { draft: this.open.text ?? '', savedAt: '', mended: '', renaming: false, renameFault: '', asking: null, here: quiet() });
            this.faulty = this.hasMistake();
            this.$nextTick(() => {
                Object.assign(this.$refs.text, { scrollTop: this.above(), scrollLeft: 0 });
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
            });
        },

        async reread() {
            const { name, dir } = this.open;
            const read = await this.ask('right', `Opening ${name}`, () => this.$wire.read(this.full()));
            if (read.late || read.text === undefined || this.dirty() || this.open?.name !== name || !same(this.open.dir, dir)) return;
            const text = read.text.replace(/\r\n?/g, '\n');
            if (text !== this.open.text) Object.assign(this, { draft: text, open: { ...this.open, text } });
            this.faulty = this.hasMistake();
        },

        dirty() {
            return this.isText() && this.draft !== this.open.text;
        },

        async save() {
            if (!this.dirty() || !this.may.update || this.right.busy) return false;
            const file = this.open;
            const text = this.draft;
            const saved = await this.ask('right', `Saving ${file.name}`, () => this.$wire.save(this.full(), text.replaceAll('\n', file.end)));
            if (!saved.at) {
                this.here = refused(saved.trouble);
                return false;
            }
            file.text = text;
            this.faulty = this.hasMistake();
            this.savedAt = `Saved at ${saved.at}`;
            this.here = quiet();
            const entry = same(file.dir, this.path) && this.entries.find((one) => one.name === file.name);
            if (entry) Object.assign(entry, { size: saved.size, modified: saved.modified });
            this.settle(saved);
            return true;
        },

        /* What is wrong in a file, and what keeps the server from starting --------------------------------------------- */

        /** What a change to its files came to for that, and for its storage. */
        settle({ amiss, disk, storage }) {
            if (!storage) return;
            const was = { held: !!this.amiss?.path, disk: this.about.disk, room: this.storage.room };
            Object.assign(this, { amiss, storage });
            this.about.disk = disk;
            if (was.held && !amiss) this.mended = 'The server can start again.';
            const short = (room) => ['', 'little', 'none'].indexOf(room);
            if (short(storage.room) < short(was.room)) {
                if (!storage.room) this.roomy = `There is room again: ${storage.said} in use.${storage.starts ? ' The server can start.' : ''}`;
                else if (storage.starts) this.roomy = 'There is room for the server to start again.';
                // Nothing is in the way of Start any more, in the server's head.
                if (was.room === 'none') window.Livewire.dispatch('livery-mends');
            } else if (storage.room) {
                this.roomy = '';
            }
            const other = disk !== was.disk;
            // The sizes in the list are as they were before, also where there is room again.
            if (storage.room ? other || !was.room : other && Object.keys(this.sizes).length) this.weigh();
        },

        /** Asks what takes the most of a storage that is full, or almost is. */
        async weigh() {
            const asked = ++quietly.asked;
            this.most = null;
            const { says, sizes } = await this.$wire.most().catch(() => ({ says: '', sizes: {} }));
            if (asked === quietly.asked) Object.assign(this, { most: says, sizes });
        },

        /** What a row says it takes: a folder's is known where it takes much of a storage that is full, or almost is. */
        sizeOf(entry) {
            if (this.opening === entry.name) return 'Opening';
            return entry.size || (this.sizes[`${[...this.path, entry.name].join('/')}/`] ?? '');
        },

        /** The server was started or stopped, so what was said of its next start is past. */
        powered() {
            if (this.mended !== 'The server is starting.') this.mended = '';
            this.roomy = '';
        },

        /** How that ended. One that is down again may have met the next mistake. */
        settled({ running }) {
            this.storage.down = !running;
            if (this.mended) this.mended = running ? 'The server is running.' : '';
            if (!running) setTimeout(() => this.$wire.changed().then((said) => this.settle(said), () => {}), READ);
        },

        /** The open file by its way from the top. */
        openPath() {
            return this.open ? [...this.open.dir, this.open.name].join('/') : '';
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
            const { path, line, why } = this.amiss ?? {};
            if (!path || path !== this.openPath()) return null;
            // One that is no text any more, as when it was damaged, has no lines to show.
            if (!line || !this.isText()) return { line: 0, why };
            const lines = this.lines();
            const saved = this.open.text.split('\n');
            const now = [line, line + lines.length - saved.length].find((one) => lines[one - 1] === saved[line - 1]);
            return now ? { line: now, why } : null;
        },

        /** What is said over the text: what is wrong in it, that it is right before that is saved, or what came of saving it. */
        faultWords() {
            const wrong = this.mistake();
            const held = !!this.open && this.amiss?.path === this.openPath();
            if (wrong) return `${wrong.line ? `Line ${wrong.line} ${wrong.why}` : 'There is a mistake in it'}, ${held ? "so the server can't start with it" : this.open.comes}.`;
            if (!this.faulty) return this.mended;
            return `That is right now. Save it${held ? ', and the server can start again' : ''}.`;
        },

        /** How far down the text is scrolled for the line to be seen with some over it: not at all for one that is anyway. */
        above() {
            const line = this.mistake()?.line ?? 0;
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

        /** The server's own Start, for a phone, where an open file has the place of its head. */
        start() {
            window.Livewire.dispatch('livery-start');
            this.mended = 'The server is starting.';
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
            if (await this.save()) this.go();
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
            this.open = null;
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
         * has none.
         */
        back() {
            quietly.press = this.pressed();
            this.leave(() => {
                if (history.state?.liveryFiles) history.back();
                else if (this.open) this.close();
                else this.goTo(this.path.slice(0, -1), { changed: this.changed.slice(0, -1), instead: true, from: quietly.press });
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
            const told = await this.ask('right', `Renaming ${from}`, () => this.$wire.rename(this.where(dir), from, to, !file));
            if (!told.entries) {
                this.renameFault = told.fault ?? told.trouble;
                return;
            }
            this.renaming = false;
            if (file) {
                Object.assign(file, { name: to, comes: told.comes });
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
            const told = await this.ask('right', `Deleting ${name}`, () => this.$wire.remove(this.where(dir), name));
            this.asking = null;
            if (!told.entries) {
                this.here = refused(told.trouble);
                return;
            }
            this.lift();
            if (!file) {
                this.bringIn(dir, this.path);
                Object.assign(this, { path: dir, changed: this.changed.slice(0, -1), shown: ROWS });
            }
            this.take(told.entries, dir);
            this.settle(told);
            // Beside the list, the title over the words has the focus by itself (focus.js).
            if (this.narrow) this.onNext(name, !file);
            this.closed(done(`Deleted ${name}${file ? '' : '/'} at ${clock()}.`));
            this.remember(false, true);
        },

        /** An address that downloads doesn't leave the page, though the browser asks as if it did. */
        fetchDown(url) {
            quietly.leaving = true;
            window.location.assign(url);
            setTimeout(() => (quietly.leaving = false), 2000);
        },

        async download() {
            if (!this.open) {
                const where = this.where();
                const packed = await this.ask('right', `Packing ${this.title()} into a .zip file`, () => this.$wire.pack(this.where(this.path.slice(0, -1)), this.path.at(-1)), { long: true });
                this.here = packed.url ? done(`Downloading ${where} as a .zip file.`) : refused(packed.trouble);
                if (packed.url) this.fetchDown(packed.url);
                return;
            }
            // With changes, what is downloaded is what is on the screen.
            if (this.dirty()) {
                const link = document.createElement('a');
                link.href = URL.createObjectURL(new Blob([this.draft.replaceAll('\n', this.open.end)], { type: 'text/plain' }));
                link.download = this.open.name;
                link.click();
                URL.revokeObjectURL(link.href);
                return;
            }
            if (!this.isText()) this.here = done(`Downloading ${this.open.name}, ${this.open.size}.`);
            this.fetchDown(`${this.about.download.replace(/-\/?$/, '')}${[...this.open.dir, this.open.name].map(encodeURIComponent).join('/')}`);
        },

        async unzip() {
            const { name, dir, into } = this.open;
            const told = await this.ask('right', `Unzipping ${name}`, () => this.$wire.unzip(this.where(dir), name), { long: true });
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
            if (this.narrow && !this.upload.wrong) this.upload = quiet();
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
            if (kind !== 'archive') return `${name} is not text, so it can't be opened here. It is ${size}.`;
            const what = `${name} is ${into[1] ? 'a packed file' : 'an archive'} of ${size}.`;
            if (!this.about.unzips) return what;
            return `${what} Unzipped, ${into[1] ? `it stands as ${into[0]}` : `what is in it stands in ${into[0]}/`}, beside it.`;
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

        /** Shows what the address leads to now, after Back or Forward. */
        arrive() {
            const { path, file } = this.address();
            const from = quietly.press ?? {};
            quietly.press = null;
            if (this.open && file === this.open.name && same(path, this.open.dir)) return same(path, this.path) || this.goTo(path, { push: false, from });
            // Asked first, the address is the open file's again until it is answered.
            if (this.dirty()) {
                const there = location.pathname;
                this.remember(true);
                return this.leave(() => {
                    this.draft = this.open.text;
                    history.replaceState(history.state, '', there);
                    this.arrive();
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

        /** Pelican's uploader, which is on every screen of a server and goes on while the reader is on another. */
        manager() {
            const element = this.linked && document.querySelector('[x-data^="fileUploader("]');
            return element ? window.Alpine.$data(element) : null;
        },

        sending() {
            return !!this.manager()?.busy;
        },

        /** Whether it asks if so many files were meant. */
        many() {
            return !!this.manager()?.confirming;
        },

        /**
         * What is said where files are dropped: what is asked of so many, how far they are, or what came of them. What came of
         * a file that has closed goes before all but the question, until the next press, or until that upload comes to
         * something.
         */
        strip() {
            const manager = this.manager();
            if (manager?.confirming) return done(`That is ${counted(manager.confirming.files.length, 'file')}. Upload them all to ${this.where()}?`);
            if (this.told()) return this.told();
            if (manager?.busy) {
                const sent = manager.queue.filter((entry) => !entry.reported && entry.status !== 'error');
                const size = sent.reduce((sum, entry) => sum + entry.size, 0);
                const share = size ? sent.reduce((sum, entry) => sum + (entry.size * entry.progress) / 100, 0) / size : 0;
                return done(`Uploading ${sent.length === 1 ? sent[0].name : counted(sent.length, 'file')}: ${Math.floor(share * 100)}%`);
            }
            return this.upload;
        },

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

        send(files, directories = []) {
            const manager = this.manager();
            if (!manager || (!files.length && !directories.length)) return;
            // Told here while Files is open, in the strip; on another screen, by the uploader itself.
            if (!manager.liveryTells) {
                const tell = manager.notify;
                manager.liveryTells = true;
                manager.notify = (batch) => {
                    const screen = document.querySelector('.lv-files');
                    return screen ? window.Alpine.$data(screen).sent(batch) : tell.call(manager, batch);
                };
            }
            this.upload = quiet();
            this.past();
            const basePath = this.where().replace(/(.)\/$/, '$1');
            const to = { basePath, serverUuid: this.about.server };
            manager.minimized = true;
            this.$root.dispatchEvent(new CustomEvent('server-file-upload', {
                bubbles: true,
                detail: { files: files.map((one) => ({ ...one, ...to })), directories: directories.map((path) => ({ path, ...to })) },
            }));
            // Asking about many files, it opens its window, which would hold the keyboard unseen.
            manager.minimized = true;
            if (!files.length) this.again();
        },

        takeMany() {
            const manager = this.manager();
            manager.confirmLargeBatch();
            manager.minimized = true;
        },

        /** The uploader is through with what it was given: what came in, and what did not and why. */
        sent(batch) {
            const came = batch.filter((entry) => entry.status === 'complete');
            const big = batch.filter((entry) => entry.tooLarge);
            const lost = batch.filter((entry) => entry.status === 'error' && !entry.tooLarge);
            const stopped = this.manager().stopped;
            const where = batch[0].basePath.replace(/\/?$/, '/');
            const limit = this.about.uploadLimit;
            const said = [
                came.length && `Uploaded ${counted(came.length, 'file')} to ${where} at ${clock()}.`,
                big.length === 1 && `${big[0].name} is ${bytes(big[0].size)}, more than the ${limit} the browser takes here: send it over SFTP, from Settings.`,
                big.length > 1 && `${counted(big.length, 'file')} are more than the ${limit} the browser takes here: send them over SFTP, from Settings.`,
                lost.length && (stopped ? `Stopped: ${counted(lost.length, 'file')} ${lost.length === 1 ? 'was' : 'were'} left out.` : `${lost.length === 1 ? lost[0].name : counted(lost.length, 'file')} didn't arrive. Upload ${lost.length === 1 ? 'it' : 'them'} again.`),
            ].filter(Boolean).join(' ');
            this.upload = big.length || (lost.length && !stopped) ? refused(said) : done(said);
            this.past();
            this.manager().close();
            if (came.length) this.$wire.changed().then((answer) => this.settle(answer));
            if (came.length && where === this.where()) this.again();
        },

        /* The editor --------------------------------------------------------------------------------------------------- */

        /** The lines of the open file as they are now, taken apart once for each change. */
        lines() {
            if (quietly.of !== this.draft) Object.assign(quietly, { of: this.draft, lines: this.draft.split('\n') });
            return quietly.lines;
        },

        /**
         * Draws the lines in sight, colored, and their numbers, where the textarea under them has them. Only those, with a
         * few to either side, as a log of half a mebibyte has thousands, and each letter typed draws them again. The mark of
         * a mistake is under the textarea, so the cursor and what is selected are seen on it.
         */
        paint() {
            const text = this.$refs.text;
            if (!this.isText() || !text?.clientHeight) return;
            const lines = this.lines();
            const wrong = this.mistake()?.line;
            const { paint, gutter, mark } = this.$refs;
            const from = Math.max(0, Math.floor((text.scrollTop - ROOM) / LINE) - 5);
            const to = Math.min(lines.length, from + Math.ceil(text.clientHeight / LINE) + 11);
            const top = ROOM + from * LINE - text.scrollTop;
            text.parentElement.style.setProperty('--lv-digits', Math.max(0, String(lines.length).length - 3));
            paint.innerHTML = lines.slice(from, to).map(colored).join('\n');
            paint.style.transform = `translate(${-text.scrollLeft}px, ${top}px)`;
            gutter.innerHTML = Array.from({ length: to - from }, (_, at) => (from + at + 1 === wrong ? `<b>${wrong}</b>` : from + at + 1)).join('\n');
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
