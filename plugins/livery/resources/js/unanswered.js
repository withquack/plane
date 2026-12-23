/*
 * What QuackPlane is asked for and doesn't answer, on every page, as while it is put out anew or once the connection is
 * gone (design.md, Behavior): a press is answered in words where it was pressed, never by a window over the page with
 * whatever came instead, or by a question of the browser's, which are Livewire's own.
 *
 * The words stand under what was pressed until the reader presses something else: at once where no answer can come any
 * more, and after ten seconds where there is none yet, when it can be pressed again. The wait for the first answer is
 * given up then, as Livewire sends nothing more until it is there. A link says so too: Livewire's go nowhere, and say
 * nothing, while there is no answer.
 *
 * What the page asks for by itself says nothing and is asked for again: Livewire's polls are, and what is asked for as a
 * part is first shown (wire:init) is from here. A page whose session is over, or that isn't its reader's any more, as once
 * they are off the server's staff, is loaded again, and says it itself, unless something in it isn't saved yet: whatever
 * has the browser ask before that is left (beforeunload) keeps it from this too, and its script says so where it is saved.
 *
 * What a page's own script asks for as something is pressed is answered here too, unless the script says it itself: the
 * part of the page that does so has data-answers, and a line with x-meanwhile (meanwhile.js) says it for its method.
 */
import { saysOf } from './silent.js';

const GIVES_UP = 10000;
/** How long until what a part asks for as it is first shown is asked for again, in milliseconds, and until a page that turned something away is looked at again. */
const ASKS_AGAIN = 5000;
const LOOKS_AGAIN = 30000;
/** Between what was pressed and the words, in pixels, and from the sides of the window. */
const APART = 4;
const ASIDE = 16;
/** As tall as something may be for the words to stand under it, where what was pressed in it isn't in sight any more. */
const LOW = 160;

/* ---- Said under what was pressed -------------------------------------------------------------------------------- */

const shown = (element) => element.isConnected && element.getClientRects().length > 0;

/** What was pressed and all it stands in, from the nearest out: one in a menu that closed is answered at what opens the menu. */
const wayOf = (pressed) => {
    const way = [];
    for (let one = pressed; one && one !== document.body; one = one.parentElement) way.push(one);
    return way;
};

let said = null;

const hush = () => {
    said?.over.abort();
    said?.line.remove();
    said = null;
};

const say = (words, way, action = null) => {
    hush();
    // On another page by now: it was pressed on the one before.
    if (!way.at(-1).isConnected) return;
    const line = document.createElement('p');
    line.className = 'lv-unanswered';
    line.setAttribute('role', 'alert');
    line.textContent = words;

    const stand = () => {
        // What it opened may stand in its place, as on a phone: there it is said under the title.
        const [pressed] = way;
        const at = shown(pressed) ? pressed : (way.find((one) => shown(one) && one.offsetHeight <= LOW) ?? [...document.querySelectorAll('main :is(h1, h2, h3)')].find(shown));
        if (!at) return hush();
        line.classList.toggle('lv-unanswered-over', !!at.closest('.fi-modal, dialog'));
        const { left, right, top, bottom } = at.getBoundingClientRect();
        const { offsetWidth: width, offsetHeight: height } = line;
        // From where it starts, or up to where it ends, whichever is in the window; and over it where there is room there
        // alone, as for a button at the window's foot.
        const most = document.documentElement.clientWidth - ASIDE - width;
        const under = bottom + APART + height <= window.innerHeight || top < APART + height;
        line.style.left = `${Math.round(Math.max(ASIDE, Math.min(left <= most ? left : right - width, most)) + window.scrollX)}px`;
        line.style.top = `${Math.round((under ? bottom + APART : top - APART - height) + window.scrollY)}px`;
    };

    const over = new AbortController();
    const { signal } = over;
    said = { line, over, stand, action };
    // Until the reader does something else: presses anything, writes on, leaves, or presses Escape.
    document.addEventListener('click', ({ target }) => line.contains(target) || hush(), { capture: true, signal });
    document.addEventListener('input', hush, { capture: true, signal });
    document.addEventListener('keydown', ({ key }) => key === 'Escape' && hush(), { capture: true, signal });
    document.addEventListener('livewire:navigating', hush, { signal });
    // It stays with what was pressed, whatever moves that.
    document.addEventListener('scroll', stand, { capture: true, passive: true, signal });
    window.addEventListener('resize', stand, { signal });
    const sized = new ResizeObserver(stand);
    const sighted = new IntersectionObserver(stand);
    sized.observe(document.body);
    sighted.observe(way[0]);
    signal.addEventListener('abort', () => {
        sized.disconnect();
        sighted.disconnect();
    });

    document.body.append(line);
    stand();
};

/* ---- Who asked -------------------------------------------------------------------------------------------------- */

/** What is being pressed, until all that the press does at once is done. */
let pressing = null;
for (const press of ['click', 'mouseup', 'keydown', 'submit', 'change', 'input']) {
    document.addEventListener(
        press,
        ({ target }) => {
            if (!(target instanceof Element)) return;
            pressing = target.closest('a, button, input, select, textarea, summary, label, [role="button"], [tabindex]');
            setTimeout(() => (pressing = null));
        },
        true,
    );
}

/**
 * Words under what is being pressed, for a page's script that asks by itself and has no room of its own for them in sight:
 * called with words to say them there, and with none once it is answered. There is none while nothing is being pressed.
 */
export const under = () => {
    if (!pressing) return null;
    const way = wayOf(pressing);
    let mine = null;
    return (words = '') => {
        if (words) {
            say(words, way);
            mine = said;
        } else if (mine && said === mine) {
            hush();
        }
    };
};

