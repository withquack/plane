<?php

namespace QuackHost\Livery\Mistakes;

use Generator;
use QuackHost\Livery\Mistake;

/**
 * The first mistake in a file of JSON, as Gson finds it for Minecraft and most mods, which lets remarks pass, and names and
 * texts without quotes: mistakes.js's own, rule by rule (Mistake). It stops where only a stricter one would at what nobody
 * means: a comma after the last of some, but where there are remarks, and a text with one quote.
 */
final class Json
{
    /** As many brackets in each other as Gson takes. Of a file with more, nothing is told. */
    private const DEEPEST = 255;

    private const ENDS = ['{' => '}', '[' => ']'];

    private const NEXT = '~[ \t]++|\n|//[^\n]*+|#[^\n]*+|/\*.*?\*/|/\*|"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+"|\'[^\'\\\\]*+(?:\\\\.[^\'\\\\]*+)*+\'|=>|[{}[\]:,;=]|[^ \t\n\f{}[\]:,;=/\\\\#"\'][^ \t\n\f{}[\]:,;=/\\\\#]*+|.~As';

    /** @var array<int, object> the brackets that are open, the last one last */
    private array $open = [];

    /** The first bracket that is closed further out than it stands, so by the end of the one it is in. */
    private ?object $early = null;

    /** The first end that stands further in than its bracket. */
    private ?object $late = null;

    private function __construct(private readonly string $text) {}

    /** @return ?array{line: int, why: string} */
    public static function in(string $text): ?array
    {
        return (new self($text))->first();
    }

    /* What it is made of ----------------------------------------------------------------------------------------------- */

    /**
     * One after the other, without its remarks: a sign, a text or a name with quotes or without, or a quote with no end,
     * which takes all that comes after it, so it is the last. Each with the lines it begins and ends on, how far in its line
     * begins, and whether it is the first on it.
     *
     * @return Generator<int, object{kind: string, text: string, line: int, to: int, deep: int, first: bool}>
     */
    private function tokens(): Generator
    {
        [$line, $from, $first] = [1, 0, true];
        for ($at = 0; $at < strlen($this->text) && preg_match(self::NEXT, $this->text, $match, 0, $at); $at += strlen($one)) {
            $one = $match[0];
            $breaks = substr_count($one, "\n");
            if ($one === "\n") {
                [$from, $first] = [$at + 1, true];
            } elseif (!preg_match('~[ \t#]|//|/\*.~As', $one)) {
                $kind = self::kindOf($one);
                yield (object) ['kind' => $kind, 'text' => $one, 'line' => $line, 'to' => $line + $breaks, 'deep' => strspn($this->text, " \t", $from), 'first' => $first];
                $first = false;
                if ($kind === 'odd' && ($one === '"' || $one === "'")) {
                    return;
                }
            }
            if ($one !== "\n" && $breaks) {
                $from = $at + strrpos($one, "\n") + 1;
            }
            $line += $breaks;
        }
    }

    /** A bracket, a colon or a comma is of its own kind, and what is read as one of these is too: = and ; are. */
    private static function kindOf(string $one): string
    {
        return match (true) {
            $one === '=', $one === '=>' => ':',
            $one === ';' => ',',
            strlen($one) === 1 && str_contains('{}[]:,', $one) => $one,
            in_array($one, ['/*', '"', "'", '/', '\\', "\f"], true) => 'odd',
            $one[0] === '"', $one[0] === "'" => 'quoted',
            (bool) preg_match('~' . Mistake::LIKE_SPACE . '~', $one) => 'space',
            default => 'word',
        };
    }

    /** Whether it has remarks: what takes those takes a comma after the last of some too. */
    private function remarks(): bool
    {
        for ($at = 0; preg_match('~"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+"|\'[^\'\\\\]*+(?:\\\\.[^\'\\\\]*+)*+\'|/[/*]|#~s', $this->text, $match, PREG_OFFSET_CAPTURE, $at);) {
            [$one, $begins] = $match[0];
            if ($one[0] !== '"' && $one[0] !== "'") {
                return true;
            }
            $at = $begins + strlen($one);
        }

        return false;
    }

    /* What is wrong ---------------------------------------------------------------------------------------------------- */

    /** @return array{line: int, why: string} */
    private static function wrong(int $line, string $why): array
    {
        return ['line' => $line, 'why' => $why];
    }

