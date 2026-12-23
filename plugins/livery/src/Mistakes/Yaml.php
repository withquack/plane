<?php

namespace QuackHost\Livery\Mistakes;

use QuackHost\Livery\Mistake;

/**
 * The first mistake in a file of YAML, as SnakeYAML finds it for a server: mistakes.js's own, rule by rule (Mistake).
 *
 * What reads a file trips where it can go no further, which may be many lines after the one that is wrong. So the line
 * said here is the one to look at: the one that opened the quote, or, where one doesn't line up, the one that lines them
 * all up once it is moved (odd()).
 */
final class Yaml
{
    /** As many in each other as is told of: those who read a server's files take a hundred, and nobody writes them. */
    private const DEEPEST = 100;

    /** What a text is named for use elsewhere, as *name has it there. */
    private const NICK = '[^ \t\n:,[\]{}/.*&]+(?=[ \t\n?:,\]}%@`]|\z)';

    /** That, and what kind it is, before the text itself. */
    private const ITS_OWN = '~(?:&(' . self::NICK . ')|!(?:!(?:null|bool|int|float|binary|timestamp|omap|pairs|set|str|seq|map))?(?=[ \t]|\z)) *+~A';

    private const ANOTHER = '~\*(' . self::NICK . ') *+~A';

    /** A text in quotes, whole. */
    private const IN_QUOTES = '"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+"|\'[^\']*+(?:\'\'[^\']*+)*+\'';

    private const QUOTED_NAME = '~(?:' . self::IN_QUOTES . '|\[[^[\]{}"\']*+\]|\{[^[\]{}"\']*+\})[ \t]*+:(?=[ \t]|\z)~As';

    /** A name with a colon right before what it is, as it may be with quotes around it or without, but in no address. */
    private const STUCK_NAME = '~(?:' . self::IN_QUOTES . '|[^"\'[{:][^:]*+):(?!//)(?=[^ \t])~As';

    /** What can't be seen, nor read: all but tabs and new lines of what isn't a sign. */
    private const UNSEEN = '~[\x00-\x08\x0b-\x1f\x7f]|\xc2[\x80-\x84\x86-\x9f]|\xef\xbf[\xbe\xbf]~';

    /**
     * Names, or the items of a list, that begin as far in as the first of them (deep), the last of them last; the lines the
     * first and the last of each are on, and the one before the last; whether what is in the last may come on the lines under
     * it, as nothing does on its own (waits); and whether the last is a name on a line of its own, after "? ", with what it
     * is on the next, after ": " (asks).
     *
     * @var array<int, object{deep: int, list: bool, first: int, last: int, before: ?int, waits: bool, asks: bool}>
     */
    private array $levels = [];

    /** Whether what was read last is a text without quotes, which goes on on the lines under it that are further in. */
    private bool $goesOn = false;

    /** The line all of it so far is on, in brackets, after which nothing may come. */
    private int $whole = -1;

    /** Whether it has begun. */
    private bool $any = false;

    /**
     * @param string[] $lines
     * @param array<string, true> $nicks what some texts are named before them
     */
    private function __construct(private readonly array $lines, private array $nicks = []) {}

    /** @return ?array{line: int, why: string} */
    public static function in(string $text): ?array
    {
        $lines = explode("\n", $text);
        if ($trip = (new self($lines))->trip()) {
            $odd = isset($trip['beside']) ? self::odd($lines, $trip['line'], $trip['beside']) : ['at' => $trip['line'], 'why' => ''];

            return ['line' => 1 + $odd['at'], 'why' => $odd['why'] ?: $trip['why']];
        }

        return preg_match(self::UNSEEN, $text, $unseen, PREG_OFFSET_CAPTURE)
            ? ['line' => 1 + substr_count($text, "\n", 0, $unseen[0][1]), 'why' => "has a character in it that can't be seen, and can't be read"]
            : null;
    }

    /* A line ----------------------------------------------------------------------------------------------------------- */

    private static function empty(string $line): bool
    {
        $deep = strspn($line, ' ');

        return $deep === strlen($line) || $line[$deep] === '#';
    }

    private static function bare(string $line): string
    {
        return ltrim($line, " \t");
    }

    private static function deepOf(string $line): int
    {
        return strspn($line, ' ');
    }

    /** Whether another document begins there, or this one ends. */
    private static function parts(string $line): bool
    {
        return preg_match('/(?:-{3}|\.{3})(?:[ \t]|\z)/A', $line) === 1;
    }

    /** Whether a line begins an item of a list, and how far in what it has begins, after the dashes before it. */
    private static function isItem(string $line, int $from = 0): bool
    {
        return preg_match('/ *+-(?:[ \t]|\z)/A', $line, $found, 0, $from) === 1;
    }

