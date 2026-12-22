<?php

namespace QuackHost\Livery;

use App\Enums\ServerState;
use App\Models\Server;
use Carbon\CarbonInterval;

/**
 * A server from its order until it is first started, as its head and its console say it: its own log is empty until it
 * runs, so QuackPlane writes there how it was set up. Nothing keeps whether a server ever ran, but each start is in its
 * activity, so one is new while it has none, for as far back as the panel keeps activity.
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

    /** The end of its head's line: "Ordered at 01:28, ready in under two minutes", then "Set up at 01:29, never started". */
    public static function since(Server $server): string
    {
        if ($server->installed_at !== null) {
            return 'Set up ' . Power::when($server->installed_at, 'at ') . ', never started';
        }

        return 'Ordered ' . Power::when($server->created_at, 'at ') . ($server->created_at->isAfter(now()->subMinutes(self::READY)) ? ', ready in under two minutes' : '');
    }

    /** The first line of its console: "Setting up Creative Flock at 01:28: Fabric 1.21.1, with 6 GiB of memory and 54 GiB of storage". */
    public static function began(Server $server): string
    {
        // What it runs, as the list of servers has it, once its files say which version that is.
        $runs = implode(' ', array_filter([$server->egg->name, $server->installed_at ? Version::of($server) : null]));
        $size = fn (int $mebibytes) => $mebibytes % 1024 === 0 ? intdiv($mebibytes, 1024) . ' GiB' : "$mebibytes MiB";
        $holds = implode(' and ', array_filter([
            $server->memory > 0 ? $size((int) $server->memory) . ' of memory' : null,
            $server->disk > 0 ? $size((int) $server->disk) . ' of storage' : null,
        ]));

        return "Setting up $server->name " . Power::when($server->created_at, 'at ') . ": $runs" . ($holds ? ", with $holds" : '');
    }

    /** And the last, once it is: "Creative Flock is set up, in 43 seconds, and stopped, ready to start". */
    public static function ready(Server $server): string
    {
        // Longer than one takes, it was set up again since, before its first start.
        $seconds = (int) $server->created_at->diffInSeconds($server->installed_at);
        $took = $seconds > 0 && $seconds <= self::READY * 60 ? ', in ' . CarbonInterval::seconds($seconds)->cascade()->locale('en')->forHumans(['join' => ' ']) . ',' : '';

        return "$server->name is set up$took and stopped, ready to start";
    }
}
