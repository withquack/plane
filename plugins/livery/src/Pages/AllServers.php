<?php

namespace QuackHost\Livery\Pages;

use App\Enums\ContainerStatus;
use App\Filament\Server\Pages\Console;
use App\Models\Server;
use Filament\Pages\Page;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use QuackHost\Livery\Bill;
use QuackHost\Livery\Game;
use QuackHost\Livery\People;
use QuackHost\Livery\Power;
use QuackHost\Livery\Standing;
use QuackHost\Livery\Version;
use QuackHost\Livery\Whose;

/**
 * Every server the reader's role reaches, for an administrator, as the drawing has it (drawings/plane, all.astro in
 * design): the other half of the list's switch (Whose). A row opens the server's console, where the way there was the
 * account menu, the admin side, its Servers and a row's View Console.
 *
 * A machine holds some 45 servers, so this is a list to find one in, not the page of islands the reader's own are: a
 * line each, by name, with what is known without asking every server in turn. Who is on is left out, as each game has
 * to be asked for that by itself. The field over it finds a server by what whoever writes to us gives: its name, the
 * address they join at, or its owner's name or email address. Every row is in the page, so it finds as it is typed in;
 * with a few hundred servers it would be the panel that looks.
 *
 * How the servers are is asked of each machine once, for all of its own, and the version each plays is the one it was
 * last seen on (Version::kept). A machine that doesn't answer is not waited for: the page is drawn without its servers'
 * states, which come a moment later, or say that they can't be told.
 */
class AllServers extends Page
{
    /** How long a machine that has answered is counted on to answer at once, in seconds. */
    private const ANSWERS = 600;

    protected string $view = 'livery::all-servers';

    protected static ?string $slug = 'all';

    protected static ?string $title = 'All servers';

    protected static bool $shouldRegisterNavigation = false;

    /** How many there are, for the words beside the field. */
    #[Locked]
    public int $total = 0;

    /** Whether the page is there already, so what takes a while may be waited for. */
    private bool $drawn = false;

    public static function canAccess(): bool
    {
        return Whose::reach()['all'];
    }

    public function hydrate(): void
    {
        $this->drawn = true;
    }

    /** The page is there: drawn again, its states are asked for. */
    public function ask(): void {}

    public function getHeader(): ?View
    {
        return view('livery::whose', ['all' => true, 'both' => Whose::both()]);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $servers = user()->accessibleServers()
            ->with(['egg', 'node', 'allocation', 'transfer', 'user'])
            ->get()
            ->sort(fn (Server $a, Server $b) => strnatcasecmp($a->name, $b->name))
            ->values();
        $this->total = $servers->count();
        $names = People::names($servers->pluck('user'));
        [$states, $waits] = $this->states($servers);

        return [
            'waits' => $waits,
            'rows' => $servers->map(function (Server $server) use ($names, $states) {
                $status = $states[$server->id];
                // What the panel itself knows, as a server being set up, needs no machine's word.
                $known = $status !== null || $server->isInConflictState();
                [$word, $color] = $known ? Power::of($server, $status ?? ContainerStatus::Missing) : ['', ''];
                $game = Game::name($server);
                $software = Game::software($server);
                $runs = implode(' ', array_filter([$software === $game ? null : $software, Version::kept($server)]));
                $standing = Standing::of($server);
                // Whoever's it is: what becomes of it, and not why. That QuackHost closes would be on every row.
                $bill = Bill::of($server, null);
                $port = Game::port($server);
                $address = Game::address($server);
                $owner = $names[$server->owner_id] ?? '';

                return [
                    'id' => $server->id,
                    'name' => $server->name,
                    'url' => Console::getUrl(panel: 'server', tenant: $server),
                    'word' => $word,
                    'color' => $color,
                    'tags' => $bill->last?->closing() ? [] : $bill->tags,
                    'owner' => $owner,
                    'address' => $address === null || $standing?->ended ? '' : $address . ($port === null ? '' : ":$port"),
                    'runs' => $runs === '' ? $game : "$game, $runs",
                    // Its tag says that one has ended, and the column has room for one thing more.
                    'since' => $standing?->ended ? "Kept until $standing->until" : ($standing->short ?? $standing->line ?? ($status === null ? null : Power::since($server, $status))),
                    'find' => mb_strtolower(implode(' ', array_filter([$server->name, $owner, $server->user?->username, $server->user?->email, $address, $server->allocation?->ip_alias, $server->allocation?->address]))),
                ];
            }),
        ];
    }

    /**
     * How each server is, by its machine's word, and whether any is still to be asked for: on the first draw, only a
     * machine that has answered lately is.
     *
     * @param  Collection<int, Server>  $servers
     * @return array{0: array<int, ?ContainerStatus>, 1: bool}
     */
    private function states(Collection $servers): array
    {
        $states = [];
        $waits = false;

        foreach ($servers->groupBy('node_id') as $there) {
            $node = $there->first()->node;
            $answers = "livery.answers.$node->id";

            if (!$this->drawn && !$node->isUnderMaintenance() && !$node->isUnreachable() && !cache()->has($answers)) {
                $waits = true;
                foreach ($there as $server) {
                    $states[$server->id] = null;
                }

                continue;
            }

            Server::preloadNodeDaemonDetails($node, $there->pluck('uuid')->all());
            foreach ($there as $server) {
                $states[$server->id] = $server->retrieveStatus();
            }
            $node->isUnreachable() ? cache()->forget($answers) : cache()->put($answers, true, self::ANSWERS);
        }

        return [$states, $waits];
    }
}
