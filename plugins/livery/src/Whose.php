<?php

namespace QuackHost\Livery;

use Filament\Facades\Filament;
use QuackHost\Livery\Pages\AllServers;

/**
 * Whose servers the list shows: the reader's own and those they are staff on (ServerList), or every server their role
 * reaches (AllServers). The second is there only for someone whose role reaches more than the first, as an administrator
 * of ours does, so nobody else's list has a word of it. Beside the title is the switch between them (whose.blade.php).
 *
 * QuackPlane opens on the one last chosen, kept in a cookie, so the right list is there from the first frame. It is the
 * press that chooses: a page may be fetched before it is asked for (warm.blade.php), and Back goes back to the list it
 * left, so each list has an address of its own, and "/" leads whoever has both to the one they chose.
 */
final class Whose
{
    /** The browser's own word, read as it is (LiveryProvider): "all" or "yours". */
    public const COOKIE = 'lv_list';

    /**
     * Whether someone has servers of their own, or is staff on one, and whether their role reaches any others. Asked
     * several times for a page, and told once.
     *
     * @return array{yours: bool, all: bool}
     */
    public static function reach(): array
    {
        $user = user();
        // Without a role nobody reaches more than their own, so a customer's page asks nothing more.
        if (!$user || $user->roles->isEmpty()) {
            return ['yours' => true, 'all' => false];
        }

        $kept = "livery.reach.$user->id";
        if (!request()->attributes->has($kept)) {
            $own = $user->directAccessibleServers()->pluck('id');
            request()->attributes->set($kept, [
                'yours' => $own->isNotEmpty(),
                'all' => $user->accessibleServers()->whereNotIn('servers.id', $own)->exists(),
            ]);
        }

        return request()->attributes->get($kept);
    }

    /** Whether there are two lists to choose between: someone with no server of their own has the one of everyone's. */
    public static function both(): bool
    {
        return self::reach() === ['yours' => true, 'all' => true];
    }

    /** Where the list of servers is, for this reader: the one last chosen, where they have both. */
    public static function home(): string
    {
        $reach = self::reach();

        return match (true) {
            !$reach['all'] => Filament::getPanel('app')->getUrl() ?? '/',
            !$reach['yours'], request()->cookie(self::COOKIE) === 'all' => self::all(),
            default => self::yours(),
        };
    }

    public static function yours(): string
    {
        return rtrim(Filament::getPanel('app')->getUrl() ?? '', '/') . '/?list=yours';
    }

    public static function all(): string
    {
        return AllServers::getUrl(panel: 'app');
    }
}
