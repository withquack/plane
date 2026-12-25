<?php

namespace QuackHost\Livery;

use App\Enums\ContainerStatus;
use App\Models\Server;
use Illuminate\Contracts\Support\Htmlable;

/**
 * A newer version of its game than a server has, for one reader, as told by what keeps servers on their game's newest
 * (Keeper). Phones, consoles and Steam update a game by themselves, and a player whose game has is then turned away by a
 * server that hasn't. So it is said where it is seen first, until the server has it: at the foot of its console's log, with
 * what becomes of it and the way to have it now (Livewire\Behind), beside Console in the menu, and in the list of servers.
 * One whose owner has it stay on the version it runs says so under its name alone, as nobody is to do anything about it.
 *
 * livery knows no game's versions: without a plugin that does, nothing is said.
 */
final class Newer
{
    private static ?Keeper $by = null;

    /**
     * @param string $out what is out, as a sentence starts with it: "Minecraft 26.70", "A newer Valheim"
     * @param bool $sure whether players who have it are known to be kept out, or only may be
     * @param bool $stays whether the server's owner has it stay on the version it runs
     * @param string $says that it is out, and whom that keeps out
     * @param string|Htmlable $then when it is put on by itself, or why it isn't, then what having it now takes, or who can do that
     * @param string $failed that the last try stopped, said before that
     * @param ?string $act the press that puts it on, where the reader may: a backup first, and the server running after
     * @param ?string $stay the press that has the server stay where it is, where its game can
     * @param bool $waits whether that press is what the server needs most while it runs, as it waits for that and for nothing else
     */
    public function __construct(
        public readonly string $out,
        public readonly bool $sure,
        public readonly bool $stays,
        public readonly string $says = '',
        public readonly string|Htmlable $then = '',
        public readonly string $failed = '',
        public readonly ?string $act = null,
        public readonly ?string $stay = null,
        public readonly bool $waits = false,
        public readonly bool $balks = false,
    ) {}

    public static function from(Keeper $by): void
    {
        self::$by = $by;
    }

    /** Whether any plugin can tell. */
    public static function known(): bool
    {
        return self::$by !== null;
    }

    /** For whoever is logged in; nothing of a server that is held by something, or out of reach. */
    public static function of(Server $server, ?ContainerStatus $status = null, bool $someone = false): ?self
    {
        if (self::$by === null || $server->isInConflictState()) {
            return null;
        }
        $status ??= $server->retrieveStatus();

        return $status === ContainerStatus::Missing ? null : self::$by->of($server, user(), $status, $someone);
    }

    /** Whether that is just being found out, so that it is to be asked again a moment later. */
    public static function looks(Server $server): bool
    {
        return self::$by !== null && !$server->isInConflictState() && self::$by->looks($server);
    }

    /** @return array{said: string[], refusal: ?string, then: ?string} as Keeper::do() says */
    public static function do(Server $server, string $what): array
    {
        return self::$by?->do($server, user(), $what) ?? ['said' => [], 'refusal' => null, 'then' => null];
    }

    /** Whether its press starts a server that is down, in Start's place. */
    public function starts(ContainerStatus $status): bool
    {
        return $this->act !== null && !$this->balks && $status->isStartable();
    }

    /** Whether it is what the server needs most while it runs. */
    public function leads(): bool
    {
        return $this->waits && !$this->balks;
    }

    /** In few words, where a server's own name is beside them: "Minecraft 26.70 can't join", "Minecraft 26.70 is out". */
    public function short(string $yet = ''): string
    {
        return $this->out . ($this->sure ? " can't join$yet" : ' is out');
    }
}
