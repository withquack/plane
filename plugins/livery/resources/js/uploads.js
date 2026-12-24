/*
 * Files on their way up to a server, from Files: chosen with Upload, or dropped on the folder that is open, a folder with all
 * that is in it. Pelican's own uploader sends them, three at a time, and goes on with that while its reader is on another
 * screen, as it is kept from page to page. How far they are and what came of them is said where they were dropped
 * (files.blade.php), and under the server's name on every other screen until Files is opened (sends.js).
 *
 * What the server has no room for isn't begun, and what is bigger than the browser takes here is turned away. Both are said
 * once the rest is there, as they are what is left to do then. What didn't arrive is sent again by a press, and not by itself:
 * it would go over whatever has its name by then, which somebody may have changed since.
 *
 * Each has its row in its folder's list from the start, where its name puts it, with how much of it is here where its size will
 * be, so nothing in the list moves as they arrive. One that doesn't arrive keeps its row for as long as that is said.
 *
 * There may be thousands, as when somebody moves in from another host, each with something new to say many times a second. So all
 * that is said of them is worked out a few times a second (look), from a list that Alpine doesn't watch. Each goes to an address of
 * its own, and those are asked for many at a time (address): Pelican asks as each file's turn comes, and is answered 256 times a
 * minute, so most of a big folder came back as not there. And all that was dropped at once is one line in Activity, not one for
 * each folder in it.
 */

import { bytes, clock, counted } from './says.js';
import { sends } from './sends.js';

/** A file's name as one word, which no line ends in the middle of. */
const whole = (name) => name.replaceAll(' ', '\u00a0').replaceAll('-', '-\u2060');

/** "builds.zip", or "12 files". */
const some = (files) => (files.length === 1 ? whole(files[0].name) : counted(files.length, 'file'));

const total = (files) => files.reduce((sum, { size }) => sum + size, 0);

/** Files that were stopped, and those it has been said of what came of them; and the servers where Stop waits for some that are all sent. */
const quit = new WeakSet();
const over = new WeakSet();
const waits = new Set();

/** What isn't in the uploader's queue yet, as it makes the empty folders sent with it first. */
let begun = [];

/** How often what is on its way is looked at, in milliseconds, and the next time. */
const STEP = 150;
let next = 0;

/**
 * How many addresses are asked for at once (Uploads::MANY), and for how long they are used, in milliseconds, as they are good
 * for a quarter of an hour. By a server's uuid, those there are, or that there are none for what is left (none); how many files
 * wait for one; and what is on its way for all of those.
 */
const MANY = 100;
const GOOD = 10 * 60000;
const ready = {};
const waiting = {};
const asked = {};
/** While nothing answers, or QuackPlane has too much to answer, they are asked for again so many times, so far apart: for a minute, that is, not counting the time that a laptop is closed. */
const TRIES = 20;
const APART = 3000;
const BUSY = [0, 429, 502, 503, 504];

/** The most of names in one line of Activity, in bytes: Livewire takes no more than a mebibyte in a request. */
const NAMES = 500000;
const weight = (text) => new TextEncoder().encode(text).length;

const wait = (ms) => new Promise((done) => setTimeout(done, ms));

/** A list that Alpine leaves alone, by the mark it goes by itself: Pelican's window, which is hidden, would draw a row for each file in it, and go through them all as each is put there. */
const unwatched = (list) => Object.defineProperty(list, '__v_skip', { value: true });

/** A folder's way as it is said, with a slash at its end. */
const into = (path) => path.replace(/\/?$/, '/');

/** A file's own way from the top of its server, "/plugins/Homes/config.yml", put together once, as each step of each asks for all of them. */
const ways = new WeakMap();
export const wayOf = (one) => {
    if (!ways.has(one)) ways.set(one, `/${one.basePath}/${one.path ?? ''}/${one.name}`.replace(/\/+/g, '/'));
    return ways.get(one);
};

/** A file's way from the folder it was dropped on, "Homes/config.yml". */
const wayIn = ({ path, name }) => `${path ?? ''}/${name}`.replace(/^\/+/, '');

/** What its row in a folder's list goes by (where, "/plugins/"): its name, or that of the folder it goes further into, with a slash, "Homes/"; or '' where it has none there. */
const rowIn = (one, where) => {
    const way = wayOf(one);
    return way.startsWith(where) ? way.slice(where.length).match(/^[^/]+\/?/)[0] : '';
};

/** Whether some of them ended otherwise than by a press on Stop, and can be sent again. */
const lost = ({ rest, stopped }) => rest.length > 0 && !stopped;

