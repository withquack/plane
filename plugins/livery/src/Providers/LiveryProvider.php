<?php

namespace QuackHost\Livery\Providers;

use App\Enums\BackupStatus;
use App\Extensions\Avatar\AvatarService;
use App\Extensions\Features\FeatureService;
use App\Filament\Admin\Pages\ListLogs as AdminListLogs;
use App\Filament\Admin\Resources\Eggs\Pages\ListEggs as AdminListEggs;
use App\Filament\Admin\Resources\Nodes\Pages\ListNodes as AdminListNodes;
use App\Filament\Admin\Resources\Plugins\Pages\ListPlugins as AdminListPlugins;
use App\Filament\Admin\Resources\Servers\Pages\CreateServer;
use App\Filament\Admin\Resources\Servers\Pages\ListServers as AdminListServers;
use App\Filament\App\Resources\Servers\Pages\ListServers;
use App\Filament\Server\Pages\Console;
use App\Filament\Server\Pages\Settings;
use App\Filament\Server\Resources\Allocations\AllocationResource;
use App\Filament\Server\Resources\Backups\BackupResource;
use App\Filament\Server\Resources\Backups\Pages\ListBackups;
use App\Filament\Server\Resources\Files\Pages\DownloadFiles;
use App\Filament\Server\Resources\Files\Pages\EditFiles;
use App\Filament\Server\Resources\Files\Pages\ListFiles;
use App\Filament\Server\Resources\Schedules\Pages\ListSchedules;
use App\Filament\Server\Resources\Subusers\Pages\ListSubusers;
use App\Filament\Server\Resources\Subusers\SubuserResource;
use App\Filament\Server\Resources\Webhooks\WebhookResource;
use App\Http\Middleware\Activity\AccountSubject;
use App\Http\Middleware\Api\AuthenticateIPAccess;
use App\Listeners\Server\ServerInstalledListener;
use App\Models\Backup;
use App\Models\Server;
use App\Models\User;
use App\Services\Schedules\ProcessScheduleService;
use DateTimeZone;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse;
use Filament\Facades\Filament;
use Filament\Notifications\Livewire\Notifications;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\VerticalAlignment;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use GuzzleHttp\TransportSharing;
use GuzzleHttp\Utils;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Console\Scheduling\Schedule as Scheduling;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use Illuminate\Support\ServiceProvider;
use IntlTimeZone;
use Livewire\Livewire;
use QuackHost\Livery\Admin;
use QuackHost\Livery\Features;
use QuackHost\Livery\HostCookies;
use QuackHost\Livery\Icon;
use QuackHost\Livery\InstallNotice;
use QuackHost\Livery\Invite;
use QuackHost\Livery\Kept;
use QuackHost\Livery\KeyAccount;
use QuackHost\Livery\KeyAddress;
use QuackHost\Livery\Keys;
use QuackHost\Livery\Language;
use QuackHost\Livery\LiveryAvatar;
use QuackHost\Livery\Livewire\Behind;
use QuackHost\Livery\Livewire\Corner;
use QuackHost\Livery\Livewire\KeepsUp;
use QuackHost\Livery\Livewire\Mending;
use QuackHost\Livery\Livewire\Navbar;
use QuackHost\Livery\Livewire\Recovered;
use QuackHost\Livery\Livewire\ServerHead;
use QuackHost\Livery\LockedBackups;
use QuackHost\Livery\Login;
use QuackHost\Livery\Pages\AdminEggs;
use QuackHost\Livery\Pages\AdminLogs;
use QuackHost\Livery\Pages\AdminNodes;
use QuackHost\Livery\Pages\AdminPlugins;
use QuackHost\Livery\Pages\AdminServers;
use QuackHost\Livery\Pages\ServerBackups;
use QuackHost\Livery\Pages\ServerConsolePage;
use QuackHost\Livery\Pages\ServerCreate;
use QuackHost\Livery\Pages\ServerFileDownload;
use QuackHost\Livery\Pages\ServerFileEditor;
use QuackHost\Livery\Pages\ServerFiles;
use QuackHost\Livery\Pages\ServerList;
use QuackHost\Livery\Pages\ServerSchedules;
use QuackHost\Livery\Pages\ServerSettings;
use QuackHost\Livery\Pages\ServerStaff;
use QuackHost\Livery\Schedules;
use QuackHost\Livery\ScheduleRuns;
use QuackHost\Livery\ServerProfile;
use QuackHost\Livery\SetUpAgain;
use QuackHost\Livery\ProviderAccount;
use QuackHost\Livery\SingleLogout;
use QuackHost\Livery\StaleCallback;
use QuackHost\Livery\Standing;
use QuackHost\Livery\TakenOver;
use QuackHost\Livery\UnknownProvider;
use QuackHost\Livery\Whose;
use QuackHost\Livery\Words;

