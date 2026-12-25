<?php

namespace QuackHost\Livery\Pages;

use App\Enums\ContainerStatus;
use App\Enums\ServerResourceType;
use App\Enums\ServerState;
use App\Filament\App\Resources\Servers\Pages\ListServers;
use App\Filament\Server\Resources\Backups\Pages\ListBackups;
use App\Models\Server;
use App\Models\Subuser;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use QuackHost\Livery\Bill;
use QuackHost\Livery\Game;
use QuackHost\Livery\Held;
use QuackHost\Livery\Invite;
use QuackHost\Livery\LastDay;
use QuackHost\Livery\Login;
use QuackHost\Livery\Newer;
use QuackHost\Livery\People;
use QuackHost\Livery\Players;
use QuackHost\Livery\Power;
use QuackHost\Livery\Standing;
use QuackHost\Livery\Storage;
use QuackHost\Livery\Ticks;
use QuackHost\Livery\Version;
use QuackHost\Livery\Whose;

/**
 * QuackPlane's home, as the drawing has it (drawings/plane, index.astro in design): the servers someone can reach, theirs
 * first, then those they are staff on, in one list, where Pelican has a tab for each. A row answers what someone opening
 * QuackPlane wants to know before anything else, server by server: is it up, since when, and is anyone on? Its island
 * says it before the words do: lit while it runs, with a goose for each player on, dark and the goose asleep while it
 * is stopped, red once it crashed. On the line under its name is since when, and what else there is to know, as much of
 * it as the line has room for, the most pressing first: that its start waits for a login, that its storage is almost full,
 * how many ask to join, that it can't keep up, and which newer version of its game can't join it yet. A row is as tall in
 * every state its server comes to by itself, so none under it moves.
 *
 * The row opens its console. Someone whose role reaches other servers too has a switch beside the title, to a list of them
 * all (Whose). A server that has ended stays in its owner's list while its files are kept, with no address, and leaves its
 * staff's the day it ends (Standing). Over it, once, what an invite just taken up lets someone do (InvitePage), and the one thing
 * in their servers' bills that its reader has to do something about, as the Client Portal has it over its own list (Bill).
 *
 * The whole list asks for itself again every 15 seconds while it is in sight, in one request, where Pelican asks for
 * each server's card apart. LiveryProvider puts this in Pelican's page's place.
 */
class ServerList extends ListServers
{
    protected string $view = 'livery::servers';

    /** The pictures are drawn into public/art by QuackPlane's build; without one, its row has none. */
    private const FLOCK = 5;

    /** The server an invite has just put them on the staff of: said once, as the answer to opening it. */
    #[Locked]
    public ?int $joined = null;

    public function getTitle(): string
    {
        return 'Servers';
    }

    /**
     * "/" is the door to the list last chosen, for someone with two: each has an address of its own. And it is where a
     * provider's log-in ends (Pelican's OAuthController), whatever was asked for before it, such as an invite, or the
     * console an email of ours leads to: so on to that.
     */
    public function mount(): void
    {
        parent::mount();

        $asked = session()->pull('url.intended');
        if ($asked && rtrim($asked, '/') !== rtrim(request()->fullUrl(), '/')) {
            throw new HttpResponseException(redirect($asked));
        }
        $this->joined = session(InvitePage::JOINED);

        $reach = Whose::reach();
        if ($reach['all'] && (!$reach['yours'] || request()->query('list') !== 'yours')) {
            throw new HttpResponseException(redirect(Whose::home()));
        }
    }

    public function getHeader(): ?View
    {
        return Whose::both() ? view('livery::whose', ['all' => false, 'both' => true]) : null;
    }

    /** Pelican's tabs: one list has no need of them. */
    public function getTabs(): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $servers = $this->servers();
        $me = user();
        $bills = $servers->mapWithKeys(fn (Server $server) => [$server->id => Bill::of($server, $me)]);

