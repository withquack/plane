/*
 * What a row opens stands beside its list on a wide window, and in a long list it was out of sight, over the window, once a
 * row far down was pressed. So its panel, x-beside, stays in sight as the list goes by (screens.css), as the drawing has it
 * (drawings/plane, scripts/beside.ts in design).
 *
 * By key it comes right after its row. In the page it comes after the whole left column, as on a phone it has the list's
 * place, so from a row that was just chosen Tab went through the rest of the list, and all that is under it, before it got
 * there. Here it goes from the chosen row into its panel, from the last thing in that on to the next row, and past the panel
 * where the page has it. Shift and Tab goes the same way back. Each thing is met once, and both ends of the page are where
 * they were.
 *
 * A row names its panel with aria-controls, which a screen reader can follow too, and says that it is the chosen one with
 * aria-current. With nothing to press in the panel, or where only one of the two is there, as below 1056px, it is as the
 * page has it. For our plugins' screens too.
 */

/** What the panel leaves of a window it fills, in pixels: the bar over the page, and as much room over it as under it. */
const AROUND = 80;
/** How much longer than the panel its list is before it pays that the panel goes by itself. */
const LONGER = 96;

const shown = (element) => element.getClientRects().length > 0 && getComputedStyle(element).visibility !== 'hidden';

/**
 * One taller than the window would have its foot out of reach until the list beside it is through. So it has the window's
 * height then, and what is in it goes by itself (data-held). Beside a list that is hardly longer than it is, or shorter, it is
 * as tall as it is, and the page has both. Held, a bar to move it by takes some of its width, so its words may take a line
 * more: it is let go of a little later than it is taken.
 */
const beside = (box, _directive, { cleanup }) => {
    const wide = matchMedia('(min-width: 66rem) and (min-height: 30rem)');
    const others = () => [...box.parentElement.children].filter((one) => one !== box);

    /** How long the list is, from where the panel starts: on Backups that is under how the last restore went. */
    const room = () => {
        const { left } = box.getBoundingClientRect();
        const [list, over] = [[], []];
        for (const one of others().filter(shown)) {
            const at = one.getBoundingClientRect();
            if (at.right <= left) list.push(at);
            else if (box.compareDocumentPosition(one) & Node.DOCUMENT_POSITION_PRECEDING) over.push(at.bottom);
        }
        return list.length ? Math.max(...list.map(({ bottom }) => bottom)) - Math.max(Math.min(...list.map(({ top }) => top)), ...over) : 0;
    };

    const fit = () => {
        if (!box.isConnected) return;
        const tall = box.scrollHeight;
        const held = wide.matches && shown(box) && tall > window.innerHeight - AROUND && room() > tall + (box.hasAttribute('data-held') ? 0 : LONGER);
        box.toggleAttribute('data-held', held);
    };

    // What is in it, too, as it is as tall as the window whatever comes in it: anew once some of that is drawn anew.
    const sizes = new ResizeObserver(fit);
    const watch = () => {
        sizes.disconnect();
        if (box.isConnected) [box.parentElement, ...others(), ...box.children].forEach((one) => sizes.observe(one));
    };
    const parts = new MutationObserver(watch);
    parts.observe(box, { childList: true });
    window.addEventListener('resize', fit);
    watch();
    cleanup(() => {
        sizes.disconnect();
        parts.disconnect();
        window.removeEventListener('resize', fit);
    });
};

/** Another row's panel is read from its top. */
document.addEventListener(
    'click',
    ({ target }) => {
        const row = target instanceof Element && target.closest('[aria-controls]:not([aria-current="true"])');
        const box = row && document.getElementById(row.getAttribute('aria-controls'))?.closest('[data-held]');
        if (box) box.scrollTop = 0;
    },
    true,
);

// Livewire draws a screen again without what a script has set in it: one that is held would be let go of, and start at its top.
const drawing = () => window.Livewire.hook('morph.updating', ({ el, toEl }) => el.hasAttribute('data-held') && toEl.setAttribute('data-held', ''));
if (window.Livewire) drawing();
else document.addEventListener('livewire:init', drawing);

/* ---- By key ----------------------------------------------------------------------------------------------------- */

const STOPS = 'a[href], button, input, select, textarea, summary, [tabindex]';
// Safari has no checkVisibility before 17.4.
const inSight = (one) => (one.checkVisibility ? one.checkVisibility({ visibilityProperty: true }) : shown(one));

/** What Tab stops at in the page, in its order: of the choices of one question only the one that is made, or the first while none is. */
const stops = () => {
    const all = [...document.querySelectorAll(STOPS)].filter((one) => one.tabIndex >= 0 && !one.matches(':disabled') && !one.closest('[inert]') && inSight(one));
    const choices = (one) => all.filter((other) => other.type === 'radio' && other.name === one.name && other.form === one.form);
    return all.filter((one) => one.type !== 'radio' || one.checked || (!choices(one).some(({ checked }) => checked) && choices(one)[0] === one));
};

document.addEventListener('keydown', (event) => {
    // With Option it goes through all there is in Safari, which leaves buttons out otherwise.
    if (event.key !== 'Tab' || event.defaultPrevented || event.ctrlKey || event.metaKey) return;
    // Where several are chosen, what is done with them comes after the last.
    const row = [...document.querySelectorAll('[aria-controls][aria-current="true"]')].filter(shown).at(-1);
    const panel = row && document.getElementById(row.getAttribute('aria-controls'));
    const at = document.activeElement;
    if (!panel || !shown(panel) || !at || at === document.body) return;

    const all = stops();
    const inside = all.filter((one) => panel.contains(one));
    if (!inside.length) return;
    const outside = all.filter((one) => !panel.contains(one));
    const after = outside.indexOf(row) + 1;
    const way = [...outside.slice(0, after), ...inside, ...outside.slice(after)];

    const back = event.shiftKey;
    const next = (some) => {
        const beyond = (one) => at.compareDocumentPosition(one) & (back ? Node.DOCUMENT_POSITION_PRECEDING : Node.DOCUMENT_POSITION_FOLLOWING);
        return back ? some.filter(beyond).at(-1) : some.find(beyond);
    };
    const own = next(all);
    const here = way.indexOf(at);
    // The title over a panel can have the focus too, and Tab doesn't stop there.
    const to = here >= 0 ? way[here + (back ? -1 : 1)] : panel.contains(at) ? (next(inside) ?? (back ? row : outside[after])) : own;
    if (to === own) return;
    // Past an end of the page, which the panel is at: the browser goes on from that end.
    if (!to) return (back ? all[0] : all.at(-1)).focus({ preventScroll: true });
    event.preventDefault();
    to.focus();
    // As the browser does it for what is written in.
    if (to.localName === 'input') to.select();
});

// Livewire draws a screen again from a copy that Alpine starts too, which is never on the page.
const register = () => window.Alpine.directive('beside', window.Alpine.skipDuringClone(beside));
if (window.Alpine) register();
else document.addEventListener('alpine:init', register);