    private static function noQuotes(string $text): string
    {
        return preg_match(Mistake::CURLY_QUOTE, $text) ? Mistake::CURLY : 'has a ' . ($text === '/' || $text === '\\' ? $text : 'text') . ' with no quotes around it';
    }

    /** Whether it is a number, true, false or null: what has no quotes around it. */
    private static function plain(object $one): bool
    {
        return preg_match('/^(?:[-+\d.]+|true|false|null)\z/i', $one->text) === 1;
    }

    /** Closes the last bracket that is open, and says what may come next. */
    private function close(object $end): string
    {
        $start = array_pop($this->open);
        if ($end->first && $end->line > $start->line && $end->deep < $start->deep) {
            $this->early ??= $start;
        }
        if ($end->first && $end->line > $start->line && $end->deep > $start->deep) {
            $this->late ??= $end;
        }

        return $this->open ? 'comma' : 'nothing';
    }

    private function unclosed(): array
    {
        return self::wrong(($this->early ?? array_last($this->open))->line, Mistake::BRACKET_OPEN);
    }

    private function tooMany(object $one): array
    {
        return self::wrong(($this->late ?? $one)->line, "closes a bracket that isn't open");
    }

    /** Whether one that begins a line does so no further in than the bracket it would be in, though what is over it is: so that one's end is missing. */
    private function outside(object $one, object $over): bool
    {
        return in_array($one->kind, ['quoted', '{', '['], true) && $one->first && $this->open && $one->deep <= array_last($this->open)->deep && $over->deep > $one->deep;
    }

