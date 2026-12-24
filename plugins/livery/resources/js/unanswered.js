/*
 * What QuackPlane is asked for and doesn't answer, on every page, as while it is put out anew or once the connection is
 * gone (design.md, Behavior): a press is answered in words where it was pressed, never by a window over the page with
 * whatever came instead, or by a question of the browser's, which are Livewire's own.
 *
 * They are said at once where no answer can come any more, and after ten seconds where there is none yet, when it can be
 * pressed again: in the line there is for its answer, or, where none is in sight, as for Start in a server's head, on a card
 * laid over the page right under what was pressed. There they stay until the reader presses something else. Nothing is done
 * later by itself, as its reader has read by then that it wasn't: the wait for the first answer is given up as something else
 * is pressed, as Livewire sends nothing more until it is there, and what waited behind it isn't sent at all. A box that was
 * ticked is as it was before, and so is a choice from a list. Where it was done all the same, and only its answer was lost,
 * its part is drawn anew as soon as QuackPlane is there (still.js), and once that shows it, nothing says to try again, as that
 * would undo it.
 *
 * A link says so too: Livewire's go nowhere, and say nothing, while there is no answer, and once the browser is offline they
 * would lead to its own page for that, with this one gone.
 *
 * What the page asks for by itself says nothing and is asked for again: Livewire's polls are, and what is asked for as a
 * part is first shown (wire:init) is from here. A page whose session is over, or that isn't its reader's any more, as once
 * they are off the server's staff, is loaded again, and says it itself, unless something in it isn't saved yet: whatever
 * has the browser ask before that is left (beforeunload) keeps it from this too, and its script says so where it is saved.
 *
 * What a page's own script asks for as something is pressed is answered here too, unless the script says it itself: the
 * part of the page that does so has data-answers, and a line with x-meanwhile (meanwhile.js) says it for its method.
 */
import { sayIn } from './silent.js';
import { giveUp, isLate, isThere, look } from './still.js';

const GIVES_UP = 10000;
/** How long the page a link leads to may take before QuackPlane is asked whether it is there, and how long what may be done all the same is looked for before it is said. */
const LOOKS = 1000;
/** How long until what a part asks for as it is first shown is asked for again, in milliseconds, and until a page that turned something away is looked at again. */
const ASKS_AGAIN = 5000;
const LOOKS_AGAIN = 30000;
/** Between what was pressed and the words, in pixels, and from the sides of the window. */
const APART = 4;
const ASIDE = 16;
/** As tall as something may be for the words to stand under it, where what was pressed in it isn't in sight any more. */
const LOW = 160;
/** What the bar over a page takes of the window, in pixels, and how wide a line has to be to hold the words. */
const BAR = 48;
const WIDE = 40;
/** The lines there are for answers: by a panel's button, and over a list; and those of a plugin's own look. */
const ANSWERS = '.lv-answer, .lv-went, [data-answer]';

/* ---- Said where it was pressed ---------------------------------------------------------------------------------- */

const shown = (element) => element.isConnected && element.getClientRects().length > 0;

/** What was pressed and all it stands in, from the nearest out: one in a menu that closed is answered at what opens the menu. */
const wayOf = (pressed) => {
    const way = [];
    for (let one = pressed; one && one !== document.body; one = one.parentElement) way.push(one);
    return way;
};

let said = null;

const hush = () => {
    const last = said;
    said = null;
    last?.over.abort();
    last?.leave();
};

/** One kept for whoever hears the page alone is none. */
const isLine = (line) => line.checkVisibility() && !line.matches('.fi-sr-only');
const inSight = (line) => {
    const { top, bottom } = line.getBoundingClientRect();
    // What is in a panel that has the window's height goes by itself (beside.js).
    const held = line.closest('[data-held]')?.getBoundingClientRect() ?? { top: BAR, bottom: window.innerHeight };
    return line.clientWidth > WIDE && top >= Math.max(BAR, held.top) && bottom <= Math.min(window.innerHeight, held.bottom);
};

