<?php

namespace QuackHost\Livery;

use App\Models\Server;
use App\Models\User;

/** What knows one reason why a server that is down can't start, and puts it right: a plugin for its game has one or more (Fix::from). */
interface Fixer
{
    /** What is known of it, for one reader: asked as a page is drawn, so nothing is looked for here. */
    public function of(Server $server, ?User $user): ?Fix;

    public function stands(Server $server): bool;

    /**
     * Looks for what isn't known yet (Fix::$looking), or anew where something may have changed ($again). It may take some
     * seconds, and be asked again while it isn't found.
     */
    public function look(Server $server, bool $again = false): void;

    /**
     * Does what the press says, or the other beside it ($other), or as much of it as fits in some seconds.
     *
     * @return array{done: bool, said: string[], refusal: ?string, then: ?string} what was done, each as someone did it
     *     ("turned off Sodium"), why the rest wasn't, and once it is done, whether the server is to be started ("start"), or
     *     is set up first, which starts it ("set-up")
     */
    public function do(Server $server, User $user, bool $other): array;
}
