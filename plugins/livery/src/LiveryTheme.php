<?php

namespace QuackHost\Livery;

use App\Contracts\Plugins\HasTheme;
use App\Filament\Admin\Widgets\CanaryWidget;
use App\Filament\Admin\Widgets\HelpWidget;
use App\Filament\Admin\Widgets\NoNodesWidget;
use App\Filament\Admin\Widgets\SupportWidget;
use App\Filament\Admin\Widgets\UpdateWidget;
use App\Extensions\OAuth\OAuthService;
use App\Models\Mount;
use App\Models\Server;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\FontProviders\LocalFontProvider;
use Filament\Navigation\NavigationItem;
use Filament\Enums\UserMenuPosition;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Illuminate\Foundation\Vite;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;
use QuackHost\Livery\Pages\Login;
use QuackHost\Livery\Pages\Profile;
use QuackHost\Livery\Pages\ServerList;
use QuackHost\Livery\Widgets\NeedsYou;

/**
 * Livery: QuackPlane's look on every Pelican panel. Carbon's Gray 100 theme with the mascot's orange, as design.md sets
 * them, drawn after plane/plane-app.astro in land. What Filament's settings cannot say is in resources/css/livery.css.
 *
 * livery forces this theme (FILAMENT_FORCE_THEME), so what register() sets on the panel holds for every page.
 */
class LiveryTheme implements HasTheme
{
    public function getId(): string
    {
        return 'livery';
    }

    public function register(Panel $panel): void
    {
        $panel
            // IBM Plex is bundled into the theme's stylesheet; without these, Filament fetches Inter from Bunny Fonts.
            ->font('IBM Plex Sans', provider: LocalFontProvider::class)
            ->monoFont('IBM Plex Mono', provider: LocalFontProvider::class)
            // Gray 100 is a dark theme, and QuackPlane has no other.
            ->darkMode(true, isForced: true)
            ->sidebarWidth('17.5rem')
            // One list down the left, as in the drawing: the goose and the name at its top, the pages under them. No
            // bar along the top, and no navigation along it either, whatever a person once chose in Pelican's
            // customization, which QuackPlane leaves out. The way home and the account stand in the page's top right
            // corner, where quack.host has its Log in button (Livewire\Corner, put there by a hook below).
            ->topbar(false)
            ->topNavigation(false)
            ->userMenu(true, position: UserMenuPosition::Topbar)
            // Pelican's single-page mode, kept as it has it (off on the console, whose socket a page swap would
            // break), and a page is fetched while its link is pointed at, so it is there when clicked.
            ->spa(fn () => !request()->routeIs('filament.server.pages.console'), hasPrefetching: true)

            // What would land in the notifications list shows as a toast while it happens; the bell had nothing to add.
            ->databaseNotifications(false)
            // The goose and the name, written into the page, so they are there from the first frame.
            ->brandLogo(fn () => new HtmlString(view('livery::brand')->render()))
            ->brandLogoHeight('2.25rem')
            // The goose in the browser's tab, where the build has laid it in (brand.blade.php).
            ->favicon(is_file(plugin_path('livery', 'resources', 'goose.svg')) ? '/livery/goose.svg' : null);

        if ($panel->hasLogin()) {
            $panel->login(Login::class);
        }

        // The profile is a page in the list down the left. The account menu is quack.host's: the Client Portal, where
        // servers are ordered and paid for, and logging out. And QuackPlane's source, which the AGPL offers to everyone
        // who uses it, with no key of its own: the keys are the family's.
        if ($panel->hasProfile()) {
            $panel->profile(Profile::class, isSimple: false);
        }

        $panel->userMenuItems([
            'profile' => fn (Action $action) => $action->hidden(),
            'client_portal' => Action::make('client_portal')
                ->label(fn () => new HtmlString(view('livery::menu-item', ['name' => 'Client Portal', 'does' => 'Orders and invoices', 'key' => 'C'])->render()))
                ->url('https://client.quack.host')
                ->sort(-1),
            'source' => Action::make('source')
                ->label(fn () => new HtmlString(view('livery::menu-item', ['name' => 'Source code', 'does' => "QuackPlane's, free under the AGPL", 'key' => null])->render()))
                ->url(fn () => config('livery.source_url')),
            'logout' => fn (Action $action) => $action
                ->label(fn () => new HtmlString(view('livery::menu-item', ['name' => 'Log out', 'does' => 'From QuackPlane, in this browser', 'key' => 'X'])->render())),
        ]);

        // The list of servers, where a customer lands, is navigated like every other panel: from the list down the
        // left, which Pelican leaves off here. Admin moves there from the account menu.
        if ($panel->getId() === 'app') {
            $panel
                ->navigation(true)
                ->navigationItems([
                    ...$this->serverLists(),
                    ...$this->account($panel),
                    NavigationItem::make('Admin')
                        ->url(fn () => Filament::getPanel('admin')->getUrl())
                        ->visible(fn () => (bool) user()?->canAccessPanel(Filament::getPanel('admin')))
                        ->sort(20),
                ])
                ->userMenuItems(['to_admin' => Action::make('to_admin')->hidden()]);
        }

        // A server's pages list under the way back to the list of servers. Which server they belong to is the head of
        // the page, whose name moves between servers; the list keeps to pages.
        if ($panel->getId() === 'server') {
            $panel->tenantMenu(false);
        }

        // The admin dashboard is what needs an admin (NeedsYou): failing health checks, silent nodes, failed installs,
        // or no nodes at all. It takes the place of Pelican's version box (Health's Panel Version says it) and its
        // first-node prompt (a row of its own here), and leaves out its appeal for donations, its pointers to help
        // and, on a development build, its invitation to report issues on GitHub. A panel update's progress, shown
        // only while one runs, stays. Filament has no setting to take a widget out, so it is done here.
        if ($panel->getId() === 'admin') {
            $without = [SupportWidget::class, HelpWidget::class, CanaryWidget::class, UpdateWidget::class, NoNodesWidget::class];
            (fn () => $this->widgets = array_values(array_filter($this->widgets, fn ($widget) => !in_array($widget, $without, true))))->call($panel);
            $panel->widgets([NeedsYou::class]);
        }
    }

