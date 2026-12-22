<?php

namespace QuackHost\Livery;

use App\Models\Server;
use Closure;

/**
 * Who is on a server, for the list of servers: how many, of how many places, the names the game gives, and how many ask
 * to be let in. livery knows no game's protocol, so a plugin that does says how to tell (Players::from), and without
 * one, or for a game it doesn't know, the list leaves it out.
 */
final class Players
{
    /** @var ?Closure(Server): ?array{playing: ?int, places: ?int, names: string[], asking: int} */
    private static ?Closure $tell = null;

    /** @var ?Closure(Server): bool */
    private static ?Closure $counts = null;

    /**
     * @param Closure(Server): ?array{playing: ?int, places: ?int, names: string[], asking: int} $tell
     * @param ?Closure(Server): bool $counts whether a server's game is one it can ask, said at once
     */
    public static function from(Closure $tell, ?Closure $counts = null): void
    {
        [self::$tell, self::$counts] = [$tell, $counts];
    }

    /** Whether who is on can be told for this server's game: said without asking the game, so a page can keep the count's place. */
    public static function counts(Server $server): bool
    {
        return self::$counts !== null && (self::$counts)($server);
    }

    /** @return array{playing: ?int, places: ?int, names: string[], asking: int, counted: bool} counted: whether its game is one that can be asked at all */
    public static function of(Server $server): array
    {
        $told = self::$tell ? (self::$tell)($server) : null;

        return ($told ?? ['playing' => null, 'places' => null, 'names' => [], 'asking' => 0]) + ['counted' => $told !== null];
    }

    /** Who is on, by name, as the game gives them in another order each time: three at most, and how many more. @param string[] $names */
    public static function named(array $names): string
    {
        natcasesort($names);

        return count($names) > 4 ? implode(', ', array_slice($names, 0, 3)) . ' and ' . (count($names) - 3) . ' more' : implode(', ', $names);
    }
}
