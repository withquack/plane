<?php

namespace QuackHost\Livery;

use App\Enums\ContainerStatus;
use App\Models\Server;
use App\Models\User;

/** What keeps servers on their game's newest version: a plugin that knows which that is, and which one a server has (Newer::from). */
interface Keeper
{
    /**
     * What is said to one reader of a newer version than the server has: asked as a page or a list is drawn, so nothing is
     * looked up for it. Null while it has the newest, or its game is one this knows nothing of.
     *
     * @param bool $someone whether someone is on it, or may be, whom an update sends off
     */
    public function of(Server $server, ?User $user, ContainerStatus $status, bool $someone): ?Newer;

    /** Whether it is just being found out which version a server has, as one whose start puts the newest on may have another: then what is said is asked again a moment later. */
    public function looks(Server $server): bool;

    /**
     * Does what one of its presses says: "update", which leaves the server running, or "stay", which has it stay on the
     * version it runs.
     *
     * @return array{said: string[], refusal: ?string, then: ?string} what was done, each as someone did it ("began updating to Minecraft 26.70"), or why it wasn't; then "set-up", where the server is being set up from now
     */
    public function do(Server $server, User $user, string $what): array;
}