    /** Whether an admin offers the server a mount it may attach: as Pelican's Mounts page asks. */
    public static function offersMounts(Server $server): bool
    {
        return Mount::query()
            ->where('user_mountable', true)
            ->where(fn ($query) => $query->whereDoesntHave('nodes')->orWhereHas('nodes', fn ($q) => $q->where('nodes.id', $server->node_id)))
            ->where(fn ($query) => $query->whereDoesntHave('eggs')->orWhereHas('eggs', fn ($q) => $q->where('eggs.id', $server->egg_id)))
            ->exists();
    }

    /**
     * The lists of servers, each a row of its own in the list down the left, with how many it holds, where the page
     * had them as tabs: someone's own servers and those shared with them (for an admin, everyone else's, and all of
     * them). Someone with no shared servers has the one list, "Servers". Each opens Pelican's tab by its address.
     *
     * @return NavigationItem[]
     */
    private function serverLists(): array
    {
        $url = fn (?string $tab = null) => Filament::getPanel('app')->getUrl() . ($tab ? "?tab=$tab" : '');
        $onList = fn () => request()->routeIs('filament.app.resources.*');
        $open = fn () => request()->query('tab') ?? ServerList::defaultTab();
        $servers = fn () => user()?->accessibleServers();
        $shared = fn () => (bool) $servers()?->whereNot('owner_id', user()?->id)->exists();
        $count = fn (string $tab) => (string) match ($tab) {
            'my' => $servers()?->where('owner_id', user()?->id)->count(),
            'other' => $servers()?->whereNot('owner_id', user()?->id)->count(),
            default => $servers()?->count(),
        };

        return [
            NavigationItem::make('Servers')
                ->url(fn () => $url())
                ->isActiveWhen($onList)
                ->visible(fn () => !$shared())
                ->sort(1),
            NavigationItem::make('Your servers')
                ->url(fn () => $url('my'))
                ->isActiveWhen(fn () => $onList() && $open() === 'my')
                ->badge(fn () => $count('my'))
                ->visible($shared)
                ->sort(1),
            NavigationItem::make('Shared with you')
                ->label(fn () => user()?->isRootAdmin() ? "Others' servers" : 'Shared with you')
                ->url(fn () => $url('other'))
                ->isActiveWhen(fn () => $onList() && $open() === 'other')
                ->badge(fn () => $count('other'))
                ->visible($shared)
                ->sort(2),
            NavigationItem::make('All servers')
                ->url(fn () => $url('all'))
                ->isActiveWhen(fn () => $onList() && $open() === 'all')
                ->badge(fn () => $count('all'))
                ->visible(fn () => $shared() && user()?->isRootAdmin())
                ->sort(3),
        ];
    }

