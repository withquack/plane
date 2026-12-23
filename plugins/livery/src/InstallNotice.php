<?php

namespace QuackHost\Livery;

use App\Events\Server\Installed;
use App\Listeners\Server\ServerInstalledListener;

/**
 * Pelican's notice of a server that was installed, or couldn't be, in its bell and by email: not of one that is set up
 * again from its own screens, which say what came of it, nor of a new one's first installer that failed, as it is run
 * once more (SetUpAgain). What comes of an installer is heard here for that, before anyone is told. LiveryProvider puts
 * this in Pelican's own listener's place; a plugin that sets servers up in its own way builds on it.
 */
class InstallNotice extends ServerInstalledListener
{
    public function handle(Installed $event): void
    {
        if (!SetUpAgain::heard($event)) {
            parent::handle($event);
        }
    }
}
