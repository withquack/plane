<?php

namespace QuackHost\Livery;

use App\Enums\ContainerStatus;
use App\Enums\ServerState;
use App\Models\ActivityLog;
use App\Models\Server;
use App\Models\User;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * How a server is, in the words and colors design's States gives each state: green asks nothing, blue is under way,
 * gray is as someone left it or not known, red has gone wrong. And since when, in a few words beside its address.
 */
final class Power
{
    /** A command sent in its console, as its activity has it. */
    private const SENT = 'server:console.command';

    /** @var ?Closure(Server): ?DateTimeInterface */
    private static ?Closure $crashes = null;

    /** @var ?Closure(Server): ?array{0: DateTimeInterface, 1: string, 2?: string} */
    private static ?Closure $stops = null;

    /** @var array<int, Closure(Server): ?array{0: ?DateTimeInterface, 1: string, 2?: ?string, 3?: ?string}> */
    private static array $does = [];

    /** @var array{0: Closure(Server): ?DateTimeInterface, 1: Closure(Server): mixed}|null */
    private static ?array $returns = null;

    /**
     * Wings says "offline" of a server that crashed and of one that was stopped. It tells the panel each change as it
     * happens, though, so a plugin that listens says when a server last crashed, if it has not run or been stopped since
     * (Power::crashesFrom). Without one, both are Stopped.
     *
     * @param Closure(Server): ?DateTimeInterface $tell
     */
    public static function crashesFrom(Closure $tell): void
    {
        self::$crashes = $tell;
    }

    /**
     * When a server was stopped with no button of it pressed, and where, in words for its head's line, as its log has it: by
     * a command "in the game". Its machine starts it again once, and leaves it down where that happens twice. Or, with nowhere
     * for that (''), why it wasn't started at all, after "as": "an add-on can't be loaded".
     *
     * @param Closure(Server): ?array{0: DateTimeInterface, 1: string, 2?: string} $tell
     */
    public static function stoppedFrom(Closure $tell): void
    {
        self::$stops = $tell;
    }

    /**
     * When a server that is down is started again by itself, where a plugin does that for one that is down of nothing of its own;
     * and what has it stay down instead, as somebody, or a schedule, wants that. Stop can be pressed until then.
     *
     * @param Closure(Server): ?DateTimeInterface $tell
     * @param Closure(Server): mixed $stays
     */
    public static function returnsFrom(Closure $tell, Closure $stays): void
    {
        self::$returns = [$tell, $stays];
    }

    /** Whether it is down, and is started again by itself. */
    public static function returns(Server $server): bool
    {
        return self::$returns !== null && (self::$returns[0])($server) !== null;
    }

    /** It is down, and is to stay so. */
    public static function stays(Server $server): void
    {
        self::$returns !== null && (self::$returns[1])($server);
    }

    /**
     * What a plugin does to a server that holds it meanwhile, as changing its software or restoring a backup does, in the
     * words of its head's line: while it goes on, what that is, without a moment ("Changing Java 21 to Java 25, from
     * 01:28"), and then what it came to, with when ("Changed to Java 25 at 01:28"), until its power is next pressed. The line
     * its log gets then is a third, where that is more than the same. And a fourth is how the line there ends of a crash that it
     * was done for, in place of that the server stays down: "never came up on Hytale 0.8.3".
     *
     * @param Closure(Server): ?array{0: ?DateTimeInterface, 1: string, 2?: ?string, 3?: ?string} $tell
     */
    public static function doneFrom(Closure $tell): void
    {
        self::$does[] = $tell;
    }

    /** @return ?array{0: ?DateTimeInterface, 1: string, 2?: ?string, 3?: ?string} what is being done to it now, or else the last that was */
    private static function done(Server $server): ?array
    {
        $all = collect([SetUpAgain::told(...), ...self::$does])->map(fn (Closure $tell) => $tell($server))->filter();

        return $all->first(fn (array $one) => $one[0] === null) ?? $all->sortByDesc(fn (array $one) => $one[0]->getTimestamp())->first();
    }

