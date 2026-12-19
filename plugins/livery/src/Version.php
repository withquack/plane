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

    /** @var ?Closure(Server): ?string */
    private static ?Closure $kept = null;

    /**
     * How to tell it, which may ask the server's machine for a file, and what was last told, which asks nobody.
     *
     * @param Closure(Server): ?string $tell
     * @param ?Closure(Server): ?string $kept
     */
    public static function from(Closure $tell, ?Closure $kept = null): void
    {
        self::$tell = $tell;
        self::$kept = $kept;
    }

    /** The version a server was last seen on, if any: for a list of many, where asking for each would take seconds. */
    public static function kept(Server $server): ?string
    {
        return self::$kept ? (self::$kept)($server) : null;
    }

    public static function of(Server $server): ?string
    {
        return self::$tell ? (self::$tell)($server) : null;
    }
}
