/*
 * Nothing on a page moves unless its reader moves it (design.md, under Behavior), and a server changes by itself: it goes down, its
 * storage fills up, a restart that somebody else pressed is over. So what a screen says of that over its list, or at a form's
 * foot, takes no room by itself and gives none back (drawings/plane, scripts/room.ts in design):
 *
 * - What comes while the page is open isn't there yet. The line under the server's name says it, as it does on every other
 *   screen, and a press there shows it, in sight, with the focus on what there is to press (server-head.blade.php).
 * - What is there and ends by itself leaves its room, with what became of it said in it, until that is closed.
 * - What is so as the page opens stands in it from the first frame, and once its reader has pressed something here, what is so by
 *   then does at once.
 *
 * The lines stand in <x-livery::comes>, each with what it is about in data-about: "cause", what keeps the server from starting,
 * "room", its storage, "left", what it starts without, or "waits", what waits for its next start. Of several that are so one is
 * there, the most pressing. Where another becomes that by itself, the one that is there stays, or what became of it, and the head
 * says the other.
 *
 * What is shown in a place by itself, in place of something else, stands in x-room, which keeps the height of what was there:
 * what is shorter leaves the rest of it empty, and nothing under it moves up, until a press changes what is in it. Where Livewire
 * draws the element it is on, that has wire:ignore.self too, or the height goes with what is drawn.
 *
 * By itself is what Livewire asks for with nothing pressed, a poll or the first of a part, and what an answer to that tells the
 * other parts of the page; and in a page's own script whatever it does through itself().
 */

/* ---- By itself ---------------------------------------------------------------------------------------------------- */

/** What has to keep its room on the page: just before anything changes by itself each is given the height it has, until a press, or a window of another width, takes that from it. */
const keeping = new Set();
const keep = (box) => {
    const { height } = box.getBoundingClientRect();
    box.style.minHeight = height ? `${height}px` : '';
};
const free = (box) => (box.style.minHeight = '');
// A phone's window is another height as its bars come and go, which takes no line more or less.
let { innerWidth: width } = window;
window.addEventListener('resize', () => {
    if (width !== window.innerWidth) keeping.forEach(free);
    width = window.innerWidth;
});

let alone = false;
let turn = 0;

/** Whether what changes now does so by itself: from then until the page has shown it, two frames on. */
export const byItself = () => alone;

const begins = () => {
    keeping.forEach(keep);
    alone = true;
    return (turn += 1);
};
const ends = (mine) => requestAnimationFrame(() => requestAnimationFrame(() => setTimeout(() => (alone = alone && turn !== mine))));
/** What a press comes to, meanwhile, is the reader's. */
const isPressed = () => {
    turn += 1;
    alone = false;
};

export const itself = (does) => {
    const mine = begins();
    try {
        return does();
    } finally {
        ends(mine);
    }
};

/** What Livewire asks for with nothing pressed. */
const own = new WeakSet();
/** While an answer tells the other parts of the page what came of it, whether that was to one of those. */
let telling = null;

const watching = () => {
    window.Livewire.interceptAction(({ action }) => {
        const { metadata, name, origin } = action;
        if (metadata.type === 'poll' || origin?.directive?.value === 'init' || (name === '__dispatch' && (telling ?? alone))) own.add(action);
    });
    window.Livewire.interceptMessage(({ message, onSuccess }) =>
        onSuccess(({ onSync, onMorph, onRender }) => {
            const is = [...message.actions].every((action) => own.has(action));
            let mine = 0;
            onSync(() => (is ? (mine = begins()) : isPressed()));
            onMorph(async () => (telling = is));
            onRender(() => {
                telling = null;
                if (is) ends(mine);
            });
        }),
    );
};
if (window.Livewire) watching();
else document.addEventListener('livewire:init', watching);

/* ---- A line that comes and goes ------------------------------------------------------------------------------------ */

/** What came by itself and isn't shown yet: by the box it stands in what it is about, and how it is shown. */
const late = new Map();
const store = { kinds: [] };
const tell = () => ((window.Alpine.store('liveryLate') ?? store).kinds = [...new Set([...late.values()].map(({ kind }) => kind))]);

const shown = (element) => element.checkVisibility({ visibilityProperty: true }) && element.offsetHeight > 0;
const inUse = (element) => !element.disabled && element.getAttribute('aria-disabled') !== 'true';

