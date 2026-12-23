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

/**
 * How a server is, in the words and colors design's States gives each state: green asks nothing, blue is under way,
 * gray is as someone left it or not known, red has gone wrong. And since when, in a few words beside its address.
 */
final class Power
{
    /** @var ?Closure(Server): ?DateTimeInterface */
    private static ?Closure $crashes = null;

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
            ServerState::Installing => ['Setting up', 'blue'],
            ServerState::RestoringBackup => ['Restoring', 'blue'],
            ServerState::Suspended => Standing::of($server)?->ended ? ['Ended', 'gray'] : ['Suspended', 'red'],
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
     * "Up since 01:23", from how long Wings says it has run; "Gus pressed Start at 01:29", on its way up or down;
     * "Crashed at 00:52"; "Stopped yesterday at 22:14", when the last thing anyone did to its power was to stop it,
     * "Stopped at 01:49: nobody logged in to Hytale" (Login), and "Stopped at 01:29, as its storage is full" (Storage). A
     * suspended server's or an ended one's own line (Standing), which its machine isn't asked for, and a new one's
     * (NewServer). Nothing where none is known.
     */
    public static function since(Server $server, ContainerStatus $status): ?string
    {
        if ($standing = Standing::of($server)) {
            return $standing->line;
        }

        if (NewServer::comes($server)) {
            return NewServer::since($server);
        }

        if ($server->isInConflictState() || $status === ContainerStatus::Missing) {
            return null;
        }

        if ($status === ContainerStatus::Running) {
            $uptime = (int) ($server->retrieveResources()['uptime'] ?? 0);

            return $uptime > 0 ? 'Up since ' . self::when(now()->subMillis($uptime)) : null;
        }

        if (!$status->isStartable()) {
            return self::pressed($server);
        }

        if ($crashed = self::crashed($server, $status)) {
            return 'Crashed ' . self::when($crashed, 'at ');
        }

        if ($stopped = Storage::stopped($server)) {
            return 'Stopped ' . self::when($stopped, 'at ') . ', as its storage ' . (Storage::full($server) === null ? 'was' : 'is') . ' full';
        }

        if (NewServer::waits($server)) {
            return NewServer::since($server);
        }

        $last = self::last($server);

        return match ($last?->event) {
            'server:power.stop', 'server:power.kill' => 'Stopped ' . self::when($last->timestamp, 'at '),
            Login::MISSED => 'Stopped ' . self::when($last->timestamp, 'at ') . ": nobody logged in to {$last->properties['to']}",
            default => null,
        };
    }

    /** Who pressed what, for as long as it can still be under way from that. Nothing of what a schedule or its machine began, or a program with a key. */
    private static function pressed(Server $server): ?string
    {
        $last = self::last($server);
        $button = ['server:power.start' => 'Start', 'server:power.restart' => 'Restart', 'server:power.stop' => 'Stop'][$last?->event] ?? null;
        if (!$button || $last->api_key_id !== null || !$last->actor instanceof User || Carbon::instance($last->timestamp)->isBefore(now()->subMinutes(30))) {
            return null;
        }

        return People::name($last->actor) . " pressed $button " . self::when($last->timestamp, 'at ');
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

    /** The last thing anyone, or a schedule, did to its power, or that ended a start nobody logged in for (Login). */
    public static function last(Server $server): ?ActivityLog
    {
        return self::acts($server)->where('event', 'like', 'server:power.%')->first();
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
            ->select(['id', 'event', 'timestamp', 'properties', 'actor_id', 'actor_type', 'api_key_id'])
            ->whereHas('subjects', fn ($query) => $query->where('subject_id', $server->id)->where('subject_type', $server->getMorphClass()))
            ->latest('timestamp')
            ->latest('id');
    }

    /** A time in a sentence, on the reader's own clock, who is whoever is logged in, or gets an email: "01:23" today, "yesterday at 22:14", "on December 6 at 22:14". */
    public static function when(Carbon|\DateTimeInterface $time, string $today = '', ?User $reader = null): string
    {
        $time = Carbon::instance($time)->setTimezone(($reader ?? user())->timezone ?? 'UTC');
        $now = now($time->getTimezone());

        return match (true) {
            $time->isSameDay($now) => $today . $time->format('H:i'),
            $time->isSameDay($now->copy()->addDay()) => 'tomorrow at ' . $time->format('H:i'),
            $time->isSameDay($now->copy()->subDay()) => 'yesterday at ' . $time->format('H:i'),
            $time->greaterThan($now->copy()->subDays(6)) => $time->format('l') . ' at ' . $time->format('H:i'),
            default => ($today === '' ? '' : 'on ') . $time->format($time->isSameYear($now) ? 'F j' : 'F j, Y') . ' at ' . $time->format('H:i'),
        };
    }
}