class LiveryProvider extends ServiceProvider
{
    /** Pelican's pages that are now a part of another screen, by the name of their route, and where that part is. */
    private const MOVED = [
        'filament.server.pages.startup' => 'settings#software',
        'filament.server.resources.ports.index' => 'settings#ports',
        'filament.server.resources.databases.index' => 'settings#databases',
        'filament.server.resources.activities.index' => 'staff#activity',
        'filament.server.resources.schedules.create' => 'schedules',
        'filament.server.resources.schedules.view' => 'schedules',
        'filament.server.resources.schedules.edit' => 'schedules',
    ];

    /**
     * Pelican's pages that livery changes, in their place. A page's route names Pelican's class, and Laravel's container
     * builds it, so the container hands over livery's; the requests the page makes after name livery's class, which
     * Livewire is told of.
     */
    public function register(): void
    {
        // The panel's calls to Wings, and any other it makes, keep their connection open from one to the next, and
        // from one request to the next in the same PHP worker: only the first pays for a new HTTPS connection, about
        // 17 ms to a node in the same city. Guzzle asks this for its handler wherever none is given, as Pelican's
        // calls don't give one.
        Utils::setDefaultHandlerFactory(fn (array $options, callable $builtIn): callable => array_key_exists('transport_sharing', $options)
            ? $builtIn()
            : Utils::chooseHandler($options + ['transport_sharing' => TransportSharing::PERSISTENT_PREFER]));

        $this->app->bind(ListServers::class, ServerList::class);
        $this->app->bind(Settings::class, ServerSettings::class);
        $this->app->bind(ListFiles::class, ServerFiles::class);
        $this->app->bind(ListSchedules::class, ServerSchedules::class);
        $this->app->bind(ProcessScheduleService::class, ScheduleRuns::class);
        $this->app->bind(ListBackups::class, ServerBackups::class);
        $this->app->bind(CreateServer::class, ServerCreate::class);
        $this->app->bind(EditFiles::class, ServerFileEditor::class);
        $this->app->bind(DownloadFiles::class, ServerFileDownload::class);
        $this->app->bind(ListSubusers::class, ServerStaff::class);
        $this->app->bind(Console::class, ServerConsolePage::class);
        $this->app->bind(AdminListNodes::class, AdminNodes::class);
        $this->app->bind(AdminListServers::class, AdminServers::class);
        $this->app->bind(AdminListEggs::class, AdminEggs::class);
        $this->app->bind(AdminListPlugins::class, AdminPlugins::class);
        $this->app->bind(AdminListLogs::class, AdminLogs::class);

        // From where an API key works, and that it reaches its maker's servers, not their account (Keys).
        $this->app->bind(AuthenticateIPAccess::class, KeyAddress::class);
        $this->app->bind(AccountSubject::class, KeyAccount::class);

        // Who is told that a server was installed. A plugin that has put a listener of its own there, on top of this one,
        // may have come first.
        $this->app->bindIf(ServerInstalledListener::class, InstallNotice::class);

        // Logged out, the browser goes where the panel's config says (config/livery.php): the account's own log out, at
        // the provider the login page sends everyone to, so the next visit asks for the password again instead of
        // logging straight back in. Without it, Pelican's login page, as Filament does it.
        $this->app->bind(LogoutResponse::class, fn () => new class implements LogoutResponse
        {
            public function toResponse($request): RedirectResponse
            {
                return config('livery.logout_url')
                    ? redirect()->away(config('livery.logout_url'))
                    : redirect()->to(Filament::hasLogin() ? Filament::getLoginUrl() : Filament::getUrl());
            }
        });

        // Which servers' own files say that Minecraft's EULA is accepted, each asked once a request (Eula).
        $this->app->scoped('livery.eula', fn () => new \ArrayObject());

        // What the console offers when a server prints a line it knows: Pelican's, and a player turned away by the
        // whitelist (Features.php).
        $this->app->extend(FeatureService::class, fn (FeatureService $pelican) => Features::from($pelican));

        // A server's pages at addresses in the words the navbar uses: /staff, where Pelican has /subusers; /ports, which
        // Settings has taken in (MOVED); and /webhooks. Filament keeps each resource's address in a lookup by class,
        // filled here before the routes are made from it.
        foreach ([SubuserResource::class => 'staff', AllocationResource::class => 'ports', WebhookResource::class => 'webhooks'] as $resource => $slug) {
            \Closure::bind(fn () => static::$cachedDefaultSlugs[$resource] = $slug, null, $resource)();
        }
    }

