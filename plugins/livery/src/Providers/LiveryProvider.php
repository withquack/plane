<?php

namespace QuackHost\Livery\Providers;

use App\Enums\SubuserPermission;
use App\Extensions\Avatar\AvatarService;
use App\Extensions\Features\FeatureService;
use App\Filament\App\Resources\Servers\Pages\ListServers;
use App\Filament\Server\Pages\Console;
use App\Filament\Server\Pages\Settings;
use App\Filament\Server\Pages\Startup;
use App\Filament\Admin\Resources\Servers\Pages\CreateServer;
use App\Filament\Server\Resources\Activities\ActivityResource;
use App\Filament\Server\Resources\Allocations\AllocationResource;
use App\Filament\Server\Resources\Backups\BackupResource;
use App\Filament\Server\Resources\Databases\DatabaseResource;
use App\Filament\Server\Resources\Schedules\ScheduleResource;
use App\Filament\Server\Resources\Subusers\SubuserResource;
use App\Filament\Server\Resources\Webhooks\WebhookResource;
use App\Filament\Server\Resources\Backups\Pages\ListBackups;
use App\Filament\Server\Resources\Files\Pages\EditFiles;
use App\Filament\Server\Resources\Files\Pages\ListFiles;
use App\Filament\Server\Resources\Schedules\Pages\CreateSchedule;
use App\Filament\Server\Resources\Schedules\Pages\EditSchedule;
use App\Filament\Server\Resources\Schedules\Pages\ViewSchedule;
use App\Models\DatabaseHost;
use App\Models\Server;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\View\FormsIconAlias;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Facades\FilamentIcon;
use Filament\Notifications\Livewire\Notifications;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\VerticalAlignment;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use GuzzleHttp\TransportSharing;
use GuzzleHttp\Utils;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use App\Filament\Admin\Resources\Eggs\Pages\ListEggs as AdminListEggs;
use App\Filament\Admin\Resources\Nodes\Pages\ListNodes as AdminListNodes;
use App\Filament\Admin\Resources\Plugins\Pages\ListPlugins as AdminListPlugins;
use App\Filament\Admin\Resources\Servers\Pages\ListServers as AdminListServers;
use QuackHost\Livery\AccountEmail;
use QuackHost\Livery\Admin;
use QuackHost\Livery\Features;
use QuackHost\Livery\Livewire\Corner;
use App\Filament\Admin\Pages\ListLogs as AdminListLogs;
use QuackHost\Livery\Pages\AdminEggs;
use QuackHost\Livery\Pages\AdminLogs;
use QuackHost\Livery\Pages\AdminNodes;
use QuackHost\Livery\Pages\AdminPlugins;
use QuackHost\Livery\Pages\AdminServers;
use QuackHost\Livery\LiveryAvatar;
use QuackHost\Livery\Network;
use QuackHost\Livery\SingleLogout;
use QuackHost\Livery\StaleCallback;
use QuackHost\Livery\ServerProfile;
use QuackHost\Livery\UnknownProvider;
use QuackHost\Livery\Words;
use QuackHost\Livery\Pages\ServerBackups;
use QuackHost\Livery\Pages\ServerConsolePage;
use QuackHost\Livery\Pages\ServerCreate;
use QuackHost\Livery\Pages\ServerFileEditor;
use QuackHost\Livery\Pages\ServerFiles;
use QuackHost\Livery\Pages\ServerList;
use QuackHost\Livery\Pages\ServerSettings;
use QuackHost\Livery\Pages\ServerStartup;
use QuackHost\Livery\Pages\ServerScheduleCreate;
use QuackHost\Livery\Pages\ServerScheduleEdit;
use QuackHost\Livery\Pages\ServerScheduleView;
use QuackHost\Livery\Language;
use QuackHost\Livery\Schedules;
use QuackHost\Livery\ScheduleTasks;
use Filament\Schemas\Schema;

class LiveryProvider extends ServiceProvider
{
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
        $this->app->bind(CreateSchedule::class, ServerScheduleCreate::class);
        $this->app->bind(EditSchedule::class, ServerScheduleEdit::class);
        $this->app->bind(ViewSchedule::class, ServerScheduleView::class);
        $this->app->bind(ListBackups::class, ServerBackups::class);
        $this->app->bind(CreateServer::class, ServerCreate::class);
        $this->app->bind(EditFiles::class, ServerFileEditor::class);
        $this->app->bind(Startup::class, ServerStartup::class);
        $this->app->bind(Console::class, ServerConsolePage::class);
        $this->app->bind(AdminListNodes::class, AdminNodes::class);
        $this->app->bind(AdminListServers::class, AdminServers::class);
        $this->app->bind(AdminListEggs::class, AdminEggs::class);
        $this->app->bind(AdminListPlugins::class, AdminPlugins::class);
        $this->app->bind(AdminListLogs::class, AdminLogs::class);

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