        return [
            'rows' => $this->rows($servers, $bills),
            'notice' => $this->notice(),
            'bill' => Bill::first($bills),
            'closing' => $this->closing($servers, $bills),
        ];
    }

    /**
     * While QuackHost closes, over the list: until when the reader's servers run, and that a backup is to be downloaded, of each
     * that runs until then. One that ends sooner, or doesn't run, says when by itself. Once it has closed: how many of the
     * reader's ended with it, whose backups are all that is left.
     *
     * @param  Collection<int, Server>  $servers
     * @param  Collection<int, Bill>  $bills
     * @return ?array{day: LastDay, own: int, runs: array{0: string, 1: string}[], ended: int} each by its name, with where its backups are
     */
    private function closing(Collection $servers, Collection $bills): ?array
    {
        $day = $bills->map(fn (Bill $bill) => $bill->last)->first(fn (?LastDay $last) => $last?->closing()) ?? Bill::closes();
        if ($day === null) {
            return null;
        }
        $own = $servers->where('owner_id', user()?->id);
        $run = $own->filter(fn (Server $server) => !$server->isSuspended() && $bills[$server->id]->last?->closing());

        return ['day' => $day, 'own' => $own->count(), 'runs' => $run->map(fn (Server $server) => [$server->name, ListBackups::getUrl(panel: 'server', tenant: $server)])->values()->all(),
            'ended' => $own->filter(fn (Server $server) => Standing::of($server)?->closed)->count()];
    }

    /** What an invite has just let someone do: on whose server, in its email's words. @return array{server: string, owner: string, lets: string}|null */
    private function notice(): ?array
    {
        $entry = $this->joined === null ? null : Subuser::query()->where('server_id', $this->joined)->where('user_id', user()?->id)->with('server.user')->first();

        return $entry ? ['server' => $entry->server->name, 'owner' => People::name($entry->server->user), 'lets' => Invite::lets($entry->permissions ?? [])] : null;
    }

    /** @return Collection<int, Server> the reader's own first, by name, then those they are staff on */
    private function servers(): Collection
    {
        $me = user()?->id;

        return user()?->directAccessibleServers()
            ->with(['egg', 'node', 'allocation', 'transfer', 'user', 'subusers' => fn ($query) => $query->where('user_id', $me)])
            ->get()
            ->reject(fn (Server $server) => $server->owner_id !== $me && Standing::of($server)?->ended)
            ->sortBy([fn (Server $a, Server $b) => ($a->owner_id !== $me) <=> ($b->owner_id !== $me), fn (Server $a, Server $b) => strnatcasecmp($a->name, $b->name)])
            ->values() ?? collect();
    }

    /**
     * @param  Collection<int, Server>  $servers
     * @param  Collection<int, Bill>  $bills  by their server's id
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(Collection $servers, Collection $bills): Collection
    {
        $me = user()?->id;
        Server::preloadDaemonDetails($servers);
        $names = People::names($servers->where('owner_id', '!=', $me)->pluck('user'));

        return $servers->map(function (Server $server) use ($bills, $names) {
            $status = $server->retrieveStatus();
            $runs = $status === ContainerStatus::Running && !$server->isInConflictState();
            $players = Players::of($server);
            $memory = $runs ? ServerResourceType::Memory->getResourceAmount($server) : 0;
            $limit = (int) $server->memory * 1024 * 1024;
            [$word, $color] = Power::of($server, $status);
            $standing = Standing::of($server);
            $ended = (bool) $standing?->ended;
            $newer = $standing ? null : Newer::of($server, $status);

            return [
                'id' => $server->id,
                'name' => $server->name,
                'url' => Standing::home($server),
                'word' => $word,
                'color' => $color,
                'tags' => $bills[$server->id]->tags,
                'since' => $standing?->short ?? Power::since($server, $status),
                'also' => $standing?->also[1] ?? null,
                // One that is suspended or has ended changes with a day, not by itself: all there is to say of it is said.
                'standing' => $standing !== null,
                'owner' => $names[$server->owner_id] ?? null,
                'asking' => $standing ? 0 : $players['asking'],
                'newer' => $newer === null || $newer->stays ? null : $newer->short(yet: ' yet'),
                'needs' => Login::of($server, $status)?->to,
                'slow' => $runs && Ticks::slow($server),
                'almost' => $status !== ContainerStatus::Missing && !$server->isInConflictState() && Storage::room($server) === 'little',
                'address' => $ended ? null : Game::address($server),
                'port' => $ended ? null : Game::port($server),
                'game' => Game::name($server),
                // "Paper 1.21.1", or either alone where the other isn't known or is the game's own name.
                'software' => implode(' ', array_filter([Game::software($server) === Game::name($server) ? null : Game::software($server), Version::of($server)])),
                'runs' => $runs,
                // Who is on, and the memory in use, keep their room while it doesn't run: words as long as any, unseen.
                'on' => match (true) {
                    !$players['counted'] => null,
                    !$runs => '0 of 20 on',
                    $players['playing'] === null => "Can't tell who is on",
                    default => "{$players['playing']} of {$players['places']} on",
                },
                'names' => $runs ? Players::named($players['names']) : '',
                'memory' => [
                    'known' => $memory > 0,
                    'share' => $limit ? min(100, $memory / $limit * 100) : 0,
                    'words' => self::ofLimit($memory, $limit) . ' memory',
                    'most' => self::ofLimit(self::most($limit), $limit) . ' memory',
                ],
                'island' => self::island($server, $status, $players['playing']),
            ];
        });
    }

    /** The picture of a server in its state, with this many on; nothing where the build drew none. */
    private static function island(Server $server, ContainerStatus $status, ?int $playing): ?string
    {
        $name = match (true) {
            $server->node->isUnderMaintenance() => 'unseen',
            $server->transfer !== null => 'migrate',
            $server->status === ServerState::Installing => Held::of($server)?->picture ?? 'setup',
            $server->status === ServerState::RestoringBackup => 'restoring',
            $server->isSuspended() => Standing::of($server)?->ended ? 'ended' : 'suspended',
            $server->status !== null => 'crashed',
            $status === ContainerStatus::Missing => 'unseen',
            in_array($status, [ContainerStatus::Starting, ContainerStatus::Restarting], true) => 'arrive',
            // How many are on isn't known: lit, with the one goose who came home.
            $status === ContainerStatus::Running && $playing === null => 'arrive',
            $status === ContainerStatus::Running => $playing > 0 ? 'flock' . min($playing, self::FLOCK) : 'idle',
            Power::crashed($server, $status) !== null => 'crashed',
            default => 'stopped',
        };

        return is_file($file = public_path("art/$name.svg")) ? asset("art/$name.svg") . '?v=' . substr(md5_file($file), 0, 8) : null;
    }

    /** "2.5 of 4 GiB", or "512 MiB of 4 GiB" where the two are counted in different units. */
    private static function ofLimit(int $used, int $limit): string
    {
        $size = function (int $bytes): array {
            $step = $bytes >= 1024 ** 3 ? 3 : 2;
            $value = round($bytes / 1024 ** $step, $step === 3 ? 1 : 0);

            return [rtrim(rtrim(number_format($value, 1), '0'), '.'), $step === 3 ? 'GiB' : 'MiB'];
        };
        [$usedIs, $usedUnit] = $size($used);
        [$limitIs, $limitUnit] = $size($limit);

        return match (true) {
            $limit <= 0 => "$usedIs $usedUnit",
            $usedUnit === $limitUnit => "$usedIs of $limitIs $limitUnit",
            default => "$usedIs $usedUnit of $limitIs $limitUnit",
        };
    }

    /**
     * An amount in use that is as long in words as any a server of this size mostly has: "3.9 of 4 GiB", and "1,023 MiB of 2 GiB"
     * of a small one. Its row keeps the room of that, so it is as tall whatever is in use, and while nothing is.
     */
    private static function most(int $limit): int
    {
        return match (true) {
            $limit <= 0 => (int) (9.9 * 1024 ** 3),
            $limit <= 1024 ** 3 => $limit - 1024 ** 2,
            $limit < 4 * 1024 ** 3 => 1023 * 1024 ** 2,
            default => (int) ($limit - 0.1 * 1024 ** 3),
        };
    }

    /** Filament knows a resource's pages by class: this one answers to the name of the page it stands in for. */
    protected static function resolveResourcePageName(): string
    {
        return ListServers::getResourcePageName();
    }
}
