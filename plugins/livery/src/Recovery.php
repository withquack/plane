<?php

namespace QuackHost\Livery;

use App\Enums\ContainerStatus;
use App\Models\Server;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;

/**
 * That a server which runs had crashed before, and its machine started it again by itself, for one reader, as told by a
 * plugin that hears its machine (Recaller). Nobody need have been there, and what it crashed of may take it down again. So
 * it is said until someone stops or starts the server: its line says "after a crash" (Power::since), each of its screens
 * leads to why, once that is known (Livewire\ServerHead), and its console has it in the log, where it happened, and at the
 * log's foot, with what helps (Livewire\Recovered).
 */
final class Recovery
{
    public const CRASHED = 'crashed';

    /** @var Recaller[] */
    private static array $by = [];

    /**
     * @param Carbon $at when it crashed
     * @param bool $sure whether that is certain: a server also ends in order by itself, as a command in the game or a plugin stops it, and is started again just the same
     * @param string $did what it did then, for the log: that it crashed, or more, where that says why as well
     * @param ?string $cause why, in a sentence, once that is known
     * @param string|Htmlable $then what helps, after it
     * @param string[] $on the screens that say it themselves, by their routes: "mods"
     * @param bool $slow whether it had fallen behind until it was shut down: while it can't keep up again, that says the same (Livewire\KeepsUp), with the press, so this isn't said under it
     * @param bool $looking whether something of it is still to be looked for
     */
    public function __construct(
        public readonly Carbon $at,
        public readonly bool $sure = true,
        public readonly string $did = self::CRASHED,
        public readonly ?string $cause = null,
        public readonly string|Htmlable $then = '',
        public readonly array $on = [],
        public readonly bool $slow = false,
        public readonly bool $looking = false,
    ) {}

    public static function from(Recaller $by): void
    {
        self::$by[] = $by;
    }

    /** Whether any plugin can tell. */
    public static function known(): bool
    {
        return self::$by !== [];
    }

    /** For whoever is logged in, of a server that runs or is on its way up. Null while it isn't certain that it had crashed. */
    public static function of(Server $server, ?ContainerStatus $status): ?self
    {
        $its = self::told($server, $status);

        return $its?->sure ? $its : null;
    }

    /** Whether it is still to be looked for that it had, or of what. */
    public static function looks(Server $server, ?ContainerStatus $status): bool
    {
        return self::told($server, $status)?->looking ?? false;
    }

    public static function look(Server $server): void
    {
        foreach (self::$by as $by) {
            $by->look($server);
        }
    }

    /** The log's line of it: "The server crashed at 01:29:14, and is started again". */
    public function line(): string
    {
        return "The server $this->did " . Power::exactly($this->at) . ', and is started again';
    }

    /** Whether that line says why as well, so nothing goes under it. */
    public function whole(): bool
    {
        return $this->did !== self::CRASHED;
    }

    /** That its machine started it by itself, or is at it, whether it had crashed or that isn't certain. */
    public static function told(Server $server, ?ContainerStatus $status): ?self
    {
        if (!in_array($status, [ContainerStatus::Starting, ContainerStatus::Restarting, ContainerStatus::Running], true) || $server->isInConflictState()) {
            return null;
        }

        return collect(self::$by)->map(fn (Recaller $by) => $by->of($server, user()))->first(fn (?self $its) => $its !== null);
    }
}