    private static function insideOf(string $line): int
    {
        preg_match('/ *+(?:- ++)*+/A', $line, $found);

        return strlen($found[0]);
    }

    /** Where the colon after a name is, or one in the middle of a text: with a space or nothing after it, and not in a remark. */
    private static function colonIn(string $text): int
    {
        $colon = preg_match('/:(?:[ \t]|\z)/', $text, $found, PREG_OFFSET_CAPTURE) ? $found[0][1] : -1;
        $remark = preg_match('/[ \t]#/', $text, $found, PREG_OFFSET_CAPTURE) ? $found[0][1] : -1;

        return $remark >= 0 && $remark < $colon ? -1 : $colon;
    }

    /** The name a line begins with, up to its colon, '' where it begins with none. */
    private static function nameIn(string $text): string
    {
        if (preg_match(self::QUOTED_NAME, $text, $quoted)) {
            return $quoted[0];
        }

        return strspn($text, '"\'[{', 0, 1) ? '' : substr($text, 0, self::colonIn($text) + 1);
    }

    /** The sign a text begins with, where that means something else than itself, '' where it is only a text. */
    private static function signIn(string $text): string
    {
        $sign = $text[0] ?? '';
        if ($sign === '|' || $sign === '>') {
            return preg_match('/[|>](?:[-+][1-9]?|[1-9][-+]?)?(?: *\z| +#)/A', $text) ? '' : $sign;
        }

        return preg_match('/[@`%*&!,\]}]|[-?](?:[ \t]|\z)/A', $text) ? $sign : '';
    }

    /* What is wrong ---------------------------------------------------------------------------------------------------- */

    /** @return array{line: int, why: string} */
    private static function wrong(int $line, string $why): array
    {
        return ['line' => $line, 'why' => $why];
    }

    /** @return array{line: int, why: string} */
    private static function signed(int $line, string $what, string $sign): array
    {
        return self::wrong($line, "has a $what that begins with $sign and has no quotes around it");
    }

    /**
     * One that doesn't line up, with the lines of those it is at odds with.
     *
     * @param array<?object> $levels
     * @return array{line: int, why: string, beside: int[]}
     */
    private static function apart(int $line, array $levels): array
    {
        $beside = [];
        foreach (array_filter($levels) as $level) {
            array_push($beside, $level->last, $level->first);
        }

        return ['beside' => $beside] + self::wrong($line, "doesn't line up with the lines around it");
    }

    /**
     * Of those around one that doesn't line up, the odd one, and what is wrong with it. Each is tried as it may have been
     * before a slip: further in or out, as others are, and with or without a dash before it. The one it is, is the one that
     * lets the reader get furthest so; then that leaves the least that looks wrong (rough()); then whose slip is the
     * likelier; and then the nearest to where the reader trips.
     *
     * @param string[] $all
     * @param int[] $beside
     * @return array{at: int, why: string}
     */
    private static function odd(array $all, int $trips, array $beside): array
    {
        $full = array_filter($all, fn (string $line) => !self::empty($line));
        $steps = [];
        $over = INF;
        foreach (array_map(self::deepOf(...), $full) as $deep) {
            if ($deep > $over) {
                $steps[$deep - $over] = ($steps[$deep - $over] ?? 0) + 1;
            }
            $over = $deep;
        }
        // How far in it goes at a step: by one, or by as much only once, may be the slip itself.
        $steps = array_filter($steps, fn (int $times, int $step) => $step > 1 && $times > 1, ARRAY_FILTER_USE_BOTH);
        arsort($steps);
        $usual = array_key_first($steps) ?? 2;
        preg_match_all('~&(' . self::NICK . ')~', implode("\n", $full), $found);
        $nicks = array_fill_keys($found[1], true);

        // It first, then those above it, the nearest first; and those it is at odds with, where they aren't far.
        $above = [];
        for ($at = $trips; $at >= 0 && count($above) < 20; $at--) {
            if (!self::empty($all[$at])) {
                $above[] = $at;
            }
        }
        $far = array_values(array_filter(array_unique($beside), fn (int $at) => $at < array_last($above) && $at > $trips - 2000));
        $under = array_filter(array_slice($all, $trips + 1, 5), fn (string $line) => !self::empty($line));
        $near = [...array_map(fn (int $at) => $all[$at], [...$above, ...$far]), ...$under];
        $columns = array_values(array_unique([...array_map(self::deepOf(...), $near), ...array_map(self::insideOf(...), $near)]));

        $best = ['at' => $trips, 'why' => '', 'reach' => $trips, 'rough' => 0, 'odds' => 0.0];
        foreach ([$above, $far] as $tries) {
            if ($tries === []) {
                continue;
            }
            $part = self::around($all, min($tries), $trips);
            $lines = array_map(fn (int $at) => $all[$at], $part);
            $own = self::rough($lines, $usual);
            foreach ($tries as $at) {
                $index = array_search($at, $part, true);
                foreach (self::ways($all[$at], $full, $near, $columns) as [$why, $text, $odds]) {
                    $now = array_replace($lines, [$index => $text]);
                    $trip = (new self($now, $nicks))->trip();
                    $reach = $trip ? $part[$trip['line']] : INF;
                    if ($reach <= $trips || $reach < $best['reach']) {
                        continue;
                    }
                    $rough = self::rough($now, $usual) - $own;
                    if ($reach > $best['reach'] || $rough < $best['rough'] || ($rough === $best['rough'] && $odds < $best['odds'])) {
                        $best = ['at' => $at, 'why' => $why, 'reach' => $reach, 'rough' => $rough, 'odds' => $odds];
                    }
                }
            }
        }

        return $best;
    }