    /**
     * The last that was done to it, where that ended since then: when; as a line of its log says it, each of which has its time,
     * "Updated to Minecraft 26.70"; and how the line of the crash that it was done for ends then, or null (doneFrom).
     *
     * @return array{at: int, says: string, fell: ?string}|null
     */
    public static function did(Server $server, int $since): ?array
    {
        [$at, $did, $log, $fell] = (self::done($server) ?? [null, null]) + [2 => null, null];

        return $at === null || $at->getTimestamp() < $since ? null
            : ['at' => $at->getTimestamp(), 'says' => $log ?? Str::chopEnd($did, ' ' . self::when($at, 'at ')), 'fell' => $fell];
    }

    /** When a server that is down crashed; nothing for one that was stopped, or that is anything but down. */
    public static function crashed(Server $server, ContainerStatus $status): ?Carbon
    {
        $at = self::$crashes && $status->isStartable() && !$server->isInConflictState() ? (self::$crashes)($server) : null;

        return $at ? Carbon::instance($at) : null;
    }

    /** @return array{0: string, 1: string} the word, and its color: green, blue, gray or red */
    public static function of(Server $server, ?ContainerStatus $status = null): array
    {
        if ($server->node->isUnderMaintenance()) {
            return ['Maintenance', 'blue'];
        }

        if ($server->transfer) {
            return ['Moving', 'blue'];
        }

        return match ($server->status) {
            ServerState::Installing => ($held = Held::of($server)) === null ? ['Setting up', 'blue'] : [$held->word, $held->color],
            ServerState::RestoringBackup => ['Restoring', 'blue'],
            ServerState::Suspended => ($standing = Standing::of($server))?->tag ?? ($standing?->ended ? ['Ended', 'gray'] : ['Suspended', 'red']),
            ServerState::InstallFailed, ServerState::ReinstallFailed => ['Setup stopped', 'red'],
            default => match ($status ??= $server->retrieveStatus()) {
                ContainerStatus::Running => ['Running', 'green'],
                ContainerStatus::Starting, ContainerStatus::Restarting => ['Starting', 'blue'],
                ContainerStatus::Stopping => ['Stopping', 'blue'],
                ContainerStatus::Missing => ["Can't tell right now", 'gray'],
                default => self::crashed($server, $status) ? ['Crashed', 'red'] : ['Stopped', 'gray'],
            },
        };
    }

