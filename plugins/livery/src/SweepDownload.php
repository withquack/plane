<?php

namespace QuackHost\Livery;

use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Deletes what a folder was packed into for its download (ServerFiles::pack), so it doesn't take the server's storage.
 * It waits half an hour: a download's address works for 15 minutes, and one under way then is finished all the same, as
 * Linux keeps a file that is open. A machine that doesn't answer is asked again later.
 */
class SweepDownload implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    private const AFTER_MINUTES = 30;

    public int $tries = 5;

    public int $backoff = 1800;

    public function __construct(private readonly int $server, private readonly string $path, private readonly string $mark) {}

    public static function later(Server $server, string $path, string $mark): void
    {
        // Without a queue that can wait, as on a computer it is tried on, it would go before it was downloaded.
        if (config('queue.default') !== 'sync') {
            self::dispatch($server->id, $path, $mark)->delay(now()->addMinutes(self::AFTER_MINUTES));
        }
    }

    public function handle(DaemonFileRepository $wings): void
    {
        $server = Server::query()->find($this->server);
        if (!$server) {
            return;
        }

        $wings->setServer($server);
        $here = array_column($wings->getDirectory($this->path), 'name');
        $left = array_values(array_intersect([$this->mark, "$this->mark.zip"], $here));
        if ($left !== []) {
            $wings->deleteFiles($this->path, $left);
        }
    }
}
