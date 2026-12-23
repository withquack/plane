<?php

namespace QuackHost\Livery;

use App\Enums\ServerState;
use App\Events\Server\Installed;
use App\Models\Server;
use App\Services\Servers\ReinstallServerService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * An installer that failed, run once more by itself (SetUpAgain). Wings says that it failed before it lets go of the
 * server, and refuses to run another until it has, so it is asked a few seconds later.
 */
final class InstallerAgain implements ShouldQueue
{
    use Queueable;

    /** How long after it failed, in seconds. */
    public const AFTER = 5;

    public int $tries = 1;

    public int $timeout = 60;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Server $server) {}

    public function handle(ReinstallServerService $installer): void
    {
        // It was suspended meanwhile, or an administrator has done something else with it.
        if ($this->server->status !== ServerState::Installing) {
            return;
        }

        try {
            $installer->handle($this->server);
        } catch (Throwable $exception) {
            report($exception);
            // As its machine would say it, had it tried.
            $first = $this->server->installed_at === null;
            $this->server->forceFill(['status' => $first ? ServerState::InstallFailed : ServerState::ReinstallFailed, 'installed_at' => now()])->save();
            event(new Installed($this->server, false, $first));
        }
    }
}