    /**
     * The account (Pelican's profile) and its sections, each a row of its own in the list down the left, always there.
     * Each opens its section by the address Filament gives it; the account's own page is its first.
     *
     * @return NavigationItem[]
     */
    private function account(Panel $panel): array
    {
        $onProfile = fn () => request()->routeIs('filament.app.auth.profile');
        $open = fn () => explode('::', (string) request()->query('tab', 'account'))[0];

        // The sections Pelican shows only sometimes, decided as the request is made, by the test its page uses.
        $shown = [
            'oauth' => count(app(OAuthService::class)->getEnabled()) > 0,
            '2fa' => $panel->hasMultiFactorAuthentication(),
            'passkeys' => request()->isSecure(),
        ];

        $items = [];
        foreach (Profile::SECTIONS as $key => $label) {
            if (!($shown[$key] ?? true)) {
                continue;
            }

            $items[] = NavigationItem::make($label)
                ->url(fn () => Filament::getPanel('app')->getProfileUrl() . ($key === 'account' ? '' : "?tab=$key::data::tab"))
                ->isActiveWhen(fn () => $onProfile() && $open() === $key)
                ->sort(10 + count($items));
        }

        return $items;
    }

    /**
     * The list down the left is never folded, on the admin pages either, where Pelican lets it fold to pictures (its fold
     * buttons are hidden in livery.css). Folding, Filament kept the whole list hidden until Alpine started on each page,
     * and narrow until then. Set here, as the panel starts, because Pelican's admin panel sets it after the theme
     * registers.
     */
    public function boot(Panel $panel): void
    {
        $panel->sidebarCollapsibleOnDesktop(false)->sidebarFullyCollapsibleOnDesktop(false);
    }

