<?php

namespace QuackHost\Livery;

use App\Models\Allocation;
use App\Models\Server;
use App\Services\Servers\StartupCommandService;
use Closure;
use Illuminate\Support\Str;

/**
 * What a server's players call its game, the address they join it by, as they type it, and which of its files are the
 * game's own (config/livery.php, games).
 */
final class Game
{
    /** @var ?Closure(Server): ?string */
    private static ?Closure $runs = null;

    /**
     * What runs a server of a game that more than one can play, as its settings have it: a plugin that looks after those tells.
     *
     * @param Closure(Server): ?string $tell null for one of any other game
     */
    public static function softwareFrom(Closure $tell): void
    {
        self::$runs = $tell;
    }

    public static function name(Server $server): string
    {
        return config("livery.games.{$server->egg->uuid}.name", $server->egg->name);
    }

    /** What runs it: "Paper", "Bedrock Dedicated Server", by the name its maker gives it where that isn't its egg's. */
    public static function software(Server $server): string
    {
        return (self::$runs === null ? null : (self::$runs)($server)) ?? config("livery.games.{$server->egg->uuid}.software", $server->egg->name);
    }

    /** Whether it runs a game we know, which keeps a world: an egg of one's own may keep anything. */
    public static function known(Server $server): bool
    {
        return config("livery.games.{$server->egg->uuid}") !== null;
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

    /**
     * The files and folders of its own software that a server can't start without, by their way from its top folder: what
     * its start command runs, and what else its game names (starts). None for an egg we know no game of, whose files are
     * its owner's for all we know.
     *
     * @return string[]
     */
    public static function startsBy(Server $server): array
    {
        $game = config("livery.games.{$server->egg->uuid}");
        if (!$game) {
            return [];
        }
        preg_match_all('#(?<=^|\s)(?:-jar\s+|bash\s+|@|\./)(?<file>[\w./+-]+)#', app(StartupCommandService::class)->handle($server), $runs);

        return array_values(array_unique([...$runs['file'], ...$game['starts'] ?? []]));
    }

    /** What the port players join it by is for, beside it: "Minecraft: players join here". An egg we know no game of has it without a name. */
    public static function joined(Server $server): string
    {
        $game = config("livery.games.{$server->egg->uuid}.name");

        return $game ? Str::before($game, ':') . ': players join here' : 'Players join here';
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
