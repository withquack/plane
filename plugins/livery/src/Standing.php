<?php

namespace QuackHost\Livery;

use App\Filament\Server\Pages\Console;
use App\Filament\Server\Resources\Backups\Pages\ListBackups;
use App\Models\Server;
use App\Models\User;
use App\Repositories\Daemon\DaemonServerRepository;
use Closure;
use Filament\Events\TenantSet;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use QuackHost\Livery\Livewire\ServerHead;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A server that is suspended, or has ended, as the drawing has the two (drawings/plane, data/quackplane.ts in design).
 * It is stopped and can't be started. What is on it is there to read and to download, and nothing changes it: until its
 * invoice is paid, or, once it has ended, for the few days its files are kept, for its owner alone.
 *
 * Pelican knows only the first, keeps the second as the same, and closes every screen of either but its console. Here
 * four stay (SCREENS), and the address of any other leads to the console, as it does while a server is set up, restored
 * or moved (ServerHead): it is no page that isn't there, which is what Pelican's refusal reads as. Once QuackHost has closed,
 * the machines are given back with every file on them, and Backups is the one screen a server has left.
 *
 * Why it is suspended and that it has ended, whoever bills for it knows: a plugin tells it (Standing::from). Without
 * one, a suspended server is that and no more. What its bill sets for one that runs is Bill's.
 */
final class Standing
{
    /** The screens that stay, by the word in their address: its last log, its files, its worlds and its backups. */
    public const SCREENS = ['console', 'files', 'worlds', 'backups'];

    /** @var ?Closure(Server): ?self */
    private static ?Closure $tell = null;

    /**
     * What there is to say to the reader, each in the words the screens have for it.
     *
     * @param  string  $line  under the server's name, where a running one's says since when it is up
     * @param  string[]  $log  QuackPlane's lines at the end of its last log
     * @param  string  $until  the day an ended one's files are deleted: "January 9"
     * @param  ?string  $short  the line in the list of servers, where that says less
     * @param  string[]  $also  one thing more beside the line, and the same in the list: that a payment is on its way
     * @param  ?array{0: string, 1: string}  $tag  its state in another word than its own, and the color
     * @param  ?array{0: string, 1: string, 2: bool}  $act  the one thing that brings it back, where that is done, and whether it is what there is to do now
     * @param  bool  $settles  whether that is the reader's to do, or is done, so the buttons that start and stop it are gone
     * @param  ?string  $foot  what its console says where commands went
     * @param  bool  $told  its owner knows why, so its staff may ask them
     * @param  bool  $soon  it may be back any moment
     * @param  string[]  $screens  those that stay, by the word in their address: any other leads to the first
     * @param  bool  $closed  it ended as QuackHost closed, and was backed up as it did
     */
    public function __construct(
        public readonly bool $ended = false,
        public readonly string $line = 'Suspended by QuackHost',
        public readonly array $log = [],
        public readonly string $until = '',
        public readonly ?string $short = null,
        public readonly array $also = [],
        public readonly ?array $tag = null,
        public readonly ?array $act = null,
        public readonly bool $settles = false,
        public readonly ?string $foot = null,
        public readonly bool $told = false,
        public readonly bool $soon = false,
        public readonly array $screens = self::SCREENS,
        public readonly bool $closed = false,
    ) {}

    /** @param Closure(Server): ?self $tell what is known of a suspended server, for whoever is logged in */
    public static function from(Closure $tell): void
    {
        self::$tell = $tell;
    }

    /** Nothing for a server that is neither, or whose machine is under maintenance or hands it to another. */
    public static function of(mixed $server): ?self
    {
        if (!$server instanceof Server || !$server->isSuspended() || $server->node->isUnderMaintenance() || $server->transfer) {
            return null;
        }

        return (self::$tell ? (self::$tell)($server) : null) ?? new self();
    }

    /** Whether a screen of a server that is neither running nor its owner's to start stays, by the word in its address. */
    public static function keeps(Server $server, string $screen): bool
    {
        return in_array($screen, self::of($server)?->screens ?? [], true);
    }

    /** Where a server's name leads: to its console, or to its backups where that is all there is. */
    public static function home(Server $server): string
    {
        $first = self::of($server)?->screens[0] === 'backups' ? ListBackups::class : Console::class;

        return $first::getUrl(panel: 'server', tenant: $server);
    }

    /** A mark of all there is to say of it, or '', as a page keeps it, to see when that is no longer so. */
    public static function word(Server $server): string
    {
        $standing = self::of($server);

        return $standing === null ? '' : hash('xxh32', serialize($standing));
    }

    /** Whether someone had it as staff, who lose it the day it ends: what is left on it is its owner's to take. */
    public static function lost(Server $server, User $user): bool
    {
        return $server->owner_id !== $user->id && self::of($server)?->ended && !Gate::forUser($user)->allows('view', $server);
    }

    /**
     * The address of a page of Pelican's, if the reader may open it as the server is now, or the one a plugin has put in its
     * place: those say themselves which states they stay open in.
     *
     * @param  class-string<\Filament\Resources\Pages\Page>  $page
     */
    public static function way(string $page): ?string
    {
        $ours = get_class(app($page));

        try {
            $ours::authorizeResourceAccess();
        } catch (HttpException) {
            return null;
        }

        return $ours::canAccess() ? $page::getUrl() : null;
    }

    /** Where the reader has all of it in one file: Backups, if one was taken. */
    public static function backups(Server $server): ?string
    {
        return $server->backups()->where('is_successful', true)->exists() ? self::way(ListBackups::class) : null;
    }

    /**
     * Its last log, as its machine still has it: a hundred lines at most, none for one that has not run. Null when the
     * machine doesn't answer.
     *
     * @return ?string[]
     */
    public static function lastLog(Server $server): ?array
    {
        if ($server->node->isUnreachable()) {
            return null;
        }

        try {
            $lines = app(DaemonServerRepository::class)->setServer($server)->getHttpClient()
                ->connectTimeout(2)->timeout(5)->get("/api/servers/$server->uuid/logs", ['size' => 100])->json('data');
        } catch (ConnectionException|RequestException) {
            return null;
        }

        return array_values(array_filter(is_array($lines) ? $lines : [], is_string(...)));
    }

    /** As a server's page is asked for, and at each press on one, its closed screens and its lost staff are led away. */
    public static function boot(): void
    {
        Event::listen(TenantSet::class, function (TenantSet $event): void {
            $server = $event->getTenant();
            $user = $event->getUser();
            // Only of a screen's address: a job or a test may look at a server through Filament too. A press is sent to one
            // of Livewire's own, with the screen's in it.
            $path = match (true) {
                Livewire::isLivewireRequest() => (string) Livewire::originalPath(),
                request()->routeIs('filament.server.*') => request()->path(),
                default => null,
            };
            if ($path === null || !$user instanceof User || !$server instanceof Server || !$server->isInConflictState()) {
                return;
            }

            if (self::lost($server, $user)) {
                throw new HttpResponseException(redirect(Whose::home()));
            }

            // "server/fa18324b/files/edit/eula.txt" is Files'. One with no word for a screen leads to the console itself.
            if (!ServerHead::keeps($server, explode('/', trim($path, '/'))[2] ?? 'console')) {
                throw new HttpResponseException(redirect(self::home($server)));
            }
        });
    }
}