/** Pelican's reason where a machine has no room for a file. */
const FULL = /not enough disk space/i;

const NOTHING = { stands: '', says: '', far: '', room: [], lacks: '', again: '', known: '', turned: '', turns: '', head: '' };

/** The folder they all go to, or '' for more than one. */
const oneOf = (files) => (files.length && files.every(({ basePath }) => basePath === files[0].basePath) ? into(files[0].basePath) : '');

/** What is said of those that are there. */
const here = (files, to, at) => `Uploaded ${some(files)}${to && ` to ${to}`} at ${at}.`;

/** Of those that aren't, with what sends them again. */
const away = (files) => [`${some(files)} didn't arrive.`, `Upload ${files.length === 1 ? 'it' : 'them'} again`];

/** And of those that were stopped. */
const left = (files) => `Stopped: ${some(files)} ${files.length === 1 ? 'was' : 'were'} left out.`;

/**
 * All that can be said of some that were sent: that they are on their way, that they are here, that they aren't, and that they
 * were stopped. Of several, some may be here and others not. Which takes the most lines is up to their names, as a long one
 * is broken somewhere else with other words before it.
 */
const roomOf = (files, to, at) => {
    if (!files.length) return [];
    const [come, gone] = [here(files, to, at), `${away(files).join(' ')}.`];
    return [`Uploading ${some(files)}: 100%`, files.length > 1 ? `${come} ${gone}` : come, gone, left(files)];
};

/** What there was no room for from the start, and in how much. For more than all of its storage, nothing that is deleted makes room. */
const without = ({ files, free, whole }) => {
    const are = `${some(files)} ${files.length === 1 ? 'is' : 'are'} ${bytes(total(files))}`;
    if (total(files) > whole) return `${are}, more than the server's whole storage of ${bytes(whole)}. A bigger size has more.`;
    if (free <= 0) return `There is no room for ${some(files)}: the server's storage is full.`;
    const had = free < 2 ** 30 ? bytes(free) : `${(free / 2 ** 30).toFixed(1)} GiB`;
    return `${are}, and the server had ${had} free. Delete what it can do without first.`;
};

