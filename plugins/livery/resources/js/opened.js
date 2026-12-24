/*
 * What is opened over its list, below 1056px, where it takes the list's place, as the drawing has it (drawings/plane,
 * scripts/screens.ts in design): x-opened="{ depth: chosen ? 1 : 0, back: () => close() }". Each step in is an entry in
 * the browser's history, so the phone's own Back, the button or the swipe, goes one step back, as the arrow in the
 * panel's head does (back.blade.php), rather than leaving the screen. Where going back asks first, as with a schedule
 * that isn't saved, the entry is put back until it is answered.
 *
 * What is opened starts at the top of the page, and the list is where it was once the reader is back in it: the row that
 * was pressed stands where it stood, though something is said over the list by then, and has the focus. Once that row is
 * gone, as after a delete, the next in the list has its place, or the last. <html> says so in data-opened, for a phone,
 * where what is opened has the server's head's room too (phone.css). `over` is for a step in that is a list itself, such as
 * a folder: it takes nothing's place.
 *
 * Livewire answers every Back itself, with the page as it was when it was left, so what is ours is taken ahead of it. Its
 * own entries keep nothing of these, so another screen never begins with something open.
 */

/** Where the list was, and what was pressed in it, while something covers it. */
let covered = null;
/** What was pressed last, where among those like it in its list, and how far down the page it stood. */
let pressed = null;
const down = (element) => element.getBoundingClientRect().top + window.scrollY;
const likeIn = (list, { localName, classList: [kind] }) => [...list.children].filter((one) => one.localName === localName && one.classList[0] === kind);
document.addEventListener(
    'click',
    ({ target }) => {
        const row = target instanceof Element && target.closest('main :is(button, a)');
        if (row) pressed = { row, list: row.parentElement, at: likeIn(row.parentElement, row).indexOf(row), stood: down(row) };
    },
    true,
);
/** What was pressed, or what has its place once it is gone. */
const inPlace = ({ row, list, at }) => {
    if (!row || row.isConnected) return row;
    const rows = likeIn(list, row);
    return rows[at] ?? rows.at(-1);
};
/** Where the page was last scrolled to: asked of it once the list has gone, as where the server draws the page, it is at its top. */
let scrolled = 0;
window.addEventListener('scroll', () => (scrolled = window.scrollY), { passive: true });

/** Says that something covers the list, or no longer does: a screen that keeps its own history, as Files does, says it itself. */
export const cover = (on) => {
    if (on === (covered !== null)) return;
    const left = covered;
    covered = on ? { top: scrolled, ...pressed } : null;
    document.documentElement.toggleAttribute('data-opened', on);
    window.Alpine.nextTick(() =>
        requestAnimationFrame(() => {
            const row = on ? null : inPlace(left);
            window.scrollTo({ top: on ? 0 : left.top + (row?.offsetHeight ? down(row) - left.stood : 0), behavior: 'instant' });
            // One in another's place is clear of what says so (screens.css, .lv-told).
            if (row?.offsetHeight && row !== left.row) row.scrollIntoView({ block: 'nearest', behavior: 'instant' });
        }),
    );
    // Back in the list, the focus is on what was pressed in it, unless the screen gives it to something else.
    if (!on && left.row) window.Livery.giveNext(() => inPlace(left), { yields: true });
};

const opened = (_el, { expression }, { evaluateLater, effect, cleanup }) => {
    const read = evaluateLater(expression);
    const wide = matchMedia('(min-width: 66rem)');
    const here = location.pathname;
    let now = { depth: 0, back: () => {} };
    let depth = 0;
    /** The way back is being taken by us, not by the reader. */
    let leaving = false;
    const entry = () => Number(history.state?.opened ?? 0);

    const settle = () => {
        if (leaving || entry() === depth) return;
        if (entry() > depth) {
            leaving = true;
            history.go(depth - entry());
        }
        while (entry() < depth) history.pushState({ opened: entry() + 1 }, '');
    };

    const place = () => {
        depth = wide.matches ? 0 : now.depth;
        settle();
        cover(depth > 0 && (now.over ?? true));
    };

    const moved = (event) => {
        if (location.pathname !== here) return;
        if (leaving) {
            event.stopImmediatePropagation();
            leaving = false;
            settle();
            return;
        }
        if (entry() === depth) return;
        event.stopImmediatePropagation();
        for (let step = entry(); step < depth; step += 1) now.back();
        window.Alpine.nextTick(settle);
    };

    // After a reload, or Back from another screen, the entry is there and what was open in it is not.
    settle();
    document.documentElement.removeAttribute('data-opened');
    effect(() =>
        read((value) => {
            now = value;
            place();
        }),
    );
    window.addEventListener('popstate', moved, { capture: true });
    wide.addEventListener('change', place);
    cleanup(() => {
        window.removeEventListener('popstate', moved, { capture: true });
        wide.removeEventListener('change', place);
        covered = null;
        document.documentElement.removeAttribute('data-opened');
    });
};

// Livewire draws a screen again from a copy that Alpine starts too: nothing is open in the copy, and it is no step back.
const register = () => window.Alpine.directive('opened', window.Alpine.skipDuringClone(opened));
if (window.Alpine) register();
else document.addEventListener('alpine:init', register);
