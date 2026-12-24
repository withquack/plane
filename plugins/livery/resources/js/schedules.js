/*
 * Schedules (Pages/ServerSchedules, schedules.blade.php): the list, and the schedule chosen in it beside it, to change,
 * as the drawing has them. The page is drawn once; a press that keeps, runs or deletes a schedule is answered by the
 * page's methods with the list as it then is, or with why not, in words.
 *
 * What is being changed is a draft, kept here until Save: going elsewhere with changes in it asks first. Each step has
 * the time it happens, and goes to its place by it. When a draft comes round next is asked of the page, as the panel
 * that runs it counts it.
 */
import './opened.js';
import { noAnswer } from './silent.js';

const DAY = 24 * 60;

const quiet = () => ({ text: '', wrong: false });
const done = (text) => ({ text, wrong: false });
const refused = (text) => ({ text, wrong: true });
const two = (number) => String(number).padStart(2, '0');

/** Whether what is chosen stands beside the list, so one may be chosen from the start: under 1056px it takes its place. */
const beside = () => matchMedia('(min-width: 66rem)').matches;

/** What a step's time is, as Schedules::timed. */
const timed = (every) => (every === 'hours' ? 'past' : every === 'minutes' || every === 'custom' ? 'after' : 'clock');

/** A step's time as its field shows it, as Schedules::time: 355 is 05:55. */
const timeOf = (every, at) => (timed(every) === 'clock' ? `${two(Math.floor(at / 60) % 24)}:${two(Math.floor(at) % 60)}` : String(Math.floor(at)));

/**
 * A time of day as typed, in minutes after midnight, or null where it is none. It takes what people write for one: 06:00,
 * 6:00, 6.00, 0600, 600, 6 and 6 pm.
 */
const readClock = (typed) => {
    const found = typed.trim().toLowerCase().match(/^(\d{1,2})(?:[:.h ]?(\d{2}))?\s*(am|pm|a\.m\.|p\.m\.)?$/);
    if (!found) return null;
    let hour = Number(found[1]);
    const minute = Number(found[2] ?? 0);
    if (found[3]) {
        if (hour < 1 || hour > 12) return null;
        hour = (hour % 12) + (found[3].startsWith('p') ? 12 : 0);
    }
    if (hour === 24 && minute === 0) hour = 0;
    return hour < 24 && minute < 60 ? hour * 60 + minute : null;
};

/** Whether a step comes after midnight, as Schedules::since: one before 05:00, where the schedule has one from 17:00. */
const late = (schedule, step) => timed(schedule.every) === 'clock' && step.at < 5 * 60 && schedule.steps.some((other) => other.at >= 17 * 60);
const since = (schedule, step) => step.at + (late(schedule, step) ? DAY : 0);
const inOrder = (schedule) => [...schedule.steps].sort((a, b) => since(schedule, a) - since(schedule, b));

/** A draft as it is kept: its steps in order, and of what each choice of how often needs, its own alone. */
const kept = ({ name, on, every, n, days, day, cron, onlyRunning, ...draft }) => {
    const steps = inOrder({ every, ...draft }).map(({ id, at, kind, text }) => ({ id, at, kind, text: kind === 'command' ? text : '' }));
    return {
        name: name.trim(),
        on,
        every,
        ...(every === 'minutes' || every === 'hours' ? { n } : {}),
        ...(every === 'week' ? { days } : {}),
        ...(every === 'month' ? { day } : {}),
        ...(every === 'custom' ? { cron: cron.trim() } : {}),
        onlyRunning: onlyRunning && steps[0]?.kind !== 'start',
        steps,
    };
};