    public function boot(AvatarService $avatars): void
    {
        $avatars->register(new LiveryAvatar());

        // A cookie of the panel's is taken from the panel's own address alone, not from a page on a customer's server.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            $this->callAfterResolving(Kernel::class, fn (Kernel $kernel) => $kernel->prependMiddleware(HostCookies::class));
        }

        // A number stays on the line of what it counts, on every page and in what Livewire draws of one again.
        $this->callAfterResolving(Kernel::class, fn (Kernel $kernel) => $kernel->pushMiddleware(Kept::class));

        // Times as the reader's own clock has them: Pelican keeps them in UTC and writes them in each account's
        // timezone, which here is the one the browser says it is in (the lv_tz cookie, set by keys.blade.php). The account
        // keeps it, for what is written while nobody is there to ask: an email, and the hour of the night's backup. The
        // cookie is the browser's own word, so it is read as it is, not decrypted.
        EncryptCookies::except(['lv_tz', Whose::COOKIE]);
        Event::listen(Authenticated::class, function (Authenticated $event) {
            $says = request()->cookie('lv_tz');
            $timezone = $event->user instanceof User && $says !== $event->user->timezone ? self::timezone($says) : null;
            if ($timezone !== null && $timezone !== $event->user->timezone) {
                User::query()->whereKey($event->user->getKey())->toBase()->update(['timezone' => $timezone]);
                $event->user->timezone = $timezone;
                $event->user->syncOriginalAttribute('timezone');
            }
        });

        Livewire::component(ServerList::class, ServerList::class);
        Livewire::component(ServerSettings::class, ServerSettings::class);
        Livewire::component(ServerFiles::class, ServerFiles::class);
        Livewire::component(ServerSchedules::class, ServerSchedules::class);
        Livewire::component(ServerBackups::class, ServerBackups::class);
        Livewire::component(ServerCreate::class, ServerCreate::class);
        Livewire::component(ServerFileEditor::class, ServerFileEditor::class);
        Livewire::component(ServerFileDownload::class, ServerFileDownload::class);
        Livewire::component(ServerStaff::class, ServerStaff::class);
        Livewire::component(ServerConsolePage::class, ServerConsolePage::class);
        Livewire::component(AdminNodes::class, AdminNodes::class);
        Livewire::component(AdminServers::class, AdminServers::class);
        Livewire::component(AdminEggs::class, AdminEggs::class);
        Livewire::component(AdminPlugins::class, AdminPlugins::class);
        Livewire::component(AdminLogs::class, AdminLogs::class);

        // Every list's Filter and Columns in words, the small lists inside a page (a user's servers, a database host's
        // databases) as much as the pages' own (Words::toolbar).
        Table::configureUsing(fn (Table $table) => $table
            ->filtersTriggerAction(fn (Action $action) => $action->label('Filter')->hiddenLabel(false)->tooltip(null)->icon(null)->badge(null)->color('gray')->button())
            ->columnManagerTriggerAction(fn (Action $action) => $action->label('Columns')->hiddenLabel(false)->tooltip(null)->icon(null)->color('gray')->button()));

        // A tab that is open is drawn open. Filament leaves that to a script it fetches once the page is there, so the
        // account's page stood empty until then, with its Save at the top, and all of it came in over that.
        Tab::configureUsing(fn (Tab $tab) => $tab->extraAttributes(fn (Tab $component) => self::isOpen($component) ? ['class' => 'fi-active'] : [], merge: true));

        // What a click did is said at the bottom right, out of the way of the header and the page's own buttons, as
        // Carbon's toasts are (livery.css draws them).
        Notifications::alignment(Alignment::End);
        Notifications::verticalAlignment(VerticalAlignment::End);

        // Our own icons in the place of the sets Filament and Pelican draw with, once Pelican has said which those are.
        $this->app->booted(Icon::boot(...));

        // The admin side's lists, headed the same way, each with what its things are (Admin.php).
        Admin::boot();

        // Every page's own buttons in words, however Pelican made them, as the page is drawn (Words::page).
        \Livewire\on('render', fn ($component) => Words::page($component));

