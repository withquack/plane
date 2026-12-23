<?php

namespace QuackHost\Livery;

use App\Models\Server;

/** How a server's files stand to the storage it has. */
final class Storage
{
    /**
     * "20 of 20 GiB", where its files take more than it has, or null: its machine then stops it, whatever game it runs,
     * and starts it no more until some of them are gone.
     */
    public static function full(Server $server): ?string
    {
        if ($server->disk <= 0) {
            return null;
        }
        $used = (int) ($server->retrieveResources()['disk_bytes'] ?? 0);
        if ($used <= $server->disk * 1024 ** 2) {
            return null;
        }
        // Never more than there is, as what is a little over is the same in whole tenths.
        [$unit, $bytes] = $server->disk < 1024 ? ['MiB', 1024 ** 2] : ['GiB', 1024 ** 3];
        $size = floor($server->disk * 1024 ** 2 / $bytes * 10) / 10;

        return min(floor($used / $bytes * 10) / 10, $size) . " of $size $unit";
    }
}
