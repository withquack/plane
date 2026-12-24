/*
 * What is under way, said beside what was pressed, as design has it (design.md, Answering). What was answered last goes with
 * the press, and for a second nothing is said, as most answers are there by then; after it the line says what is being
 * done, and nothing spins; and after ten with no answer it says that instead, and the button can be pressed again. There
 * that stays until something else is pressed for in its part, though it is drawn anew meanwhile (still.js).
 *
 * x-meanwhile:invite="`Sending the invite to ${$wire.email}`" goes on the answer's own line, on the page from the first
 * frame with role="status", and names the method that is pressed for, in whichever case. The answer is Livewire's to draw
 * over it. What was asked for may be done all the same, with only its answer lost, so a method that can't be done twice
 * says what it finds when it is pressed for again.
 */
import { sayIn } from './silent.js';

const SPEAKS = 1000;
const GIVES_UP = 10000;

const meanwhile = (el, { value: method, expression }, { evaluate, cleanup }) => {
    /** Where there was no answer: what the line had before, and by which number it was turned away, if it was. */
    let lost = null;
    const say = (words) => {
        el.textContent = words;
        el.classList.remove('lv-wrong');
    };
    const refuse = () => {
        sayIn(el, lost.status);
        el.classList.add('lv-wrong');
    };

    const stop = evaluate('$wire').$interceptMessage(({ message, onError, onFailure, onFinish, onSkipped }) => {
        const actions = [...message.actions];
        const had = lost?.had ?? el.textContent.trim();
        if (actions.some(({ metadata }) => metadata.type !== 'poll')) lost = null;
        if (!actions.some(({ name }) => name.toLowerCase() === method.toLowerCase())) return;
        // As it was pressed for: a field may be written in again meanwhile.
        const words = evaluate(expression);
        const fails = (status) => {
            lost = { had, status };
            refuse();
        };
        say('');
        const waits = [
            setTimeout(() => say(words), SPEAKS),
            setTimeout(() => {
                message.cancel();
                fails();
            }, GIVES_UP),
        ];
        const over = () => waits.forEach((wait) => clearTimeout(wait));
        onFinish(over);
        onSkipped(over);
        // The panel is out of reach, as while it is put out anew, or turned it away.
        onFailure(() => fails());
        onError(({ response }) => fails(response.status));
    });
    // Drawn anew, it has what it had before: the words stand in it again.
    const unhook = window.Livewire.hook('morphed', () => lost && el.textContent.trim() === lost.had && refuse());
    cleanup(() => {
        stop();
        unhook();
    });
};

// Livewire draws a screen again from a copy that Alpine starts too: nothing is pressed in the copy.
const register = () => window.Alpine.directive('meanwhile', window.Alpine.skipDuringClone(meanwhile));
if (window.Alpine) register();
else document.addEventListener('alpine:init', register);