    /**
     * The lines from one on to a while after it trips, under the names those are in: which of the file's each is.
     *
     * @param string[] $all
     * @return int[]
     */
    private static function around(array $all, int $from, int $trips): array
    {
        $names = [];
        [$deep, $item] = [self::deepOf($all[$from]), self::isItem($all[$from])];
        for ($at = $from - 1; $at >= 0 && ($deep || $item); $at--) {
            $its = self::deepOf($all[$at]);
            // A list may stand as far in as the name it is of.
            if (self::empty($all[$at]) || $its > $deep || ($its === $deep && !($item && !self::isItem($all[$at])))) {
                continue;
            }
            array_unshift($names, $at);
            [$deep, $item] = [$its, self::isItem($all[$at])];
        }

        return [...$names, ...range($from, min(count($all), $trips + 60) - 1)];
    }

    /**
     * A line as it may have been, what is wrong with it then, and how unlikely the slip is: the less so where its name stands
     * as far in elsewhere in the file as it then does, and where it was an even number of spaces in and no longer is.
     *
     * @param string[] $full
     * @param string[] $near
     * @param int[] $columns
     * @return array<array{0: string, 1: string, 2: float}>
     */
    private static function ways(string $line, array $full, array $near, array $columns): array
    {
        [$deep, $inside] = [self::deepOf($line), self::insideOf($line)];
        $put = fn (int $column, string $text): string => str_repeat(' ', $column) . $text;
        $own = substr($line, $inside);
        $name = self::nameIn($own);
        $same = [];
        foreach ($name === '' ? [] : $full as $one) {
            if (str_contains($one, $name) && substr_compare($one, $name, $to = self::insideOf($one), strlen($name)) === 0) {
                $same[$to] = ($same[$to] ?? 0) + 1;
            }
        }
        $fits = fn (int $to): int => ($same[$to] ?? 0) - ($to === $inside ? 1 : 0);
        $way = function (string $why, string $text, float $odds) use ($fits, $inside): array {
            $fitter = $fits(self::insideOf($text)) - $fits($inside);

            return [$why, $text, $fitter > 0 ? $odds / 10 : ($fitter < 0 ? $odds + 3 : $odds)];
        };

        $alone = count(array_filter($near, fn (string $one) => self::deepOf($one) === $deep)) < 3 ? 0.5 : 0.0;
        // An item may have been where it lines up, or where what is in it does.
        $places = self::isItem($line)
            ? array_unique([...$columns, ...array_filter(array_map(fn (int $to) => $to - $inside + $deep, $columns), fn (int $to) => $to >= 0)])
            : $columns;
        $ways = array_map(fn (int $to) => $way('', $put($to, substr($line, $deep)), ceil(abs($to - $deep) / 2) - $alone + ($to % 2 - $deep % 2) / 2), $places);
        if (self::isItem($line)) {
            $less = preg_replace('/^- *+/', '', substr($line, $deep));
            foreach ([$deep, strlen($line) - strlen($less)] as $to) {
                $ways[] = $way("has a dash before it that doesn't belong there", $put($to, $less), 1);
            }

            return $ways;
        }
        $dashed = [$put($deep, "- $own")];
        foreach ($columns as $to) {
            if ($to < $deep) {
                $dashed[] = $put($to, '-' . $put(max($deep - $to - 1, 1), $own));
            }
        }

        return [...$ways, ...array_map(fn (string $text) => $way('has no dash before it', $text, $name === '' ? 1 : 2), $dashed)];
    }

