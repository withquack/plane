/*
 * A mistake in a file of YAML or JSON, as what reads it would find it, and what it is in words for whoever typed it: a tab,
 * a quote or a bracket with no end, a colon in the middle of a text, or none after a name, a text that begins with a sign
 * that means something there, or a line that doesn't line up with the rest.
 *
 * What reads a file trips where it can go no further, which may be many lines after the one that is wrong. So the line said
 * here is the one to look at: the one that opened the quote, or, where one doesn't line up, the one that lines them all up
 * once it is moved (oddOf).
 *
 * It says the same of a file as the readers Minecraft's software has: SnakeYAML for YAML, and for JSON Gson, which lets
 * remarks pass, and names and texts without quotes. It stops where only a stricter one than Gson would at what nobody
 * means: a comma after the last of some, but where there are remarks, and a text with one quote.
 *
 * src/Mistake.php is the same, rule by rule, for what is said before a browser reads the file, and tests/mistakes.php holds
 * the two to the same answers: a change in one is a change in both.
 */

/** The first mistake in a file, by its name: the line, and what is wrong with it, as a clause after "Line 3". None in one that is neither YAML nor JSON. */
export const mistakeIn = (path, text) => {
    // Some editors put a mark before a file's first letter, which its readers pass over.
    const own = text.replace(/^\ufeff/, '').replace(/\r\n?/g, '\n');
    if (/\.json$/i.test(path)) return inJson(own);
    return /\.ya?ml$/i.test(path) ? inYaml(own.split('\n')) : null;
};

/** What only looks like a space, as in a line copied off a website or out of a chat: what reads the file takes it for a letter. */
const looksLikeSpace = /[^\S \t\n]/;

/* What is wrong, where both may have it. */
const curly = 'has curly quotes around a text, where only straight ones count';
const noQuotes = (text) => (/^[“”„«‘’]/.test(text) ? curly : `has a ${/^[\\/]$/.test(text) ? text : 'text'} with no quotes around it`);
const quoteOpen = 'opens a quote that has no end';
const quoteInside = 'has a quote in the middle of its text, which ends it there';
const bracketOpen = 'opens a bracket that has no end';
const oneBackslash = 'has a single \\ in its text, where it takes two';
const noComma = 'has no comma at its end';
const commaMissing = 'has a comma missing in its brackets';
const commaAlone = 'has a comma with nothing before it';
const commaLast = 'has a comma with nothing after it';
const nameless = 'has no name before its colon';
const colonInside = 'has a colon in a text with no quotes around it';

/* YAML ----------------------------------------------------------------------- */