    /**
     * "Up since 01:23", from how long Wings says it has run, with ", after a crash" where its machine started it again after
     * one, and until then "Crashed at 01:22, starting again" (Recovery); "Gus pressed Start at 01:29", on its way up or down;
     * "Crashed at 00:52"; "Stopped by Gus yesterday at 22:14", when the last thing anyone did to its power was to stop it, by
     * the button or by its stop command in the console, without a name where a schedule did, "Stopped in the game at 01:30"
     * and "Stopped at 18:00, as an add-on can't be loaded" (stoppedFrom), "Stopped at 01:49, as nobody logged in" (Login),
     * "Stopped at 01:29, as its storage is full" (Storage), and "Stopped at 18:00: the EULA isn't accepted" (Eula). A suspended server's or an ended one's own line (Standing), which
     * its machine isn't asked for, one's that a plugin has something longer under way with (Held), and a new one's (NewServer). What holds it, or did last, where that is known (doneFrom), and
     * when its set-up stopped. Nothing where none is known. It has one line under the server's name, a phone's wide at most.
     */
    public static function since(Server $server, ContainerStatus $status): ?string
    {
        if ($standing = Standing::of($server)) {
            return $standing->line;
        }

        if ($held = Held::of($server)) {
            return $held->line;
        }

        if (NewServer::comes($server)) {
            return NewServer::since($server);
        }

        if (in_array($server->status, [ServerState::InstallFailed, ServerState::ReinstallFailed], true)) {
            return $server->installed_at ? 'Setup stopped ' . self::when($server->installed_at, 'at ') : null;
        }

        if ($server->isInConflictState()) {
            [$at, $does] = self::done($server) ?? [null, null];

            return $at === null ? $does : null;
        }

        if ($status === ContainerStatus::Missing) {
            return null;
        }

        if ($status === ContainerStatus::Running) {
            $uptime = (int) ($server->retrieveResources()['uptime'] ?? 0);

            return $uptime > 0 ? 'Up since ' . self::when(now()->subMillis($uptime)) . (Recovery::of($server, $status) === null ? '' : ', after a crash') : null;
        }

        // What is being done to it, or was since anyone last pressed one of its buttons, after which it may start by itself.
        $last = self::last($server);
        [$at, $did] = self::done($server) ?? [null, null];
        if ($at !== null && $last && Carbon::instance($last->timestamp)->greaterThan($at)) {
            $did = null;
        }

        if (!$status->isStartable()) {
            // Its machine may start it by itself, after it went down by itself: then whoever last pressed something did before that,
            // and whatever last held it may have too.
            $again = Recovery::told($server, $status);
            if ($did !== null && !($at !== null && $again?->sure && $again->at->greaterThan($at))) {
                return $did;
            }

            return match (true) {
                $again === null => self::pressed($last),
                $again->sure => 'Crashed ' . self::when($again->at, 'at ') . ', starting again',
                default => null,
            };
        }

        if ($crashed = self::crashed($server, $status)) {
            return 'Crashed ' . self::when($crashed, 'at ');
        }

        $stopped = Storage::stopped($server);
        if ($stopped !== null && ($did === null || $stopped->greaterThan($at))) {
            return 'Stopped ' . self::when($stopped, 'at ') . ', as its storage ' . (Storage::full($server) === null ? 'was' : 'is') . ' full';
        }

        [$when, $where, $why] = ((self::$stops ? (self::$stops)($server) : null) ?? []) + [null, '', ''];
        if ($when !== null && ($did === null || Carbon::instance($when)->greaterThan($at))) {
            return 'Stopped ' . ($where === '' ? '' : "$where ") . self::when($when, 'at ') . ($why === '' ? '' : ", as $why");
        }

        $when = Eula::stopped($server);
        if ($when !== null && ($did === null || $when->greaterThan($at))) {
            return 'Stopped ' . self::when($when, 'at ') . ': the EULA ' . (Eula::accepted($server) ? "wasn't" : "isn't") . ' accepted';
        }

        if ($did !== null) {
            return $did;
        }

        // Looked up again only for one nothing was ever pressed for: a list asks this of every server in it.
        if ($last === null && NewServer::waits($server)) {
            return NewServer::since($server);
        }

        return match ($last?->event) {
            'server:power.stop', 'server:power.kill', self::SENT => 'Stopped ' . (($by = self::presser($last)) === null ? '' : "by $by ") . self::when($last->timestamp, 'at '),
            Login::MISSED => 'Stopped ' . self::when($last->timestamp, 'at ') . ', as nobody logged in',
            default => null,
        };
    }

    /**
     * When a server that is down, and hasn't crashed, had stopped, where that is known: by someone's hand or a schedule's, in
     * the game, as its storage was full, or for its EULA, its login or an add-on. Without why, so its players can be told it too.
     */
    public static function stopped(Server $server): ?Carbon
    {
        $last = self::last($server);
        $pressed = in_array($last?->event, ['server:power.stop', 'server:power.kill', self::SENT, Login::MISSED], true) ? $last->timestamp : null;
        [$typed] = (self::$stops ? (self::$stops)($server) : null) ?? [null];
        $at = Storage::stopped($server) ?? $typed ?? Eula::stopped($server) ?? $pressed;

        return $at ? Carbon::instance($at) : null;
    }

    /** Who pressed what, for as long as it can still be under way from that. */
    private static function pressed(?ActivityLog $last): ?string
    {
        $button = ['server:power.start' => 'Start', 'server:power.restart' => 'Restart', 'server:power.stop' => 'Stop'][$last?->event] ?? null;
        if (!$button || Carbon::instance($last->timestamp)->isBefore(now()->subMinutes(30))) {
            return null;
        }
        $by = self::presser($last);

        return $by === null ? null : "$by pressed $button " . self::when($last->timestamp, 'at ');
    }

    /** By whose hand it was. Nobody's where a schedule or its machine began it, or a program with a key. */
    private static function presser(ActivityLog $last): ?string
    {
        return $last->api_key_id === null && $last->actor instanceof User ? People::name($last->actor) : null;
    }

