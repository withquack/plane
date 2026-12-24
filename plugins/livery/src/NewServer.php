<?php

namespace QuackHost\Livery;

use App\Enums\ServerState;
use App\Models\Server;
use Carbon\CarbonInterval;

/**
 * A server from its order until it is first started, as its head and its console say it: its own log is empty until it
 * runs, so QuackPlane writes there how it was set up. Nothing keeps whether a server ever ran, but each start is in its
 * activity, so one is new while it has none, for as far back as the panel keeps activity.
 *
 * One whose software couldn't be put on, twice (SetUpAgain), has never been there to start, and nothing in it is its
 * owner's yet: so it is set up again without a backup and without being asked, where that is said.
 */
final class NewServer
{
    /** How long one takes to be set up, as QuackHost says it does, in minutes. */
    private const READY = 2;

    /** Being set up, for the first time. */
    public static function comes(Server $server): bool
    {
        return $server->installed_at === null && $server->status === ServerState::Installing;
    }

    /** Set up, and never started. */
    public static function waits(Server $server): bool
    {
        return $server->installed_at !== null && $server->status === null && Power::untouched($server);
    }

    /** Its set-up has stopped, as its software couldn't be put on: Wings says so of a server's first one alone. */
    public static function stopped(Server $server): bool
    {
        return $server->status === ServerState::InstallFailed;
    }

    /** At any point before its first start, so its log is the one that says how it was set up. */
    public static function untouched(Server $server): bool
    {
        return self::comes($server) || self::stopped($server) || self::waits($server) || ($server->status === ServerState::Installing && Power::untouched($server));
    }

    /** Since when, in its head: "Ready in under two minutes", or, where it takes longer, "Ordered at 01:28", then "Set up at 01:29, never started". */
    public static function since(Server $server): string
    {
        if ($server->installed_at !== null) {
            return 'Set up ' . Power::when($server->installed_at, 'at ') . ', never started';
        }

        return $server->created_at->isAfter(now()->subMinutes(self::READY)) ? 'Ready in under two minutes' : 'Ordered ' . Power::when($server->created_at, 'at ');
    }

    /** What it runs, or is to, as the list of servers has it, once its files say which version that is: "Fabric 1.21.1". */
    public static function runs(Server $server): string
    {
        return (self::stopped($server) ? SetUpAgain::tried($server) : null) ?? implode(' ', array_filter([Game::software($server), $server->installed_at ? Version::of($server) : null]));
    }

    /** The first line of its console: "Setting up Creative Flock at 01:28:20: Fabric for Minecraft 1.21.1, with 6 GiB of memory and 54 GiB of storage". */
    public static function began(Server $server): string
    {
        $size = fn (int $mebibytes) => $mebibytes % 1024 === 0 ? intdiv($mebibytes, 1024) . ' GiB' : number_format($mebibytes) . ' MiB';
        $holds = implode(' and ', array_filter([
            $server->memory > 0 ? $size((int) $server->memory) . ' of memory' : null,
            $server->disk > 0 ? $size((int) $server->disk) . ' of storage' : null,
        ]));

        // Said once in full, as a loader has a version of its own.
        $runs = self::runs($server);
        if (str_starts_with(Game::name($server), 'Minecraft: Java')) {
            $runs = preg_replace('/ (?=\d)/', ' for Minecraft ', $runs, 1);
        }

        return "Setting up $server->name " . Power::exactly($server->created_at) . ": $runs" . ($holds ? ", with $holds" : '');
    }

    /** And the last, once it is: "Creative Flock is set up, in 43 seconds, and stopped, ready to start". */
    public static function ready(Server $server): string
    {
        // Longer than one takes, it was set up again since, before its first start.
        $seconds = (int) $server->created_at->diffInSeconds($server->installed_at);
        $took = $seconds > 0 && $seconds <= self::READY * 60 ? ', in ' . CarbonInterval::seconds($seconds)->cascade()->locale('en')->forHumans(['join' => ' ']) . ',' : '';

        return "$server->name is set up$took and stopped, ready to start";
    }

    /** Or why it isn't: "Fabric 1.21.1 couldn't be put on, as its installer failed twice at 01:29:31". */
    public static function failed(Server $server): string
    {
        return self::runs($server) . " couldn't be put on, as " . SetUpAgain::why($server) . ' ' . Power::exactly($server->installed_at);
    }
}