    /**
     * How much in some lines looks wrong, though it can be read: a file that begins with a list, a step in that isn't the
     * file's own, a name with nothing in it, or one that is there twice, a list right in a list, or one with a name in one
     * item and none in another, and a dash where the text over it goes on.
     *
     * @param string[] $lines
     */
    private static function rough(array $lines, int $usual): int
    {
        $blocks = [];
        $count = (int) self::isItem(array_find($lines, fn (string $line) => !self::empty($line)) ?? '');
        // From how far in on a dash can't be meant after its text, and whether it has none, after its colon.
        [$overDeep, $overInside, $from, $empty] = [0, 0, INF, false];
        foreach ($lines as $line) {
            if (self::empty($line)) {
                continue;
            }
            [$deep, $inside, $item] = [self::deepOf($line), self::insideOf($line), self::isItem($line)];
            $name = self::nameIn(substr($line, $inside));
            if ($deep > $overDeep && $deep - $overDeep !== $usual) {
                $count++;
            }
            if ($empty && ($item ? $deep < $overInside : $inside <= $overInside)) {
                $count++;
            }
            if ($item && (preg_match('/ *+- +-[ \t]/A', $line) || ($deep >= $from && !$empty))) {
                $count++;
            }
            while ($blocks && array_last($blocks)->deep > $inside) {
                array_pop($blocks);
            }
            $on = array_last($blocks);
            if ($on?->deep !== $inside) {
                $blocks[] = $on = (object) ['deep' => $inside, 'names' => [], 'item' => ''];
            }
            if ($item) {
                $has = $name !== '' ? 'name' : 'text';
                if ($on->item !== '' && $on->item !== $has) {
                    $count++;
                }
                [$on->names, $on->item] = [[], $has];
            }
            if ($name !== '' && isset($on->names[$name])) {
                $count++;
            }
            $on->names[$name] = true;
            [$overDeep, $overInside, $empty] = [$deep, $inside, preg_match('/:[ \t]*(?:#.*)?\z/s', $line) === 1];
            $from = match (true) {
                $name !== '' => $inside,
                $item => max($deep, (int) strrpos(substr($line, 0, $inside), '-')) + 1,
                default => $from,
            };
        }

        return $count;
    }

    /* The reader ------------------------------------------------------------------------------------------------------- */

    /** Where the next line with something on it is, and what that is, '' after the last. */
    private function below(int $line): int
    {
        do {
            $line++;
        } while (isset($this->lines[$line]) && self::empty($this->lines[$line]));

        return $line;
    }

    private function under(int $line): string
    {
        return $this->lines[$this->below($line)] ?? '';
    }

    /** A name or an item where it stands: with others as far in, or in the last one, where that waits for it. */
    private function enter(int $line, int $column, bool $list): ?array
    {
        $left = null;
        while ($this->levels && array_last($this->levels)->deep > $column) {
            $left = array_pop($this->levels);
        }
        $on = array_last($this->levels);
        // A list may stand as far in as the name it is of, and a name after it goes on with those.
        if ($on?->list && !$list && $on->deep === $column && ($this->levels[count($this->levels) - 2] ?? null)?->deep === $column) {
            array_pop($this->levels);
            $on = array_last($this->levels);
        }
        if ($on?->deep === $column && $on->list === $list) {
            [$on->before, $on->last, $on->asks] = [$on->last, $line, false];

            return null;
        }
        if ($on ? $left || !$on->waits || ($on->deep === $column && !$list) : $left) {
            return self::apart($line, [$left, $on]);
        }
        if ($on) {
            $on->waits = false;
        }
        $this->levels[] = (object) ['deep' => $column, 'list' => $list, 'first' => $line, 'last' => $line, 'before' => null, 'waits' => false, 'asks' => false];

        return null;
    }

    /**
     * Where a text in quotes ends, or null where it doesn't.
     *
     * @return ?array{at: int, to: int}
     */
    private function closing(int $line, int $column): ?array
    {
        $inside = $this->lines[$line][$column] === '"' ? '~[^"\\\\]*+(?:\\\\(?:.|\z)[^"\\\\]*+)*+~As' : "~[^']*+(?:''[^']*+)*+~A";
        for ($at = $line, $from = $column + 1; isset($this->lines[$at]) && ($at === $line || !self::parts($this->lines[$at])); $at++, $from = 0) {
            preg_match($inside, $this->lines[$at], $taken, 0, $from);
            $end = $from + strlen($taken[0]);
            if ($end < strlen($this->lines[$at])) {
                return ['at' => $at, 'to' => $end + 1];
            }
        }

        return null;
    }

