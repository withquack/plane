<?php

namespace QuackHost\Livery;

use App\Models\Server;
use Closure;

/**
 * The version of its game a server runs, for the list of servers, after what runs it: "Paper 1.21.1". livery knows no
 * game's files, so a plugin that does says how to tell (Version::from), and without one, or for a server it can't tell
 * of, as of a game with one version, the newest, the list names the software alone.
 */
final class Version
{
    /** @var ?Closure(Server): ?string */
    private static ?Closure $tell = null;

    /** @param Closure(Server): ?string $tell */
    public static function from(Closure $tell): void
    {
        self::$tell = $tell;
    }

    public static function of(Server $server): ?string
    {
        return self::$tell ? (self::$tell)($server) : null;
    }
}
