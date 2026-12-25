/*
 * Where the focus is, on every page, as the drawing has it (drawings/plane, scripts/screens.ts in design; its rule is
 * design.md's, under Navbar, focus and keys):
 *
 * It is never lost. What was pressed keeps it, and where that goes, with the press or later as something changes by
 * itself, it goes to what came in its place, such as Force stop in Stop's or "On the server" in Add's, or else to the last
 * button of the row it was in, where that stays (data-row), or to the title over it. A screen that knows better gives it itself
 * (goTo, giveNth), and has it go on to the next in a list where one has gone from it (goesOn).
 *
 * A question asked in place, x-question, has it on its answer or in its field, and gives it back to the button it was
 * asked from once it is closed. Escape is its Cancel. While it is open its answer is the one next thing, so data-question
 * on <html> has every other orange button give the orange up (screens.css, and each plugin's own buttons).
 *
 * One press is one press: neither the second click of a double-click, nor a second press by key right after the first, nor a
 * key held down presses what the first brought. What it comes to is seen: a field at fault has the focus, and an answer under
 * the window's foot is brought into sight. Where it brings something in over what was pressed, that stays where it is.
 *
 * Livewire draws a part of the page again after each press, at times with a new button where the same one was, so a
 * button is known by what it says and does, not by being the same element. `disabled` takes the focus from a button, so
 * one that a press puts out of use has aria-disabled in its place: it looks the same, and a press on it does nothing.
 */

/** What of an element's changes while it is the same one: how it looks and stands, not what it is, and the marks Livewire and Alpine leave on it. */
const CHANGES = [
    ...['class', 'style', 'hidden', 'disabled', 'tabindex', 'value', 'checked', 'readonly'],
    ...['aria-current', 'aria-disabled', 'aria-expanded', 'aria-invalid', 'aria-busy'],
    ...['data-loading', 'data-current', 'data-has-alpine-state'],
];
/** How long a button that works may be out of use before the focus goes on without it, in milliseconds, and how long until what it asks for is on its way. */
const PATIENCE = 12000;
const SENDING = 100;

/** What another has the place of for now, as Upload while files go up, keeps its room and isn't there. */
const unseen = (element) => getComputedStyle(element).visibility === 'hidden';

/** Whether it is on the page and has something in it to see, so it can have the focus. */
const shown = (element) => element instanceof HTMLElement && element.isConnected && element.offsetHeight > 0 && !unseen(element);

const inUse = (element) => !element.disabled && element.getAttribute('aria-disabled') !== 'true' && getComputedStyle(element).pointerEvents !== 'none';

/** Whether nothing has the focus. What was just hidden has it in name only, until the browser draws the page again. */
const nowhere = () => {
    const one = document.activeElement;
    return !one || one === document.body || one.checkVisibility?.() === false || unseen(one);
};

/** The focus given to something: to words too, such as a title, which a reader who hears the page is then read. */
const give = (element) => {
    element.focus({ preventScroll: true });
    if (document.activeElement === element) return;
    element.tabIndex = -1;
    element.focus({ preventScroll: true });
};

/** As little as it takes to have it in sight. In a panel that stays where it is until its list is through (beside.js), the page has to go some more. */
const intoSight = (element) => {
    for (let stood = null, times = 0; stood !== window.scrollY && times < 4; times += 1) {
        stood = window.scrollY;
        element.scrollIntoView({ block: 'nearest', behavior: 'instant' });
    }
};

/** What a button says and does. The log has a name, and is the same one whatever is written in it. */
const sayOf = (element) =>
    [element.tagName, ...[...element.attributes].filter(({ name }) => !CHANGES.includes(name)).map(({ name, value }) => `${name}=${value}`).sort(), element.getAttribute('role') === 'log' ? '' : element.textContent.trim()].join('\n');

/**
 * Where a button stands: what it stands in, from the nearest out, with what was shown in each, as what is new there later
 * has come in its place; and the panel it is in. A field that its label is over, as Upload is, stands where that does.
 */
const spotOf = (button) => {
    const within = [];
    for (let group = (button.closest('label') ?? button).parentElement; group && group !== document.body; group = group.parentElement) {
        within.push({ group, beside: [...group.children].filter(shown) });
    }
    return { button, says: sayOf(button), within, panel: button.closest('section') };
};

/** The button itself, or the same one drawn again. One that has become another, out of use, is neither: Force stop once the server has stopped. */
const still = ({ button, says }) =>
    shown(button) && (inUse(button) || sayOf(button) === says) ? button : [...document.querySelectorAll(button.tagName)].find((one) => shown(one) && sayOf(one) === says);

