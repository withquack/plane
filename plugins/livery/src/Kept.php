<?php

namespace QuackHost\Livery;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A number keeps what it counts on its line, a month its day and a company's number its figures, so neither 4 GiB nor
 * December 12 is ever split (design.md, Voice). Every page goes through here on its way out, as every other site's goes through design's src/keep.ts, which this
 * says again in PHP, and so does what Livewire draws anew in an open page: the space between the two becomes one that does
 * not break, so nobody has to write it. What a page's own scripts show goes through the same in js/kept.js.
 *
 * Only the words of a page are read: its head, its tags and what they hold, its scripts, and anything in code are left as
 * they are. So is whatever else Livewire sends, as what a press is answered with may be a file.
 */
final class Kept
{
    /** What a number counts, as js/kept.js has it too. */
    public const UNIT = '[KMGT]i?B|[kMG]bps|[MG]Hz|ms|px|(?:second|minute|hour|day|night|week|month|year|thread)s?';

    public const MONTH = 'January|February|March|April|May|June|July|August|September|October|November|December';

    /** The space after a number, a month, a time or three figures of a longer number. */
    private const SPACES = '~(?<=\d) (?=(?:' . self::UNIT . ')\b)|\b(?:' . self::MONTH . ')\K (?=\d{1,2}\b)|\b\d\d:\d\d\K (?=UTC\b)|\b\d{3}\K (?=\d{3}\b)~';

    /** What is left alone, whole, or a single tag; then the words between two tags. */
    private const PARTS = '~<(head|script|style|pre|code|textarea|svg)\b.*?</\1>|<!--.*?-->|<(?:"[^"]*"|\'[^\']*\'|[^>"\']++)*+>|[^<]+~is';

    /** Where Livewire's answer has parts of a page: the whole of a component, or the pieces of it that were drawn anew. */
    private const DRAWN = ['html', 'partials', 'islandFragments', 'slotFragments'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $content = $response->getContent();
        if (!is_string($content) || $content === '') {
            return $response;
        }
        $type = (string) $response->headers->get('Content-Type');
        if (str_contains($type, 'text/html')) {
            $response->setContent(self::html($content));
        } elseif (str_contains($type, 'json') && $request->hasHeader('X-Livewire')) {
            // Read as objects, so an empty one goes back as {} and not [].
            $sent = json_decode($content);
            foreach ($sent->components ?? [] as $component) {
                foreach (self::DRAWN as $drawn) {
                    if (isset($component->effects->$drawn)) {
                        $component->effects->$drawn = self::drawn($component->effects->$drawn);
                    }
                }
            }
            if ($sent !== null && ($json = json_encode($sent)) !== false) {
                $response->setContent($json);
            }
        }

        return $response;
    }

    public static function html(string $html): string
    {
        // Where the pattern gives up, the page goes out as it came.
        return preg_replace_callback(self::PARTS, fn (array $part) => $part[0][0] === '<' ? $part[0] : self::text($part[0]), $html) ?? $html;
    }

    /** Words by themselves. */
    public static function text(string $words): string
    {
        return preg_replace(self::SPACES, "\u{00A0}", $words) ?? $words;
    }

    /** A part of a page, or some of them, by whatever Livewire knows them by. */
    private static function drawn(mixed $parts): mixed
    {
        if (is_object($parts)) {
            foreach (get_object_vars($parts) as $name => $part) {
                $parts->$name = self::drawn($part);
            }

            return $parts;
        }

        return is_array($parts) ? array_map(self::drawn(...), $parts) : (is_string($parts) ? self::html($parts) : $parts);
    }
}
