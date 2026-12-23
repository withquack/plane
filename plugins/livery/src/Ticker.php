<?php

namespace QuackHost\Livery;

use App\Models\Server;
use App\Models\User;

/** What knows how long the ticks of a game's servers take, and what takes the most of one: a plugin for the game (Ticks::from). */
interface Ticker
{
    /**
     * Where a page hears a server's ticks from its machine as they are made, for some minutes; or null where its game tells
     * none, its machine has nothing that asks for them, or this reader has no console.
     *
     * What it hears is lines of JSON, as an EventSource takes them, each with some of these:
     *
     * - state: "up", "paused" or "frozen" as its world rests, "starting", "down", or "none" where nothing is known of them
     *   until the server's next start
     * - samples: the last five minutes, once, at first, each as how many seconds ago and how many ms a tick took
     * - takes: the same of the last five seconds, as they are over
     * - of: how many ms a tick has
     * - slow: what holds it back, or null as it keeps up again. What of that is said is of(), so this is only the word to ask.
     * - ends: once, some seconds before the address runs out, so the page has another by then
     *
     * @return array{address: string, known: bool}|null known: false while the state is "none"
     */
    public function follow(Server $server, ?User $user): ?array;

    /** Whether it can't keep up, as far as was last heard. */
    public function slow(Server $server): bool;

    /** What is said of that to one reader, or null while it keeps up. It may read the server's files, for what puts it right. */
    public function of(Server $server, ?User $user): ?Slow;

    /** Hears anew what is known of it, as something of it has changed. */
    public function look(Server $server): void;

    /**
     * Does what the press says, which the server's next start takes up: it is restarted right after.
     *
     * @return array{said: string[], refusal: ?string} what was done, each as someone did it ("turned off GeeseHomes"), or why it wasn't
     */
    public function do(Server $server, User $user): array;
}
