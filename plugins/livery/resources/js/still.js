/*
 * Whether QuackPlane answers this page, and what the page says while nothing does, as its reader has no connection or
 * QuackPlane is put out anew: it stands still (drawings/plane, data/silence.ts in design).
 *
 * What a page asks for by itself, such as how the server is, says nothing when it isn't answered, and is asked for again for
 * as long as the page is open, however long that takes: every ten seconds, and at once when the browser is back online or
 * the page is looked at again, as when a laptop is opened. Once ten seconds have passed without an answer, or the browser
 * knows that it is offline, all that is on the page is from before that. It says so, and since when, where it says how the
 * server is: on the line under its name (server-head.blade.php), and in a list under its title. The console says it under its
 * log, as that comes by a connection of its own (console.js). Nothing goes out of use for it, as a press is the quickest way
 * to see whether there is an answer again. The first answer takes it away, and every part of the page is as it is now.
 *
 * Slow isn't silent. What takes long has QuackPlane asked whether it is there at all, and only once that has no answer
 * either does the page stand still. And what wasn't answered may be done all the same, with only its answer lost: its part is
 * drawn anew as soon as QuackPlane is there again, so that shows it (unanswered.js).
 */
import { hms } from './says.js';

/** How long nothing may answer before the page says so, and how often it is asked again from then on, in milliseconds. */
const SAYS = 10000;
const EVERY = 10000;
/** How long something may take before QuackPlane is asked whether it is there, and how often that is, until the page says so. */
const SLOW = 5000;
const SOON = 2500;

const WORDS = {
    offline: "You're offline: what's here is from",
    none: "No answer from QuackPlane: what's here is from",
};

const store = {
    /** Why the page stands still: 'offline', as the browser knows it, or 'none'; and '' while it doesn't. */
    why: '',
    /** When the last answer came, so when all that is on the page is from. */
    since: Date.now(),

    says() {
        return this.why ? `${WORDS[this.why]} ${hms(new Date(this.since))}` : '';
    },
};

const still = () => window.Alpine?.store('liveryStill') ?? store;

/** Whether the page has a place to say it in: one of the admin side's has none, and is left alone. */
const isSaid = () => !!document.querySelector('.lv-still, .lv-console');

/** Whether a part is this page's. What is kept from page to page is another's, and can't be asked together with these (fresh.blade.php). */
const isOwn = ({ el }) => !el.closest('[x-persist]');
const all = () => window.Livewire.all().filter(isOwn);

/* ---- What is asked for -------------------------------------------------------------------------------------------- */

/** Since when something is asked for without any answer, or 0. */
let asked = 0;
let says = 0;
let again = 0;
/** The parts something was asked for that wasn't answered, and those that ask how things are by themselves. */
const missed = new Set();
const asking = new Set();
/** What is on its way, and since when: 0 once its reader was told that it isn't answered. */
const sent = new Map();

const isPoll = (message) => [...message.actions].every(({ metadata }) => metadata.type === 'poll');

/**
 * Gives up what was asked for more than ten seconds ago in these parts, as Livewire sends nothing more for a part until that is
 * answered. What runs beside the rest (#[Async]) holds nothing up, and may take as long as it does.
 */
export const giveUp = (parts, after = SAYS) => {
    // Found before any is given up, as what waited behind it goes then.
    const late = [...sent].filter(([message, at]) => parts.includes(message.component) && !message.isAsync() && Date.now() - at >= after);
    for (const [message] of late) message.cancel();
};

/** Its reader was told that this part isn't answered, and may press again: what is on its way for it is given up then, whenever it went. */
export const isLate = (part) => sent.forEach((at, message) => message.component === part && sent.set(message, 0));

let renewing = 0;
/** Has these parts drawn as they are now: true once one of them is. Each is asked for as a poll is, so that a press goes ahead of it. */
const renew = async (parts) => {
    giveUp(parts);
    [...sent.keys()].filter((message) => parts.includes(message.component) && isPoll(message)).forEach((message) => message.cancel());
    renewing += 1;
    const drawn = await Promise.allSettled(parts.filter(({ el }) => el.isConnected).map((part) => window.Livewire.fireAction(part, '$refresh', [], { type: 'poll' })));
    renewing -= 1;
    return drawn.some(({ status }) => status === 'fulfilled');
};

/* ---- Whether there is an answer ----------------------------------------------------------------------------------- */

/** Whether QuackPlane is there at all, asked in the way that costs it least. */
export const isThere = (over = new AbortController()) => {
    const gives = setTimeout(() => over.abort(), EVERY);
    return fetch('/up', { method: 'HEAD', cache: 'no-store', signal: over.signal })
        .then(
            ({ ok }) => ok,
            () => false,
        )
        .finally(() => clearTimeout(gives));
};

/** The page asks for something: from the first that has no answer on, it waits. */
const waits = () => {
    if (asked || !isSaid()) return;
    asked = Date.now();
    clearTimeout(says);
    clearTimeout(again);
    says = setTimeout(stands, SAYS);
    again = setTimeout(look, SLOW);
};

/** There is an answer. Every other part of a page that stood still is from before it. */
const hears = (parts = still().why ? all() : [...missed]) => {
    asked = 0;
    clearTimeout(says);
    clearTimeout(again);
    missed.clear();
    Object.assign(still(), { why: '', since: Date.now() });
    if (parts.length && !renewing) renew(parts);
};

