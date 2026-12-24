<?php

namespace QuackHost\Livery;

use App\Models\Server;
use App\Models\Subuser;
use App\Services\Subusers\SubuserCreationService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Nobody is added to a server's staff by a request to the API. Pelican's own way there, which this stands in for, puts whoever
 * has the email address on it without asking them, and makes an account for one that nobody has. They are invited on Staff,
 * and are on it once they have taken that up (Invite).
 */
final class StaffByInvite extends SubuserCreationService
{
    /** @param  string[]  $permissions */
    public function handle(Server $server, string $email, array $permissions): Subuser
    {
        throw new AccessDeniedHttpException('Nobody is added to the staff with an API key. Invite them on Staff: ' . rtrim((string) config('app.url'), '/') . "/server/$server->uuid_short/staff");
    }
}
