<?php

namespace QuackHost\Livery;

use App\Models\Server;

/**
 * What the menu says beside a server's screens (Livewire\Navbar): what its next start waits for, where that is given or put
 * right, which is a login on Console, the software of a new one on Settings, and what else there is to do on a server that is
 * down (Fix). And on Console, where no login is waited for, a newer version of its game than it has (Newer), unless it is to
 * stay on the one it runs. The head, which looks how the server is, has the menu drawn anew as any of it changes
 * (Livewire\ServerHead).
 */
final class Notes
{
    /** @return array<string, string> by the last part of the screen's address */
    public static function of(Server $server): array
    {
        $login = Login::of($server)?->to;
        $newer = $login === null ? Newer::of($server) : null;

        return array_filter(['console' => match (true) {
            $login !== null => "Needs a $login login",
            $newer !== null && !$newer->stays => "$newer->out is out",
            default => null,
        }]) + match (true) {
            NewServer::stopped($server) => ['settings' => 'Setup stopped'],
            !$server->isInConflictState() && $server->retrieveStatus()->isStartable() => array_fill_keys(Fix::of($server)?->todo ?? [], 'Something to do'),
            default => [],
        };
    }
}
