<?php

namespace QuackHost\Livery;

use App\Models\Server;
use Closure;

/**
 * Who is on a server, for the list of servers: how many, of how many places, the names the game gives, and how many ask
 * to be let in. livery knows no game's protocol, so a plugin that does says how to tell (Players::from), and without
 * one, or for a server it can't tell of, the list leaves it out.
 */
final class Players
{
    /** @var ?Closure(Server): ?array{playing: ?int, places: ?int, names: string[], asking: int} */
    private static ?Closure $tell = null;

    /** @param Closure(Server): ?array{playing: ?int, places: ?int, names: string[], asking: int} $tell */
    public static function from(Closure $tell): void
    {
        self::$tell = $tell;
    }

    /** @return array{playing: ?int, places: ?int, names: string[], asking: int} */
    public static function of(Server $server): array
    {
        return (self::$tell ? (self::$tell)($server) : null) ?? ['playing' => null, 'places' => null, 'names' => [], 'asking' => 0];
    }

    /** Who is on, by name: three at most, and how many more. @param string[] $names */
    public static function named(array $names): string
    {
        return count($names) > 4 ? implode(', ', array_slice($names, 0, 3)) . ' and ' . (count($names) - 3) . ' more' : implode(', ', $names);
    }
}