const titleIn = (part) => [...(part?.querySelectorAll('h1, h2, h3') ?? [])].find(shown);

/** Its panel, drawn again or not: each has its title's name. */
const panelOf = ({ panel }) => {
    if (!panel || panel.isConnected) return panel;
    const by = panel.getAttribute('aria-labelledby');
    return by ? document.querySelector(`section[aria-labelledby="${CSS.escape(by)}"]`) : null;
};

/** The last button of the row it was in, where that is there still and somebody else's: whoever was invited has it once they have joined. */
const lastInRow = ({ within }) =>
    [...(within.find(({ group }) => group.isConnected && group.matches('[data-row]'))?.group.querySelectorAll('button') ?? [])].filter((one) => shown(one) && inUse(one)).at(-1);

/** What says how it goes, nearest to where it was: that is the same panel all along, whatever it says by now, so nothing new has come. */
const tellsOf = ({ within }) =>
    within.map(({ group }) => [...group.children].find((one) => one.matches('section[role="status"], section[role="alert"]') && shown(one))).find((one) => one);

/** What it went to last by itself, as what had it was gone, or for no longer than something is looked at: nobody chose that. */
let fallen = null;

/**
 * Back to the button, or on to what is there instead: to its title, where it has one. A server's head has none, so there any
 * button will do, one in use before one that isn't yet, as Start is a moment after a stop.
 */
const giveBack = (spot) => {
    const button = still(spot);
    if (button && !button.disabled) return give(button);
    const there = (group) => [...group.children].filter((one) => shown(one) && !one.disabled);
    const came = spot.within.map(({ group, beside }) => there(group).find((one) => inUse(one) && !beside.includes(one)));
    const [own, ...further] = came;
    const panel = panelOf(spot);
    const beside = panel || !spot.within.length ? [] : there(spot.within[0].group);
    const next = own ?? lastInRow(spot) ?? titleIn(panel) ?? beside.find(inUse) ?? beside[0] ?? further.find((one) => one) ?? tellsOf(spot) ?? titleIn(document.querySelector('main'));
    if (!next) return;
    const title = titleIn(next);
    // A panel that is being read has its title once it is, and then that has the focus.
    if (!title && asked && next.querySelector('h1, h2, h3')) return void setTimeout(look, SENDING / 2);
    // A label over a field of its own, as Upload is: the field is what is pressed.
    fallen = title ?? next.control ?? next;
    give(fallen);
};

/* ---- Never lost ------------------------------------------------------------------------------------------------- */

/** What had the focus last, until the reader lets go of it. */
let had = null;
/** What was pressed last, by pointer or by key, and what had the focus then: what a question that opens is asked from. */
let pressed = null;
/** How many requests of Livewire's are under way. */
let asked = 0;
/** How many places a screen is about to give it to by itself, a moment from now, and how many it has given it to. */
let promised = 0;
let given = 0;

const settle = () => {
    if (!had || !nowhere() || promised) return;
    const button = still(had);
    if (button?.disabled) {
        had.since ??= Date.now();
        if (Date.now() - had.since < (asked ? PATIENCE : SENDING)) return setTimeout(look, SENDING / 2);
    }
    // There and in use, the reader let go of it, unless it was out of use for a while, or is drawn anew.
    if (button && !button.disabled && button === had.button && !had.since) had = null;
    else giveBack(had);
};

let due = false;
/** Looks once the press is over and what it brings up is there: x-show shows a moment later. */
const look = () => {
    if (due || !had || !nowhere()) return;
    // Hidden, if only for a moment, it wasn't its reader who let go of it.
    if (!shown(had.button)) had.since ??= Date.now();
    due = true;
    setTimeout(() =>
        setTimeout(() => {
            due = false;
            settle();
        }),
    );
};

document.addEventListener('focusin', ({ target }) => {
    if (target instanceof HTMLElement && target !== document.body) had = spotOf(target);
});
document.addEventListener('focusout', ({ relatedTarget }) => relatedTarget || setTimeout(look));
// Not every browser says that what had it was taken away or put out of use.
new MutationObserver(look).observe(document, { subtree: true, childList: true, attributes: true, attributeFilter: ['disabled', 'hidden', 'style', 'class'] });
// The reader does something else while it is nowhere: it is theirs.
document.addEventListener('pointerdown', () => nowhere() && (had = null), true);

/** What a page's own script has stay where it is, whatever the answer to what it asks for next brings in over it. */
let named = null;
const stays = (element) => (named = element);