        // The other lists whose buttons Pelican draws as pictures, headed as the drawing heads a list: what it is, how
        // many it holds of how many it may where there is a limit, and its buttons in words at the far end. Webhooks
        // have no filter worth its picture.
        WebhookResource::modifyTable(fn (Table $table) => Words::head($table, 'Webhooks', words: ['create' => 'New webhook'])
            ->filters([])
            ->emptyStateHeading('No webhooks yet'));
        // The file editor's colors, as the drawing's: the file on near black in Carbon's gray, its line numbers
        // gray, the line with the caret a shade lighter, the caret orange; strings cyan, numbers purple, comments gray.
        config([
            'monaco-editor.general.default-theme' => 'livery',
            'monaco-editor.general.font-size' => '14px',
            'monaco-editor.themes.livery' => [
                'base' => 'vs-dark',
                'inherit' => true,
                'rules' => [
                    ['token' => '', 'foreground' => 'f4f4f4', 'background' => '0b0b0b'],
                    ['token' => 'comment', 'foreground' => '8d8d8d'],
                    ['token' => 'string', 'foreground' => '82cfff'],
                    ['token' => 'number', 'foreground' => 'be95ff'],
                    ['token' => 'keyword', 'foreground' => 'ffb784'],
                    ['token' => 'delimiter', 'foreground' => '8d8d8d'],
                    ['token' => 'operator', 'foreground' => '8d8d8d'],
                ],
                'colors' => [
                    'editor.background' => '#0b0b0b',
                    'editor.foreground' => '#f4f4f4',
                    'editorLineNumber.foreground' => '#8d8d8d',
                    'editorLineNumber.activeForeground' => '#f4f4f4',
                    'editor.lineHighlightBackground' => '#1c1c1c',
                    'editor.lineHighlightBorder' => '#1c1c1c',
                    'editorCursor.foreground' => '#ff9c20',
                    'editor.selectionBackground' => '#525252',
                    'editor.inactiveSelectionBackground' => '#393939',
                    'editorIndentGuide.background1' => '#262626',
                    'editorWhitespace.foreground' => '#393939',
                    'editorWidget.background' => '#262626',
                    'editorWidget.border' => '#393939',
                    'scrollbarSlider.background' => '#52525280',
                    'scrollbarSlider.hoverBackground' => '#6f6f6f80',
                    'scrollbarSlider.activeBackground' => '#8d8d8d80',
                ],
            ],
        ]);
        Livewire::component('livery-corner', Corner::class);
        Livewire::component('livery-navbar', Navbar::class);
        Livewire::component('livery-server-head', ServerHead::class);
        Livewire::component('livery-mending', Mending::class);
        Livewire::component('livery-keeps-up', KeepsUp::class);
        Livewire::component('livery-recovered', Recovered::class);
        Livewire::component('livery-behind', Behind::class);

        // An address from before, in a bookmark, a guide or a notice, leads to where the page has gone.
        Event::listen(RouteMatched::class, function (RouteMatched $event) {
            if ($to = self::MOVED[$event->route->getName() ?? ''] ?? null) {
                throw new HttpResponseException(redirect("/server/{$event->route->parameter('tenant')}/$to"));
            }
        });
        Route::get('server/{server}/users', fn (string $server) => redirect("/server/$server/staff"))->middleware('web');

        // A suspended server keeps four screens, and one that has ended does for its owner (Standing).
        Standing::boot();

        // A schedule whose run lost its next step, as when the machine fell over between two, runs again at its next time.
        $this->callAfterResolving(Scheduling::class, fn (Scheduling $scheduling) => $scheduling->call(Schedules::letGo(...))->everyTenMinutes());

        // An invite that is over goes a month later (Invite).
        $this->callAfterResolving(Scheduling::class, fn (Scheduling $scheduling) => $scheduling->call(Invite::forget(...))->daily());

        // A server that is somebody else's from now on: off its staff with whoever has it, and into Activity (TakenOver).
        TakenOver::boot();

        // Setting a server up again goes on as Wings says each step is done, without the page (SetUpAgain, InstallNotice).
        SetUpAgain::boot();

        // A game whose maker wants a login first: each start that asks for one is watched (Login).
        Login::boot();

        // A locked backup's tag beside its name, in place of Pelican's padlocks (LockedBackups).
        LockedBackups::boot();