/**
 * The line there is for the answer to what was pressed: the nearest in its panel, after it if there is one there. A row that
 * opens something names its own, in the panel that opens beside the list (data-opening), or has none, as what is said over a
 * list is said of what has gone from it. Nor has what stands in a panel's head that says something itself, such as when, or
 * in a question asked in place.
 */
const lineOf = (pressed) => {
    if (pressed.dataset.opening !== undefined || pressed.matches('.lv-opens')) return document.getElementById(pressed.dataset.opening);
    if (pressed.closest('.lv-panel-head')?.querySelector('[role="status"]')) return null;
    for (let part = pressed.parentElement; part && part.localName !== 'main'; part = part.parentElement) {
        const lines = [...part.querySelectorAll(ANSWERS)].filter(isLine);
        if (lines.length) return lines.find((line) => pressed.compareDocumentPosition(line) & Node.DOCUMENT_POSITION_FOLLOWING) ?? lines.at(-1);
        if (part.matches('section, header, .lv-panel, .lv-log-foot, [x-question]')) return null;
    }
    return null;
};

/** In that line, in the place of what it had, and of the hint beside its button; or nothing, where that isn't in sight with the words in it. */
const inLine = (line, write) => {
    const wrong = line.classList.contains('lv-wrong');
    const refused = line.hasAttribute('data-refused');
    const hints = [...line.parentElement.children].filter((one) => one !== line && one.matches('.lv-act > p.lv-helper') && !one.hidden);
    let had = [];
    let mine = [];
    const isMine = () => mine.every((one) => one.parentNode === line);
    const fill = () => {
        had = [...line.childNodes];
        write(line);
        mine = [...line.childNodes];
        line.classList.add('lv-wrong');
        line.toggleAttribute('data-refused', true);
        hints.forEach((hint) => (hint.hidden = true));
    };
    const leave = () => {
        hints.forEach((hint) => (hint.hidden = false));
        if (!isMine()) return;
        line.replaceChildren(...had);
        line.classList.toggle('lv-wrong', wrong);
        line.toggleAttribute('data-refused', refused);
    };
    const text = line.textContent;
    fill();
    if (!inSight(line)) {
        leave();
        return null;
    }
    return {
        leave,
        isIn: (target) => !!line.querySelector('button')?.contains(target),
        // Its part draws it anew with what it had, and the words stand in it again; or with another answer, which stays.
        stand: () => {
            if (isMine()) return;
            if (line.isConnected && line.textContent.trim() === text.trim()) fill();
            else hush();
        },
    };
};

/** On a card over the page, right under what was pressed, wherever that goes. */
const onCard = (way, write, signal) => {
    const line = document.createElement('p');
    line.className = 'lv-unanswered';
    line.setAttribute('role', 'alert');
    write(line);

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

    // By keys, a press in the words is the next after what was pressed, though they are the last on the page.
    const press = line.querySelector('button');
    if (press) {
        document.addEventListener(
            'keydown',
            (event) => {
                const [from, to] = event.shiftKey ? [press, way[0]] : [way[0], press];
                if (event.key !== 'Tab' || event.altKey || event.ctrlKey || event.metaKey || document.activeElement !== from) return;
                event.preventDefault();
                to.focus();
            },
            { capture: true, signal },
        );
    }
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
    return { stand, leave: () => line.remove(), isIn: (target) => line.contains(target) };
};

/** Says it there: words, or what of an answer with this number, or with none; for what was pressed for, with whether it was out of use as it was. */
const say = (way, { words = '', status = 0, unsaved = false, action = null, out = false }) => {
    hush();
    // On another page by now: it was pressed on the one before.
    if (!way.at(-1).isConnected) return;
    const [pressed] = way;
    const write = (line) => (words ? (line.textContent = words) : sayIn(line, status, unsaved));
    const over = new AbortController();
    const { signal } = over;
    const line = shown(pressed) ? lineOf(pressed) : null;
    const mine = (said = { over, action, pressed, stood: '', ...((line && inLine(line, write)) ?? onCard(way, write, signal)) });
    // How it stands, for whether it is another later, once a choice that is taken back is as it was.
    if (action) setTimeout(() => (mine.stood = standing(pressed, out)));
    // Until the reader does something else: presses anything, writes on, leaves, or presses Escape.
    document.addEventListener('click', ({ target }) => mine.isIn(target) || hush(), { capture: true, signal });
    document.addEventListener('input', hush, { capture: true, signal });
    document.addEventListener('keydown', ({ key }) => key === 'Escape' && hush(), { capture: true, signal });
    document.addEventListener('livewire:navigating', hush, { signal });
    mine.stand();
};

