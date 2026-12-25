<?php

namespace QuackHost\Livery;

use App\Models\Server;
use App\Models\User;

/** A Fixer that knows, while a server still runs, what would keep it from starting again once it is down. */
interface Foresees extends Fixer
{
    /** That, for one reader, by what is known of it: its "lead" is said in the server's head, on the screens but those that say it themselves ("on"). */
    public function ahead(Server $server, ?User $user): ?Fix;
}