const store = {
    /** Whether the uploader is there to be asked: on a page just loaded, it starts after what asks it. */
    linked: false,
    /** Goes on by one as what is on its way is looked at: what is said of that follows this, and is as it was until then. */
    step: 0,
    /** By a server's uuid: what came of the last that were sent to it, what of those now on their way isn't sent, and how big one may be. */
    past: {},
    kept: {},
    limits: {},

    link() {
        // One kept from the page before is there at once.
        this.linked = !!document.querySelector('[x-data^="fileUploader("]')?._x_dataStack;
        if (!this.linked) setTimeout(() => (this.linked = true));
    },

    uploader() {
        const element = this.linked && document.querySelector('[x-data^="fileUploader("]');
        return element ? window.Alpine.$data(element) : null;
    },

    /** Those on their way to a server now, or to any, until it is told what came of them all. */
    going(server = null) {
        const begins = new Set(begun.map(({ file }) => file));
        const queue = this.step ? (this.uploader()?.queue ?? []) : [];
        return [...queue.filter(({ file }) => !begins.has(file)), ...begun].filter((one) => !one.gone && !quit.has(one.file) && (server === null || one.serverUuid === server));
    },

    /** Looks at what is on its way: now, and from then on every few moments for as long as any is. */
    look() {
        clearTimeout(next);
        this.step += 1;
        next = this.going().length ? setTimeout(() => this.look(), STEP) : 0;
    },

    /**
     * What is said of a server's: in the strip, how far they are apart from what they are, as a screen reader says that once
     * and not every step; all that can be said of them, whose room there is from the start and for as long as any of it is said,
     * so nothing under it moves as they come (room); what is wrong (lacks), and what puts it right (again). Under it, what is known
     * at the press is said at the press, and stays as the others come: what there is no room for (known), and those turned away
     * for their size (turned), with how they do come: a world on Worlds, or it, or them, over SFTP (turns). And all of it in a few
     * words, for its head, those that may be cut short there between what stands before them and after (sends.js).
     */
    said(server) {
        const asked = this.uploader()?.confirming?.files;
        if (asked?.[0].serverUuid === server) return { ...NOTHING, stands: 'asks', says: `That is ${counted(asked.length, 'file')}. Upload them all to ${into(asked[0].basePath)}?` };

        const going = this.going(server);
        if (going.length) {
            const far = `: ${Math.floor(going.reduce((sum, { size, progress }) => sum + size * progress, 0) / (total(going) || 1))}%`;
            return { ...NOTHING, ...this.pressed(server, this.kept[server]), stands: 'going', says: `Uploading ${some(going)}`, far, room: roomOf(going, oneOf(going), clock()), head: ['Uploading ', some(going), far] };
        }

        const past = this.past[server];
        if (!past) return NOTHING;
        const { to, at, came, rest, full, stopped, seen } = past;
        const gone = lost(past);
        return {
            ...this.pressed(server, past),
            stands: gone ? 'lost' : 'said',
            says: [came.length && here(came, to, at), rest.length && stopped && left(rest)].filter(Boolean).join(' '),
            far: '',
            room: roomOf([...came, ...rest, ...full], to, at),
            // What its machine had no room for by the time it came, nobody knew before.
            lacks: [gone && away(rest)[0], full.length && `There was no room for ${some(full)}. Delete what the server can do without first.`].filter(Boolean).join(' '),
            again: gone ? away(rest)[1] : '',
            head: seen ? '' : gone ? ['', some(rest), " didn't arrive"] : came.length && !stopped ? ['', `Uploaded ${some(came)}`, ''] : '',
        };
    },

    /** What of those that were sent is known at the press: what there is no room for, and those that are too big for the browser. */
    pressed(server, { big = [], none = null } = {}) {
        return {
            known: none ? without(none) : '',
            turned: big.length ? `${big.length === 1 ? `${whole(big[0].name)} is ${bytes(big[0].size)},` : `${counted(big.length, 'file')} are`} more than the ${bytes(this.limits[server])} the browser takes here` : '',
            turns: big.length > 1 ? 'them' : !big.length ? '' : /\.(zip|mcworld)$/i.test(big[0].name) ? 'world' : 'it',
        };
    },

    /**
     * What the rows of a folder say of them, by what each goes by (rowIn): how much is here, or that it isn't, for as long as the
     * strip says so and wasn't told to stop. One that has landed has its row until the folder has been read with it (read).
     */
    rows(server, where) {
        const rows = {};
        const says = (one, here, { waits = false, lost = false }) => {
            const name = rowIn(one, where);
            if (!name) return;
            const row = (rows[name] ??= { size: 0, here: 0, waits: false, lost: false });
            // One with nothing in it counts too.
            const size = one.size || 1;
            row.size += size;
            row.here += size * here;
            row.waits ||= waits;
            row.lost ||= lost;
        };
        for (const one of this.going(server)) {
            const lost = one.status === 'error';
            says(one, one.landed ? 100 : one.progress, { waits: !lost && !one.read, lost });
        }
        const { landed = [], away = [] } = this.past[server] ?? {};
        landed.forEach((one) => says(one, 100, { waits: true }));
        away.forEach((one) => says(one, 0, { lost: true }));
        return Object.fromEntries(
            Object.entries(rows)
                .filter(([, { waits, lost }]) => waits || lost)
                .map(([name, { size, here, waits }]) => [name, { says: waits ? `${Math.floor(here / size)}%` : 'Not here', lost: !waits }]),
        );
    },

    /** How many have landed in a folder, or further in, since it was read. */
    landed(server, where) {
        return [...this.going(server).filter(({ landed, read }) => landed && !read), ...(this.past[server]?.landed ?? [])].filter((one) => rowIn(one, where)).length;
    },

    /** A folder has been read, with those in it that are so (is): each has the row that any other has from then on, or none where it has gone again. */
    read(server, where, is) {
        const isRead = (one) => !!one.landed && !!rowIn(one, where) && is(one, rowIn(one, where));
        for (const one of this.going(server)) if (!one.read && isRead(one)) one.read = true;
        const past = this.past[server];
        if (past?.landed.some(isRead)) past.landed = past.landed.filter((one) => !isRead(one));
    },

    /** How much room a server has for more, once those on their way are there: free is as its page last heard, or null where there is no end to it, as is the whole of its storage. */
    room(server, free) {
        return free === null ? Infinity : free - this.going(server).reduce((sum, { size, progress, status }) => sum + (status === 'error' ? 0 : size * (1 - progress / 100)), 0);
    },

    fits(server, files, { limit, free }) {
        return total(files.map(({ file }) => file).filter(({ size }) => size <= limit)) <= this.room(server, free);
    },

    /**
     * Sends files to a server, with those on their way if there are any, each to a folder (basePath) by the folders it was
     * in where it was dropped (path), and makes those with nothing in them. Done once they are on their way.
     */
    async send(server, files, folders, { limit, free, whole }) {
        const uploader = this.uploader();
        if (!uploader) return;
        this.listen(uploader);

        const alone = !this.going(server).length;
        if (alone) this.forget(server);
        const those = files.map(({ file, path, basePath }) => ({ file, path, basePath, name: file.name, size: file.size }));
        const fit = this.fits(server, files, { limit, free });
        const takes = those.filter(({ size }) => size <= limit);
        const { big, none } = this.kept[server] ?? { big: [], none: null };
        for (const { file } of those) {
            quit.delete(file);
            over.delete(file);
        }
        waits.delete(server);
        if (ready[server]?.none) delete ready[server];
        this.limits[server] = limit;
        this.kept[server] = {
            big: [...big, ...those.filter(({ size }) => size > limit)],
            none: fit ? none : { files: takes, free: this.room(server, free), whole },
        };

        const to = { serverUuid: server };
        const goes = fit ? takes : [];
        if (goes.length || (fit && folders.length)) {
            await uploader.enqueue({ files: goes.map(({ file, path, basePath }) => ({ file, path, basePath, ...to })), directories: folders.map((one) => ({ ...one, ...to })) });
        }
        // With nothing on its way, there is no end of it to wait for.
        if (alone && !goes.length) this.told(server, []);
    },

    /**
     * What of the uploader's own is done here, or not left to it. Its window is hidden (files.css), and would hold the keyboard
     * where it isn't minimized. Each file first asks where it goes to, and one that was stopped goes nowhere from there. What
     * came of them is told here, in place of a notice; and it empties itself after, which may take neither what was dropped
     * meanwhile nor what is being asked. The tab is minded for it from the start, and for all that it sends (sends.js).
     */
    listen(uploader) {
        if (uploader.liveryTells) return;
        const { enqueue, upload, close } = uploader;
        let asks = null;
        Object.assign(uploader, {
            liveryTells: true,
            queue: unwatched([...uploader.queue]),
            enqueue: async (those, confirmed) => {
                const queued = enqueue.call(uploader, those, confirmed);
                uploader.minimized = true;
                if (uploader.confirming) return;
                const files = new Set(those.files.map(({ file }) => file));
                begun = begun.concat(those.files.map((one) => ({ ...one, name: one.file.name, size: one.file.size, progress: 0 })));
                this.look();
                await queued;
                begun = begun.filter(({ file }) => !files.has(file));
            },
            upload: async (one) => {
                asks = one.file;
                await upload.call(uploader, one);
                if (one.status === 'complete') one.landed = Date.now();
                // With the connection gone, the next waits for QuackPlane to answer again (ask), and isn't lost to an address there is.
                else if (!navigator.onLine) delete ready[one.serverUuid];
            },
            fetchUploadUrl: async (server) => {
                const file = asks;
                const url = quit.has(file) ? '' : await this.address(server, uploader);
                if (quit.has(file)) throw new Error('It was stopped.');
                return url;
            },
            logUploaded: async (those) => {
                const drops = {};
                for (const one of those) (drops[JSON.stringify([one.serverUuid, one.basePath])] ??= []).push(wayIn(one));
                for (const [to, ways] of Object.entries(drops)) {
                    const [server, folder] = JSON.parse(to);
                    let names = [];
                    let weighs = 0;
                    for (const way of ways) {
                        if (names.length && weighs + weight(way) > NAMES) {
                            await uploader.call('logUploadedFiles', server, names, folder);
                            [names, weighs] = [[], 0];
                        }
                        names.push(way);
                        weighs += weight(way) + 3;
                    }
                    await uploader.call('logUploadedFiles', server, names, folder);
                }
            },
            notify: (batch) => {
                const those = batch.filter(({ file }) => !over.has(file));
                for (const server of new Set(those.map(({ serverUuid }) => serverUuid))) this.told(server, those.filter(({ serverUuid }) => serverUuid === server));
                uploader.close();
            },
            close: () => {
                if (uploader.busy || uploader.confirming) return;
                close.call(uploader);
                uploader.queue = unwatched([]);
            },
            guardUnload() {},
        });
    },

    /** Where the next file to a server goes. All that wait for one wait for the same answer, and where that is none, so is it for all that are left. */
    async address(server, uploader) {
        waiting[server] = (waiting[server] ?? 0) + 1;
        try {
            for (;;) {
                const { urls = [], until = 0, none = false } = ready[server] ?? {};
                if (none) throw new Error('There is no address.');
                if (urls.length && Date.now() < until) return urls.pop();
                await (asked[server] ??= this.ask(server, uploader).finally(() => delete asked[server]));
            }
        } finally {
            waiting[server] -= 1;
        }
    },

    /** Asks for as many as there are files left, and again for a while where nothing answers: that changes nothing on the server, and else all that are left would come back as not there. */
    async ask(server, uploader) {
        for (let tries = 1; ; tries += 1) {
            const going = this.going(server);
            // Stopped meanwhile.
            if (!going.length) {
                ready[server] = { none: true };
                return;
            }
            const left = going.filter(({ status = 'pending' }) => status === 'pending').length + waiting[server];
            const answer = await fetch(`/api/client/servers/${server}/files/uploads?count=${Math.min(left, MANY)}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            })
                .then(async (came) => ({ status: came.status, urls: came.ok ? (await came.json()).urls : null }))
                .catch(() => ({ status: 0, urls: null }));
            if (answer.urls?.length) {
                ready[server] = { urls: answer.urls, until: Date.now() + GOOD };
                return;
            }
            uploader.haltOnExpiredSession(answer.status);
            if (!BUSY.includes(answer.status) || tries === TRIES) {
                ready[server] = { none: true };
                return;
            }
            await wait(APART);
        }
    },

    /** What came in, and what did not and why. */
    told(server, batch) {
        const { big, none } = this.kept[server] ?? { big: [], none: null };
        delete this.kept[server];
        waits.delete(server);
        for (const one of batch) {
            over.add(one.file);
            one.gone = true;
        }
        const those = (which) => batch.filter(which).map(({ file, path, basePath, name, size, landed }) => ({ file, path, basePath, name, size, landed }));
        const failed = (one) => one.status !== 'complete';
        const full = those((one) => failed(one) && FULL.test(one.error));
        const stopped = batch.some(({ file }) => quit.has(file));
        const past = {
            to: oneOf(batch),
            at: clock(),
            came: those((one) => !failed(one)),
            rest: those((one) => failed(one) && !one.tooLarge && !FULL.test(one.error)),
            big: [...big, ...those((one) => failed(one) && one.tooLarge)],
            none,
            full,
            stopped,
            seen: false,
            // Those whose rows are still what the list says of an upload: landed since their folder was read, and not here.
            landed: those((one) => !failed(one) && !one.read),
            away: stopped ? [] : those(failed),
        };
        if (past.came.length || past.rest.length || past.big.length || past.none || full.length) this.past[server] = past;
        this.look();
        window.dispatchEvent(new CustomEvent('livery-uploaded', { detail: { server, came: past.came, rest: past.rest } }));
    },

    /**
     * Those to this server, not another's. One that is all sent, and only waits for its answer, has most likely come, so that is
     * waited for, unless Stop is pressed again. Where there is none, what is left out is known, and is said at once.
     */
    stop(server) {
        const those = this.going(server);
        for (const one of those) {
            if (one.status === 'complete' || (one.progress === 100 && !waits.has(server))) continue;
            quit.add(one.file);
            one.gone = true;
            one.xhr?.abort();
        }
        if (this.going(server).every(({ status }) => status === 'complete')) this.told(server, those);
        else waits.add(server);
        this.look();
    },

    /** So many are asked about first, as they are seldom meant: a whole game's folder, for the one thing in it. */
    sendMany() {
        this.uploader().confirmLargeBatch();
    },

    leaveMany() {
        const uploader = this.uploader();
        if (!uploader?.confirming) return;
        const [{ serverUuid }] = uploader.confirming.files;
        uploader.confirming = null;
        uploader.close();
        if (!this.going(serverUuid).length) delete this.kept[serverUuid];
    },

    /** Files is open, which says all of it: the next time it is, that has been read, but for what can still be sent again. */
    see(server) {
        const past = this.past[server];
        if (past?.seen && !lost(past)) delete this.past[server];
        else if (past) past.seen = true;
    },

    forget(server) {
        delete this.past[server];
        delete this.kept[server];
    },

    /** Something else is said in its place, unless some of it is still to be put right. */
    giveWay(server) {
        const { stands, lacks, known, turns } = this.said(server);
        if (stands === 'said' && !lacks && !known && !turns) this.forget(server);
    },
};

export const uploads = () => window.Alpine.store('liveryUploads');

const register = () => {
    if (uploads()) return;
    window.Alpine.store('liveryUploads', store);
    sends('files', { head: (server) => uploads().said(server).head, going: () => uploads().going().length > 0 });
};
if (window.Alpine) register();
else document.addEventListener('alpine:init', register);