const schedules = () => {
    // What Alpine need not watch, as none of it is drawn by it.
    const quietly = { timer: 0, asking: 0, turn: 0, asks: 0, off: new AbortController(), pending: null, leaving: false, clocked: {}, was: 'day', opened: '', counted: '', keys: 0 };

    return {
        list: [],
        may: {},
        most: 10,
        keeps: 0,
        /** Why no step can start the server yet, as nobody has started it. */
        barred: '',
        down: false,
        chosen: null,
        draft: { name: '', on: true, every: 'day', n: 1, days: [], day: 1, cron: '', onlyRunning: true, steps: [] },
        /** Whether the chosen one is new: it joins the list, and runs, once it is saved. */
        fresh: false,
        /** What is wrong, by field: name, days, cron, and time-<key> and text-<key> of a step. */
        faults: {},
        /** What is asked in place: "leave" with changes not saved, or "delete". */
        asking: null,
        busy: false,
        /** When the draft comes round next. */
        coming: '',
        answer: quiet(),

        init() {
            const { list, may, most, keeps, barred, down } = JSON.parse(this.$root.querySelector('[data-schedules]').textContent);
            Object.assign(this, { list, may, most, keeps, barred, down });
            this.$root.querySelectorAll('[data-first-draw]').forEach((element) => element.remove());
            // What the first one does is read without asking for it.
            if (beside() && this.list.length) this.open(this.list[0]);
            this.$watch('when()', (when) => this.count(when));
            this.wake();
            const { signal } = quietly.off;
            document.addEventListener('visibilitychange', () => document.hidden || this.refresh(), { signal });
            // Start was pressed in the server's head, so a schedule can start it from now on.
            window.addEventListener('livery-power', () => this.barred && this.refresh(), { signal });
            // A link leads elsewhere too; and what closes the page or loads it again has the browser ask.
            window.addEventListener('beforeunload', (event) => this.dirty() && !quietly.leaving && event.preventDefault(), { signal });
            document.addEventListener(
                'livewire:navigate',
                (event) => {
                    if (!this.dirty() || quietly.leaving) return;
                    event.preventDefault();
                    const { url } = event.detail;
                    this.leave(() => {
                        quietly.leaving = true;
                        window.Livewire.navigate(url.href ?? url);
                    });
                },
                { signal },
            );
        },

        destroy() {
            quietly.off.abort();
            clearTimeout(quietly.timer);
            clearTimeout(quietly.asking);
        },

        /**
         * A press that asks the page for something, one at a time: after a second it says what is being done, after ten that
         * there is no answer yet, and it can be pressed again. An answer that comes later than that counts, unless something
         * was pressed for since. Where it was pressed in a question, that says it (puts).
         */
        async ask(doing, call) {
            if (this.busy) return null;
            const turn = (quietly.asks += 1);
            const mine = () => quietly.asks === turn;
            this.busy = true;
            this.answer = quiet();
            const slow = setTimeout(() => (this.answer = done(doing)), 1000);
            const silent = setTimeout(() => {
                this.busy = false;
                this.answer = noAnswer();
            }, 10000);
            try {
                const told = await call();
                return mine() ? told : null;
            } catch (error) {
                if (mine()) this.answer = noAnswer(error?.status, this.dirty());
                return null;
            } finally {
                clearTimeout(slow);
                clearTimeout(silent);
                if (mine()) this.busy = false;
            }
        },

        /** What a question says: what it asks, or how what was pressed in it goes. */
        puts(question) {
            return this.answer.text && (this.busy || this.answer.wrong) ? this.answer : { text: question };
        },

        /* The list, kept true ------------------------------------------------------------------------------------------ */

        /** Asks for the list again once a time in it has passed, so Next is never behind the clock. */
        wake() {
            clearTimeout(quietly.timer);
            const due = Math.min(...this.list.map((schedule) => schedule.due ?? Infinity));
            if (due === Infinity) return;
            quietly.timer = setTimeout(() => this.refresh(), Math.min(Math.max(due - Date.now() + 5000, 10000), 2 ** 31 - 1));
        },

        async refresh() {
            if (document.hidden || this.busy) return this.wake();
            const now = await this.$wire.look().catch(() => null);
            if (now) this.barred = now.barred;
            if (now && !this.busy) this.take(now.list);
            else this.wake();
        },

        /** The list as it is now. The open one is not touched where it has changes; otherwise it is as it is now too. */
        take(list) {
            this.list = list;
            this.wake();
            if (!this.chosen || this.fresh) return;
            const now = list.find((schedule) => schedule.id === this.chosen.id);
            if (!now) return;
            if (this.dirty()) {
                this.chosen = now;
                return;
            }
            const { answer, asking, faults } = this;
            this.open(now);
            Object.assign(this, { answer, asking, faults });
        },

        /* The chosen one ----------------------------------------------------------------------------------------------- */

        heading() {
            if (!this.chosen) return 'No schedule chosen';
            return this.draft.name.trim() || (this.fresh ? 'New schedule' : 'Unnamed');
        },

        next() {
            if (this.chosen?.running) return 'Running now';
            if (!this.draft.on) return 'Not while it is off';
            return this.down ? 'Not while the machine is down' : this.coming;
        },

        /** The draft as it would be kept, and each time as it is typed, as one text to tell two apart by. */
        now() {
            return JSON.stringify([kept(this.draft), this.draft.steps.map((step) => step.time)]);
        },

        dirty() {
            return !!this.chosen && (this.fresh || this.now() !== quietly.opened);
        },

        mayChange() {
            return this.fresh ? this.may.create : this.may.update;
        },

        open(schedule, fresh = false) {
            this.chosen = schedule;
            this.fresh = fresh;
            const draft = JSON.parse(JSON.stringify(schedule));
            this.draft = { ...draft, steps: draft.steps.map((step) => ({ ...step, key: (quietly.keys += 1), time: timeOf(draft.every, step.at) })) };
            quietly.opened = this.now();
            quietly.was = draft.every;
            quietly.clocked = {};
            this.coming = schedule.coming ?? '';
            quietly.counted = fresh ? '' : this.when();
            this.faults = {};
            this.answer = quiet();
            this.asking = null;
        },

        /** Goes somewhere else, asking first if the open schedule has changes. */
        leave(then) {
            if (this.dirty()) {
                this.asking = 'leave';
                this.answer = quiet();
                quietly.pending = then;
            } else {
                then();
            }
        },

        go() {
            const then = quietly.pending;
            quietly.pending = null;
            this.asking = null;
            then?.();
        },

        stay() {
            quietly.pending = null;
            this.asking = null;
        },

        async saveAndGo() {
            const then = quietly.pending;
            if (!(await this.save())) return;
            quietly.pending = then;
            this.go();
        },

        choose(schedule) {
            if (this.chosen?.id === schedule.id) return;
            this.leave(() => this.open(schedule));
        },

        /** Below 1056px, back to the list. */
        close() {
            this.leave(() => {
                this.chosen = null;
                this.fresh = false;
                this.answer = quiet();
            });
        },

        /**
         * Leaves a new one unsaved: back to the list, with its first one open where there is room beside it. The focus is on
         * its title, as every button under it is another schedule's now.
         */
        discard() {
            this.chosen = null;
            this.fresh = false;
            this.asking = null;
            if (beside() && this.list.length) this.open(this.list[0]);
            window.Livery.goTo('schedule-title');
        },

        /** A new one. A server's first opens as what most are for: a warning and a restart, every morning. */
        create() {
            this.leave(() => {
                const starter = !this.list.length;
                const steps = starter
                    ? [
                          { id: null, at: 5 * 60 + 55, kind: 'command', text: 'say Restarting in five minutes' },
                          { id: null, at: 6 * 60, kind: 'restart', text: '' },
                      ]
                    : [{ id: null, at: 12 * 60, kind: 'command', text: '' }];
                this.open(
                    { id: null, name: starter ? 'Morning restart' : '', on: true, every: 'day', n: 1, days: [], day: 1, cron: '', onlyRunning: true, zone: null, last: 'Never', steps },
                    true,
                );
                this.count(this.when());
                window.Livery.goTo('schedule-name');
            });
        },

        /* When it runs ------------------------------------------------------------------------------------------------- */

        within(value, low, high) {
            return Math.min(high, Math.max(low, Math.round(Number(value)) || low));
        },

        /** The days of a weekly one, as its boxes hold them: text, in any order. */
        get days() {
            return (this.draft.days ?? []).map(String);
        },
        set days(days) {
            this.draft.days = days.map(Number).sort((a, b) => a - b);
        },

        /**
         * A new choice of how often brings what it needs, starting where a person would, and the steps keep as far apart
         * as they were: a warning five minutes before a restart is still that every few hours. Back on the clock, a step
         * no one has changed since has the time it had, so trying the choices changes nothing.
         */
        shape() {
            const { draft } = this;
            const was = quietly.was;
            const before = { ...draft, every: was };
            const own = this.chosen?.every === draft.every ? this.chosen : null;
            if (draft.every === 'minutes') draft.n = own?.n ?? 15;
            if (draft.every === 'hours') draft.n = own?.n ?? 1;
            if (draft.every === 'week' && !draft.days?.length) draft.days = [5];
            if (draft.every === 'month') draft.day ||= 1;
            if (draft.every === 'custom') draft.cron = own?.cron ?? (draft.cron || '0 * * * *');
            const onClock = timed(draft.every) === 'clock';
            if (!onClock || timed(was) !== 'clock') {
                const first = inOrder(before)[0];
                const apart = draft.steps.map((step) => since(before, step) - since(before, first));
                const start = Math.min(...Object.values(quietly.clocked).map(({ clock }) => clock), DAY);
                draft.steps.forEach((step, index) => {
                    const had = quietly.clocked[step.key];
                    const clock = timed(was) === 'clock' ? step.at : had?.at === step.at ? had.clock : undefined;
                    step.at = onClock ? (clock ?? ((start < DAY ? start : 6 * 60) + apart[index]) % DAY) : Math.min(apart[index], this.lastMinute());
                    step.time = timeOf(draft.every, step.at);
                    if (clock === undefined) delete quietly.clocked[step.key];
                    else quietly.clocked[step.key] = { clock, at: step.at };
                });
                draft.steps = inOrder(draft);
            }
            quietly.was = draft.every;
            this.faults = {};
        },

        /** What decides when the draft runs, as one text; empty while a part of it can't be read. */
        when() {
            if (!this.chosen) return '';
            const { every, n, days, day, cron, steps } = this.draft;
            if (!steps.length || (every === 'week' && !days?.length) || (every === 'custom' && cron.trim().split(/\s+/).length !== 5)) return '';
            if (!Number.isInteger(every === 'month' ? day : timed(every) === 'clock' || every === 'custom' ? 1 : n)) return '';
            return JSON.stringify({
                every,
                ...(every === 'minutes' || every === 'hours' ? { n } : {}),
                ...(every === 'week' ? { days } : {}),
                ...(every === 'month' ? { day } : {}),
                ...(every === 'custom' ? { cron } : {}),
                steps: steps.map(({ at }) => ({ at })),
            });
        },

        /** Asks when the draft comes round, a moment after the last change. The cron line it answers with is where Custom starts. */
        count(when) {
            clearTimeout(quietly.asking);
            const turn = (quietly.turn += 1);
            if (!when) return;
            if (when === quietly.counted) {
                this.coming = this.chosen.coming;
                return;
            }
            quietly.asking = setTimeout(async () => {
                const found = await this.$wire.comes(this.fresh ? null : this.chosen?.id, JSON.parse(when)).catch(() => null);
                if (!found || turn !== quietly.turn) return;
                this.coming = found.coming;
                if (this.draft.every !== 'custom') this.draft.cron = found.cron;
            }, 120);
        },

        /* Its steps ---------------------------------------------------------------------------------------------------- */

        /** What the column of times is called. */
        timeName() {
            return { clock: 'At', past: 'Past the hour', after: 'Minutes in' }[timed(this.draft.every)];
        },

        /** The last minute a step may have where there is no clock time: before it comes round again. One set further in elsewhere may stay. */
        lastMinute() {
            if (this.draft.every === 'minutes') return (this.draft.n || 15) - 1;
            return this.draft.every === 'custom' && this.chosen?.every === 'custom' ? Math.max(59, ...this.chosen.steps.map((step) => Math.floor(step.at))) : 59;
        },

        /** Reads a step's time as typed, or says what to write. Not typed over, it stays as it is, with any seconds it has. */
        readTime(step) {
            if (step.time === timeOf(this.draft.every, step.at) && (timed(this.draft.every) === 'clock' || step.at < this.lastMinute() + 1)) return true;
            const clocked = timed(this.draft.every) === 'clock';
            const last = this.lastMinute();
            const typed = step.time.trim();
            const at = clocked ? readClock(typed) : /^\d{1,4}$/.test(typed) && Number(typed) <= last ? Number(typed) : null;
            if (at === null) {
                this.faults[`time-${step.key}`] = clocked ? 'Write the time on a 24-hour clock, such as 06:00' : `Write the minutes as a number, 0 to ${last}`;
                return false;
            }
            step.at = at;
            step.time = timeOf(this.draft.every, at);
            return true;
        },

        /**
         * A step has a new time: it goes to its place, once the reader is in the next field or has pressed what they
         * pressed, and what has the focus keeps it, as a browser takes it from a row that moves.
         */
        timeChanged(step) {
            if (!this.readTime(step)) return;
            setTimeout(() => {
                const held = document.activeElement;
                this.draft.steps = inOrder(this.draft);
                this.$nextTick(() => {
                    if (held?.isConnected && document.activeElement !== held) held.focus({ preventScroll: true });
                });
            });
        },

        stepFault(step) {
            return this.faults[`time-${step.key}`] || this.faults[`text-${step.key}`] || '';
        },

        /** The line under a step: its fault, or that it comes after midnight, and that it can't start the server yet. */
        stepNote(step) {
            return this.stepFault(step) || [late(this.draft, step) && 'After midnight, so on the next day', step.key === this.starter()?.key && this.barred].filter(Boolean).join('. ');
        },

        /** The step that starts the server first, as a restart does too. There is none where the schedule is only for one that runs, and so was started. */
        starter() {
            return (!this.draft.onlyRunning || this.starts()) && inOrder(this.draft).find(({ kind }) => kind === 'start' || kind === 'restart');
        },

        /** What stands beside a step that sends nothing: how long a backup is kept, or what a step from elsewhere is about. */
        stepSays(step) {
            if (step.kind === 'kept') return step.about;
            if (step.kind !== 'backup') return '';
            return [this.keeps && `Kept ${this.keeps} days, with the automatic ones`, step.leaves && `Leaves out ${step.leaves}`].filter(Boolean).join('. ');
        },

        /** Adds a step at the time of the last, with that time chosen, to be typed over. */
        addStep() {
            const { steps, every } = this.draft;
            if (steps.length >= this.most) return;
            const at = Math.floor(steps.at(-1)?.at ?? 0);
            const key = (quietly.keys += 1);
            steps.push({ id: null, kind: 'command', text: '', at, key, time: timeOf(every, at) });
            window.Livery.goTo(`step-time-${key}`);
        },

        /** Takes a step out, with the focus on Remove in the one that has its place, or the last. */
        removeStep(step) {
            const { steps } = this.draft;
            if (steps.length === 1) return;
            window.Livery.giveNth(this.$root, '[data-remove]', Math.min(steps.findIndex((one) => one.key === step.key), steps.length - 2));
            this.draft.steps = steps.filter((one) => one.key !== step.key);
        },

        /** Whether it begins by starting the server, so it can't be only for a running one. */
        starts() {
            return this.draft.steps[0]?.kind === 'start';
        },

        /* What is done with it ----------------------------------------------------------------------------------------- */

        /** Saves, or says by each field what is missing and goes to the first. Whether it was saved. */
        async save() {
            if (!this.dirty() || !this.mayChange() || this.busy) return false;
            const { draft } = this;
            const wrong = [];
            const fault = (field, id, text) => {
                this.faults[field] = text;
                wrong.push(id);
            };
            this.faults = {};
            const { fresh, chosen: { id } } = this;
            if (!draft.name.trim()) fault('name', 'schedule-name', 'Write a name, to know it by in the list');
            if (draft.every === 'week' && !draft.days?.length) fault('days', 'schedule-days', 'Choose a day or more');
            if (draft.every === 'custom' && draft.cron.trim().split(/\s+/).length !== 5) fault('cron', 'schedule-cron', 'Write all five fields, such as 0 6 * * *');
            for (const step of draft.steps) {
                if (!this.readTime(step)) wrong.push(`step-time-${step.key}`);
                if (step.kind === 'command' && !step.text?.trim()) fault(`text-${step.key}`, `step-text-${step.key}`, 'Write the command to send, without the /');
            }
            if (!wrong.length) {
                const saved = await this.ask('Saving', () => this.$wire.save(fresh ? null : id, kept(draft)));
                // Another was opened meanwhile: the list has it.
                if (saved?.id && (this.chosen?.id !== id || this.fresh !== fresh)) {
                    this.take(saved.list);
                    return false;
                }
                if (saved?.id) {
                    this.list = saved.list;
                    this.open(saved.list.find((schedule) => schedule.id === saved.id));
                    this.wake();
                    this.answer = done(`Saved at ${saved.at}${saved.stopped ? '. The steps left of the run under way are not done.' : ''}`);
                    return true;
                }
                if (saved?.refused) this.answer = refused(saved.refused);
                if (!saved?.faults) return false;
                this.faults = saved.faults;
                wrong.push('schedule-cron');
            }
            this.stay();
            window.Livery.goTo(wrong[0], { scroll: true });
            return false;
        },

        async runNow() {
            if (!this.chosen || this.dirty()) return;
            const told = await this.ask('Running it', () => this.$wire.runNow(this.chosen.id));
            if (!told) return;
            this.take(told.list);
            this.answer = told.said ? done(told.said) : refused(told.refused);
        },

        /**
         * Deletes it, which is said where it stood, or below 1056px over the list. None is open until another is chosen, as
         * one beside those words would read as what they are about.
         */
        async remove() {
            const { id, name } = this.chosen;
            const told = await this.ask('Deleting it', () => this.$wire.remove(id));
            if (!told) return;
            this.list = told.list;
            this.wake();
            // Another was opened meanwhile: the list is without it.
            if (this.chosen?.id !== id) return;
            this.chosen = this.asking = null;
            this.answer = done(told.at ? `Deleted “${name}” at ${told.at}.` : `“${name}” was deleted already.`);
            window.Livery.goTo('schedule-title', { scroll: true });
        },

        askRemove() {
            this.asking = 'delete';
            this.answer = quiet();
        },

        keep() {
            this.asking = null;
            this.answer = quiet();
        },
    };
};

const register = () => window.Alpine.data('liverySchedules', schedules);
if (window.Alpine) register();
else document.addEventListener('alpine:init', register);