const drawing = () => {
    // Over once it has drawn, and its form is in use again: Livewire disables the whole form while it is sent.
    window.Livewire.interceptMessage(({ message, onSuccess, onFinish, onSkipped }) => {
        let one = [...message.actions].map(({ origin }) => origin?.targetEl ?? origin?.el).find((element) => element?.matches('[data-stays]'));
        if (!one && message.component.el.contains(named)) [one, named] = [named, null];
        if (one) onSuccess(({ onSync }) => onSync(() => stay(one)));
        asked += 1;
        let over = () => {
            over = () => {};
            asked -= 1;
            look();
            answerOver();
        };
        onFinish(() => over());
        onSkipped(() => over());
    });
    // Words are given the focus by a tabindex the panel knows nothing of: drawn again without it, they would lose both.
    window.Livewire.hook('morph.updating', ({ el, toEl }) => {
        if (el === document.activeElement && el.tabIndex === -1 && !toEl.hasAttribute('tabindex')) toEl.setAttribute('tabindex', '-1');
    });
};
if (window.Livewire) drawing();
else document.addEventListener('livewire:init', drawing);

/* ---- Given by a screen ------------------------------------------------------------------------------------------ */

/**
 * What a finder finds has it next, once what a press brings is there. Where that isn't shown, it goes where it would have.
 * What `yields` waits for any other place given meanwhile, and leaves it that: back in a list, it is on what was pressed
 * there, unless what was then pressed has it go elsewhere. What has it `meanwhile` leaves it to the question that comes, as
 * where a file that was chosen elsewhere is read.
 */
const giveNext = (find, { scroll = false, yields = false, meanwhile = false } = {}) => {
    const before = given;
    promised += 1;
    const now = () =>
        setTimeout(() => {
            promised -= 1;
            if (yields && given > before) return;
            const one = find();
            if (!shown(one)) return look();
            given += 1;
            give(one);
            if (meanwhile) fallen = one;
            // Nobody writes in a field that isn't in sight.
            if (scroll || one.matches('input, select, textarea')) intoSight(one);
        });
    window.Alpine.nextTick(() => requestAnimationFrame(yields ? () => requestAnimationFrame(now) : now));
};

/**
 * What has this id: a title, where what was pressed is there still but over something else, or a field to be written in.
 * Of several, the first that is shown, as on a phone the list's title once what was opened over it is gone.
 */
const goTo = (id, options) => giveNext(() => [id].flat().map((one) => document.getElementById(one)).find(shown), options);

/** The one at this place among those in a screen that a selector finds, once they are drawn again: in sight, as it may be far down its list. */
const giveNth = (root, selector, at) => giveNext(() => [...root.querySelectorAll(selector)].filter(shown)[at], { scroll: true });

/** What it has gone on to in a list, by itself, and when: a second press by key right then was meant for the one before. */
let passed = { to: null, at: 0 };
const QUICK = 500;

/**
 * One has gone from its list, and what was pressed in it too: it goes to the same button of the one that has its place now,
 * or of the last, in sight beside what says so (screens.css, .lv-told). With none left it is on the list's title. A screen
 * says which: those that are alike, if any, and where among them the one was that went, or the next one itself. A reader
 * who is elsewhere by now, as after a wait, stays there.
 */
const goesOn = (same, { root = document, at = 0, title }) =>
    giveNext(
        () => {
            if (!nowhere()) return null;
            const those = same ? [...root.querySelectorAll(same)].filter(shown) : [];
            passed = { to: those[Math.min(at, those.length - 1)] ?? null, at: performance.now() };
            return passed.to ?? document.getElementById(title);
        },
        { scroll: true },
    );

// For the other scripts, our plugins' too, and for a page's own methods: $this->dispatch('livery-go-to', id: 'chosen-title', scroll: true).
window.Livery = { ...window.Livery, giveNext, goTo, giveNth, goesOn, stays };
window.addEventListener('livery-go-to', ({ detail }) => goTo(detail.id, detail));
window.addEventListener('livery-goes-on', ({ detail }) => goesOn(detail.next, { title: detail.title }));

/* ---- One press -------------------------------------------------------------------------------------------------- */

document.addEventListener(
    'click',
    (event) => {
        const what = event.target instanceof Element && event.target.closest('button, a, input');
        if (!what) return;
        // The second of a double-click, on what the first one brought under the pointer, or made of the same button; by key, which counts none, on what the focus has just gone on to.
        const again = event.detail ? event.detail > 1 && pressed && (what !== pressed.button || sayOf(what) !== pressed.says) : what === passed.to && event.timeStamp - passed.at < QUICK;
        if (again || what.getAttribute('aria-disabled') === 'true') {
            event.preventDefault();
            event.stopPropagation();
        } else {
            pressed = { ...spotOf(what), focused: document.activeElement };
        }
        awaitAnswer();
    },
    true,
);