/* ---- Who asked -------------------------------------------------------------------------------------------------- */

const PRESSED = 'a, button, input, select, textarea, summary, label, [role="button"], [tabindex]';

/** What is being pressed, until all that the press does at once is done. */
let pressing = null;
for (const press of ['click', 'mouseup', 'keydown', 'submit', 'change', 'input']) {
    document.addEventListener(
        press,
        ({ target, submitter }) => {
            if (!(target instanceof Element)) return;
            // A form is sent by its button, by Enter in a field too.
            pressing = (submitter ?? target).closest(PRESSED);
            setTimeout(() => (pressing = null));
        },
        true,
    );
}

/** The box pressed last, where it was neither ticked nor not: the press itself takes that from it. */
let mixed = null;
for (const press of ['pointerdown', 'keydown']) {
    document.addEventListener(
        press,
        ({ target }) => {
            const box = target instanceof Element ? target.closest(PRESSED) : null;
            mixed = [box, box?.control].find((one) => one?.indeterminate) ?? null;
        },
        true,
    );
}

/**
 * Words where something is being pressed, or for something else, for a page's script that asks by itself and doesn't say them:
 * called with words, or with the number of an answer, 0 where there is none, to say them there, and with nothing once it is
 * answered, or pressed again. There is none while nothing is being pressed.
 */
