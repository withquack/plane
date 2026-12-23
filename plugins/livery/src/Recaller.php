<?php

namespace QuackHost\Livery;

use App\Models\Server;
use App\Models\User;

/** What knows that a server's machine started it again after a crash, and what it crashed of: a plugin that hears its machine (Recovery::from). */
interface Recaller
{
    /** What is known of that, for one reader: asked as a page or a list is drawn, so nothing is looked for here. Null where it was started by someone. */
    public function of(Server $server, ?User $user): ?Recovery;

    /** Looks for what isn't known yet (Recovery::$looking). It may take some seconds, and be asked again while it isn't found. */
    public function look(Server $server): void;
}
