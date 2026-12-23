<?php

namespace QuackHost\Livery;

use App\Models\Server;

/**
 * Whether a server keeps up, where its game tells: how long each of its ticks takes, which the console has first among its
 * figures, live from the server's machine; and what takes the most of one where the game goes slower for it, which its
 * console says at the log's foot (Livewire\KeepsUp), and the list of servers and its head that it does. livery knows no
 * game's ticks, so a plugin that does says so (Ticker), and without one a server has its other figures alone.
 */
final class Ticks
{
    private static ?Ticker $by = null;

    public static function from(Ticker $by): void
    {
        self::$by = $by;
    }

    /** @return array{address: string, known: bool}|null as Ticker::follow() says */
    public static function follow(Server $server): ?array
    {
        return self::$by?->follow($server, user());
    }

    /** Whether it can't keep up, as far as was last heard: for a list, and for the screens that lead to where that is said. */
    public static function slow(Server $server): bool
    {
        return self::$by?->slow($server) ?? false;
    }

    /** What is said of that, for whoever is logged in, or null while it keeps up. */
    public static function of(Server $server): ?Slow
    {
        return self::$by?->of($server, user());
    }

    public static function look(Server $server): void
    {
        self::$by?->look($server);
    }

    /** @return array{said: string[], refusal: ?string} as Ticker::do() says */
    public static function do(Server $server): array
    {
        return self::$by?->do($server, user()) ?? ['said' => [], 'refusal' => null];
    }
}
