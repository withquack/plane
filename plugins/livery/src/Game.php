<?php

namespace QuackHost\Livery;

use App\Models\Allocation;
use App\Models\Server;

/**
 * What a server's players call its game, and the address they join it by, as they type it (config/livery.php, games).
 */
final class Game
{
    public static function name(Server $server): string
    {
        return config("livery.games.{$server->egg->uuid}.name", $server->egg->name);
    }

    /** The address a player types, the port in it only where the game asks for it there. */
    public static function address(Server $server): ?string
    {
        $allocation = $server->allocation;

        if (!$allocation) {
            return null;
        }

        return self::port($server) !== null || !self::counts($server, $allocation)
            ? $allocation->alias
            : "{$allocation->alias}:{$allocation->port}";
    }

    /** The port, where the game asks for it in a field of its own. */
    public static function port(Server $server): ?int
    {
        return $server->allocation?->show_port && config("livery.games.{$server->egg->uuid}.says") === 'apart'
            ? $server->allocation->port
            : null;
    }

    /** Whether a player has to type the port: an admin may hide it, where a name players join by carries it already. */
    private static function counts(Server $server, Allocation $allocation): bool
    {
        $game = config("livery.games.{$server->egg->uuid}");

        return $allocation->show_port && !(($game['says'] ?? null) === 'own' && $allocation->port === $game['port']);
    }
}
