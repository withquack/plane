/*
 * What has come of the file that is open on Files since its reader opened it: files.js asks, and FileNews.php knows. Somebody
 * else on the server's staff has saved it meanwhile, deleted it or given it another name, or the reader has, on another page
 * or over SFTP, or the server itself. Saved over, what the other changed would be gone, and neither of them would know.
 *
 * So what the other changed comes into the text by itself, line by line, into what the reader has typed as well. Those lines
 * are marked, and it says under the text who it was, when, and which lines. The reader is asked nothing, and Save goes on as
 * before, with what both of them did in it. Only a line that both changed can't be put together like that. It stays as the
 * reader has it, who may be typing there, with both beside each other under the text: Save keeps the reader's, and one press
 * takes the other's.
 *
 * What is said stays until the file is saved or left. What comes of it until then is said with it, and of nobody once it was
 * more than one.
 *
 * Some lines of a text are { line, count }: the first of them, counted from one, and how many. None is where some were.
 */
import { listed } from './says.js';

/* Lines ------------------------------------------------------------------------------------------------------------ */

/** What isn't the same, between the lines at the start and at the end that are: from one line up to another, and up to which in the other text. */
const ends = (was, is) => {
    let from = 0;
    while (from < was.length && from < is.length && was[from] === is[from]) from += 1;
    let end = 0;
    while (end < was.length - from && end < is.length - from && was[was.length - 1 - end] === is[is.length - 1 - end]) end += 1;
    return { from, to: was.length - end, till: is.length - end };
};

/** The lines that are there once in each of two texts, in the order they are in both: where each is in the one and in the other. */
const once = (a, b) => {
    const places = (lines) => {
        const at = new Map();
        lines.forEach((line, index) => at.set(line, at.has(line) ? -1 : index));
        return at;
    };
    const there = places(b);
    const pairs = [...places(a)].filter(([line, at]) => at >= 0 && there.get(line) >= 0).map(([line, at]) => [at, there.get(line)]);
    // The most of them that are in the same order: for each number of them, those that end the earliest in the other.
    const last = [];
    const before = [];
    pairs.forEach(([, at], index) => {
        let [low, high] = [0, last.length];
        while (low < high) {
            const middle = (low + high) >> 1;
            if (pairs[last[middle]][1] < at) low = middle + 1;
            else high = middle;
        }
        before[index] = last[low - 1] ?? -1;
        last[low] = index;
    });
    const found = [];
    for (let index = last.at(-1) ?? -1; index >= 0; index = before[index]) found.push(pairs[index]);
    return found.reverse();
};

/** What was changed, a stretch at a time: the lines from one up to another, counted from none, and what is there instead. */
const changed = (was, is, first = 0) => {
    const { from, to, till } = ends(was, is);
    const [a, b] = [was.slice(from, to), is.slice(from, till)];
    if (!a.length && !b.length) return [];
    // Too much to compare line by line: between the lines that are there once in each, or else all of it is one change.
    if (a.length * b.length > 4e6) {
        const parts = once(a, b);
        if (!parts.length) return [{ from: first + from, to: first + to, lines: b }];
        let [i, j] = [0, 0];
        return [...parts, [a.length, b.length]].flatMap(([inA, inB]) => {
            const found = changed(a.slice(i, inA), b.slice(j, inB), first + from + i);
            [i, j] = [inA + 1, inB + 1];
            return found;
        });
    }
    // How many lines are the same in both from each on, so the most of them are kept.
    const same = Array.from({ length: a.length + 1 }, () => new Uint32Array(b.length + 1));
    for (let i = a.length - 1; i >= 0; i -= 1) {
        for (let j = b.length - 1; j >= 0; j -= 1) same[i][j] = a[i] === b[j] ? same[i + 1][j + 1] + 1 : Math.max(same[i + 1][j], same[i][j + 1]);
    }
    const found = [];
    let [i, j] = [0, 0];
    while (i < a.length || j < b.length) {
        if (i < a.length && j < b.length && a[i] === b[j]) {
            i += 1;
            j += 1;
            continue;
        }
        const hunk = { from: first + from + i, to: 0, lines: [] };
        while (i < a.length || j < b.length) {
            if (i < a.length && j < b.length && a[i] === b[j]) break;
            if (j >= b.length || (i < a.length && same[i + 1][j] >= same[i][j + 1])) i += 1;
            else hunk.lines.push(b[j++]);
        }
        hunk.to = first + from + i;
        found.push(hunk);
    }
    return found;
};

/** A stretch of the text as one of them has it, with what they changed in it. */
const asIn = (was, hunks, from, to) => {
    let lines = [];
    let at = from;
    for (const hunk of hunks) {
        lines = lines.concat(was.slice(at, hunk.from), hunk.lines);
        at = hunk.to;
    }
    return lines.concat(was.slice(at, to));
};

