<?php

namespace QuackHost\Livery;

use App\Models\Server;
use Closure;

/**
 * The version of its game a server runs, for the list of servers, after what runs it: "Paper 1.21.1". livery knows no
 * game's files, so a plugin that does says how to tell (Version::from), and without one, or for a server none can tell
 * of, the list names the software alone.
 */
final class Version
{
    /** @var list<array{0: Closure(Server): ?string, 1: ?Closure(Server): ?string}> */
    private static array $by = [];

    /**
     * How to tell it, which may ask the server's machine for a file, and what was last told, which asks nobody. Of several
     * that can, the last to say so is asked first.
     *
     * @param Closure(Server): ?string $tell
     * @param ?Closure(Server): ?string $kept
     */
    public static function from(Closure $tell, ?Closure $kept = null): void
    {
        array_unshift(self::$by, [$tell, $kept]);
    }

    /** The version a server was last seen on, if any: for a list of many, where asking for each would take seconds. */
    public static function kept(Server $server): ?string
    {
        return self::told(1, $server);
    }

    public static function of(Server $server): ?string
    {
        return self::told(0, $server);
    }

    /** @param int $how which of the two each gave */
    private static function told(int $how, Server $server): ?string
    {
        foreach (self::$by as $one) {
            $version = $one[$how] ? $one[$how]($server) : null;
            if ($version !== null) {
                return $version;
            }
        }

        return null;
    }
}
