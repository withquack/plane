<?php

namespace QuackHost\Livery;

use App\Enums\SubuserPermission;
use App\Filament\Server\Resources\Files\Pages\ListFiles;
use App\Models\Server;
use App\Models\User;
use Closure;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use QuackHost\Livery\Pages\ServerFiles;

/**
 * How a server's files stand to the storage it has. Its machine measures them every few minutes while it runs, and as they
 * are changed through it. Once they take more than there is, it stops the server, whatever game it runs and whatever its
 * players are doing, and starts it no more until some of them are gone. So it is said before that, from LITTLE: at the foot
 * of its log, in its head, in the list of servers, and on Files, where room is made.
 *
 * What takes the most of it, and when a server was stopped for it, a plugin says that asks the machines (Storage::from).
 */
final class Storage
{
    /** From which share of it on a storage is almost full: where a meter turns red, everywhere (design.md, under Color). */
    public const LITTLE = 0.9;

    /** The least of what is named as taking the most, in bytes, or a tenth of the storage where that is less: deleting anything smaller makes no room worth it. */
    private const LEAST = 1024 ** 3;

    /** Folders with one in them for each of many things. Where one of those has nearly all of it, that is the one to name. */
    private const MANY = ['plugins/', 'mods/', 'config/', 'worlds/'];

    private const NEARLY = 0.75;

    /** @var ?Closure(Server): ?DateTimeInterface */
    private static ?Closure $stopped = null;

    /** @var ?Closure(Server, bool): ?array<string, int> */
    private static ?Closure $sizes = null;

    /**
     * @param Closure(Server): ?DateTimeInterface $stopped when its machine stopped a server for this, if it hasn't run since
     * @param Closure(Server, bool): ?array<string, int> $sizes the bytes of what takes much of its storage, by the way to each
     *     from the top, a folder's with a / at its end; none where they can't be had, and null while they aren't known, which
     *     with true they are asked for
     */
    public static function from(Closure $stopped, Closure $sizes): void
    {
        [self::$stopped, self::$sizes] = [$stopped, $sizes];
    }

    /** "none" where its files take more than there is, for which its machine stops it, "little" where that is near, or ''. */
    public static function room(Server $server): string
    {
        $share = self::share($server);

        return match (true) {
            $share > 1 => 'none',
            $share >= self::LITTLE => 'little',
            default => '',
        };
    }

    /** How much of it its files take, 1 being all: 0 where it has no end, or its machine hasn't said. */
    public static function share(Server $server): float
    {
        return $server->disk > 0 ? self::used($server) / ($server->disk * 1024 ** 2) : 0.0;
    }

    /** How many bytes of it are left, fewer than none where its files take more than there is, or null where it has no end. */
    public static function free(Server $server): ?int
    {
        return $server->disk > 0 ? $server->disk * 1024 ** 2 - self::used($server) : null;
    }

    /** "20 of 20 GiB", where its files take more than it has, or null. */
    public static function full(Server $server): ?string
    {
        return self::room($server) === 'none' ? self::said($server) : null;
    }

    /**
     * "33.1 of 36 GiB", rounded as its Disk figure is (console.js), but never all of it while some is left, nor more than there
     * is; and "214 MiB of 36 GiB" where it is less than one of those.
     */
    public static function said(Server $server): string
    {
        [$unit, $bytes] = $server->disk < 1024 ? ['MiB', 1024 ** 2] : ['GiB', 1024 ** 3];
        $size = $server->disk * 1024 ** 2 / $bytes;
        $size = round($size, $size < 100 ? 1 : 0);
        $used = self::used($server);

        return ($used < $bytes ? ServerFiles::bytes($used) : min(round($used / $bytes, 1), self::share($server) > 1 ? $size : round($size - 0.1, 1))) . " of $size $unit";
    }

    private static function used(Server $server): int
    {
        return (int) ($server->retrieveResources()['disk_bytes'] ?? 0);
    }

    /** Where room is made, for whoever may do that: Files, for whoever reads and deletes them. */
    public static function files(Server $server, ?User $user): ?string
    {
        return $user?->can(SubuserPermission::FileRead, $server) && $user->can(SubuserPermission::FileDelete, $server)
            ? ListFiles::getUrl(panel: 'server', tenant: $server)
            : null;
    }

    /** When its machine stopped a server for this, if it hasn't run since. */
    public static function stopped(Server $server): ?Carbon
    {
        $at = self::$stopped ? (self::$stopped)($server) : null;

        return $at ? Carbon::instance($at) : null;
    }

    /**
     * What takes the most of it: "The most is in world/, 18.4 GiB, and old-backups/, 16 GiB.", or '' where that can't be
     * told or nothing stands out; and how much each of its large folders takes, by the way to it.
     *
     * @return array{says: string, sizes: array<string, string>}|null null while it isn't known, which with $ask it is asked for
     */
    public static function most(Server $server, bool $ask = false): ?array
    {
        $sizes = self::$sizes ? (self::$sizes)($server, $ask) : [];
        if ($sizes === null) {
            return null;
        }
        arsort($sizes);

        $least = min(self::LEAST, $server->disk * 1024 ** 2 / 10);
        $named = [];
        foreach ($sizes as $way => $size) {
            // What QuackPlane keeps there for a while goes by itself, and isn't in the list.
            if ($size < $least || str_contains(rtrim($way, '/'), '/') || str_starts_with($way, ServerFiles::OWN)) {
                continue;
            }
            $one = in_array($way, self::MANY, true) ? array_filter($sizes, fn (int $part, string $of) => $part >= $size * self::NEARLY && dirname($of) . '/' === $way, ARRAY_FILTER_USE_BOTH) : [];
            $most = array_key_first($one) ?? $way;
            $named[] = "$most, " . ServerFiles::bytes($sizes[$most]);
        }

        return [
            'says' => $named === [] ? '' : 'The most is in ' . implode(', and ', array_slice($named, 0, 2)) . '.',
            'sizes' => array_map(ServerFiles::bytes(...), array_filter($sizes, fn (string $way) => str_ends_with($way, '/'), ARRAY_FILTER_USE_KEY)),
        ];
    }
}
