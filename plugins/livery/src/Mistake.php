<?php

namespace QuackHost\Livery;

use App\Models\Server;
use Closure;
use QuackHost\Livery\Mistakes\Json;
use QuackHost\Livery\Mistakes\Yaml;

/**
 * A mistake in a file of YAML or JSON, as what reads it would find it, and what it is in words for whoever typed it: a tab,
 * a quote or a bracket with no end, a colon in the middle of a text, or none after a name, a text that begins with a sign
 * that means something there, or a line that doesn't line up with the rest.
 *
 * It is resources/js/mistakes.js for what is said before a browser reads the file: on the first frame of one opened by its
 * address, and wherever a plugin says why a server didn't start. The two are the same, rule by rule, and tests/mistakes.php
 * holds them to the same answers: a change in one is a change in both.
 */
final class Mistake
{
    /* What is wrong, where more than one place says it. */
    public const CURLY = 'has curly quotes around a text, where only straight ones count';

    public const QUOTE_OPEN = 'opens a quote that has no end';

    public const QUOTE_INSIDE = 'has a quote in the middle of its text, which ends it there';

    public const BRACKET_OPEN = 'opens a bracket that has no end';

    public const ONE_BACKSLASH = 'has a single \\ in its text, where it takes two';

    public const NO_COMMA = 'has no comma at its end';

    public const COMMA_MISSING = 'has a comma missing in its brackets';

    public const COMMA_ALONE = 'has a comma with nothing before it';

    public const COMMA_LAST = 'has a comma with nothing after it';

    public const NAMELESS = 'has no name before its colon';

    public const COLON_INSIDE = 'has a colon in a text with no quotes around it';

    /** What only looks like a space, as in a line copied off a website or out of a chat: what reads the file takes it for a letter. */
    public const LIKE_SPACE = '(?:[\x0b\x0c\r]|\xc2\xa0|\xe1\x9a\x80|\xe2\x80[\x80-\x8a\xa8\xa9\xaf]|\xe2\x81\x9f|\xe3\x80\x80|\xef\xbb\xbf)';

    /** A quote as a website or a chat has it, at the start of a text. */
    public const CURLY_QUOTE = '~(?:“|”|„|«|‘|’)~A';

    /** What one comes to in a file the server needs to start. */
    public const STOPS = "so the server can't start with it";

    /** @var ?Closure(Server, string): bool */
    private static ?Closure $stops = null;

    /**
     * The first mistake in a file, by its name: the line, and what is wrong with it, as a clause after "Line 3". None in a
     * file that is neither YAML nor JSON.
     *
     * @return ?array{line: int, why: string}
     */
    public static function in(string $path, string $text): ?array
    {
        // Some editors put a mark before a file's first letter, which its readers pass over.
        $own = str_replace(["\r\n", "\r"], "\n", str_starts_with($text, "\u{FEFF}") ? substr($text, 3) : $text);

        return match (true) {
            (bool) preg_match('/\.json\z/i', $path) => Json::in($own),
            (bool) preg_match('/\.ya?ml\z/i', $path) => Yaml::in($own),
            default => null,
        };
    }

    /**
     * Which files a server can't start with a mistake in. livery knows no game's files, so a plugin that does says.
     *
     * @param Closure(Server, string): bool $stops
     */
    public static function stopsFrom(Closure $stops): void
    {
        self::$stops = $stops;
    }

    /** What one in a file comes to, as a clause after what is wrong: the server's own may keep it from starting, and a plugin's is that plugin's alone. */
    public static function comesOf(Server $server, string $path): string
    {
        $path = ltrim($path, '/');

        return match (true) {
            self::$stops !== null && (self::$stops)($server, $path) => self::STOPS,
            (bool) preg_match('~^plugins/([^/]+)/~', $path, $plugin) => "so $plugin[1] can't read it",
            default => "so the server can't read it",
        };
    }
}