/** Whether an action was pressed for, not asked for by the page itself. An event has what it was sent from, pressed or not, and no directive. */
const isPressed = ({ metadata, origin }) => metadata.type !== 'poll' && !!(origin?.directive || pressing);

/** Where it was pressed for, or nothing, where something else says that it isn't answered. */
const pressedFor = ({ component, name, origin }) => {
    if (component.el.querySelector(`[x-meanwhile\\:${CSS.escape(name.toLowerCase())}]`)) return null;
    if (!origin?.directive) return pressing.closest('[data-answers]') ? null : wayOf(pressing);
    // A form is answered at the button that sends it.
    const { el, targetEl } = origin;
    return wayOf(targetEl ?? (el.matches('form') ? el.querySelector('[type="submit"]') : null) ?? el);
};

/* ---- The page itself -------------------------------------------------------------------------------------------- */

/** Whether the page is still there for its reader, where something in it is turned away: looked at once for all of it. */
let looking = null;
const isHere = () =>
    (looking ??= fetch(window.location.href, { method: 'HEAD', cache: 'no-store' })
        .then(
            ({ ok, status, redirected }) => (ok ? !redirected : ![403, 404, 410].includes(status)),
            () => true,
        )
        .finally(() => setTimeout(() => (looking = null), LOOKS_AGAIN)));

/**
 * What an answer of this number makes of the page. One whose session is over, or that isn't its reader's any more, is
 * loaded again and says it itself ('goes'), unless something in it isn't saved yet ('stays'). Any other is as it was.
 */
const becomes = async (status) => {
    if (![401, 403, 404, 419].includes(status) || ((status === 403 || status === 404) && (await isHere()))) return 'is';
    if (!window.dispatchEvent(new Event('beforeunload', { cancelable: true }))) return 'stays';
    window.location.reload();
    return 'goes';
};

/** What is under way as the reader leaves for a page elsewhere is given up by the browser: nothing to say. It asks as something is downloaded, too. */
let leaving = false;
window.addEventListener('beforeunload', ({ isTrusted }) => {
    if (!isTrusted) return;
    leaving = true;
    setTimeout(() => (leaving = false), 3000);
});

/* ---- What Livewire asks for ------------------------------------------------------------------------------------- */

/** What was pressed for more than ten seconds ago, and has no answer. */
const late = new Set();
/** The part something is asked for again for, while it is. */
let again = null;

/** Asked for as a part is first shown, and again until there is an answer, while that part is there and in sight. */
const askAgain = ({ component, name, params }, part) =>
    setTimeout(() => {
        if (!part.isConnected) return;
        if (document.hidden) return askAgain({ component, name, params }, part);
        again = part;
        component.$wire.$call(name, ...params);
        again = null;
    }, ASKS_AGAIN);

const watching = () => {
    window.Livewire.interceptRequest(({ onError }) =>
        onError(({ response: { status }, preventDefault }) => {
            preventDefault();
            becomes(status);
        }),
    );

    window.Livewire.interceptAction(({ action, onError, onFailure, onFinish }) => {
        const first = action.origin?.directive?.value === 'init' ? action.origin.el : again;
        if (first) {
            onFailure(() => askAgain(action, first));
            onError(({ response: { status } }) => (status < 400 || status >= 500) && askAgain(action, first));
            return;
        }

        if (!isPressed(action)) return;
        // Whoever says that it isn't answered: until it is given up, what is pressed next isn't sent. What waited behind it
        // goes then, so which was sent is found before any is given up.
        const sent = [...late].filter((one) => one.component === action.component).map((one) => one.message);
        for (const message of sent) message?.cancel();
        const way = pressedFor(action);
        let unanswered = false;
        const waits = setTimeout(() => {
            late.add(action);
            if (!way) return;
            ['aria-disabled', 'disabled'].forEach((mark) => way[0].removeAttribute(mark));
            say(saysOf(), way, action);
        }, GIVES_UP);
        onFinish(() => {
            clearTimeout(waits);
            late.delete(action);
            // Answered after all.
            if (!unanswered && said?.action === action) hush();
        });
        if (!way) return;
        onFailure(() => {
            unanswered = true;
            if (!leaving) say(saysOf(), way);
        });
        onError(async ({ response: { status } }) => {
            unanswered = true;
            hush();
            const page = await becomes(status);
            if (page !== 'goes') say(saysOf(status, page === 'stays'), way);
        });
    });

    window.Livewire.hook('morphed', () => said?.stand());

    // An answer to a part of a page that another has taken the place of by then has nowhere to be drawn.
    window.Livewire.interceptMessage(({ message, onSuccess }) =>
        onSuccess(({ payload }) => {
            if (!message.component.el.isConnected) delete payload.effects.html;
        }),
    );
};
if (window.Livewire) watching();
else document.addEventListener('livewire:init', watching);

/* ---- Links ------------------------------------------------------------------------------------------------------ */

let leads = null;
/** The page a link led to that didn't come in ten seconds: pressed again, the browser asks for it itself. */
let missed = '';

document.addEventListener('livewire:navigate', (event) => {
    clearTimeout(leads);
    const { cached, url } = event.detail;
    if (cached) return;
    if (missed === url.href) {
        event.preventDefault();
        window.location.assign(url.href);
        return;
    }
    if (!pressing) return;
    const way = wayOf(pressing);
    leads = setTimeout(() => {
        if (event.defaultPrevented) return;
        missed = url.href;
        say(saysOf(), way);
    }, GIVES_UP);
});
document.addEventListener('livewire:navigating', () => {
    clearTimeout(leads);
    missed = '';
});
