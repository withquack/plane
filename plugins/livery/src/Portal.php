<?php

namespace QuackHost\Livery;

use App\Models\Server;

/**
 * The Client Portal, where servers are ordered and paid for, and what of a server's is done there: its size changed, and
 * the server handed over to someone on its staff. A server ordered there has its number there, which Pelican keeps as its
 * external_id. One made by hand, such as one given to a community, has none, so there is nothing of it to lead to.
 */
final class Portal
{
    /** Its front, or a page of it. */
    public static function url(string $page = ''): string
    {
        return rtrim((string) config('livery.portal_url'), '/') . ($page === '' ? '' : "/$page");
    }

    /**
     * Where a server's size is changed, to one of this many GiB where it is for something that needs that many. One whose size
     * can't change now, as while a bigger one waits to be paid, has why on the page it leads on to.
     */
    public static function size(Server $server, ?int $gib = null): string
    {
        return $server->external_id ? self::url("services/$server->external_id/upgrade" . ($gib ? "?size=$gib" : '')) : self::url();
    }

    /** Where a server is handed over, for as long as the Client Portal can do that and the server is one of its own. */
    public static function handOver(Server $server): ?string
    {
        return $server->external_id && config('livery.portal_hands_over') ? self::url("services/$server->external_id/hand-over") : null;
    }
}