        // Backups, as the drawing's: the box headed by its title and how many it holds of how many it may, with "Back up
        // now" at the head's other end; times as "Today, 04:00"; and the empty list says what a backup is.
        BackupResource::modifyTable(function (Table $table): Table {
            /** @var Server $server */
            $server = Filament::getTenant();

            $create = collect($table->getToolbarActions())->first(fn ($action) => $action instanceof CreateAction);
            $create?->label('Back up now')->hiddenLabel(false)->icon(null)->color('primary')->button()
                ->tooltip(fn () => $server->backups()->count() >= $server->backup_limit
                    ? "This server keeps up to {$server->backup_limit}. Delete one to make room."
                    : null)
                ->modalHeading('Back up now')->modalSubmitActionLabel('Back up now');

            if ($create) {
                $table
                    ->toolbarActions(array_values(array_filter($table->getToolbarActions(), fn ($action) => $action !== $create)))
                    ->headerActions([$create])
                    ->heading(fn () => new HtmlString(view('livery::table-head', [
                        'title' => 'Backups',
                        'count' => $server->backups()->count() . ' of ' . $server->backup_limit,
                    ])->render()));
            }

            // Delete is out of use on a locked backup, unless it failed: it says why.
            foreach ($table->getRecordActions() as $group) {
                foreach ($group instanceof ActionGroup ? $group->getActions() : [$group] as $action) {
                    if ($action instanceof Action && $action->getName() === 'exclude_delete') {
                        $action->tooltip(fn (Backup $backup) => $backup->is_locked && $backup->status !== BackupStatus::Failed
                            ? 'This backup is locked. Unlock it to delete it.'
                            : null);
                    }
                }
            }

            // A server keeps eight or so: a list that short is read, not searched.
            foreach ($table->getColumns() as $column) {
                if ($column instanceof TextColumn && $column->getName() === 'created_at') {
                    $column->label('Taken')->formatStateUsing(fn ($state) => ServerFiles::when($state));
                }

                if ($column instanceof TextColumn && $column->getName() === 'name') {
                    $column->searchable(false);
                }
            }

            return $table
                ->emptyStateHeading('No backups yet')
                ->emptyStateDescription(fn () => "A backup is a copy of the whole server that you can restore. This server keeps up to {$server->backup_limit}.");
        });

        // Filament's views that livery changes (resources/views/filament-panels), found ahead of Filament's own.
        View::prependNamespace('filament-panels', plugin_path('livery', 'resources', 'views', 'filament-panels'));

        // Pelican's own views that livery changes (resources/views/pelican), found ahead of Pelican's.
        View::getFinder()->prependLocation(plugin_path('livery', 'resources', 'views', 'pelican'));
        // Laravel looks for error pages in the folders this names, not where the finder looks.
        config()->prepend('view.paths', plugin_path('livery', 'resources', 'views', 'pelican'));

        // Pelican's labels as sentences, then livery's own words over Pelican's and Filament's (resources/words.php).
        Language::boot($this->app['translator']);

        // The goose, for the browser's tab, where the build has laid it in (brand.blade.php).
        Route::get('livery/goose.svg', fn () => is_file($goose = plugin_path('livery', 'resources', 'goose.svg'))
            ? response()->file($goose, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=604800'])
            : abort(404))->name('livery.goose');

        // Logged out at the account provider, logged out here too (SingleLogout).
        SingleLogout::boot();
        // An account changed or deleted at the account provider, changed or deleted here too (ProviderAccount).
        ProviderAccount::boot();

        // An API key made, and what is said of keys that went all at once (Keys).
        Keys::boot();

        // Sent back from the account provider a second time for one log-in: on to the panel, not a 500 (StaleCallback).
        StaleCallback::boot($this->app->make(ExceptionHandler::class));

        // Sent out to an account provider the panel doesn't have: to the login page, not a 500 (UnknownProvider).
        UnknownProvider::boot();

        // The server panel's own profile, which nothing links to: the app's, not a 500 (ServerProfile).
        ServerProfile::boot();
    }

    /** Whether a tab is the one its page opens on. Where the browser remembers that by itself, only it knows. */
    private static function isOpen(Tab $tab): bool
    {
        $tabs = $tab->getContainer()->getParentComponent();

        return $tabs instanceof Tabs && blank($tabs->getLivewireProperty()) && !$tabs->isTabPersisted() && ($tabs->getChildSchema()->getComponents()[$tabs->getActiveTab() - 1] ?? null) === $tab;
    }

    /** A timezone by the name it has today, as Chrome still says Asia/Calcutta for India; null for what is none. */
    private static function timezone(mixed $name): ?string
    {
        if (!is_string($name) || !in_array($name, timezone_identifiers_list(DateTimeZone::ALL_WITH_BC), true)) {
            return null;
        }
        $known = timezone_identifiers_list();
        $today = IntlTimeZone::getIanaID($name);

        return match (true) {
            in_array($name, $known, true) => $name,
            in_array($today, $known, true) => $today,
            in_array($today, ['Etc/UTC', 'Etc/GMT'], true) => 'UTC',
            default => null,
        };
    }
}
