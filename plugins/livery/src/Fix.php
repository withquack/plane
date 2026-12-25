<?php

namespace QuackHost\Livery;

use App\Models\Server;
use App\Models\User;
use Illuminate\Contracts\Support\Htmlable;

/**
 * What is in the way of the next start of a server that is down, and what puts it right, for one reader: that its storage
 * is full, which is told here, and what else the plugins that know its game say (Fixer). Its console has it where
 * commands went (Livewire\Mending), and says why in the log. The next start would only end the same way until then, so
 * Start gives the orange up to it, on every screen, and the head of each leads to where it is said (Livewire\ServerHead).
 */
final class Fix
{
    /** @var Fixer[] in the order they are asked: the first with something to put right has the place */
    private static array $by = [];

    /**
     * @param string $of which time the server went down, or what else it is of: its cause is said in the log once for each
     * @param ?string $cause why it went down, in a sentence for the log, or why it can't start
     * @param string|Htmlable $why what is said beside the press, or, without one, in place of that the server takes no commands
     * @param ?string $act the press, where there is one and the reader may
     * @param ?string $href where it leads, when it is put right on another screen
     * @param array{0?: string, 1?: ?string} $or another way that is as good, quiet beside it: its words, and where it leads, or null where it is a press too
     * @param bool $looking whether it isn't known yet, and is to be looked for
     * @param array{0?: string, 1?: ?string} $lead what the head of the server's other screens says of it: words, and where they lead, if anywhere
     * @param string[] $on the screens that say it themselves, by their routes: "mods"
     * @param ?array{path: string, line: ?int, why: string} $at the file it is in, for Files: where that is, on which line, if that is known, and what is wrong there, as a clause after "Line 3"
     * @param bool $short whether the press alone says enough on a phone, as the log has just said why
     * @param ?string $reads what reads its world, for Settings, where it is changed to that: "Paper 1.21.4"
     * @param string $who for the screens that say it themselves, where the reader may not: who can, and how
     * @param string[] $todo the screens the menu says there is something to do beside, by their routes, as long as this stands
     * @param bool $logged whether the cause is for the log: of one that didn't go down of it, it is said beside the press
     * @param ?string $backup the backup that puts it right, by its uuid, for Backups, where it is restored
     * @param string $row what the row of the world it is of says, on Worlds, in a few words: "A data pack of it doesn't work"
     */
    public function __construct(
        public readonly string $of,
        public readonly ?string $cause = null,
        public readonly string|Htmlable $why = '',
        public readonly ?string $act = null,
        public readonly ?string $href = null,
        public readonly array $or = [],
        public readonly bool $looking = false,
        public readonly array $lead = [],
        public readonly array $on = [],
        public readonly ?array $at = null,
        public readonly bool $short = false,
        public readonly ?string $reads = null,
        public readonly string $who = '',
        public readonly array $todo = [],
        public readonly bool $logged = true,
        public readonly ?string $backup = null,
        public readonly string $row = '',
    ) {}

    /** @param bool $first whether it is asked before those there are: no start works until what it knows of is put right, whatever else there is */
    public static function from(Fixer $by, bool $first = false): void
    {
        self::$by = $first ? [$by, ...self::$by] : [...self::$by, $by];
    }

    /** For whoever is logged in. Null where nothing is known to be in the way, nor is there anything to look for. */
    public static function of(Server $server): ?self
    {
        return self::full($server, user()) ?? self::told($server)[1];
    }

    /** The same of a server that runs: what would keep it from starting again, once it is down. */
    public static function ahead(Server $server): ?self
    {
        foreach (self::$by as $by) {
            if ($by instanceof Foresees && $fix = $by->ahead($server, user())) {
                return $fix;
            }
        }

        return null;
    }

    /** Whether what puts it right is still to be done, as far as was last looked. */
    public static function stands(Server $server): bool
    {
        return Storage::full($server) !== null || collect(self::$by)->contains(fn (Fixer $by) => $by->stands($server));
    }

    public static function look(Server $server, bool $again = false): void
    {
        foreach (self::$by as $by) {
            $by->look($server, $again);
        }
    }

    /** @return array{done: bool, said: string[], refusal: ?string, then: ?string} as Fixer::do() says */
    public static function do(Server $server, bool $other = false): array
    {
        return self::told($server)[0]?->do($server, user(), $other) ?? ['done' => true, 'said' => [], 'refusal' => null, 'then' => null];
    }

    /** @return array{0: ?Fixer, 1: ?self} the first with something to say of it, and what that is */
    private static function told(Server $server): array
    {
        foreach (self::$by as $by) {
            if ($fix = $by->of($server, user())) {
                return [$by, $fix];
            }
        }

        return [null, null];
    }

    private static function full(Server $server, ?User $user): ?self
    {
        $full = Storage::full($server);
        if ($full === null) {
            return null;
        }
        $files = Storage::files($server, $user);

        return $files !== null
            ? new self('full', null, "Its storage is full, $full, so it can't start.", 'Make room on Files', $files, lead: ['Make room on Files', $files], on: ['files'])
            : new self('full', null, "Its storage is full, so it can't start. " . People::name($server->user) . ' can make room.');
    }
}
