/*
 * A number keeps what it counts on its line, and a month its day, in what a page's scripts show too, as Kept.php does for
 * the page itself: x-text, Alpine's own and Livewire's wire:text through it, and x-says (silent.js) are given words whose
 * space between the two does not break. A script that writes them any other way writes that space itself, \u00a0.
 */
const UNIT = '[KMGT]i?B|[kMG]bps|[MG]Hz|ms|px|(?:second|minute|hour|day|night|week|month|year|thread)s?';
const MONTH = 'January|February|March|April|May|June|July|August|September|October|November|December';

/** What comes before such a space, and the space: never by looking back for it, (?<=), which Safari before 16.4 can't read. */
const PAIRS = new RegExp(`\\d (?=(?:${UNIT})\\b)|\\b(?:${MONTH}) (?=\\d{1,2}\\b)|\\b\\d\\d:\\d\\d (?=UTC\\b)|\\b\\d{3} (?=\\d{3}\\b)`, 'g');

export const kept = (words) => words.replace(PAIRS, (pair) => `${pair.slice(0, -1)}\u00a0`);

// For silent.js, which the login page has too, without this.
window.Livery = { ...window.Livery, kept };

const text = (el, { expression }, { effect, evaluateLater }) => {
    const read = evaluateLater(expression);
    effect(() =>
        read((value) =>
            window.Alpine.mutateDom(() => {
                el.textContent = typeof value === 'string' ? kept(value) : value;
            }),
        ),
    );
};

const register = () => window.Alpine.directive('text', text);
if (window.Alpine) register();
else document.addEventListener('alpine:init', register);
