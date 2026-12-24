<?php

namespace QuackHost\Livery;

use App\Contracts\Plugins\HasTheme;
use App\Filament\Admin\Widgets\CanaryWidget;
use App\Filament\Admin\Widgets\HelpWidget;
use App\Filament\Admin\Widgets\NoNodesWidget;
use App\Filament\Admin\Widgets\SupportWidget;
use App\Filament\Admin\Widgets\UpdateWidget;
use App\Models\Mount;
use App\Models\Server;
use Composer\InstalledVersions;
use Filament\Actions\Action;
use Filament\Enums\UserMenuPosition;
use Filament\Facades\Filament;
use Filament\FontProviders\LocalFontProvider;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;
use QuackHost\Livery\Livewire\Navbar;
use QuackHost\Livery\Pages\AllServers;
use QuackHost\Livery\Pages\ApiKeys;
use QuackHost\Livery\Pages\ApiRequests;
use QuackHost\Livery\Pages\InvitePage;
use QuackHost\Livery\Pages\Login;
use QuackHost\Livery\Pages\Profile;
use QuackHost\Livery\Whose;
use QuackHost\Livery\Widgets\NeedsYou;

/**
 * Livery: QuackPlane's look on every Pelican panel. Carbon's Gray 100 theme with the mascot's orange, as design.md sets
 * them, drawn after plane/plane-app.astro in land. What Filament's settings cannot say is in resources/css/livery.css.
 *
 * livery forces this theme (FILAMENT_FORCE_THEME), so what register() sets on the panel holds for every page.
 */
class LiveryTheme implements HasTheme
{
    /** What every page has at its end for a tab to run once: the keys, "Saved" where it was pressed, and pages kept fresh and fetched ahead. */
    private const ONCE = ['keys', 'confirm', 'fresh', 'warm'];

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
            ->userMenu(true, position: UserMenuPosition::Topbar)
            // Another page takes this one's place without a new one being loaded, so what is on its way up to a server goes on
            // (sends.js), and it is fetched while its link is pointed at, so it is there when clicked. Pelican leaves its
            // console out, which would keep its connection open: ours ends with its page (console.js).
            ->spa(hasPrefetching: true)

            // What would land in the notifications list shows as a toast while it happens; the bell had nothing to add.
            ->databaseNotifications(false)
            // What nothing answered is said where it was pressed (unanswered.js), not in the corner, by a notice that asks
            // the same panel to draw it.
            ->errorNotifications(false)
            // The goose and the name, written into the page, so they are there from the first frame.
            ->brandLogo(fn () => new HtmlString(view('livery::brand')->render()))
            ->brandLogoHeight('2.25rem')
            // The goose in the browser's tab, where the build has laid it in (brand.blade.php).
            ->favicon(is_file(plugin_path('livery', 'resources', 'goose.svg')) ? '/livery/goose.svg' : null);

        if ($panel->hasLogin()) {
            $panel->login(Login::class);
        }

        if ($panel->hasProfile()) {
            $panel->profile(Profile::class, isSimple: false);
        }

        // The navbar along the top, in the drawing's place for it: this site and its screens at the near end, the ways
        // out at the far one (Livewire\Navbar). Nine screens fit on its line, so there is no list down the left. The
        // admin side has more pages than a line holds, in groups, so it keeps its list, with the goose and the name at
        // its top, and the ways out in the page's top right corner (Livewire\Corner, put there by a hook below).
        $strip = $panel->getId() !== 'admin';
        $panel
            ->topbar($strip)
            ->topNavigation($strip)
            ->navigation(!$strip)
            ->topbarLivewireComponent(Navbar::class)
            ->sidebarWidth('17.5rem')
            ->tenantMenu(false);

        // The account menu, the same in both: where orders and bills are, the account, which is the account provider's where
        // it has a page for it, the API keys, the admin side for whoever may open it, and logging out. Each says what it is
        // for, so no page has to explain the difference.
        $item = fn (string $name, string $does, string $key = '') => fn () => new HtmlString(view('livery::menu-item', ['name' => $name, 'does' => $does, 'key' => $key])->render());
        $panel->userMenuItems([
            'profile' => fn (Action $action) => $action->hidden(),
            'to_admin' => Action::make('to_admin')->hidden(),
            'to_serverList' => Action::make('to_serverList')->hidden(),
            'client_portal' => Action::make('client_portal')
                ->label($item('Client Portal', 'Orders, invoices and sizes', 'C'))
                ->url(fn () => Portal::url())
                ->sort(-5),
            'account' => Action::make('account')
                ->label(fn () => $item('Account', ProviderAccount::page() ? 'Email, password and passkeys' : 'Your name, password and activity')())
                ->url(fn () => ProviderAccount::page() ?? Filament::getPanel('app')->getProfileUrl())
                ->sort(-4),
            'api_keys' => Action::make('api_keys')
                ->label($item('API keys', 'For your own bots and scripts'))
                ->url(fn () => ApiKeys::getUrl(panel: 'app'))
                ->sort(-3),
            'admin' => Action::make('admin')
                ->label(fn () => ($panel->getId() === 'admin' ? $item('Servers', 'The list its customers have') : $item('Admin', 'Every server, node and person'))())
                ->url(fn () => Filament::getPanel($panel->getId() === 'admin' ? 'app' : 'admin')->getUrl())
                ->visible(fn () => (bool) user()?->canAccessPanel(Filament::getPanel('admin')))
                ->sort(-2),
            'logout' => fn (Action $action) => $action->label($item('Log out', '')),
        ]);