/**
 * What the reader has typed, with what the other has saved put into it. `was` is the file as the reader opened it. Lines that
 * each added at the same place are both kept, the other's first.
 *
 * With the text: which of its lines are as the other left them (marked), how many the other took out with none in their
 * place (less), and those that both changed, not in the same way, where they are as the reader has them, with the other's
 * (both).
 */
export const merge = (was, mine, theirs) => {
    const base = was.split('\n');
    const own = changed(base, mine.split('\n'));
    const other = changed(base, theirs.split('\n'));
    const text = [];
    const marked = [];
    const both = [];
    let less = 0;
    const put = (lines) => {
        for (const line of lines) text.push(line);
    };
    const mark = (lines) => {
        if (lines.length) marked.push({ line: text.length + 1, count: lines.length });
        put(lines);
    };
    let [at, mineAt, theirsAt] = [0, 0, 0];
    while (mineAt < own.length || theirsAt < other.length) {
        const from = Math.min(own[mineAt]?.from ?? Infinity, other[theirsAt]?.from ?? Infinity);
        put(base.slice(at, from));
        // All that lies over one another from here on.
        const [ours, others] = [[], []];
        let to = from;
        const lies = (hunk) => hunk && (hunk.from < to || hunk.from === from);
        for (;;) {
            if (lies(own[mineAt])) ours.push(own[mineAt++]);
            else if (lies(other[theirsAt])) others.push(other[theirsAt++]);
            else break;
            to = Math.max(to, ours.at(-1)?.to ?? to, others.at(-1)?.to ?? to);
        }
        const [mineHere, theirsHere] = [asIn(base, ours, from, to), asIn(base, others, from, to)];
        if (!others.length) {
            put(mineHere);
        } else if (!ours.length) {
            less += Math.max(0, to - from - theirsHere.length);
            mark(theirsHere);
        } else if (mineHere.join('\n') === theirsHere.join('\n')) {
            put(mineHere);
        } else if (from === to) {
            mark(theirsHere);
            put(mineHere);
        } else {
            both.push({ line: text.length + 1, count: mineHere.length, theirs: theirsHere });
            put(mineHere);
        }
        at = to;
    }
    put(base.slice(at));
    return { text: text.join('\n'), marked, less, both };
};

/** Where a line of the one text is in the other, each counted from none: where the reader's cursor is, or the first line they see, once the other's have come in. */
export const placer = (before, after) => {
    const hunks = changed(before.split('\n'), after.split('\n'));
    return (line) => {
        let moved = 0;
        for (const { from, to, lines } of hunks) {
            if (from > line) break;
            if (to > line) return from + moved + Math.min(line - from, Math.max(0, lines.length - 1));
            moved += lines.length - (to - from);
        }
        return line + moved;
    };
};

/** Those lines a stretch at a time, in the order they are in. One that has none any more counts as the line it was at. */
const stretches = (spans) =>
    spans
        .map(({ line, count }) => ({ line, count: Math.max(1, count) }))
        .sort((a, b) => a.line - b.line)
        .reduce((all, { line, count }) => {
            const last = all.at(-1);
            if (last && last.line + last.count >= line) last.count = Math.max(last.count, line + count - last.line);
            else all.push({ line, count });
            return all;
        }, []);

/** Each of those lines by itself, by its number. */
const each = (spans) => spans.flatMap(({ line, count }) => Array.from({ length: count }, (_, index) => line + index));

/** The first line of each marked stretch, which the button that leads to them names one after another. */
export const marksOf = ({ marked }) => stretches(marked).map(({ line }) => line);