        // What the console offers when a server prints a line it knows: Pelican's, and a player turned away by the
        // whitelist (Features.php).
        $this->app->extend(FeatureService::class, fn (FeatureService $pelican) => Features::from($pelican));

        // A server's pages at addresses in the words the list down the left uses: /users, /ports and /webhooks, where
        // Pelican has /subusers, /allocations and /webhook. Filament keeps each resource's address in a lookup by class,
        // filled here before the routes are made from it.
        foreach ([SubuserResource::class => 'users', AllocationResource::class => 'ports', WebhookResource::class => 'webhooks'] as $resource => $slug) {
            \Closure::bind(fn () => static::$cachedDefaultSlugs[$resource] = $slug, null, $resource)();
        }
    }

    public function boot(AvatarService $avatars): void
    {
        $avatars->register(new LiveryAvatar());

        // Times as the reader's own clock has them: Pelican keeps them in UTC and writes them in each account's
        // timezone, which here is the one the browser says it is in (the lv_tz cookie, set by keys.blade.php), for as
        // long as the request lasts. The cookie is the browser's own word, so it is read as it is, not decrypted.
        EncryptCookies::except(['lv_tz']);
        Event::listen(Authenticated::class, function (Authenticated $event) {
            $timezone = request()->cookie('lv_tz');
            if (is_string($timezone) && in_array($timezone, timezone_identifiers_list(), true) && isset($event->user->timezone)) {
                $event->user->timezone = $timezone;
            }
        });

        Livewire::component(ServerList::class, ServerList::class);
        Livewire::component(ServerSettings::class, ServerSettings::class);
        Livewire::component(ServerFiles::class, ServerFiles::class);
        Livewire::component(ServerScheduleCreate::class, ServerScheduleCreate::class);
        Livewire::component(ServerScheduleEdit::class, ServerScheduleEdit::class);
        Livewire::component(ServerScheduleView::class, ServerScheduleView::class);
        Livewire::component(ScheduleTasks::class, ScheduleTasks::class);
        Livewire::component(ServerBackups::class, ServerBackups::class);
        Livewire::component(ServerCreate::class, ServerCreate::class);
        Livewire::component(ServerFileEditor::class, ServerFileEditor::class);
        Livewire::component(ServerStartup::class, ServerStartup::class);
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

        // A server's activity is searched from the top of its box, by what happened (its event, as "file.read"), who
        // did it, or what it was done to (a file's name, a backup's): Pelican's two filters, behind a picture at the
        // other end, did the first two of those. Times read as the drawing's, and the pictures before each event, a
        // person or a computer, say again what the next column says.
        ActivityResource::modifyTable(function (Table $table): Table {
            foreach ($table->getColumns() as $column) {
                if (!$column instanceof TextColumn) {
                    continue;
                }

                match ($column->getName()) {
                    'event' => $column->icon(null)->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                        ->where('event', 'like', "%{$search}%")
                        ->orWhere('properties', 'like', "%{$search}%")
                        ->orWhereHasMorph('actor', [User::class], fn (Builder $query) => $query
                            ->where('username', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")))),
                    'timestamp' => $column->label('When')->formatStateUsing(fn ($state) => ServerFiles::when($state)),
                    default => null,
                };
            }

            return Words::rows(Words::head($table, 'Activity'))->filters([])->searchPlaceholder('Search activity');
        });

        // What a click did is said at the bottom right, out of the way of the header and the page's own buttons, as
        // Carbon's toasts are (livery.css draws them).
        Notifications::alignment(Alignment::End);
        Notifications::verticalAlignment(VerticalAlignment::End);

        // The picture on a field's copy button: the design site's, which its code blocks use (Expressive Code's two
        // sheets, one over the other), drawn in the line weight of the rest.
        FilamentIcon::register([
            FormsIconAlias::COMPONENTS_TEXT_INPUT_ACTIONS_COPY => new HtmlString('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M3 19a2 2 0 0 1-1-2V2a2 2 0 0 1 1-1h13a2 2 0 0 1 2 1"/><rect x="6" y="5" width="16" height="18" rx="1.5" ry="1.5"/></svg>'),
        ]);

        // The admin side's lists, headed the same way, each with what its things are (Admin.php).
        Admin::boot();

        // Every page's own buttons in words, however Pelican made them, as the page is drawn (Words::page).
        \Livewire\on('render', fn ($component) => Words::page($component));

        // The other lists whose buttons Pelican draws as pictures, headed as the drawing heads a list: what it is, how
        // many it holds of how many it may where there is a limit, and its buttons in words at the far end. Webhooks
        // have no filter worth its picture.
        // Schedules in words: when each runs, as the drawing says it, and a form that asks how often, not for cron.
        ScheduleResource::modifyTable(fn (Table $table) => Schedules::table($table));
        ScheduleResource::modifyForm(fn (Schema $schema) => Schedules::form($schema));
        SubuserResource::modifyTable(function (Table $table): Table {
            // A person's row: what they may do changed, or them removed, in words where Pelican draws a pencil and a bin.
            foreach ($table->getRecordActions() as $action) {
                if ($action instanceof EditAction) {
                    $action->label('Change access')->icon(null)->link()->color('gray');
                }

                if ($action instanceof DeleteAction) {
                    $action->label('Remove')->icon(null)->link()->color('gray');
                }
            }

            // Inviting someone, and changing what they may do: a dialog wide enough for every group of permissions
            // to show as one row of tabs, the email over its field, and "Assign all" a quiet button beside it.
            foreach ([...$table->getToolbarActions(), ...$table->getRecordActions()] as $action) {
                if (!$action instanceof CreateAction && !$action instanceof EditAction) {
                    continue;
                }

                $action->modalWidth('6xl')->modalIcon(null);
                if ($action instanceof CreateAction) {
                    $action->modalHeading('Invite someone');
                }

                Words::fields($action, function ($component) {
                    if ($component instanceof TextInput && $component->getName() === 'email') {
                        $component->inlineLabel(false)->label('Email');
                    }

                    if ($component instanceof Action && $component->getName() === 'exclude_assignAll') {
                        $component->label('Allow everything')->color('gray')->outlined();
                    }
                });
            }

            // What a person may do, of all there is: "Everything", or "12 of 43", where Pelican writes "12".
            $all = collect(SubuserPermission::cases())->reject(fn (SubuserPermission $permission) => $permission->isHidden())->count();
            foreach ($table->getColumns() as $column) {
                if ($column instanceof TextColumn && $column->getName() === 'permissions_count') {
                    $column->label('May do')->formatStateUsing(fn ($state) => (int) $state >= $all ? 'Everything' : "{$state} of {$all}");
                }
            }

            return Words::head($table, 'Users', words: ['invite' => 'Invite someone']);
        });
        WebhookResource::modifyTable(fn (Table $table) => Words::head($table, 'Webhooks', words: ['create' => 'New webhook'])
            ->filters([])
            ->emptyStateHeading('No webhooks yet'));
        DatabaseResource::modifyTable(function (Table $table): Table {
            /** @var Server $server */
            $server = Filament::getTenant();

            // Where the server's node has one database host, a new database goes on it, without a choice of one. The
            // choice is a field of the button's form, made with the table, so it is found there.
            $hosts = fn () => DatabaseHost::query()->whereRelation('nodes', 'nodes.id', $server->node_id)->pluck('id');
            $walk = function (array $components) use (&$walk, $hosts) {
                foreach ($components as $component) {
                    if ($component instanceof Select && $component->getName() === 'database_host_id') {
                        $component->default(fn () => $hosts()->first())
                            ->hidden(fn () => $hosts()->count() === 1)
                            ->dehydratedWhenHidden();
                    }

                    if (is_object($component) && method_exists($component, 'getDefaultChildComponents') && is_array($children = $component->getDefaultChildComponents())) {
                        $walk($children);
                    }
                }
            };
            // The address a server connects to, as an address: Plex Mono, no badge; and times as everywhere else.
            foreach ($table->getColumns() as $column) {
                match ($column instanceof TextColumn ? $column->getName() : null) {
                    'host' => $column->badge(false)->fontFamily(FontFamily::Mono),
                    'database', 'username' => $column->fontFamily(FontFamily::Mono),
                    // Where connections may come from: MySQL's "%" is anywhere.
                    'remote' => $column->formatStateUsing(fn ($state) => $state === '%' ? 'Anywhere' : $state),
                    'created_at' => $column->label('Made')->formatStateUsing(fn ($state) => ServerFiles::when($state)),
                    default => null,
                };
            }

            foreach ($table->getToolbarActions() as $action) {
                if ($action instanceof CreateAction && is_array($form = (fn () => $this->schema)->call($action))) {
                    $walk($form);
                    $action->modalHeading('New database')->modalSubmitActionLabel('Make it');
                }
            }

            return Words::rows(Words::head($table, 'Databases', fn () => $server->databases()->count() . ' of ' . (int) $server->database_limit, words: ['new' => 'New database']));
        });

        // A server's ports: opened by number, chosen by its owner.
        AllocationResource::modifyTable(fn (Table $table) => Network::table($table));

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
        // An address changed at the account provider, changed here too (AccountEmail).
        AccountEmail::boot();

        // Sent back from the account provider a second time for one log-in: on to the panel, not a 500 (StaleCallback).
        StaleCallback::boot($this->app->make(ExceptionHandler::class));

        // Sent out to an account provider the panel doesn't have: to the login page, not a 500 (UnknownProvider).
        UnknownProvider::boot();

        // The server panel's own profile, which nothing links to: the app's, not a 500 (ServerProfile).
        ServerProfile::boot();
    }
}
