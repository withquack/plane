<?php

namespace QuackHost\Livery;

use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use App\Services\Activity\ActivityLogService;

/**
 * A server that is somebody else's from now on: whoever had it handed it over in the Client Portal, to someone on its staff,
 * or one of us moved it by hand. As the drawing has it (drawings/plane, servers/[id]/staff.astro in design), it is its new
 * owner's here as well. The rest of its staff stay, with what each may do. Whoever had it isn't put on it: Pelican ends their
 * console and SFTP, and the invites they sent are over (Invite). And Activity has it as what its new owner did: "Mallory took
 * over the server from Gus".
 *
 * Its new owner is on its staff no longer, as it is theirs. Pelican sees to that as well, once it is saved, but as if someone
 * had taken them off, and an email tells them that they were. So this does it before Pelican can.
 */
final class TakenOver
{
    public static function boot(): void
    {
        // Within the step that changes it, so the one is never there without the other, and before Pelican's own part of it.
        Server::updated(function (Server $server): void {
            if ($server->wasChanged('owner_id')) {
                self::by(User::query()->findOrFail($server->owner_id), User::query()->findOrFail($server->getOriginal('owner_id')), $server);
            }
        });
    }

    private static function by(User $owner, User $had, Server $server): void
    {
        Subuser::query()->where('server_id', $server->id)->where('user_id', $owner->id)->first()?->delete();
        Invite::needless($server, $owner);

        // Pelican's facade keeps one line at a time for the whole request, and another may be under way around this.
        app(ActivityLogService::class)->event('server:owner.change')->actor($owner)->subject($server)->property('from', People::name($had))->log();
    }
}