    /** Whether the stop under way is a restart's, after which the server starts again: Wings gives one ten minutes. */
    public static function restarts(Server $server): bool
    {
        $last = self::last($server);

        return $last?->event === 'server:power.restart' && Carbon::instance($last->timestamp)->greaterThan(now()->subMinutes(11));
    }

    /** Whether nobody, and no schedule, ever did anything to its power, as far as the panel's activity goes back. */
    public static function untouched(Server $server): bool
    {
        return $server->created_at?->isAfter(now()->subDays((int) config('activity.prune_days', 90))) && self::last($server) === null;
    }

    /**
     * The last thing anyone, or a schedule, did to its power, or that ended a start nobody logged in for (Login). Its own stop
     * command, sent in its console, is one: its machine takes it for the button's, and tells of it within a minute.
     */
    public static function last(Server $server): ?ActivityLog
    {
        $stop = (string) $server->egg?->inherit_config_stop;
        $acts = self::acts($server)->where(fn (Builder $query) => $query->where('event', 'like', 'server:power.%')
            // One with a ^ is a signal, which nobody can write there.
            ->when($stop !== '' && $stop[0] !== '^', fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query->where('event', self::SENT)->where('properties->command', $stop))));

        // A database may take "Stop" for the same, which its machine sends on as any other command.
        return $acts->limit(5)->get()->first(fn (ActivityLog $act) => $act->event !== self::SENT || $act->properties['command'] === $stop);
    }

    /** The last Start or Restart anyone, or a schedule, pressed. */
    public static function press(Server $server): ?ActivityLog
    {
        return self::acts($server)->whereIn('event', ['server:power.start', 'server:power.restart'])->first();
    }

    /** @return Builder<ActivityLog> what was done to it, the last first */
    private static function acts(Server $server): Builder
    {
        return ActivityLog::query()
            ->without('subjects')
            ->select(['id', 'event', 'timestamp', 'properties', 'actor_id', 'actor_type', 'api_key_id'])
            ->whereHas('subjects', fn ($query) => $query->where('subject_id', $server->id)->where('subject_type', $server->getMorphClass()))
            ->latest('timestamp')
            ->latest('id');
    }

    /**
     * A time in a sentence, on the reader's own clock, who is whoever is logged in, or gets an email: "01:23" today,
     * "yesterday at 22:14", "Saturday at 18:12", "December 6 at 22:14". After what happened then ($today has what a time
     * today takes, "at " or "today at "), a day takes its "on": "Stopped on Saturday at 18:12".
     */
    public static function when(Carbon|\DateTimeInterface $time, string $today = '', ?User $reader = null): string
    {
        $time = Carbon::instance($time)->setTimezone(($reader ?? user())->timezone ?? 'UTC');
        $now = now($time->getTimezone());

        return match (true) {
            $time->isSameDay($now) => $today . $time->format('H:i'),
            $time->isSameDay($now->copy()->addDay()) => 'tomorrow at ' . $time->format('H:i'),
            $time->isSameDay($now->copy()->subDay()) => 'yesterday at ' . $time->format('H:i'),
            $time->greaterThan($now->copy()->subDays(6)) => ($today === '' ? '' : 'on ') . $time->format('l') . ' at ' . $time->format('H:i'),
            default => ($today === '' ? '' : 'on ') . $time->format($time->isSameYear($now) ? 'F j' : 'F j, Y') . ' at ' . $time->format('H:i'),
        };
    }

    /** The day alone, in a sentence: "today", "yesterday", "on Saturday", "on November 12". */
    public static function day(Carbon|\DateTimeInterface $time): string
    {
        return Str::before(self::when($time, 'today at '), ' at ');
    }

    /** The same for the log, whose times have their seconds: "at 01:23:07" today. */
    public static function exactly(Carbon|DateTimeInterface $time): string
    {
        $its = Carbon::instance($time)->setTimezone(user()->timezone ?? 'UTC');

        return $its->isToday() ? 'at ' . $its->format('H:i:s') : self::when($its, 'at ');
    }
}
