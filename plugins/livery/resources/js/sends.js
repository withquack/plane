/*
 * What this tab sends up to a server from one of its screens: files, from Files (uploads.js), and what a plugin's screen
 * sends, as Worlds a world and Add-ons an add-on. It goes on while its reader is on another screen, as that comes in the
 * page's place, also where the page is led there by itself. Each is said there under the server's name, until the screen it is
 * sent from is opened (server-head.blade.php). While any is on its way the browser asks before the tab is closed, what leads
 * out of QuackPlane opens in a tab of its own, and the screen stays on: a phone whose screen is off sends nothing, and a
 * computer that is left alone goes to sleep.
 *
 *     window.Livery.sends('worlds', {
 *         head: (server) => ['Sending ', 'Smol Pond', ': 45%'],   // by the server's uuid, '' for nothing
 *         going: () => true,                                      // to any server
 *     });
 *
 * What is said has its name in the middle, as a long one is what is cut short there, and never how far it is.
 *
 * A screen goes by its word in its address. Alpine asks both again as what they read changes, so that is kept where it follows
 * it: in a store, or in Alpine.reactive. And window.Livery.download(url) is the way to an address that downloads, which the
 * browser would ask about as well.
 */

const store = {
    by: {},
    /** While an address that downloads is asked for, which doesn't leave the page, though the browser asks as if it did. */
    downloading: false,

    head(screen, server) {
        return this.by[screen]?.head(server) ?? '';
    },

    going() {
        return Object.values(this.by).some(({ going }) => going());
    },
};

const kept = () => window.Alpine?.store('liverySends') ?? store;

/** A script may say so before Alpine has started, or on a page that came later. */
export const sends = (screen, source) => {
    kept().by[screen] = source;
};

/* ---- While any is on its way -------------------------------------------------------------------------------------- */

let sending = false;

export const download = (url) => {
    kept().downloading = true;
    window.location.assign(url);
    setTimeout(() => (kept().downloading = false), 2000);
};

/** What the browser asks about before the page is left, unless it is only to download something. Chrome before 119 goes by returnValue. */
export const asksOf = (event) => {
    if (kept().downloading) return;
    event.preventDefault();
    event.returnValue = true;
};

/** The screen, kept on. The browser lets go of it as the tab is hidden, and may refuse it, as with the battery low. */
let light = null;
const lightUp = () => {
    light = sending && !document.hidden ? navigator.wakeLock?.request('screen').catch(() => null) : null;
};
document.addEventListener('visibilitychange', () => document.hidden || lightUp());

const minds = (going) => {
    if (going === sending) return;
    sending = going;
    if (going) {
        window.addEventListener('beforeunload', asksOf);
        lightUp();
        return;
    }
    window.removeEventListener('beforeunload', asksOf);
    light?.then((lock) => lock?.release());
    light = null;
};

document.addEventListener(
    'click',
    ({ target }) => {
        const link = sending && target instanceof Element ? target.closest('a[href^="http"]') : null;
        if (link && link.origin !== window.location.origin) link.target = '_blank';
    },
    { capture: true },
);

// A tab that was open as QuackPlane was updated goes on with the one it has, which knows what is on its way (fresh.blade.php).
const start = () => {
    if (window.Alpine.store('liverySends')) return;
    window.Alpine.store('liverySends', store);
    window.Alpine.effect(() => minds(kept().going()));
};
if (window.Alpine) start();
else document.addEventListener('alpine:init', start);

/* ---- Led elsewhere ------------------------------------------------------------------------------------------------ */

/**
 * A server that is restored, set up or suspended has few of its screens open: from another, what is asked for next leads to
 * its console, or, for staff who have it no more, to their servers.
 */
const watching = () =>
    window.Livewire.interceptRequest(({ onRedirect }) =>
        onRedirect(({ url, preventDefault }) => {
            const to = new URL(url, window.location.href);
            if (to.origin !== window.location.origin || !/^\/(all|server\/.*)?$/.test(to.pathname)) return;
            preventDefault();
            window.Livewire.navigate(to.href);
        }),
    );
if (window.Livewire) watching();
else document.addEventListener('livewire:init', watching);

window.Livery = { ...window.Livery, sends, download };