        // The account's sections are its screens, in the navbar while it is open. The list of servers has none. Everyone's
        // servers are a page of their own beside it, for whoever's role reaches them (Whose), and so are the reader's API keys,
        // what those can ask, and each invite.
        if ($panel->getId() === 'app') {
            $panel->navigationItems($this->account())->pages([AllServers::class, ApiKeys::class, ApiRequests::class, InvitePage::class]);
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
     * The sections of the account (Pelican's profile), while one of them is open. Each opens by the address Filament
     * gives it; the account's own page is its first.
     *
     * @return NavigationItem[]
     */
    private function account(): array
    {
        $onProfile = fn () => request()->routeIs('filament.app.auth.profile');
        $open = fn () => explode('::', (string) request()->query('tab', 'account'))[0];

        $items = [];
        foreach (Profile::SECTIONS as $key => $label) {
            if ($key === 'oauth' && !Profile::hasOtherAccounts()) {
                continue;
            }

            $items[] = NavigationItem::make($label)
                ->url(fn () => Filament::getPanel('app')->getProfileUrl() . ($key === 'account' ? '' : "?tab=$key::data::tab"))
                ->visible($onProfile)
                ->isActiveWhen(fn () => $open() === $key)
                ->sort(10 + count($items));
        }

        return $items;
    }

    /**
     * The admin side's list down the left is never folded, where Pelican lets it fold to pictures (its fold buttons are
     * hidden in livery.css). Folding, Filament kept the whole list hidden until Alpine started on each page,
     * and narrow until then. Set here, as the panel starts, because Pelican's admin panel sets it after the theme
     * registers.
     */
    public function boot(Panel $panel): void
    {
        $panel->sidebarCollapsibleOnDesktop(false)->sidebarFullyCollapsibleOnDesktop(false);

        // Home is the list of servers last chosen, for someone with two (Whose).
        if ($panel->getId() !== 'admin') {
            $panel->homeUrl(fn () => Whose::home());
        }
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

    /** Which scripts a page comes with, as what was built, Filament's and Livewire's own, and what is in its frame and at its end: another in a tab open since before they changed (fresh.blade.php). */
    private static function version(): string
    {
        $views = ['filament-panels::components.layout.base', ...array_map(fn (string $once) => "livery::$once", self::ONCE)];

        return substr(md5(app(Vite::class)->manifestHash() . InstalledVersions::getVersion('filament/filament') . InstalledVersions::getVersion('livewire/livewire') . implode(array_map(fn (string $view) => md5_file(view($view)->getPath()), $views))), 0, 12);
    }

    /**
     * The header along the top of the login page, and its picture; on the admin side, Fly home and the account in the
     * top right corner; on a server's screens, the server's head, over whatever the screen is; and at the foot of the
     * others, the list, an invite and an error's among them, which company they are from.
     */
    public function getThemeRenderHooks(): array
    {
        return [
            PanelsRenderHook::SIMPLE_LAYOUT_START => fn () => view('livery::bar')->render(),
            // An error page has its picture beside its words, and at its foot which company it is from (pelican/errors/layout).
            PanelsRenderHook::SIMPLE_LAYOUT_END => fn () => (view()->shared('liveryError') ? view('livery::foot') : view('livery::picture', ['name' => 'plane']))->render(),
            PanelsRenderHook::USER_MENU_BEFORE => fn () => view('livery::fly-home')->render(),
            // Pelican's uploads (file-uploader.js) with every page, not only with the upload manager: the script names its
            // parts as Alpine starts, so one first brought in by a change of page (the list of servers to a server) came
            // too late, and uploading and dropping files did nothing until a reload. Where the focus is (focus.js), what
            // keeps a number with what it counts (kept.js), what is said while an answer is waited for (meanwhile.js), what
            // the tab sends (sends.js), what comes by itself and moves nothing for it (comes.js), and what a row opens beside
            // its list (beside.js), are every page's too, and name parts of their own. What isn't answered is said on the login
            // page as well; with it comes what says that nothing answers a page at all any more (still.js).
            PanelsRenderHook::HEAD_END => fn () => '<meta name="livery" content="' . self::version() . '">' . view('livery::night')->render() . app(Vite::class)([
                'plugins/livery/resources/js/unanswered.js',
                ...(Filament::auth()->check() ? ['resources/js/file-uploader.js', 'plugins/livery/resources/js/focus.js', 'plugins/livery/resources/js/kept.js', 'plugins/livery/resources/js/meanwhile.js', 'plugins/livery/resources/js/sends.js', 'plugins/livery/resources/js/comes.js', 'plugins/livery/resources/js/beside.js'] : []),
            ])->toHtml(),
            PanelsRenderHook::BODY_END => fn () => implode(array_map(fn (string $once) => view("livery::$once")->render(), array_diff(self::ONCE, app()->isLocal() ? ['warm'] : [])))
                // Pelican keeps what sends files up on a server's screens alone. On the list of servers too, a way to another
                // server doesn't end what is on its way to this one (resources/js/uploads.js).
                . (Filament::auth()->check() && Filament::getCurrentPanel()?->getId() === 'app' ? Blade::render('@persist("file-upload-manager") @livewire(\App\Livewire\FileUploadManager::class) @endpersist') : ''),
            PanelsRenderHook::CONTENT_BEFORE => fn () => Filament::auth()->check() && Filament::getCurrentPanel()?->getId() === 'admin' ? Livewire::mount('livery-corner') : '',
            PanelsRenderHook::CONTENT_START => fn () => Filament::getCurrentPanel()?->getId() === 'server' && ($server = Filament::getTenant())
                ? Livewire::mount('livery-server-head', ['server' => $server])
                : '',
            PanelsRenderHook::CONTENT_AFTER => fn () => Filament::getCurrentPanel()?->getId() === 'app' ? view('livery::foot')->render() : '',
        ];
    }
}
