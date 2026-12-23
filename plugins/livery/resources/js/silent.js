/*
 * What is said of an answer that is none, everywhere the same: by its number, where something turned the press away; that its
 * reader is offline, where their browser knows; and that there is none yet otherwise. What to do is in it. A page that has to
 * be loaded again takes what isn't saved with it, and the words that say so load it, as QuackPlane opened from a phone's Home
 * Screen has no browser around it to do that with.
 */
const TURNED_AWAY = {
    401: 'You were logged out.',
    403: 'You may not do that here any more.',
    404: "That isn't here any more.",
    419: 'You were logged out.',
};

/** What is said, and after it the words that load the page again, where that is all there is left to do. */
const partsOf = (status, unsaved) => {
    const why = TURNED_AWAY[status];
    if (!why) return [navigator.onLine ? 'No answer from QuackPlane yet. Try again.' : "You're offline. Try again once you're back online."];
    return unsaved ? [`${why} Copy what you wrote, then`, 'load the page again'] : [why, 'Load the page again'];
};

/** As one line of text. */
export const saysOf = (status, unsaved = false) => {
    const [says, again] = partsOf(status, unsaved);
    return again ? `${says} ${again}.` : says;
};

/** The same in a line of the page, with the words that load it again a press. */
export const sayIn = (line, status, unsaved = false) => {
    const [says, again] = partsOf(status, unsaved);
    line.textContent = says;
    if (!again) return;
    const press = Object.assign(document.createElement('button'), { type: 'button', className: 'lv-link', textContent: again });
    press.addEventListener('click', () => window.location.reload());
    line.append(' ', press, '.');
};