    /**
     * Carbon's families, laid on Filament's shade numbers so the shade Filament uses for text on a dark page (400) is
     * Carbon's color for that role on Gray 100, and the page (gray 950) and its panels (gray 900) are Background and
     * Layer.
     */
    public function getThemeColors(): array
    {
        return [
            'gray' => [
                50 => '#ffffff', 100 => '#f4f4f4', 200 => '#e0e0e0', 300 => '#c6c6c6', 400 => '#a8a8a8', 500 => '#8d8d8d',
                600 => '#6f6f6f', 700 => '#525252', 800 => '#393939', 900 => '#262626', 950 => '#161616',
            ],
            // The mascot's orange: brand at 500, pointed at 600, pressed 700.
            'primary' => [
                50 => '#fff5e9', 100 => '#ffe5c4', 200 => '#ffcf8f', 300 => '#ffbb5c', 400 => '#ffab3b', 500 => '#ff9c20',
                600 => '#ff8d00', 700 => '#cc6600', 800 => '#994d00', 900 => '#663300', 950 => '#3d1f00',
            ],
            'danger' => [
                50 => '#fff1f1', 100 => '#ffd7d9', 200 => '#ffb3b8', 300 => '#ff8389', 400 => '#fa4d56', 500 => '#da1e28',
                600 => '#a2191f', 700 => '#750e13', 800 => '#520408', 900 => '#2d0709', 950 => '#1a0405',
            ],
            'success' => [
                50 => '#f2fff5', 100 => '#defbe6', 200 => '#a7f0ba', 300 => '#6fdc8c', 400 => '#42be65', 500 => '#24a148',
                600 => '#198038', 700 => '#0e6027', 800 => '#044317', 900 => '#022d0d', 950 => '#071908',
            ],
            'warning' => [
                50 => '#fefbec', 100 => '#fcf4d6', 200 => '#fde89f', 300 => '#fddc69', 400 => '#f1c21b', 500 => '#d2a106',
                600 => '#b28600', 700 => '#8e6a00', 800 => '#684e00', 900 => '#483700', 950 => '#302400',
            ],
            'info' => [
                50 => '#edf5ff', 100 => '#d0e2ff', 200 => '#a6c8ff', 300 => '#78a9ff', 400 => '#4589ff', 500 => '#0f62fe',
                600 => '#0043ce', 700 => '#002d9c', 800 => '#001d6c', 900 => '#001141', 950 => '#000a29',
            ],
        ];
    }

    public function getThemeFont(): ?string
    {
        return null;
    }

    public function getThemeViteEntry(): string
    {
        return 'plugins/livery/resources/css/livery.css';
    }

    /**
     * The header along the top of the login page, and its picture; once logged in, Fly home and the account in the top
     * right corner, as on every site in the family; and on a server's pages, the server's head.
     */
    public function getThemeRenderHooks(): array
    {
        return [
            PanelsRenderHook::SIMPLE_LAYOUT_START => fn () => view('livery::bar')->render(),
            PanelsRenderHook::SIMPLE_LAYOUT_END => fn () => view('livery::picture', ['name' => 'plane'])->render(),
            PanelsRenderHook::USER_MENU_BEFORE => fn () => view('livery::fly-home')->render(),
            PanelsRenderHook::SIDEBAR_LOGO_AFTER => fn () => Filament::getCurrentPanel()?->getId() === 'server' && ($server = Filament::getTenant())
                ? view('livery::server-crumb', ['server' => $server])->render()
                : '',
            // Mounts, an admin's shared folders, is a page in a server's list only while one is offered to the server.
            PanelsRenderHook::SIDEBAR_NAV_START => fn () => Filament::getCurrentPanel()?->getId() === 'server' && ($server = Filament::getTenant()) && !self::offersMounts($server)
                ? '<style>.fi-sidebar-item:has(> a[href$="/mounts"]) { display: none; }</style>'
                : '',
            // Pelican's uploads (file-uploader.js) with every page, not only with the upload manager: the script names its
            // parts as Alpine starts, so one first brought in by a change of page (the list of servers to a server) came
            // too late, and uploading and dropping files did nothing until a reload.
            PanelsRenderHook::HEAD_END => fn () => Filament::auth()->check() ? app(Vite::class)(['resources/js/file-uploader.js'])->toHtml() : '',
            PanelsRenderHook::BODY_END => fn () => view('livery::keys')->render() . view('livery::confirm')->render() . view('livery::fresh')->render() . (app()->isLocal() ? '' : view('livery::warm')->render()),
            PanelsRenderHook::CONTENT_BEFORE => fn () => Filament::auth()->check() ? Livewire::mount('livery-corner') : '',
            PanelsRenderHook::PAGE_HEADER_HEADING_AFTER => fn () => Filament::getCurrentPanel()?->getId() === 'server' && ($server = Filament::getTenant())
                ? view('livery::server-head', ['server' => $server])->render()
                : '',
        ];
    }
}
