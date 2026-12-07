<?php

namespace QuackHost\Livery;

use App\Extensions\Avatar\AvatarSchemaInterface;
use App\Models\User;

/**
 * A person's picture: GooseQuack looking straight at you, on a tile colored by the first letter of their name, in one
 * of four colors. It is drawn square by square
 * on a 16 by 16 grid with hard edges, like the goose on quack.host's account button, which shows the goose in profile
 * to someone not yet logged in. Made on the page itself: Pelican's other avatars come from Gravatar or UI Avatars,
 * which would tell either one who is logged in.
 */
class LiveryAvatar implements AvatarSchemaInterface
{
    /**
     * The four tiles, each for a run of the alphabet: land's account-button blue; the darkest face of the kit's gold
     * block (the pictures' kit), the gold of the goose's hard hat; and design's teal and purple tones. A name that starts
     * with no letter takes gold.
     */
    private const TILES = [
        'abcdef' => '#0f62fe',
        'ghijkl' => '#d2a106',
        'mnopqr' => '#007d79',
        'stuvwxyz' => '#8a3ffc',
    ];

    public function getId(): string
    {
        return 'livery';
    }

    public function getName(): string
    {
        return 'Livery';
    }

    public function get(User $user): string
    {
        return 'data:image/svg+xml,' . rawurlencode(self::drawing($user));
    }

    /**
     * The drawing, for writing into a page. Its lower bill has the class lv-lower, so the page can open the bill: the
     * account button does while it is pointed at.
     */
    public static function drawing(User $user): string
    {
        $first = strtolower(substr((string) $user->username, 0, 1));
        $tint = '#d2a106';
        foreach (self::TILES as $letters => $tile) {
            if ($first !== '' && str_contains($letters, $first)) {
                $tint = $tile;
            }
        }

        return <<<SVG
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" width="32" height="32" shape-rendering="crispEdges" aria-hidden="true"><rect width="16" height="16" fill="$tint"/><path fill="#fff" d="M6 1h4v1H6zM5 2h6v5H5zM6 7h4v3H6zM4 10h8v1H4zM3 11h10v1H3zM2 12h12v4H2z"/><path fill="#161616" d="M6 4h1v1H6zM9 4h1v1H9zM7 7h2v1H7z"/><rect x="6" y="6" width="4" height="1" fill="#ff9c20"/><rect class="lv-lower" x="7" y="7" width="2" height="1" fill="#ff9c20"/></svg>
            SVG;
    }
}