/** Something wasn't answered, or by another that stands in for QuackPlane: the first time, that is looked into at once. */
const misses = (parts) => {
    if (!isSaid()) return;
    parts.filter(isOwn).forEach((part) => missed.add(part));
    const first = !asked && !still().why;
    waits();
    if (first) look();
};

/** Nothing has answered for ten seconds, or nothing can. */
const stands = () => {
    if (!isSaid()) return;
    asked ||= Date.now();
    clearTimeout(says);
    still().why = navigator.onLine ? 'none' : 'offline';
    if (looking) return;
    clearTimeout(again);
    again = setTimeout(look, EVERY);
};

let outdated = false;
let compared = 0;
/**
 * Whether QuackPlane was updated since this page came. What the page is made of may no longer fit what answers it then, which
 * fails on it for as long as it is open, so it is loaded again, unless something in it isn't saved yet or this tab sends
 * something. Compared once a minute at most, as that takes the whole page.
 */
const isOutdated = async () => {
    if (!outdated && Date.now() - compared > 60000) {
        compared = Date.now();
        const version = (page) => page.querySelector('meta[name="livery"]')?.content ?? '';
        const now = await fetch(window.location.href, { cache: 'no-store' }).then((answer) => (answer.ok ? answer.text() : ''), () => '');
        outdated = ![version(document), ''].includes(version(new DOMParser().parseFromString(now, 'text/html')));
    }
    return outdated && window.dispatchEvent(new Event('beforeunload', { cancelable: true }));
};

let looking = null;
let over = null;
/** Looks whether QuackPlane is there again: true once what wasn't answered is drawn anew, or all of a page that stood still. */
export const look = () => (looking ??= looks().finally(() => (looking = null)));

const looks = async () => {
    if (!isSaid()) return false;
    clearTimeout(again);
    const from = Date.now();
    const mine = (over = new AbortController());
    const stopped = new Promise((done) => mine.signal.addEventListener('abort', () => done(false)));
    const there = await isThere(mine);
    const { why } = still();
    // Answered meanwhile, or only slow.
    if (!why && (!asked || (there && !missed.size))) {
        asked = 0;
        clearTimeout(says);
        return true;
    }
    clearTimeout(again);
    again = setTimeout(look, Math.max(0, (why ? EVERY : SOON) - (Date.now() - from)));
    if (!there) {
        if (why) still().why = navigator.onLine ? 'none' : 'offline';
        return false;
    }
    const gives = setTimeout(() => mine.abort(), EVERY);
    const drawn = await Promise.race([renew(why ? all() : [...missed]), stopped]);
    clearTimeout(gives);
    if (!drawn && why && !mine.signal.aborted && (await isOutdated())) window.location.reload();
    return drawn;
};

/** At once: what is under way may be from before the connection was back. */
const lookNow = async () => {
    if (!asked && !still().why) return;
    over?.abort();
    await looking;
    look();
};

window.addEventListener('offline', stands);
window.addEventListener('online', lookNow);
document.addEventListener('visibilitychange', () => {
    if (document.hidden) return;
    lookNow();
    // Of a tab nobody looks at little is asked (Livewire's polls), so what is on it may be some minutes old.
    if (!asked && !still().why && Date.now() - still().since > EVERY) renew([...asking]);
});

/* ---- Heard from Livewire ------------------------------------------------------------------------------------------- */

const watching = () => {
    window.Livewire.interceptRequest(({ request, onSend, onResponse, onFailure, onFinish }) => {
        const parts = () => [...request.messages].map(({ component }) => component);
        let answered = false;
        onSend(waits);
        // One that QuackPlane fails on is none: what is on the page stays from before it.
        onResponse(({ response: { status } }) => {
            answered = status < 500;
            if (!answered) misses(parts());
        });
        onFailure(() => misses(parts()));
        // Once it is drawn, as another ask for the same part would be in its way. One for the page before says nothing of this one.
        onFinish(() => answered && parts().some(({ el }) => el.isConnected) && setTimeout(() => hears()));
    });

    window.Livewire.interceptMessage(({ message, onSend, onFinish }) => {
        onSend(() => {
            sent.set(message, Date.now());
            if (isPoll(message)) asking.add(message.component);
        });
        onFinish(() => sent.delete(message));
    });
};
if (window.Livewire) watching();
else document.addEventListener('livewire:init', watching);

const start = () => window.Alpine.store('liveryStill') || window.Alpine.store('liveryStill', store);
if (window.Alpine) start();
else document.addEventListener('alpine:init', start);

/*
 * A page that comes in this one's place is an answer. One shown from a copy isn't: what is on it is from when that was the page,
 * which its copy says, or from when it was fetched, as the link to it was pointed at (fresh.blade.php).
 */
document.addEventListener('livewire:navigate', ({ detail }) => detail.cached || waits());
document.addEventListener('livewire:navigating', () => (document.body.dataset.heard = still().since));
document.addEventListener('livewire:navigated', () => {
    const { heard } = document.body.dataset;
    [missed, asking].forEach((parts) => parts.clear());
    if (heard) still().since = Number(heard);
    else hears([]);
});