    /**
     * A \ in a text in double quotes that begins nothing its reader knows: the line it is on, or -1.
     *
     * @param ?array{at: int, to: int} $end
     */
    private function backslash(int $line, int $column, ?array $end): int
    {
        if ($this->lines[$line][$column] !== '"') {
            return -1;
        }
        for ($at = $line; $at <= ($end['at'] ?? $line); $at++) {
            $from = $at === $line ? $column + 1 : 0;
            $text = substr($this->lines[$at], $from, $end && $end['at'] === $at ? $end['to'] - 1 - $from : null);
            preg_match('~[^\\\\]*+(?:\\\\(?:["\\\\0LNP_abefnrtv \t]|x[\da-fA-F]{2}|u[\da-fA-F]{4}|U[\da-fA-F]{8}|\z)[^\\\\]*+)*+~A', $text, $known);
            if (strlen($known[0]) < strlen($text)) {
                return $at;
            }
        }

        // One before the last quote of the line takes it for a letter, and the text goes on after it.
        return ($end['at'] ?? -1) !== $line && preg_match('~\\\\"[ \t]*+(?:#.*)?\z~s', $this->lines[$line]) ? $line : -1;
    }

    /** The line a text in quotes ends on, or what is wrong. What comes after it on that line is nothing, or a remark. */
    private function quoted(int $line, int $column): int|array
    {
        $end = $this->closing($line, $column);
        $slash = $this->backslash($line, $column, $end);
        if ($slash >= 0) {
            return self::wrong($slash, Mistake::ONE_BACKSLASH);
        }
        if (!$end) {
            return self::wrong($line, Mistake::QUOTE_OPEN);
        }
        $rest = substr($this->lines[$end['at']], $end['to']);
        if (self::empty($rest)) {
            return $end['at'];
        }
        if ($end['at'] !== $line) {
            return self::wrong($line, Mistake::QUOTE_OPEN);
        }

        return self::wrong($line, match (true) {
            (bool) preg_match('/ *+\t[ \t]*+(?:#|\z)/A', $rest) => 'has a tab after its text, where only a space goes',
            (bool) preg_match('~(?:[ \t]|' . Mistake::LIKE_SPACE . ')*+\z~A', $rest) => 'has a space at its end that only looks like one',
            default => Mistake::QUOTE_INSIDE,
        });
    }