/** Whether only remarks have changed in a file, and lines with nothing on them. */
export const onlyRemarks = (was, is) => {
    const own = (text) => text.split('\n').filter((line) => line.trim() && !/^\s*(#|\/\/)/.test(line)).join('\n');
    return own(was) === own(is);
};

/* What is said, as the text goes on --------------------------------------------------------------------------------- */

/** Whether both are of one and the same. */
const alike = (one, other) => one.by === other.by && one.you === other.you && one.how === other.how;

/** It, or null once there is nothing left to say of it. What was taken where the other had deleted it is no line to be marked. */
const left = (news) => (news.marked.length || news.both.length || news.less || news.named || (news.used && !news.used.length) ? news : null);

/**
 * What is said once the reader has typed on, by the text before and after. A line is the other's for as long as it is as they
 * left it, and what both changed is asked for as long as it isn't the same. Null is nothing, once the reader has seen to all
 * of it like that.
 */
export const typedOn = (news, before, after) => {
    if (news.gone || before === after) return news;
    const [was, is] = [before.split('\n'), after.split('\n')];
    const { from, to, till } = ends(was, is);
    const by = till - to;
    // What is typed in some lines belongs to them. Joined with a line beside them they have that one too, on both sides, so
    // that taking the other's brings it back.
    const follow = (span) => {
        const [first, past] = [span.line - 1, span.line - 1 + span.count];
        if ((!by && from === to) || (past <= from && !(past === from && !span.count))) return span;
        if (first >= to) return { ...span, line: span.line + by };
        const [start, end] = [Math.min(first, from), Math.max(past, to)];
        return { ...span, line: start + 1, count: end - start + by, ...(span.theirs && { theirs: [...was.slice(start, first), ...span.theirs, ...was.slice(past, end)] }) };
    };
    const kept = (spans) =>
        stretches(
            each(spans).flatMap((line) => {
                const now = follow({ line, count: 1 });
                return now.count === 1 && is[now.line - 1] === was[line - 1] ? [now] : [];
            }),
        );
    const marked = kept(news.marked);
    const both = news.both.map(follow).filter(({ line, count, theirs }) => is.slice(line - 1, line - 1 + count).join('\n') !== theirs.join('\n'));
    const used = news.used?.length ? kept(news.used) : news.used;
    // Typed anywhere else, it is as it was.
    if (JSON.stringify([marked, both, used]) === JSON.stringify([news.marked, news.both, news.used])) return news;
    return left({ ...news, marked, both, used: used?.length || !news.used?.length ? used : undefined });
};

/**
 * What is said once more has come in: that (`news`, or null where it comes without a word), and what was said before, where
 * its lines are by now. `was` is the file as the page had it, `before` what the reader had of it, `after` what they have with
 * `theirs` in it.
 */
export const joined = (old, news, { was, before, after, theirs }) => {
    if (!old || old.gone) return news;
    const [had, has] = [before.split('\n'), after.split('\n')];
    const [now, then] = [placer(before, after), placer(before, was)];
    const since = changed(was.split('\n'), theirs.split('\n'));
    const kept = (spans) => each(spans).flatMap((line) => (has[now(line - 1)] === had[line - 1] ? [{ line: now(line - 1) + 1, count: 1 }] : []));
    /** What both had changed is as it was said for as long as the other hasn't changed it again: then it is new, or it is the same by now. */
    const stands = ({ line, theirs: lines }) => {
        const from = then(line - 1);
        const to = Math.max(from + 1, from + lines.length);
        return !since.some((hunk) => hunk.from < to && Math.max(hunk.to, hunk.from + 1) > from);
    };
    const both = [...old.both.filter(stands).map((one) => ({ ...one, line: now(one.line - 1) + 1 })), ...(news?.both ?? [])].sort((a, b) => a.line - b.line);
    const marked = stretches([...kept(old.marked), ...(news?.marked ?? [])]);
    const said = news ?? { ...old, used: old.used?.length ? stretches(kept(old.used)) : old.used };
    return left({
        ...said,
        ...(news && !alike(old, news) && (old.marked.length || old.both.length || old.less) && { by: '', you: false, how: '' }),
        named: news?.named ?? old.named,
        marked,
        both,
        less: old.less + (news?.less ?? 0),
    });
};

/** The text with the other's in place of the reader's where both had changed it, and what is said then. */
export const useOther = (news, text) => {
    const lines = text.split('\n');
    const used = [];
    let now = [];
    let at = 0;
    for (const { line, count, theirs } of news.both) {
        now = now.concat(lines.slice(at, line - 1));
        if (theirs.length) used.push({ line: now.length + 1, count: theirs.length });
        now = now.concat(theirs);
        at = line - 1 + count;
    }
    const taken = now.concat(lines.slice(at)).join('\n');
    const place = placer(text, taken);
    return { text: taken, news: { ...news, both: [], used, asSaved: undefined, marked: stretches([...each(news.marked).map((line) => ({ line: place(line - 1) + 1, count: 1 })), ...used]) } };
};

/* In words --------------------------------------------------------------------------------------------------------- */

const many = (spans) => stretches(spans).reduce((sum, { count }) => sum + count, 0) > 1;

/** "line 12", "lines 12 and 14", "lines 12 to 15 and 20", and of more places than three only how many: "9 lines". */
const linesIn = (spans) => {
    const all = stretches(spans);
    const count = all.reduce((sum, one) => sum + one.count, 0);
    if (all.length > 3) return `${count} lines`;
    return `${count > 1 ? 'lines' : 'line'}\u00a0${listed(all.flatMap((one) => (one.count > 2 ? [`${one.line} to ${one.line + one.count - 1}`] : each([one]))))}`;
};

const atStart = (words) => words.charAt(0).toUpperCase() + words.slice(1);

/** Who it was, or '' where nobody is known, and where or how, for the reader's own and what a program did. */
const teller = ({ by, you, how }) => ({
    who: how === 'upload' ? 'The upload' : you ? 'You' : by,
    where: how === 'key' ? ', with an API key' : you ? (how === 'sftp' ? ', over SFTP' : ', on another page') : '',
});

/** Whose it is, as it stands beside "Yours", after "Use", and after "is now as". */
const whose = ({ by, you, how }) => {
    const mine = you ? 'Here' : 'Yours';
    if (how === 'upload') return { theirs: 'In the upload', mine, use: "the upload's", as: 'in the upload' };
    if (you && !how) return { theirs: 'On the other page', mine, use: "the other page's", as: 'on the other page' };
    if (by && !you) return { theirs: `${by}'s`, mine, use: `${by}'s`, as: `${by} has` };
    return { theirs: 'On the server', mine, use: "the server's", as: 'on the server' };
};

/** What is said of it: what happened, then what that means for what the reader has typed, if anything (`typed`), who may save it or not (`saves`). */
export const newsWords = (news, { typed, saves }) => {
    const { marked, less, both, gone, named, asSaved, used } = news;
    const { who, where } = teller(news);
    const at = news.at && ` ${news.at}`;
    if (gone) {
        return {
            says: `${asSaved ? "It isn't saved yet. " : ''}${who ? `${who} deleted it${at}${where}.` : `It was deleted on the server${at}.`}`,
            means: saves ? `Save ${asSaved ? 'once more ' : ''}puts it back, as it is here.` : '',
        };
    }

    const all = [...marked, ...both];
    let renamed = '';
    if (named) {
        const { who: namer, where: from } = teller(named);
        const when = named.at && ` ${named.at}`;
        renamed = namer ? `${namer} renamed ${named.was} to ${named.now}${when}${from}.` : `${named.was} was renamed to ${named.now} on the server${when}.`;
        if (!all.length && !less && !used) return { says: renamed, means: typed ? 'What you typed is still here.' : '' };
        renamed += ' ';
    }
    if (used) {
        const those = used.length ? atStart(linesIn(used)) : 'What both changed';
        const [are, them] = many(used) ? ['are', 'them'] : ['is', 'it'];
        const { as } = whose(news);
        return {
            says: `${renamed}${those} ${are} now as ${as.endsWith(' has') ? `${as} ${them}` : as}${used.length ? ', and marked' : ''}.`,
            means: typed ? 'Save keeps the rest of what you typed.' : '',
        };
    }

    const [them, they] = many(all) ? ['them', 'They are'] : ['it', 'It is'];
    const more = less === 1 ? '1 line' : `${less} lines`;
    const were = less === 1 ? 'was' : 'were';
    const happened = !all.length
        ? who
            ? `${who} deleted ${more} from it${at}${where}.`
            : `${atStart(more)} ${were} deleted from it on the server${at}.`
        : who
          ? `${who} changed ${linesIn(all)}${less ? ` and deleted ${less} more` : ''}${at}${where}.`
          : `${atStart(linesIn(all))} changed on the server${at}${less ? `, and ${less} more ${were} deleted` : ''}.`;
    const says = `${both.length && asSaved ? "It isn't saved yet. " : ''}${renamed}${happened}`;
    const marks = `${atStart(linesIn(marked))} ${many(marked) ? 'are' : 'is'} marked`;
    if (both.length) {
        const [too, keeps] = news.you ? ['here too', 'what is here'] : ['too', 'yours'];
        return { says, means: `You changed ${marked.length ? linesIn(both) : them} ${too}, and Save ${asSaved ? 'once more ' : ''}keeps ${keeps}.${marked.length ? ` ${marks}.` : ''}` };
    }
    const kept = asSaved ? 'saved with yours' : typed ? 'Save keeps what you typed too' : '';
    if (!marked.length) return { says, means: kept && `${asSaved ? `It is ${kept}` : kept}.` };
    return { says, means: `${less ? marks : `${they} marked`}${kept && `, and ${kept}`}.` };
};

/** Both of each line that both changed, the other's first: the reader's as it is in the text (`lines`) by now, and what stands for one that has nothing on it or isn't there. */
export const bothRows = (news, lines) => {
    const { theirs, mine } = whose(news);
    const own = theirs === `${news.by}'s`;
    return news.both.flatMap((one) =>
        [
            { name: theirs, is: one.theirs },
            { name: mine, is: lines.slice(one.line - 1, one.line - 1 + one.count) },
        ].map(({ name, is }) => ({
            name: news.both.length === 1 ? name : `Line\u00a0${one.line}, ${own && name === theirs ? name : name.charAt(0).toLowerCase() + name.slice(1)}`,
            text: is.join('\n'),
            none: is.length ? (is.join('').trim() ? '' : 'empty') : 'deleted',
        })),
    );
};

/** What takes the other's, for all of those lines. */
export const useWords = (news) => `Use ${whose(news).use}`;