const empty = (line) => /^ *(#|$)/.test(line);
const bare = (line) => line.replace(/^[ \t]+/, '');
const deepOf = (line) => line.match(/^ */)[0].length;
/** Whether another document begins there, or this one ends. */
const parts = (line) => /^(-{3}|\.{3})([ \t]|$)/.test(line);

/** As many in each other as is told of: those who read a server's files take a hundred, or in JSON 255, and nobody writes them. */
const DEEPEST = 100;

/** What a text is named for use elsewhere, as *name has it there. */
const nick = '[^ \\t\\n:,[\\]{}/.*&]+(?=[ \\t\\n?:,\\]}%@`]|$)';
/** That, and what kind it is, before the text itself. */
const itsOwn = new RegExp(`^(?:&(${nick})|!(?:!(?:null|bool|int|float|binary|timestamp|omap|pairs|set|str|seq|map))?(?=[ \\t]|$)) *`);
const another = new RegExp(`^\\*(${nick}) *`);

const inYaml = (lines) => {
    const trip = tripIn(lines);
    if (trip) {
        const odd = trip.beside && oddOf(lines, trip);
        return { line: 1 + (odd ? odd.at : trip.line), why: odd?.why || trip.why };
    }
    const unseen = lines.findIndex((line) => /[^\t\x20-\x7e\x85\xa0-\ud7ff\ue000-\ufffd\u{10000}-\u{10ffff}]/u.test(line));
    return unseen < 0 ? null : { line: unseen + 1, why: "has a character in it that can't be seen, and can't be read" };
};

/** Whether a line begins an item of a list, and how far in what it has begins, after the dashes before it. */
const isItem = (line) => /^ *-([ \t]|$)/.test(line);
const insideOf = (line) => line.match(/^ *(- +)*/)[0].length;

/**
 * Of those around one that doesn't line up, the odd one, and what is wrong with
 * it. Each is tried as it may have been before a slip: further in or out, as
 * others are, and with or without a dash before it. The one it is, is the one
 * that lets the reader get furthest so; then that leaves the least that looks
 * wrong (rough); then whose slip is the likelier; and then the nearest to where
 * the reader trips.
 */
const oddOf = (all, { line: trips, beside = [] }) => {
    const full = all.filter((line) => !empty(line));
    const steps = new Map();
    let over = Infinity;
    for (const deep of full.map(deepOf)) {
        if (deep > over) steps.set(deep - over, (steps.get(deep - over) ?? 0) + 1);
        over = deep;
    }
    // How far in it goes at a step: by one, or by as much only once, may be the slip itself.
    const usual = [...steps].filter(([step, times]) => step > 1 && times > 1).sort((a, b) => b[1] - a[1])[0]?.[0] ?? 2;
    const nicks = new Set(Array.from(full.join('\n').matchAll(new RegExp(`&(${nick})`, 'g')), (match) => match[1]));

    /**
     * How much in some lines looks wrong, though it can be read: a file that begins with a list, a step in that isn't the
     * file's own, a name with nothing in it, or one that is there twice, a list right in a list, or one with a name in one
     * item and none in another, and a dash where the text over it goes on.
     */
    const rough = (lines) => {
        const blocks = [];
        let count = Number(isItem(lines.find((line) => !empty(line)) ?? ''));
        // From how far in on a dash can't be meant after its text, and whether it has none, after its colon.
        let over = { deep: 0, inside: 0, from: Infinity, bare: false };
        for (const line of lines) {
            if (empty(line)) continue;
            const [deep, inside, item] = [deepOf(line), insideOf(line), isItem(line)];
            const name = nameIn(line.slice(inside));
            if (deep > over.deep && deep - over.deep !== usual) count += 1;
            if (over.bare && (item ? deep < over.inside : inside <= over.inside)) count += 1;
            if (item && (/^ *- +-[ \t]/.test(line) || (deep >= over.from && !over.bare))) count += 1;
            while (blocks.length && blocks.at(-1).deep > inside) blocks.pop();
            let on = blocks.at(-1);
            if (on?.deep !== inside) blocks.push((on = { deep: inside, names: new Set(), item: '' }));
            if (item) {
                const has = name ? 'name' : 'text';
                if (on.item && on.item !== has) count += 1;
                Object.assign(on, { names: new Set(), item: has });
            }
            if (name && on.names.has(name)) count += 1;
            on.names.add(name);
            over = {
                deep,
                inside,
                from: name ? inside : item ? Math.max(deep, line.lastIndexOf('-', inside - 1)) + 1 : over.from,
                bare: /:[ \t]*(#.*)?$/.test(line),
            };
        }
        return count;
    };

    /** The lines from one on to a while after it trips, under the names those are in: which of the file's each is. */
    const around = (from) => {
        const names = [];
        let [deep, item] = [deepOf(all[from]), isItem(all[from])];
        for (let at = from - 1; at >= 0 && (deep || item); at -= 1) {
            const its = deepOf(all[at]);
            // A list may stand as far in as the name it is of.
            if (empty(all[at]) || its > deep || (its === deep && !(item && !isItem(all[at])))) continue;
            names.unshift(at);
            [deep, item] = [its, isItem(all[at])];
        }
        return [...names, ...all.slice(from, trips + 60).map((_, index) => from + index)];
    };

    // It first, then those above it, the nearest first; and those it is at odds with, where they aren't far.
    const above = [];
    for (let at = trips; at >= 0 && above.length < 20; at -= 1) if (!empty(all[at])) above.push(at);
    const far = [...new Set(beside)].filter((at) => at < above.at(-1) && at > trips - 2000);
    const under = all.slice(trips + 1, trips + 6).filter((line) => !empty(line));
    const near = [...above.map((at) => all[at]), ...far.map((at) => all[at]), ...under];
    const columns = [...new Set([...near.map(deepOf), ...near.map(insideOf)])];

    /**
     * A line as it may have been, and how unlikely the slip is: the less so where its name stands as far in elsewhere in the
     * file as it then does, and where it was an even number of spaces in and no longer is.
     */
    const ways = (line) => {
        const [deep, inside] = [deepOf(line), insideOf(line)];
        const [put, own] = [(column, text) => ' '.repeat(column) + text, line.slice(inside)];
        const name = nameIn(own);
        const same = name ? full.filter((one) => one.includes(name) && one.startsWith(name, insideOf(one))).map(insideOf) : [];
        const fits = (to) => same.filter((one) => one === to).length - Number(to === inside);
        const way = (why, text, odds) => {
            const fitter = fits(insideOf(text)) - fits(inside);
            return { why, text, odds: fitter > 0 ? odds / 10 : fitter < 0 ? odds + 3 : odds };
        };
        const alone = near.filter((one) => deepOf(one) === deep).length < 3 ? 0.5 : 0;
        // An item may have been where it lines up, or where what is in it does.
        const places = isItem(line) ? new Set([...columns, ...columns.map((to) => to - inside + deep).filter((to) => to >= 0)]) : columns;
        const moved = [...places].map((to) => way('', put(to, line.slice(deep)), Math.ceil(Math.abs(to - deep) / 2) - alone + ((to % 2) - (deep % 2)) / 2));
        const less = line.slice(deep).replace(/^- */, '');
        if (isItem(line))
            return [...moved, ...[deep, line.length - less.length].map((to) => way("has a dash before it that doesn't belong there", put(to, less), 1))];
        const dashed = [put(deep, `- ${own}`), ...columns.filter((to) => to < deep).map((to) => put(to, `-${put(Math.max(deep - to - 1, 1), own)}`))];
        return [...moved, ...dashed.map((text) => way('has no dash before it', text, name ? 2 : 1))];
    };

    let best = { at: trips, why: '', reach: trips, rough: 0, odds: 0 };
    for (const tries of [above, far]) {
        if (!tries.length) continue;
        const part = around(Math.min(...tries));
        const lines = part.map((at) => all[at]);
        const own = rough(lines);
        for (const at of tries) {
            const index = part.indexOf(at);
            for (const { why, text, odds } of ways(all[at])) {
                const now = lines.map((line, its) => (its === index ? text : line));
                const trip = tripIn(now, nicks);
                const reach = trip ? part[trip.line] : Infinity;
                if (reach <= trips || reach < best.reach) continue;
                const one = { at, why, reach, rough: rough(now) - own, odds };
                if (reach > best.reach || one.rough < best.rough || (one.rough === best.rough && odds < best.odds)) best = one;
            }
        }
    }
    return best;
};

/** Where the colon after a name is, or one in the middle of a text: with a space or nothing after it, and not in a remark. */
const colonIn = (text) => {
    const colon = text.search(/:([ \t]|$)/);
    const remark = text.search(/[ \t]#/);
    return remark >= 0 && remark < colon ? -1 : colon;
};

/** A text in quotes, whole. */
const inQuotes = `"[^"\\\\]*(?:\\\\.[^"\\\\]*)*"|'[^']*(?:''[^']*)*'`;
const quotedName = new RegExp(`^(?:${inQuotes}|\\[[^[\\]{}"']*\\]|\\{[^[\\]{}"']*\\})[ \\t]*:(?=[ \\t]|$)`);
/** A name with a colon right before what it is, as it may be with quotes around it or without, but in no address. */
const stuckName = new RegExp(`^(?:${inQuotes}|[^"'[{:][^:]*):(?!//)(?=[^ \\t])`);

/** The name a line begins with, up to its colon, '' where it begins with none. */
const nameIn = (text) => {
    const quoted = text.match(quotedName);
    return quoted ? quoted[0] : /^["'[{]/.test(text) ? '' : text.slice(0, colonIn(text) + 1);
};

/** The sign a text begins with, where that means something else than itself, '' where it is only a text. */
const signIn = (text) => {
    const [sign] = text;
    if (sign === '|' || sign === '>') return /^[|>]([-+][1-9]?|[1-9][-+]?)?( *$| +#)/.test(text) ? '' : sign;
    return /^([@`%*&!,\]}]|[-?]([ \t]|$))/.test(text) ? sign : '';
};

/**
 * The first place in a file where its reader can go no further, its lines counted from none, with the lines it is at odds
 * with, for one that doesn't line up (beside); or null. Some texts may be named before that.
 */
const tripIn = (lines, named = []) => {
    /**
     * Names, or the items of a list, that begin as far in as the first of them (deep), the last of them last: the lines the
     * first and the last of each are on; whether what is in the last may come on the lines under it, as nothing does on its
     * own (waits); and whether the last is a name on a line of its own, after "? ", with what it is on the next, after ": "
     * (asks).
     */
    const levels = [];
    const nicks = new Set(named);
    /** Whether what was read last is a text without quotes, which goes on on the lines under it that are further in. */
    let goesOn = false;
    /** The line all of it so far is on, in brackets, after which nothing may come. */
    let whole = -1;
    /** Whether it has begun. */
    let any = false;

    const wrong = (line, why) => ({ line, why });
    const signed = (line, what, sign) => wrong(line, `has a ${what} that begins with ${sign} and has no quotes around it`);
    const odd = (line, beside) => ({
        ...wrong(line, "doesn't line up with the lines around it"),
        beside: beside.flatMap((level) => (level ? [level.last, level.first] : [])),
    });

    /** Where the next line with something on it is, and what that is, '' after the last. */
    const below = (line) => {
        let next = line + 1;
        while (next < lines.length && empty(lines[next])) next += 1;
        return next;
    };
    const under = (line) => lines[below(line)] ?? '';

    /** A name or an item where it stands: with others as far in, or in the last one, where that waits for it. */
    const enter = (line, column, list) => {
        let left;
        while (levels.length && levels.at(-1).deep > column) left = levels.pop();
        // A list may stand as far in as the name it is of, and a name after it goes on with those.
        if (levels.at(-1)?.list && !list && levels.at(-1).deep === column && levels.at(-2)?.deep === column) levels.pop();
        const on = levels.at(-1);
        if (on?.deep === column && on.list === list) {
            [on.before, on.last] = [on.last, line];
            on.asks = false;
            return null;
        }
        if (on ? left || !on.waits || (on.deep === column && !list) : left) return odd(line, [left, on]);
        if (on) on.waits = false;
        levels.push({ deep: column, list, first: line, last: line, waits: false });
        return null;
    };

    /** Where a text in quotes ends, or null where it doesn't. */
    const closing = (line, column) => {
        const inside = lines[line][column] === '"' ? /[^"\\]*(?:\\(?:[^]|$)[^"\\]*)*/y : /[^']*(?:''[^']*)*/y;
        for (let at = line, from = column + 1; at < lines.length && (at === line || !parts(lines[at])); at += 1, from = 0) {
            inside.lastIndex = from;
            const end = from + inside.exec(lines[at])[0].length;
            if (end < lines[at].length) return { at, to: end + 1 };
        }
        return null;
    };

    /** A \ in a text in double quotes that begins nothing its reader knows: the line it is on, or -1. */
    const backslash = (line, column, end) => {
        if (lines[line][column] !== '"') return -1;
        for (let at = line; at <= (end?.at ?? line); at += 1) {
            const text = lines[at].slice(at === line ? column + 1 : 0, end?.at === at ? end.to - 1 : undefined);
            if (text.match(/^[^\\]*(?:\\(?:["\\0LNP_abefnrtv \t]|x[\da-fA-F]{2}|u[\da-fA-F]{4}|U[\da-fA-F]{8}|$)[^\\]*)*/)[0].length < text.length) return at;
        }
        // One before the last quote of the line takes it for a letter, and the text goes on after it.
        return end?.at !== line && /\\"[ \t]*(#.*)?$/.test(lines[line]) ? line : -1;
    };

    /** The line a text in quotes ends on, or what is wrong. What comes after it on that line is nothing, or a remark. */
    const quoted = (line, column) => {
        const end = closing(line, column);
        const slash = backslash(line, column, end);
        if (slash >= 0) return wrong(slash, oneBackslash);
        if (!end) return wrong(line, quoteOpen);
        const { at, to } = end;
        const rest = lines[at].slice(to);
        if (empty(rest)) return at;
        if (at === line && /^ *\t[ \t]*(#|$)/.test(rest)) return wrong(at, 'has a tab after its text, where only a space goes');
        if (at === line && !rest.trim()) return wrong(at, 'has a space at its end that only looks like one');
        return wrong(line, at === line ? quoteInside : quoteOpen);
    };

    /** The line a list or names in brackets end on, or what is wrong. */
    const bracketed = (line, column) => {
        const ends = [];
        /** Whether what is read there has had its colon, and the same of what each bracket that is open is in. */
        let named = false;
        const outer = [];
        const endless = () => wrong(line, bracketOpen);
        /** What was read last: a bracket or a comma ('before'), or a colon, after which another may begin; a text without quotes, which goes on; or another that is over. */
        let last = 'before';
        let ended = { at: line, quoted: false };
        /** Where the text without quotes began. */
        let began = 0;
        /** Whether a name or an item came that is no further in than the line they begin on, as those after them are: then it is their end that is missing. */
        let out = false;
        let [at, to] = [line, column];
        const read = () => {
            while (at < lines.length) {
                const text = lines[at];
                if (to >= text.length) {
                    at += 1;
                    to = 0;
                    if (at === lines.length || parts(lines[at])) break;
                    const name = nameIn(bare(lines[at]));
                    out ||= deepOf(lines[at]) <= deepOf(lines[line]) && !!(name || isItem(lines[at]));
                    // A name on a line under it is in there too only where another may begin.
                    if (last === 'before' || last === 'colon' || !name) continue;
                    return /[[{] *(#.*)?$/.test(lines[line]) ? wrong(at - 1, noComma) : endless();
                }
                const one = text[to];
                const rest = text.slice(to);
                const colon = one === ':' && (last !== 'text' || /^:([ \t,[\]{}]|$)/.test(rest));
                if (one === '#' && (last !== 'text' || !to || /[ \t]/.test(text[to - 1]))) to = text.length;
                else if (one === ' ' || (one === '\t' && last === 'text')) to += 1;
                else if (one === '\t')
                    return wrong(at, to === deepOf(text) ? 'begins with a tab, where only spaces go' : 'has a tab in its brackets, where only spaces go');
                else if (one === ']' || one === '}') {
                    if (ends.at(-1) !== one) return endless();
                    ends.pop();
                    named = outer.pop();
                    last = 'over';
                    ended = { at, quoted: false };
                    to += 1;
                    if (ends.length) continue;
                    const after = text.slice(to);
                    if (empty(after)) return at;
                    if (/^ *\t[ \t]*(#|$)/.test(after)) return wrong(at, 'has a tab after its text, where only a space goes');
                    return at === line ? signed(line, 'text', text[column]) : endless();
                } else if (one === ',') {
                    if (last === 'before') return wrong(at, commaAlone);
                    last = 'before';
                    named = false;
                    to += 1;
                } else if (colon) {
                    if (last === 'before' || last === 'colon') return signed(at, 'text', ':');
                    // What it is after is the one word there is, or has another name at its end.
                    if (named) return wrong(at, last === 'text' && /^[^ \t]+[ \t]*$/.test(text.slice(began, to)) ? colonInside : commaMissing);
                    last = 'colon';
                    named = true;
                    to += 1;
                } else if (last === 'text') {
                    if (one === '?') return wrong(at, 'has a ? in a text with no quotes around it');
                    if (one === '[' || one === '{') return wrong(at, 'has a bracket in a text with no quotes around it');
                    to += 1;
                } else if (last === 'over') {
                    if (ended.at < at) return wrong(ended.at, noComma);
                    return wrong(at, ended.quoted && !/["'[{]/.test(one) ? quoteInside : commaMissing);
                } else if (one === '[' || one === '{') {
                    if (ends.length > DEEPEST) return null;
                    ends.push(one === '[' ? ']' : '}');
                    outer.push(named);
                    named = false;
                    last = 'before';
                    to += 1;
                } else if (one === '"' || one === "'") {
                    const end = closing(at, to);
                    const slash = backslash(at, to, end);
                    if (slash >= 0) return wrong(slash, oneBackslash);
                    if (!end) return wrong(at, quoteOpen);
                    // One that ends on another line, with more after it there, is one that has no end on its own.
                    if (end.at > at && !/^[ \t]*([,:\]}#]|$)/.test(lines[end.at].slice(end.to))) return wrong(at, quoteOpen);
                    [at, to] = [end.at, end.to];
                    last = 'over';
                    ended = { at, quoted: true };
                } else {
                    const own = rest.match(itsOwn);
                    const known = rest.match(another);
                    if (own) {
                        if (own[1]) nicks.add(own[1]);
                        to += own[0].length;
                        // With no more before its colon, that is its name.
                        if (text[to] === ':') [last, ended] = ['over', { at, quoted: false }];
                    } else if (known && nicks.has(known[1])) {
                        last = 'over';
                        ended = { at, quoted: false };
                        to += known[0].length;
                    } else if (/^([@`%*&!|>]|-([ \t]|$))/.test(rest)) return signed(at, 'text', one);
                    else {
                        last = 'text';
                        began = to;
                        to += 1;
                    }
                }
            }
            return endless();
        };
        const end = read();
        return out && end && typeof end !== 'number' ? { ...end, line, why: bracketOpen } : end;
    };

    /** What a name has after its colon, or an item after its dash: the line it ends on, or what is wrong. */
    const texted = (line, start) => {
        const on = levels.at(-1);
        let column = start;
        for (let own; (own = lines[line].slice(column).match(itsOwn)); column += own[0].length) if (own[1]) nicks.add(own[1]);
        const text = lines[line].slice(column);
        if (on) on.waits = !text || text[0] === '#';
        if (on?.waits) return line;
        if (/^["']/.test(text)) return quoted(line, column);
        if (/^[[{]/.test(text)) return bracketed(line, column);
        const known = text.match(another);
        if (known && nicks.has(known[1]) && empty(text.slice(known[0].length))) return line;
        const sign = signIn(text);
        if (sign) return signed(line, 'text', sign);
        if (/^[|>]/.test(text)) {
            // Under these it is taken as it is, for as long as it is as far in as its first line, or as is said there.
            const outer = on?.deep ?? -1;
            const said = Number(text.match(/^[|>][-+]?([1-9])/)?.[1] ?? 0);
            let deep = said ? Math.max(outer, 0) + said : outer + 1;
            for (let first = line + 1; !said && first < lines.length; first += 1) {
                deep = Math.max(deep, deepOf(lines[first]));
                if (!/^ *$/.test(lines[first])) break;
            }
            let end = line;
            while (end + 1 < lines.length && (/^ *$/.test(lines[end + 1]) || deepOf(lines[end + 1]) >= deep)) end += 1;
            const next = below(end);
            if (next < lines.length && deepOf(lines[next]) > outer) return odd(next, [on]);
            return end;
        }
        const colon = colonIn(text);
        if (colon >= 0) return wrong(line, /^[“”„«‘’]/.test(text) ? curly : colonInside);
        goesOn = !/[ \t]#/.test(text);
        return line;
    };

    for (let line = 0; line < lines.length; line += 1) {
        const text = lines[line];
        if (empty(text)) {
            // A text without quotes doesn't go on after a remark.
            if (bare(text)) goesOn = false;
            continue;
        }
        if (levels.length > DEEPEST) return null;
        if (parts(text)) {
            // A server reads one, and all of it.
            if (text[0] === '-' && any) return wrong(line, 'has --- on it, which begins another file');
            if (text[0] === '.' && (!any || !/^(\.{3}|$)/.test(under(line)))) return wrong(line, 'has ... on it, which ends the file');
            const rest = text.slice(3);
            if (!empty(rest) && (/^ *\t/.test(rest) || isItem(rest) || nameIn(bare(rest))))
                return wrong(line, 'has more after its ---, which goes on a line of its own');
            any = true;
            continue;
        }
        if (!any && /^%(YAML|TAG)[ \t]/.test(text)) continue;
        any = true;
        if (whole >= 0) return wrong(whole, "has brackets that the rest isn't in");
        let column = deepOf(text);
        if (text[column] === '\t') return wrong(line, 'begins with a tab, where only spaces go');
        if (looksLikeSpace.test(text[column])) return wrong(line, 'begins with a space that only looks like one');
        if (goesOn && column > (levels.at(-1)?.deep ?? -1)) {
            if (colonIn(text) >= 0) return odd(line, [levels.at(-1)]);
            goesOn = !/[ \t]#/.test(text);
            continue;
        }
        goesOn = false;

        // Each dash before what the line has begins an item of a list, which may have another in it.
        let item = false;
        while (isItem(text.slice(column))) {
            if (levels.length > DEEPEST) return null;
            const off = enter(line, column, true);
            if (off) return off;
            levels.at(-1).waits = true;
            column += text.slice(column).match(/^- */)[0].length;
            if (text[column] === '\t') return wrong(line, 'has a tab after its dash, where only a space goes');
            item = true;
        }
        const rest = text.slice(column);
        if (rest[0] === '-' && looksLikeSpace.test(rest[1] ?? '')) return wrong(line, 'has a space after its dash that only looks like one');
        // A name may be on a line of its own, after a question mark, and what it is on the next: so a program writes a long one.
        if (/^\?( |$)/.test(rest)) {
            const off = enter(line, column, false);
            if (off) return off;
            column += rest.match(/^\? */)[0].length;
            // It may be names or a list of its own, of which no more is told, as nobody writes it.
            if (isItem(text.slice(column)) || nameIn(text.slice(column))) return null;
            const end = texted(line, column);
            if (typeof end !== 'number') return end;
            levels.at(-1).asks = true;
            line = end;
            continue;
        }
        if (/^:([ \t]|$)/.test(rest)) {
            while (levels.length && levels.at(-1).deep > column) levels.pop();
            const on = levels.at(-1);
            if (on?.deep !== column || !on.asks) return wrong(line, nameless);
            on.asks = false;
            const end = texted(line, column + rest.match(/^: */)[0].length);
            if (typeof end !== 'number') return end;
            line = end;
            continue;
        }
        const name = nameIn(rest);
        if (name) {
            const own = name.match(itsOwn);
            if (own?.[1]) nicks.add(own[1]);
            const known = name.match(another);
            const sign = own || (known && nicks.has(known[1])) ? '' : signIn(rest);
            if (sign) return signed(line, 'name', sign);
            const off = enter(line, column, false);
            if (off) return off;
            const after = rest.slice(name.length).match(/^[ \t]*/)[0];
            if (after.includes('\t')) return wrong(line, 'has a tab after its colon, where only a space goes');
            column += name.length + after.length;
        } else if (rest && !signIn(rest.replace(itsOwn, ''))) {
            const colon = rest.match(stuckName);
            const noSpace =
                colon && (looksLikeSpace.test(rest[colon[0].length]) ? 'has a space after its colon that only looks like one' : 'has no space after its colon');
            const next = under(line);
            const on = levels.at(-1);
            // A text on the line under its name is that name's, and an item's after its dash; but with names under it, as far in or further, it is one of them.
            const alone = item || (on ? on.waits && on.deep < column : /^[[{]/.test(rest));
            // One in quotes that goes on on the lines under it isn't, whatever is on those.
            const over = /^["']/.test(rest) && closing(line, column)?.at !== line;
            // What it is named, or of what kind it is, may stand on the line before it.
            if (alone && !rest.replace(itsOwn, '')) {
                nicks.add(rest.match(itsOwn)[1] ?? '');
                continue;
            }
            const isName = deepOf(next) >= column && !/^[|>[{]/.test(rest) && nameIn(bare(next));
            if (over && !alone) return wrong(line, quoteOpen);
            // An item with no name, after one with none: what stands further in under it is off, not it.
            const before = item ? lines[on.before ?? -1] : undefined;
            if (!over && !colon && isName && before && !nameIn(before.slice(insideOf(before)))) return odd(below(line), [on]);
            if (!over && (!alone || isName || (colon && /^["']/.test(rest)))) {
                const list = levels.findLast((level) => level.deep <= column);
                const compact = list?.list && list.deep === column && levels.some((level) => !level.list && level.deep === column);
                const noDash = list?.list && !item && !(compact && !isItem(next));
                return wrong(line, noDash ? 'has no dash before it' : (noSpace ?? 'has no colon after its name'));
            }
        }
        const end = texted(line, column);
        if (typeof end !== 'number') return end;
        if (!levels.length) whole = line;
        line = end;
    }
    return null;
};

/* JSON ----------------------------------------------------------------------- */

/** A bracket, a colon or a comma is of its own kind, and what is read as one of these is too: = and ; are. */
const kindOf = (one) => {
    if (one === '=' || one === '=>') return ':';
    if (one === ';') return ',';
    if (/^[{}[\]:,]$/.test(one)) return one;
    if (/^(\/\*|["'/\\\f])$/.test(one)) return 'odd';
    if (/^["']/.test(one)) return 'quoted';
    return looksLikeSpace.test(one) ? 'space' : 'word';
};

/**
 * What it is made of, one after the other, without its remarks: a sign, a text or a name with quotes or without, or a quote
 * with no end, which takes all that comes after it, so it is the last. Each with the lines it begins and ends on, how far in
 * its line begins, and whether it is the first on it.
 */
function* tokensIn(text) {
    const next =
        /[ \t]+|\n|\/\/[^\n]*|#[^\n]*|\/\*[^]*?\*\/|\/\*|"[^"\\]*(?:\\[^][^"\\]*)*"|'[^'\\]*(?:\\[^][^'\\]*)*'|=>|[{}[\]:,;=]|[^ \t\n\f{}[\]:,;=/\\#"'][^ \t\n\f{}[\]:,;=/\\#]*|[^]/y;
    let [line, from, first] = [1, 0, true];
    for (let match; next.lastIndex < text.length && (match = next.exec(text));) {
        const [one] = match;
        const breaks = one.split('\n').length - 1;
        if (one === '\n') [from, first] = [next.lastIndex, true];
        else if (!/^([ \t#]|\/\/|\/\*.)/s.test(one)) {
            const kind = kindOf(one);
            yield { kind, text: one, line, to: line + breaks, deep: text.slice(from).match(/^[ \t]*/)[0].length, first };
            first = false;
            if (kind === 'odd' && /["']/.test(one)) return;
        }
        if (one !== '\n' && breaks) from = match.index + one.lastIndexOf('\n') + 1;
        line += breaks;
    }
}

/** Whether it has remarks: what takes those takes a comma after the last of some too. */
const remarksIn = (text) => {
    for (const [one] of text.matchAll(/"[^"\\]*(?:\\[^][^"\\]*)*"|'[^'\\]*(?:\\[^][^'\\]*)*'|\/[/*]|#/g)) if (!/^["']/.test(one)) return true;
    return false;
};

const inJson = (text) => {
    const wrong = (line, why) => ({ line, why });
    const open = [];
    const ends = { '{': '}', '[': ']' };
    /** The first bracket that is closed further out than it stands, so by the end of the one it is in, and the first end that stands further in than its bracket. */
    let early;
    let late;

    /** Closes the last bracket that is open, and says what may come next. */
    const close = (end) => {
        const start = open.pop();
        if (end.first && end.line > start.line && end.deep < start.deep) early ??= start;
        if (end.first && end.line > start.line && end.deep > start.deep) late ??= end;
        return open.length ? 'comma' : 'nothing';
    };
    const unclosed = () => wrong((early ?? open.at(-1)).line, bracketOpen);
    const tooMany = (one) => wrong((late ?? one).line, "closes a bracket that isn't open");
    /** Whether one that begins a line does so no further in than the bracket it would be in, though what is over it is: so that one's end is missing. */
    const outside = (one, over) => /^(quoted|[{[])$/.test(one.kind) && one.first && open.length > 0 && one.deep <= open.at(-1).deep && over.deep > one.deep;

    /** Whether it is a number, true, false or null: what has no quotes around it. */
    const plain = (one) => /^([-+\d.]+|true|false|null)$/i.test(one.text);

    /** What may come next: what a name has, or an item of a list; a name, or the end of its bracket; its colon; a comma or an end; or no more. */
    let next = 'value';
    const tokens = tokensIn(text);
    /** The three before the one at hand, the last first, and the one after it. */
    let [last, second, third] = [];
    let after;
    for (let one = tokens.next().value; one; [third, second, last, one] = [second, last, one, after]) {
        after = tokens.next().value;
        const { kind, line } = one;
        const inside = open.at(-1)?.kind;
        const ending = kind === '}' || kind === ']';
        if (kind === 'quoted') {
            const its = one.text.split('\n');
            const slash = its.findIndex(
                (part, at) =>
                    !/^[^\\]*(?:\\(?:["'\\/bfnrt]|u[\da-fA-F]{4}|$)[^\\]*)*$/.test(part) || (at === 0 && its.length > 1 && /\\["'],?[ \t]*$/.test(part)),
            );
            if (slash >= 0) return wrong(line + slash, oneBackslash);
        }
        if (kind === 'odd' && /["']/.test(one.text)) return wrong(line, /\\["'],?[ \t]*$/.test(text.split('\n')[line - 1]) ? oneBackslash : quoteOpen);

        if (one.text === '/*') return wrong(line, 'opens a comment that has no end');
        if (kind === 'space') return wrong(line, 'has a space in it that only looks like one');

        // Where something else had to come, a text in quotes over some lines has lost its end, which another has for it.
        const fits = next === 'colon' ? kind === ':' : next === 'comma' ? kind === ',' || ending : next !== 'nothing';
        const long = fits ? undefined : [last, one].find((each) => each?.kind === 'quoted' && each.to > each.line);
        if (long) return wrong(long.line, quoteOpen);
        if (next === 'nothing') {
            if (ending) return tooMany(one);
            if (kind === ':' && /^(quoted|word)$/.test(last.kind)) return wrong(last.line, 'has a name with no { before it');
            if (kind === ',') return after ? wrong(last.line, 'closes a bracket too early') : wrong(line, commaLast);
            return wrong(line, 'is outside the brackets');
        }
        // The end of another bracket than the last one that is open: one further out, or none.
        if (ending && ends[inside ?? ''] !== kind && !(next === 'value' && inside === '{'))
            return open.some((each) => ends[each.kind] === kind && (!one.first || each.deep === one.deep)) ? unclosed() : tooMany(one);
        // Without its first quote a word may go on, up to the other.
        if (/^(value|first|name)$/.test(next) && kind === 'word' && one.text.includes('"')) return wrong(line, 'has a quote with no other before it');
        if (next === 'value') {
            if (kind === '{' || kind === '[') {
                if (open.length > 255) return null;
                open.push(one);
                next = kind === '{' ? 'first' : 'value';
            } else if (kind === 'quoted' || kind === 'word') next = open.length ? 'comma' : 'nothing';
            else if (inside === '[' && ending) {
                if (last.kind === ',' && !remarksIn(text)) return wrong(last.line, commaLast);
                next = close(one);
            } else if (kind === 'odd') return wrong(line, noQuotes(one.text));
            else return last?.kind === ':' ? wrong(last.line, 'has no value after its colon') : wrong(line, kind === ':' ? nameless : commaAlone);
        } else if (next === 'first' || next === 'name') {
            if (kind === '}' && (next === 'first' || remarksIn(text))) next = close(one);
            else if (kind === '}') return wrong(last.line, commaLast);
            else if (kind === 'quoted' || kind === 'word') next = 'colon';
            else if (outside(one, second ?? last)) return unclosed();
            else
                return wrong(
                    line,
                    kind === ',' ? commaAlone : kind === ':' ? nameless : kind === 'odd' ? noQuotes(one.text) : 'has no name before its bracket',
                );
        } else if (next === 'colon') {
            if (kind === ':') next = 'value';
            else if (last.to < line || kind !== 'word') return wrong(last.to, 'has no colon after its name');
            else return wrong(line, last.kind === 'word' ? 'has a name with no quotes around it' : 'has no colon after its name');
        } else if (kind === ',') next = inside === '{' ? 'name' : 'value';
        else if (ending) next = close(one);
        else if (kind === ':') {
            // What it follows is a name: one in a list, or the next, where the one before it has nothing after its colon.
            if (inside === '[') return outside(last, third ?? second) ? unclosed() : wrong(line, 'has a name in a list, with no { before it');
            return second.kind === ':' && second.line < last.line
                ? wrong(second.line, 'has no value after its colon')
                : wrong(line, last.kind === 'word' ? noQuotes(last.text) : 'has a colon where a comma goes');
        } else if (last.to < line) {
            if (kind === 'odd' || (kind === 'word' && after?.kind !== ':' && !(inside === '[' && plain(one)))) return wrong(line, noQuotes(one.text));
            return outside(one, last) ? unclosed() : wrong(last.to, noComma);
        } else if (last.kind === 'word' && /^(word|odd)$/.test(kind) && !plain(last)) return wrong(line, noQuotes(last.text));
        else return wrong(line, last.kind === 'quoted' && /^(word|odd)$/.test(kind) ? quoteInside : commaMissing);
    }
    return open.length ? unclosed() : null;
};