    /** The line a list or names in brackets end on, what is wrong, or null where there is more in them than is told of. */
    private function bracketed(int $line, int $column): int|array|null
    {
        $lines = $this->lines;
        // What closes each bracket that is open, and whether what it is in has had its colon.
        $ends = [];
        $outer = [];
        $named = false;
        // What was read last: a bracket or a comma ("before"), or a colon, after which another may begin; a text without quotes, which goes on; or another that is over.
        $last = 'before';
        [$endedAt, $endedQuoted] = [$line, false];
        // Where the text without quotes began.
        $began = 0;
        $endless = self::wrong($line, Mistake::BRACKET_OPEN);
        // Whether a name or an item came that is no further in than the line they begin on, as those after them are: then it is their end that is missing.
        $out = false;
        $off = function (array $wrong) use (&$out, $endless): array {
            return $out ? $endless : $wrong;
        };
        [$at, $to] = [$line, $column];
        while (isset($lines[$at])) {
            $text = $lines[$at];
            if ($to >= strlen($text)) {
                $at++;
                $to = 0;
                if (!isset($lines[$at]) || self::parts($lines[$at])) {
                    break;
                }
                $name = self::nameIn(self::bare($lines[$at]));
                $out = $out || (self::deepOf($lines[$at]) <= self::deepOf($lines[$line]) && ($name !== '' || self::isItem($lines[$at])));
                // A name on a line under it is in there too only where another may begin.
                if ($last === 'before' || $last === 'colon' || $name === '') {
                    continue;
                }

                return $off(preg_match('/[[{] *(?:#.*)?\z/s', $lines[$line]) ? self::wrong($at - 1, Mistake::NO_COMMA) : $endless);
            }
            $one = $text[$to];
            $spaced = strspn($text, " \t", $to + 1, 1) === 1 || $to + 1 === strlen($text);
            if ($one === '#' && ($last !== 'text' || $to === 0 || strspn($text, " \t", $to - 1, 1))) {
                $to = strlen($text);
            } elseif ($one === ' ' || ($one === "\t" && $last === 'text')) {
                $to++;
            } elseif ($one === "\t") {
                return $off(self::wrong($at, $to === self::deepOf($text) ? 'begins with a tab, where only spaces go' : 'has a tab in its brackets, where only spaces go'));
            } elseif ($one === ']' || $one === '}') {
                if (array_last($ends) !== $one) {
                    return $endless;
                }
                array_pop($ends);
                $named = array_pop($outer);
                $last = 'over';
                [$endedAt, $endedQuoted] = [$at, false];
                $to++;
                if ($ends) {
                    continue;
                }
                $after = substr($text, $to);
                if (self::empty($after)) {
                    return $at;
                }
                if (preg_match('/ *+\t[ \t]*+(?:#|\z)/A', $after)) {
                    return $off(self::wrong($at, 'has a tab after its text, where only a space goes'));
                }

                return $off($at === $line ? self::signed($line, 'text', $text[$column]) : $endless);
            } elseif ($one === ',') {
                if ($last === 'before') {
                    return $off(self::wrong($at, Mistake::COMMA_ALONE));
                }
                $last = 'before';
                $named = false;
                $to++;
            } elseif ($one === ':' && ($last !== 'text' || $spaced || strspn($text, ',[]{}', $to + 1, 1))) {
                if ($last === 'before' || $last === 'colon') {
                    return $off(self::signed($at, 'text', ':'));
                }
                if ($named) {
                    // What it is after is the one word there is, or has another name at its end.
                    return $off(self::wrong($at, $last === 'text' && preg_match('/[^ \t]++[ \t]*+\z/A', substr($text, $began, $to - $began)) ? Mistake::COLON_INSIDE : Mistake::COMMA_MISSING));
                }
                $last = 'colon';
                $named = true;
                $to++;
            } elseif ($last === 'text') {
                if ($one === '?') {
                    return $off(self::wrong($at, 'has a ? in a text with no quotes around it'));
                }
                if ($one === '[' || $one === '{') {
                    return $off(self::wrong($at, 'has a bracket in a text with no quotes around it'));
                }
                $to += strcspn($text, " \t#[]{},:?", $to) ?: 1;
            } elseif ($last === 'over') {
                if ($endedAt < $at) {
                    return $off(self::wrong($endedAt, Mistake::NO_COMMA));
                }

                return $off(self::wrong($at, $endedQuoted && !str_contains('"\'[{', $one) ? Mistake::QUOTE_INSIDE : Mistake::COMMA_MISSING));
            } elseif ($one === '[' || $one === '{') {
                if (count($ends) > self::DEEPEST) {
                    return null;
                }
                $ends[] = $one === '[' ? ']' : '}';
                $outer[] = $named;
                $named = false;
                $last = 'before';
                $to++;
            } elseif ($one === '"' || $one === "'") {
                $end = $this->closing($at, $to);
                $slash = $this->backslash($at, $to, $end);
                if ($slash >= 0) {
                    return $off(self::wrong($slash, Mistake::ONE_BACKSLASH));
                }
                // One that ends on another line, with more after it there, is one that has no end on its own.
                if (!$end || ($end['at'] > $at && !preg_match('/[ \t]*+(?:[,:\]}#]|\z)/A', $lines[$end['at']], $found, 0, $end['to']))) {
                    return $off(self::wrong($at, Mistake::QUOTE_OPEN));
                }
                ['at' => $at, 'to' => $to] = $end;
                $last = 'over';
                [$endedAt, $endedQuoted] = [$at, true];
            } elseif (preg_match(self::ITS_OWN, $text, $own, 0, $to)) {
                if (($own[1] ?? '') !== '') {
                    $this->nicks[$own[1]] = true;
                }
                $to += strlen($own[0]);
                // With no more before its colon, that is its name.
                if (($text[$to] ?? '') === ':') {
                    $last = 'over';
                    [$endedAt, $endedQuoted] = [$at, false];
                }
            } elseif (preg_match(self::ANOTHER, $text, $known, 0, $to) && isset($this->nicks[$known[1]])) {
                $last = 'over';
                [$endedAt, $endedQuoted] = [$at, false];
                $to += strlen($known[0]);
            } elseif (str_contains('@`%*&!|>', $one) || ($one === '-' && $spaced)) {
                return $off(self::signed($at, 'text', $one));
            } else {
                $last = 'text';
                $began = $to;
                $to++;
            }
        }

        return $endless;
    }

