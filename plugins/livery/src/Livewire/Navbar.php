<?php

namespace QuackHost\Livery\Livewire;

use App\Filament\Server\Pages\Settings;
use App\Filament\Server\Resources\Backups\BackupResource;
use App\Filament\Server\Resources\Backups\Pages\ListBackups;
use App\Filament\Server\Resources\Files\FileResource;
use App\Filament\Server\Resources\Files\Pages\ListFiles;
use App\Models\Server;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Facades\Filament;
use Filament\Livewire\Concerns\HasUserMenu;
use Filament\Navigation\NavigationItem;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use QuackHost\Livery\Fix;
use QuackHost\Livery\Login;
use QuackHost\Livery\Newer;
use QuackHost\Livery\NewServer;
use QuackHost\Livery\Pages\ServerSettings;
use QuackHost\Livery\Standing;

/**
 * QuackPlane's navbar, in the place of Filament's bar along the top: quack.host's strip, at its sizes and inside its
 * 1584px, as the drawing has it (drawings/plane, components/navbar.astro in design). Its near end is this site, the
 * goose and "QuackPlane", which lead to the list of servers, then the screens of the server being looked at, where
 * quack.host has its pages. Its far end is the ways out: Fly home, then the account.
 *
 * A server has nine screens, as many as there are keys for them, one short word each, so they fit on one line from
 * 1056px; below that they are in a menu under the strip. Each is shown only to whoever may use it, which the pages
 * themselves say. A page anyone may open, such as an invite's (InvitePage), has the ways out alone, and Log in where the
 * account is. What is set once, the software, the ports, the databases, shares Settings, and who did what is on
 * Staff, so Pelican's pages for those have no place of their own here (LEFT_OUT). A suspended server keeps four of them,
 * and so does one that has ended (Standing); one being set up keeps the console and Settings.
 */
class Navbar extends Component implements HasActions, HasSchemas
{
    use HasUserMenu;
    use InteractsWithActions;
    use InteractsWithSchemas;
    use ShowsSupportPin;

    /** A server's screens, by the last part of their address, in the order of the strip. */
    private const SCREENS = ['console', 'files', 'plugins', 'mods', 'worlds', 'backups', 'schedules', 'players', 'staff', 'settings'];

    /** A screen reached from another, which the strip marks as current while it is open, and the menu's button names. */
    private const UNDER = ['modpack' => ['plugins', 'mods'], 'migrate' => ['worlds']];

    /** Pelican's pages that are part of another screen here, and the ones QuackPlane leaves out. */
    private const LEFT_OUT = ['startup', 'ports', 'databases', 'activities', 'webhooks', 'mounts'];

    /** Those whose page counts what waits for the reader there, as its badge, in words: "1 update", "2 asking to join". */
    private const NOTED = ['plugins', 'mods', 'players'];

    private ?Collection $screens = null;

    /** Where the reader is, kept from the page's own address: the requests the strip makes after have another. */
    #[Locked]
    public string $here = '';

    public function mount(): void
    {
        $this->here = self::screenOf(request()->url());
    }

    /**
     * A server renamed on Settings dispatches the first, as a saved account does, so the new name shows here at once; and
     * what puts right what was in the way of a start the other, as the menu says so until then.
     */
    #[On('refresh-topbar')]
    #[On('livery-mends')]
    public function refresh(): void {}

    public function render(): View
    {
        return view('livery::navbar', [
            'server' => Filament::getTenant(),
            'screens' => $this->screens(),
            'name' => isset(self::UNDER[$this->here]) ? ucfirst($this->here) : ($this->screens()->firstWhere('current', true)['label'] ?? ''),
        ]);
    }

    /** How many of a server's screens the number keys open, for the account menu's line on keys. */
    #[Unexposed]
    public function keys(): int
    {
        return Filament::getCurrentPanel()?->getId() === 'server' ? min(9, $this->screens()->count()) : 0;
    }

    /** @return Collection<int, array{label: string, url: string, current: bool}> */
    private function screens(): Collection
    {
        return $this->screens ??= $this->gather();
    }

    /** @return Collection<int, array{label: string, url: string, current: bool}> */
    private function gather(): Collection
    {
        if (!Filament::auth()->check()) {
            return collect();
        }
        $panel = Filament::getCurrentPanel()?->getId();
        $items = collect(Filament::getNavigation())->flatMap(fn ($group) => $group->getItems());

        // The list of servers has no screens to list. The account's sections are its own.
        if ($panel !== 'server') {
            return $items->map(fn (NavigationItem $item) => [
                'label' => $item->getLabel(),
                'url' => $item->getUrl(),
                'current' => $item->isActive(),
            ])->values();
        }

        $current = self::UNDER[$this->here] ?? [$this->here];
        $server = Filament::getTenant();
        $standing = Standing::of($server) !== null;
        $waits = $server instanceof Server ? self::waits($server) : [];

        // Pelican takes these two away from a server it holds, for whatever reason: a page in their place may stay open.
        if ($server instanceof Server && $server->isInConflictState()) {
            foreach ([ListFiles::class => FileResource::class, ListBackups::class => BackupResource::class] as $page => $resource) {
                if (!$resource::canAccess() && Standing::way($page)) {
                    $items = $items->concat($resource::getNavigationItems());
                }
            }
            if (ServerSettings::canAccess()) {
                $items = $items->concat(Settings::getNavigationItems());
            }
        }

        return $items
            ->map(fn (NavigationItem $item) => ['screen' => self::screenOf((string) $item->getUrl()), 'item' => $item])
            ->reject(fn (array $item) => $item['screen'] === '' || in_array($item['screen'], self::LEFT_OUT, true) || ($standing && !in_array($item['screen'], Standing::SCREENS, true)))
            ->map(fn (array $item) => ['screen' => $item['screen'], 'label' => $item['item']->getLabel(), 'url' => $item['item']->getUrl(),
                'note' => $waits[$item['screen']] ?? (in_array($item['screen'], self::NOTED, true) ? (string) $item['item']->getBadge() : '')])
            // Filament asks Pelican's own page who may open it, which lets everyone into Settings; ours has the say.
            ->reject(fn (array $item) => $item['screen'] === 'settings' && !ServerSettings::canAccess())
            // A page some other plugin adds stands after ours, rather than nowhere.
            ->sortBy(fn (array $item) => ($at = array_search($item['screen'], self::SCREENS, true)) === false ? count(self::SCREENS) : $at)
            ->map(fn (array $item) => ['label' => $item['label'], 'url' => $item['url'], 'note' => $item['note'], 'current' => in_array($item['screen'], $current, true)])
            ->values();
    }

    /**
     * What a server's next start waits for, beside the screen where that is given or put right: a login on Console, the
     * software of a new one on Settings, and what else there is to do on a server that is down (Fix). And on Console, where no
     * login is waited for, a newer version of its game than it has (Newer), unless it is to stay on the one it runs.
     *
     * @return array<string, string> by the last part of the screen's address
     */
    private static function waits(Server $server): array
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

    /** "files" of /server/fa18324b/files/edit/server.properties; nothing of an address that is no server's. */
    private static function screenOf(string $url): string
    {
        return preg_match('~^/server/[^/]+/([^/]+)~', (string) parse_url($url, PHP_URL_PATH), $found) ? $found[1] : '';
    }
}