    /** @return ?array{line: int, why: string} */
    private function first(): ?array
    {
        // What may come next: what a name has, or an item of a list ("value"); a name, or the end of its bracket ("first", "name"); its colon; a comma or an end; or no more.
        $next = 'value';
        $tokens = $this->tokens();
        // The three before the one at hand, the last first, and the one after it.
        [$last, $second, $third] = [null, null, null];
        for ($one = $tokens->current(); $one; [$third, $second, $last, $one] = [$second, $last, $one, $after]) {
            $tokens->next();
            $after = $tokens->current();
            [$kind, $line] = [$one->kind, $one->line];
            $inside = array_last($this->open)?->kind;
            $ending = $kind === '}' || $kind === ']';
            $open = $kind === 'odd' && ($one->text === '"' || $one->text === "'");
            if ($kind === 'quoted') {
                $its = explode("\n", $one->text);
                foreach ($its as $at => $part) {
                    if (!preg_match('~[^\\\\]*+(?:\\\\(?:["\'\\\\/bfnrt]|u[\da-fA-F]{4}|\z)[^\\\\]*+)*+\z~A', $part) || ($at === 0 && count($its) > 1 && preg_match('~\\\\["\'],?[ \t]*\z~', $part))) {
                        return self::wrong($line + $at, Mistake::ONE_BACKSLASH);
                    }
                }
            }
            if ($open) {
                return self::wrong($line, preg_match('~\\\\["\'],?[ \t]*\z~', explode("\n", $this->text)[$line - 1]) ? Mistake::ONE_BACKSLASH : Mistake::QUOTE_OPEN);
            }
            if ($one->text === '/*') {
                return self::wrong($line, 'opens a comment that has no end');
            }
            if ($kind === 'space') {
                return self::wrong($line, 'has a space in it that only looks like one');
            }

            // Where something else had to come, a text in quotes over some lines has lost its end, which another has for it.
            $fits = match ($next) {
                'colon' => $kind === ':',
                'comma' => $kind === ',' || $ending,
                default => $next !== 'nothing',
            };
            foreach ($fits ? [] : [$last, $one] as $each) {
                if ($each?->kind === 'quoted' && $each->to > $each->line) {
                    return self::wrong($each->line, Mistake::QUOTE_OPEN);
                }
            }
            if ($next === 'nothing') {
                return match (true) {
                    $ending => $this->tooMany($one),
                    $kind === ':' && in_array($last->kind, ['quoted', 'word'], true) => self::wrong($last->line, 'has a name with no { before it'),
                    $kind === ',' => $after ? self::wrong($last->line, 'closes a bracket too early') : self::wrong($line, Mistake::COMMA_LAST),
                    default => self::wrong($line, 'is outside the brackets'),
                };
            }
            // The end of another bracket than the last one that is open: one further out, or none.
            if ($ending && (self::ENDS[$inside ?? ''] ?? null) !== $kind && !($next === 'value' && $inside === '{')) {
                return array_any($this->open, fn (object $each) => self::ENDS[$each->kind] === $kind && (!$one->first || $each->deep === $one->deep)) ? $this->unclosed() : $this->tooMany($one);
            }
            // Without its first quote a word may go on, up to the other.
            if ($kind === 'word' && in_array($next, ['value', 'first', 'name'], true) && str_contains($one->text, '"')) {
                return self::wrong($line, 'has a quote with no other before it');
            }

            if ($next === 'value') {
                if ($kind === '{' || $kind === '[') {
                    if (count($this->open) > self::DEEPEST) {
                        return null;
                    }
                    $this->open[] = $one;
                    $next = $kind === '{' ? 'first' : 'value';
                } elseif ($kind === 'quoted' || $kind === 'word') {
                    $next = $this->open ? 'comma' : 'nothing';
                } elseif ($inside === '[' && $ending) {
                    if ($last->kind === ',' && !$this->remarks()) {
                        return self::wrong($last->line, Mistake::COMMA_LAST);
                    }
                    $next = $this->close($one);
                } elseif ($kind === 'odd') {
                    return self::wrong($line, self::noQuotes($one->text));
                } else {
                    return $last?->kind === ':' ? self::wrong($last->line, 'has no value after its colon') : self::wrong($line, $kind === ':' ? Mistake::NAMELESS : Mistake::COMMA_ALONE);
                }
            } elseif ($next === 'first' || $next === 'name') {
                if ($kind === '}' && ($next === 'first' || $this->remarks())) {
                    $next = $this->close($one);
                } elseif ($kind === '}') {
                    return self::wrong($last->line, Mistake::COMMA_LAST);
                } elseif ($kind === 'quoted' || $kind === 'word') {
                    $next = 'colon';
                } elseif ($this->outside($one, $second ?? $last)) {
                    return $this->unclosed();
                } else {
                    return self::wrong($line, match ($kind) {
                        ',' => Mistake::COMMA_ALONE,
                        ':' => Mistake::NAMELESS,
                        'odd' => self::noQuotes($one->text),
                        default => 'has no name before its bracket',
                    });
                }
            } elseif ($next === 'colon') {
                if ($kind === ':') {
                    $next = 'value';
                } elseif ($last->to < $line || $kind !== 'word') {
                    return self::wrong($last->to, 'has no colon after its name');
                } else {
                    return self::wrong($line, $last->kind === 'word' ? 'has a name with no quotes around it' : 'has no colon after its name');
                }
            } elseif ($kind === ',') {
                $next = $inside === '{' ? 'name' : 'value';
            } elseif ($ending) {
                $next = $this->close($one);
            } elseif ($kind === ':') {
                // What it follows is a name: one in a list, or the next, where the one before it has nothing after its colon.
                if ($inside === '[') {
                    return $this->outside($last, $third ?? $second) ? $this->unclosed() : self::wrong($line, 'has a name in a list, with no { before it');
                }

                return $second->kind === ':' && $second->line < $last->line
                    ? self::wrong($second->line, 'has no value after its colon')
                    : self::wrong($line, $last->kind === 'word' ? self::noQuotes($last->text) : 'has a colon where a comma goes');
            } elseif ($last->to < $line) {
                if ($kind === 'odd' || ($kind === 'word' && $after?->kind !== ':' && !($inside === '[' && self::plain($one)))) {
                    return self::wrong($line, self::noQuotes($one->text));
                }

                return $this->outside($one, $last) ? $this->unclosed() : self::wrong($last->to, Mistake::NO_COMMA);
            } elseif ($last->kind === 'word' && ($kind === 'word' || $kind === 'odd') && !self::plain($last)) {
                return self::wrong($line, self::noQuotes($last->text));
            } else {
                return self::wrong($line, $last->kind === 'quoted' && ($kind === 'word' || $kind === 'odd') ? Mistake::QUOTE_INSIDE : Mistake::COMMA_MISSING);
            }
        }

        return $this->open ? $this->unclosed() : null;
    }
}