    /** What a name has after its colon, or an item after its dash: the line it ends on, or what is wrong. */
    private function texted(int $line, int $column): int|array|null
    {
        $on = array_last($this->levels);
        while (preg_match(self::ITS_OWN, $this->lines[$line], $own, 0, $column)) {
            if (($own[1] ?? '') !== '') {
                $this->nicks[$own[1]] = true;
            }
            $column += strlen($own[0]);
        }
        $text = substr($this->lines[$line], $column);
        $one = $text[0] ?? '';
        if ($on) {
            $on->waits = $one === '' || $one === '#';
            if ($on->waits) {
                return $line;
            }
        }
        if ($one === '"' || $one === "'") {
            return $this->quoted($line, $column);
        }
        if ($one === '[' || $one === '{') {
            return $this->bracketed($line, $column);
        }
        if (preg_match(self::ANOTHER, $text, $known) && isset($this->nicks[$known[1]]) && self::empty(substr($text, strlen($known[0])))) {
            return $line;
        }
        $sign = self::signIn($text);
        if ($sign !== '') {
            return self::signed($line, 'text', $sign);
        }
        if ($one === '|' || $one === '>') {
            // Under these it is taken as it is, for as long as it is as far in as its first line, or as is said there.
            $outer = $on->deep ?? -1;
            $said = preg_match('/[|>][-+]?([1-9])/A', $text, $found) ? (int) $found[1] : 0;
            $deep = $said ? max($outer, 0) + $said : $outer + 1;
            for ($first = $line + 1; !$said && isset($this->lines[$first]); $first++) {
                $deep = max($deep, self::deepOf($this->lines[$first]));
                if (self::deepOf($this->lines[$first]) < strlen($this->lines[$first])) {
                    break;
                }
            }
            $end = $line;
            while (isset($this->lines[$end + 1]) && (self::deepOf($this->lines[$end + 1]) === strlen($this->lines[$end + 1]) || self::deepOf($this->lines[$end + 1]) >= $deep)) {
                $end++;
            }
            $next = $this->below($end);

            return isset($this->lines[$next]) && self::deepOf($this->lines[$next]) > $outer ? self::apart($next, [$on]) : $end;
        }
        if (self::colonIn($text) >= 0) {
            return self::wrong($line, preg_match(Mistake::CURLY_QUOTE, $text) ? Mistake::CURLY : Mistake::COLON_INSIDE);
        }
        $this->goesOn = !preg_match('/[ \t]#/', $text);

        return $line;
    }