/** By key, a link to another of our pages is pressed without a click: Livewire takes the key itself. */
document.addEventListener(
    'keydown',
    ({ key, target }) => {
        if (key === 'Enter' && target instanceof HTMLAnchorElement) pressed = spotOf(target);
    },
    true,
);

/** Enter held down would go on to press what has the focus by then. In a text it writes lines. */
document.addEventListener('keydown', (event) => {
    const { target } = event;
    const writes = target instanceof HTMLTextAreaElement || target.isContentEditable || target.getAttribute?.('role') === 'textbox';
    if (event.key === 'Enter' && event.repeat && !writes) event.preventDefault();
});

/* ---- Its answer ------------------------------------------------------------------------------------------------- */

/** What the bar over a page takes of the window, and how far an answer brought into sight stays from its foot, in pixels. */
const BAR = 48;
const CLEAR = 16;

/** What was pressed, what had the focus, what its panel said and where the page stood, until it is answered or its reader does something else. */
let waits = null;

const stopWaiting = () => {
    waits?.changes.disconnect();
    waits = null;
};

/** How far the page has gone so far to bring answers into sight, which what stays where it is goes along with. */
let brought = 0;

/**
 * A press that brings something in over it, as an invite sent has its row in the list there: what was pressed, data-stays, is
 * where it was on the screen, as far as the page scrolls, but for what its answer needs to be in sight. The reader's own next
 * scroll or key has the page. What a page's own script asks for itself has no press to find it by: it names it, stays().
 */
const stay = (element) => {
    const { top } = element.getBoundingClientRect();
    const from = brought;
    // Some of it is there in the next frame and some in the one after. This is called at the end of each, when all has its place and before that is painted, so nobody sees it moved.
    const last = new ResizeObserver(() => shown(element) && window.scrollBy({ top: element.getBoundingClientRect().top - top + brought - from, behavior: 'instant' }));
    let frames = 12;
    const theirs = new AbortController();
    for (const does of ['wheel', 'touchmove', 'pointerdown', 'keydown']) window.addEventListener(does, () => (frames = 0), { capture: true, passive: true, signal: theirs.signal });
    const next = () => {
        last.disconnect();
        if (frames <= 0) return theirs.abort();
        frames -= 1;
        last.observe(document.body);
        requestAnimationFrame(next);
    };
    requestAnimationFrame(next);
};

/** Where the page stands, and how long it is. */
const standing = () => ({ stood: window.scrollY, long: document.documentElement.scrollHeight });

/** What a panel says of what is pressed in it. A question brings itself into sight. */
const saidIn = (panel) => [...panel.querySelectorAll('[role="status"], [role="alert"]:not([x-question])')].filter((line) => shown(line) && line.offsetWidth > 1 && line.textContent.trim());

/** The first field at fault in the form a button sends, unless its screen has given the focus itself by now. */
const faultOf = ({ spot, focused }) => {
    const button = still(spot);
    if (button?.type !== 'submit' || !(nowhere() || [button, focused].includes(document.activeElement))) return null;
    return [...(button.form?.querySelectorAll('[aria-invalid="true"]') ?? [])].find(shown);
};

/**
 * What a press comes to is seen. A field that is at fault has the focus then, in sight with what is said of it. Any other
 * answer comes into sight whole, by the least the page can move, where it is under the window's foot: as under a button that
 * was only just in sight on a phone. What is said meanwhile does too, as the answer takes its place. Once it is answered,
 * what comes by itself moves nothing, and nor does the answer where its reader does something else by then.
 */
const seeAnswer = (last = false) => {
    if (!waits || promised) return;
    const panel = panelOf(waits.spot);
    if (!panel) return stopWaiting();
    const came = saidIn(panel).filter((line) => !waits.said.has(line.textContent.trim()));
    const answered = !asked && (last || came.length > 0);
    const field = answered && faultOf(waits);
    if (field) {
        give(field);
        for (const one of [document.getElementById(field.getAttribute('aria-describedby')), field]) if (one) intoSight(one);
    }
    const stood = window.scrollY;
    for (const line of field ? [] : came) {
        // One that has the window's height goes by itself, and one that stays where it is takes the page some more (beside.js).
        if (line.closest('[data-held]')) intoSight(line);
        for (let times = line.closest('[x-beside]') ? 4 : 1; times; times -= 1) {
            const { top, bottom } = line.getBoundingClientRect();
            // What a phone's keyboard is over isn't in sight either.
            const foot = window.visualViewport.offsetTop + window.visualViewport.height;
            if (bottom > foot + 1) window.scrollBy({ top: Math.max(0, Math.min(bottom + CLEAR - foot, top - BAR)), behavior: 'instant' });
        }
    }
    brought += window.scrollY - stood;
    if (answered) stopWaiting();
    else Object.assign(waits, standing());
};