export const under = (pressed = pressing) => {
    if (!pressed) return null;
    const way = wayOf(pressed);
    return (what = '', unsaved = false) => {
        if (what !== '') say(way, typeof what === 'number' ? { status: what, unsaved } : { words: what });
        else if (said?.pressed === pressed) hush();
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

/* ---- As it was before, or done after all ------------------------------------------------------------------------- */

/** Whether an action is a field's that Livewire has the value of, and is asked for as that changes; and whether that is written, not chosen. */
const isField = ({ origin }) => origin?.directive?.value === 'model';
const isWritten = (action, field) => isField(action) && field.matches('textarea, input:not([type="checkbox"], [type="radio"])');

/** A box or a list as QuackPlane has it. */
const asKept = ({ component, origin }) => {
    const { expression } = origin.directive;
    component.$wire.$set(expression, structuredClone(expression.split('.').reduce((all, name) => all?.[name], component.canonical)), false);
};

/**
 * Takes back a choice that wasn't answered, as its part would send it with whatever it asks for next. What is written in a
 * field stays there and does go with it: nobody writes it again.
 */
const takeBack = (action, field) => {
    if (isField(action)) {
        if (!isWritten(action, field)) asKept(action);
    } else if (action.origin?.directive?.value === 'change' && field.type === 'checkbox') {
        field.checked = !field.checked;
        field.indeterminate = field === mixed;
    }
};

const isOut = (pressed) => pressed.disabled || pressed.getAttribute('aria-disabled') === 'true';
/** How what was pressed stands: it was done if it stands otherwise once its part is drawn anew, or is gone. */
const standing = (pressed, out = isOut(pressed)) => [pressed.textContent.trim(), pressed.checked, pressed.value, out].join('\n');
const isDone = (action, pressed, stood) => !pressed.isConnected || isWritten(action, pressed) || standing(pressed) !== stood;

/* ---- What Livewire asks for ------------------------------------------------------------------------------------- */

/** What was pressed for and has no answer yet: each is what gives it up, at once where none can come any more. */
const unanswered = new Set();
window.addEventListener('offline', () => unanswered.forEach((givesUp) => givesUp(true)));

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

    window.Livewire.interceptAction(({ action, onSuccess, onError, onFailure, onFinish }) => {
        const first = action.origin?.directive?.value === 'init' ? action.origin.el : again;
        if (first) {
            let lost = false;
            onFailure(() => (lost = true));
            onError(({ response: { status } }) => (lost = status < 400 || status >= 500));
            // Or it was given up, as something else was pressed or QuackPlane is there again (still.js).
            onFinish(() => (lost || action.message?.isCancelled()) && askAgain(action, first));
            return;
        }

        if (!isPressed(action)) return;
        // Whoever says that it isn't answered: until it is given up, what is pressed next isn't sent.
        giveUp([action.component]);
        const way = pressedFor(action);
        const out = !!way && isOut(way[0]);
        /** Whether it is said already, with a choice taken back. */
        let told = false;
        const givesUp = (gone = false) => {
            unanswered.delete(givesUp);
            // One that waited behind another wasn't sent, and isn't once that is given up.
            if (!action.message) {
                action._fire = null;
                action.cancel();
            } else if (gone) {
                action.message.cancel();
            }
            isLate(action.component);
            if (!way) return;
            told = true;
            takeBack(action, way[0]);
            ['aria-disabled', 'disabled'].forEach((mark) => way[0].removeAttribute(mark));
            say(way, { action, out });
        };
        unanswered.add(givesUp);
        const waits = setTimeout(givesUp, GIVES_UP);
        onFinish(() => {
            clearTimeout(waits);
            unanswered.delete(givesUp);
        });
        if (!way) return;
        onSuccess(() => {
            // Answered after all, with the choice that was taken back.
            if (told && isField(action) && !isWritten(action, way[0])) asKept(action);
            if (said?.action === action) hush();
        });
        /** It may be done all the same, with only its answer lost, so its part is looked at first, for a second at most. */
        const fails = async (status) => {
            takeBack(action, way[0]);
            const before = said;
            await new Promise((done) => setTimeout(done));
            const stood = standing(way[0], out);
            const drawn = navigator.onLine && (await Promise.race([look(), new Promise((done) => setTimeout(done, LOOKS))]));
            if (leaving || said !== before || (drawn && isDone(action, way[0], stood))) return;
            say(way, { status, action, out });
        };
        onFailure(() => told || fails(0));
        onError(async ({ response: { status } }) => {
            if (status < 400 || status >= 500) return told || fails(status);
            if (!told) takeBack(action, way[0]);
            hush();
            const page = await becomes(status);
            if (page !== 'goes') say(way, { status, unsaved: page === 'stays' });
        });
    });

    window.Livewire.hook('morphed', () => said?.stand());

    window.Livewire.interceptMessage(({ message, onSuccess, onFinish }) => {
        let drawn = false;
        // An answer to a part of a page that another has taken the place of by then has nowhere to be drawn.
        onSuccess(({ payload }) => {
            if (!message.component.el.isConnected) delete payload.effects.html;
            else drawn = true;
        });
        // Drawn anew, it may show that what wasn't answered was done.
        onFinish(() => drawn && setTimeout(() => said?.stood && isDone(said.action, said.pressed, said.stood) && hush()));
    });
};
if (window.Livewire) watching();
else document.addEventListener('livewire:init', watching);

/* ---- Links ------------------------------------------------------------------------------------------------------ */

/** The link that was pressed last, while its page isn't there. */
let led = null;
/** The page a link led to that didn't come: pressed again, the browser asks for it itself, once QuackPlane is there. */
let missed = '';

document.addEventListener('livewire:navigate', (event) => {
    const { cached, url } = event.detail;
    led = null;
    if (cached || !pressing) return;
    const way = wayOf(pressing);
    if (!navigator.onLine) {
        event.preventDefault();
        say(way, {});
        return;
    }
    const mine = (led = {});
    const says = () => {
        if (led !== mine) return;
        led = null;
        missed = url.href;
        say(way, {});
    };
    if (missed === url.href) {
        event.preventDefault();
        isThere().then((there) => (there && led === mine ? window.location.assign(url.href) : says()));
        return;
    }
    setTimeout(async () => {
        if (event.defaultPrevented) led = null;
        else if (led === mine && !(await isThere())) says();
    }, LOOKS);
    setTimeout(says, GIVES_UP);
});
document.addEventListener('livewire:navigating', () => {
    led = null;
    missed = '';
});