    /**
     * The first place in a file where its reader can go no further, its lines counted from none, with the lines it is at
     * odds with, for one that doesn't line up; or null.
     *
     * @return ?array{line: int, why: string, beside?: int[]}
     */
    private function trip(): ?array
    {
        for ($line = 0; isset($this->lines[$line]); $line++) {
            $text = $this->lines[$line];
            if (self::empty($text)) {
                // A text without quotes doesn't go on after a remark.
                if (self::bare($text) !== '') {
                    $this->goesOn = false;
                }

                continue;
            }
            if (count($this->levels) > self::DEEPEST) {
                return null;
            }
            if (self::parts($text)) {
                // A server reads one, and all of it.
                if ($text[0] === '-' && $this->any) {
                    return self::wrong($line, 'has --- on it, which begins another file');
                }
                if ($text[0] === '.' && (!$this->any || !preg_match('/(?:\.{3}|\z)/A', $this->under($line)))) {
                    return self::wrong($line, 'has ... on it, which ends the file');
                }
                $rest = substr($text, 3);
                if (!self::empty($rest) && (preg_match('/ *+\t/A', $rest) || self::isItem($rest) || self::nameIn(self::bare($rest)) !== '')) {
                    return self::wrong($line, 'has more after its ---, which goes on a line of its own');
                }
                $this->any = true;

                continue;
            }
            if (!$this->any && preg_match('/%(?:YAML|TAG)[ \t]/A', $text)) {
                continue;
            }
            $this->any = true;
            if ($this->whole >= 0) {
                return self::wrong($this->whole, "has brackets that the rest isn't in");
            }
            $column = self::deepOf($text);
            if ($text[$column] === "\t") {
                return self::wrong($line, 'begins with a tab, where only spaces go');
            }
            if (self::looksLikeSpace($text, $column)) {
                return self::wrong($line, 'begins with a space that only looks like one');
            }
            if ($this->goesOn && $column > (array_last($this->levels)->deep ?? -1)) {
                if (self::colonIn($text) >= 0) {
                    return self::apart($line, [array_last($this->levels)]);
                }
                $this->goesOn = !preg_match('/[ \t]#/', $text);

                continue;
            }
            $this->goesOn = false;

            // Each dash before what the line has begins an item of a list, which may have another in it.
            $item = false;
            while (self::isItem($text, $column)) {
                if (count($this->levels) > self::DEEPEST) {
                    return null;
                }
                if ($off = $this->enter($line, $column, true)) {
                    return $off;
                }
                array_last($this->levels)->waits = true;
                $column += 1 + strspn($text, ' ', $column + 1);
                if (($text[$column] ?? '') === "\t") {
                    return self::wrong($line, 'has a tab after its dash, where only a space goes');
                }
                $item = true;
            }
            $rest = substr($text, $column);
            if (($rest[0] ?? '') === '-' && self::looksLikeSpace($rest, 1)) {
                return self::wrong($line, 'has a space after its dash that only looks like one');
            }
            // A name may be on a line of its own, after a question mark, and what it is on the next: so a program writes a long one.
            if (preg_match('/\?(?: ++|\z)/A', $rest, $found)) {
                if ($off = $this->enter($line, $column, false)) {
                    return $off;
                }
                $column += strlen($found[0]);
                // It may be names or a list of its own, of which no more is told, as nobody writes it.
                if (self::isItem($text, $column) || self::nameIn(substr($text, $column)) !== '') {
                    return null;
                }
                $end = $this->texted($line, $column);
                if (!is_int($end)) {
                    return $end;
                }
                array_last($this->levels)->asks = true;
                $line = $end;

                continue;
            }
            if (preg_match('/:(?:[ \t]|\z)/A', $rest)) {
                while ($this->levels && array_last($this->levels)->deep > $column) {
                    array_pop($this->levels);
                }
                $on = array_last($this->levels);
                if ($on?->deep !== $column || !$on->asks) {
                    return self::wrong($line, Mistake::NAMELESS);
                }
                $on->asks = false;
                $end = $this->texted($line, $column + 1 + strspn($rest, ' ', 1));
                if (!is_int($end)) {
                    return $end;
                }
                $line = $end;

                continue;
            }
            $name = self::nameIn($rest);
            if ($name !== '') {
                $own = preg_match(self::ITS_OWN, $name, $found) ? $found : null;
                if (($own[1] ?? '') !== '') {
                    $this->nicks[$own[1]] = true;
                }
                $sign = $own || (preg_match(self::ANOTHER, $name, $known) && isset($this->nicks[$known[1]])) ? '' : self::signIn($rest);
                if ($sign !== '') {
                    return self::signed($line, 'name', $sign);
                }
                if ($off = $this->enter($line, $column, false)) {
                    return $off;
                }
                $column += strlen($name);
                $gap = strspn($text, " \t", $column);
                if (strcspn($text, "\t", $column, $gap) < $gap) {
                    return self::wrong($line, 'has a tab after its colon, where only a space goes');
                }
                $column += $gap;
            } elseif ($rest !== '' && self::signIn(preg_replace(self::ITS_OWN, '', $rest, 1)) === '') {
                $next = $this->under($line);
                $on = array_last($this->levels);
                $brackets = $rest[0] === '[' || $rest[0] === '{';
                $quotes = $rest[0] === '"' || $rest[0] === "'";
                // A text on the line under its name is that name's, and an item's after its dash; but with names under it, as far in or further, it is one of them.
                $alone = $item || ($on ? $on->waits && $on->deep < $column : $brackets);
                // One in quotes that goes on on the lines under it isn't, whatever is on those.
                $over = $quotes && ($this->closing($line, $column)['at'] ?? -1) !== $line;
                // What it is named, or of what kind it is, may stand on the line before it.
                if ($alone && preg_match(self::ITS_OWN, $rest, $own) && strlen($own[0]) === strlen($rest)) {
                    $this->nicks[$own[1] ?? ''] = true;

                    continue;
                }
                $stuck = preg_match(self::STUCK_NAME, $rest, $colon) === 1;
                $isName = self::deepOf($next) >= $column && !$brackets && !str_contains('|>', $rest[0]) && self::nameIn(self::bare($next)) !== '';
                if ($over && !$alone) {
                    return self::wrong($line, Mistake::QUOTE_OPEN);
                }
                // An item with no name, after one with none: what stands further in under it is off, not it.
                $before = $item ? ($this->lines[$on->before ?? -1] ?? '') : '';
                if (!$over && !$stuck && $isName && $before !== '' && self::nameIn(substr($before, self::insideOf($before))) === '') {
                    return self::apart($this->below($line), [$on]);
                }
                if (!$over && (!$alone || $isName || ($stuck && $quotes))) {
                    $list = array_find(array_reverse($this->levels), fn (object $level) => $level->deep <= $column);
                    $compact = $list?->list && $list->deep === $column && array_any($this->levels, fn (object $level) => !$level->list && $level->deep === $column);

                    return self::wrong($line, match (true) {
                        $list?->list && !$item && !($compact && !self::isItem($next)) => 'has no dash before it',
                        !$stuck => 'has no colon after its name',
                        self::looksLikeSpace($rest, strlen($colon[0])) => 'has a space after its colon that only looks like one',
                        default => 'has no space after its colon',
                    });
                }
            }
            $end = $this->texted($line, $column);
            if (!is_int($end)) {
                return $end;
            }
            if (!$this->levels) {
                $this->whole = $line;
            }
            $line = $end;
        }

        return null;
    }

    private static function looksLikeSpace(string $text, int $at): bool
    {
        return preg_match('~' . Mistake::LIKE_SPACE . '~A', $text, $found, 0, $at) === 1;
    }
}
