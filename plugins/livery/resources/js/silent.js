/*
 * What is said of an answer that is none, everywhere the same: by its number, where something turned the press away, and
 * that there is none yet otherwise. What to do is in it: a page that has to be loaded again takes what isn't saved with it.
 */
const TURNED_AWAY = {
    401: 'You were logged out.',
    403: 'You may not do that here any more.',
    404: 'That isn’t here any more.',
    419: 'You were logged out.',
};

export const saysOf = (status, unsaved = false) => {
    const why = TURNED_AWAY[status];
    if (!why) return 'No answer from QuackPlane yet. Try again.';
    return `${why} ${unsaved ? 'Copy what you wrote, then load the page again.' : 'Load the page again.'}`;
};
