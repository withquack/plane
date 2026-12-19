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

    /**
     * What a stop that is forced loses, and why to wait first: by the game's own saves where they are known, and of a
     * container's files where there is no world we know of.
     *
     * @return array{0: string, 1: string}
     */
    public static function forced(Server $server): array
    {
        $game = config("livery.games.{$server->egg->uuid}");

        if (!$game) {
            return ['What it has not written to its files is lost, and a file it is still writing can be damaged.', 'It may still be finishing what it does, so give it a minute first.'];
        }

        return [
            (isset($game['saves']) ? "Up to about {$game['saves']} minutes of play is lost" : 'What players did since the last save is lost') . ', and the world can be damaged if it is still saving.',
            'A big world can take a minute or more to save, so give it that first.',
        ];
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
