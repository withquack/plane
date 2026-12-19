<?php

namespace QuackHost\Livery;

use App\Enums\ContainerStatus;
use App\Models\Server;
use App\Repositories\Daemon\DaemonServerRepository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * After a restart's stop was forced: the restart goes on, so Wings starts the server again by itself, about two seconds
 * later. But what forced the stop marks the server offline half a second after it, over the start under way, and Wings
 * 1.0.0 then says "offline" of a server that runs, until it is next told to start: it finds it running and says so. Told
 * a moment later, once the restart has let go, it does not start twice. A server that isn't called offline by then needs
 * nothing.
 */
final class FollowRestart implements ShouldQueue
{
    use Queueable;

    /** How long after the forced stop, in seconds: told at once, Wings still says offline. */
    public const AFTER = 4;

    public int $tries = 1;

    public int $timeout = 20;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Server $server) {}

    public function handle(DaemonServerRepository $wings): void
    {
        $wings->setServer($this->server);

        if (($wings->getDetails(5)['state'] ?? null) === ContainerStatus::Offline->value) {
            $wings->power('start');
        }
        $this->server->forgetStatus();
    }
}