/** Once what a press asked for has come, or nothing was asked: what isn't said by then isn't its answer. */
const answerOver = (press = waits) =>
    setTimeout(() => {
        if (!press || press !== waits) return;
        if (promised) answerOver(press);
        else if (!asked) seeAnswer(true);
    }, SENDING);

const awaitAnswer = () => {
    stopWaiting();
    if (!pressed?.panel) return;
    let due = false;
    const changes = new MutationObserver(() => {
        if (due) return;
        due = true;
        // After what gives the focus and brings that into sight, which the answer then leaves alone.
        requestAnimationFrame(() =>
            setTimeout(() => {
                due = false;
                seeAnswer();
            }),
        );
    });
    changes.observe(document.body, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['hidden', 'style', 'class'] });
    const said = new Set(saidIn(pressed.panel).map((line) => line.textContent.trim()));
    waits = { spot: pressed, focused: document.activeElement, said, changes, ...standing() };
    answerOver();
};
for (const does of ['pointerdown', 'keydown']) document.addEventListener(does, stopWaiting, true);
// The page is moved by its reader, or by what brings something else into sight. As it gets longer or shorter, a browser moves it by itself.
document.addEventListener('scroll', () => {
    if (!waits) return;
    const { stood, long } = standing();
    if (long === waits.long && Math.abs(stood - waits.stood) > 1) stopWaiting();
});

/* ---- A question ------------------------------------------------------------------------------------------------- */

/**
 * What is asked in place, a question or the name of something new: x-question, on what x-show or Livewire brings up
 * while it is asked. It is brought into view where it opened out of it. What a screen gives the focus to keeps it, and so
 * does the reader's own choice, who may be in another field by the time a question comes, as after a wait. While a file that
 * was chosen is read, its field is gone and the title over it has the focus, which the question then takes over.
 */
const asking = new Set();
const question = (el, _directive, { cleanup }) => {
    let asker = null;
    // Brought up by Livewire or x-if, it is asked from the moment it is there.
    let open = !el.hasAttribute('x-show');
    const tell = () => {
        if (open) asking.add(el);
        else asking.delete(el);
        document.documentElement.toggleAttribute('data-question', asking.size > 0);
    };
    const free = () => nowhere() || el.contains(document.activeElement);

    const opened = () => {
        asker = pressed;
        promised += 1;
        // What is in it shows a moment after it does, where it isn't all the same each time.
        setTimeout(() => {
            promised -= 1;
            // A link to another of our pages leaves it in the field it was in: Livewire takes the press before the link is given it.
            if (!free() && ![asker && still(asker), asker?.focused, fallen].includes(document.activeElement)) return;
            [...el.querySelectorAll('input, select, button')].find((one) => shown(one) && inUse(one))?.focus({ preventScroll: true });
            intoSight(el);
        });
    };

    const closed = () =>
        setTimeout(() => {
            if (asker && free() && !promised) giveBack(asker);
        });

    const key = (event) => {
        if (event.key !== 'Escape') return;
        event.preventDefault();
        event.stopPropagation();
        // The way out is its last button.
        [...el.querySelectorAll('button')].filter(shown).at(-1)?.click();
    };

    const observer = new MutationObserver(() => {
        if (open === (el.style.display !== 'none')) return;
        open = !open;
        tell();
        if (open) opened();
        else closed();
    });
    observer.observe(el, { attributes: true, attributeFilter: ['style'] });
    el.addEventListener('keydown', key);
    if (open) window.Alpine.nextTick(opened);
    tell();
    cleanup(() => {
        observer.disconnect();
        el.removeEventListener('keydown', key);
        if (!open) return;
        open = false;
        tell();
        closed();
    });
};

// Livewire draws a screen again from a copy that Alpine starts too: nothing is asked in the copy.
const register = () => window.Alpine.directive('question', window.Alpine.skipDuringClone(question));
if (window.Alpine) register();
else document.addEventListener('alpine:init', register);