/** What became of what a line said, by what it was about, and since when the server has been up, in seconds, or 0: the head knows how it is (Livewire\ServerHead). */
const head = () => document.querySelector('.lv-head');
const pasts = () => ({ up: 0, ...JSON.parse(head()?.dataset.past ?? '{}') });
/** That is told to the nearest quarter of a minute or so: any later than this, and it has started again. */
const LATER = 60;

const comes = (box, { expression }, { evaluateLater, effect, cleanup }) => {
    const past = box.querySelector(':scope > [data-past]');
    const [says, closes] = [past.querySelector('p'), past.querySelector('button')];
    /** All there is to say, the most pressing first. What has the box, and whether that is over and what became of it is said there. And since when the server was up as it came. */
    let there = null;
    let has = '';
    let over = false;
    let since = 0;

    // Where the server hasn't come up since, there is no more to say than that it is over.
    const say = () => {
        const { up, [has]: words = '' } = over ? pasts() : { up: 0 };
        const now = [words].flat().at(up > since + LATER ? 0 : -1);
        if (says.textContent !== now) says.textContent = now;
    };
    const stands = (one, { ended = false, next = '' } = {}) => {
        if (one !== has || over) since = ended ? since : pasts().up;
        [has, over] = [one, ended];
        box.dataset.comes = over ? 'past' : has;
        say();
        if (next) late.set(box, { kind: next, show });
        else late.delete(box);
        tell();
    };
    /** After a press it is as the page would open, and as tall as that is. */
    const show = () => {
        stands(there[0] ?? '');
        free(box);
    };

    const turns = (are) => {
        const was = there;
        there = are;
        if (was?.join() === are.join()) return;
        if (was === null || !alone) return show();
        const [first = ''] = are;
        // One that is out of sight, behind an open file on a phone, moves nothing as it goes.
        const seen = box.style.minHeight ? has : '';
        if (first === has || (!first && !seen)) stands(first);
        else if (!seen) stands('', { next: first });
        else stands(seen, { ended: !are.includes(seen), next: first });
    };

    // What Livewire draws has it beside the lines, and a page's own script gives it.
    const mark = box.querySelector(':scope > [data-of]');
    const marked = new MutationObserver(() => turns(mark.dataset.of.split(' ').filter(Boolean)));
    if (mark) {
        turns(mark.dataset.of.split(' ').filter(Boolean));
        marked.observe(mark, { attributes: true, attributeFilter: ['data-of'] });
    } else {
        const read = evaluateLater(expression);
        effect(() => read((are) => turns([...are])));
    }

    // What a line says changed by a press here: that is the press's answer, so it is there, as tall as it is.
    const words = new MutationObserver((changes) => {
        if (alone || changes.every(({ target }) => past.contains(target))) return;
        if (late.has(box)) show();
        else if (there.length) free(box);
    });
    words.observe(box, { subtree: true, childList: true, characterData: true });
    const told = new MutationObserver(say);
    if (head()) told.observe(head(), { attributes: true, attributeFilter: ['data-past'] });

    keeping.add(box);
    closes.addEventListener('click', show);
    cleanup(() => {
        keeping.delete(box);
        closes.removeEventListener('click', show);
        [marked, words, told].forEach((one) => one.disconnect());
        if (late.delete(box)) tell();
    });
};

/** A place that something else is shown in by itself. */
const room = (box, _, { cleanup }) => {
    const changes = new MutationObserver(() => alone || free(box));
    changes.observe(box, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['style', 'hidden', 'class'] });
    keeping.add(box);
    cleanup(() => {
        keeping.delete(box);
        changes.disconnect();
    });
};

/** The press in the server's head on what came by itself: it is there now, in sight, with the focus on what there is to press. What is open over the list it stands in is left for it. */
const bring = (kind) => {
    const those = [...late].filter(([, one]) => one.kind === kind);
    those.forEach(([, one]) => one.show());
    const [box] = those[0] ?? [];
    if (!box) return;
    if (!shown(box)) [...document.querySelectorAll('.lv-back')].find(shown)?.click();
    window.Livery.giveNext(() => (shown(box) ? ([...box.querySelectorAll('a, button')].find((one) => shown(one) && inUse(one)) ?? box) : null), { scroll: true });
};

// Livewire draws a screen again from a copy that Alpine starts too: nothing comes in the copy.
const register = () => {
    if (!window.Alpine.store('liveryLate')) window.Alpine.store('liveryLate', store);
    window.Alpine.directive('comes', window.Alpine.skipDuringClone(comes));
    window.Alpine.directive('room', window.Alpine.skipDuringClone(room));
    window.Alpine.magic('bring', () => bring);
};
if (window.Alpine) register();
else document.addEventListener('alpine:init', register);
