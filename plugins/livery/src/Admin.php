<?php

namespace QuackHost\Livery;

use App\Enums\TabPosition;
use App\Filament\Admin\Resources\Activities\ActivityResource;
use App\Filament\Admin\Resources\ApiKeys\ApiKeyResource;
use App\Filament\Admin\Resources\BackupHosts\BackupHostResource;
use App\Filament\Admin\Resources\Backups\BackupResource;
use App\Filament\Admin\Resources\DatabaseHosts\DatabaseHostResource;
use App\Filament\Admin\Resources\Mounts\MountResource;
use App\Filament\Admin\Resources\Roles\RoleResource;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Filament\Admin\Resources\Webhooks\WebhookResource;
use App\Filament\Components\Actions\CreateServerFromBackupAction;
use App\Models\ApiKey;
use App\Models\Backup;
use App\Models\BackupHost;
use App\Models\DatabaseHost;
use App\Models\Mount;
use App\Models\Role;
use App\Models\User;
use App\Models\WebhookConfiguration;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * The admin side's lists, headed as every other list in QuackPlane: what the list is and how many it holds, its buttons
 * in words at the far end, and, under the row, what its things are, in a sentence or two, for an admin who has not met
 * them before. A row opens where its things are changed, by a click anywhere on it.
 *
 * The sentences say what Pelican does, read from its code (v1.0.0): which host a backup or a database goes on,
 * who may attach a mount. When Pelican changes that, they change with it.
 */
final class Admin
{
    public static function boot(): void
    {
        // Making a server from a backup, which Pelican draws as a picture over the Servers and Backups lists, in words.
        CreateServerFromBackupAction::configureUsing(fn (CreateServerFromBackupAction $action) => $action
            ->label('New server from a backup')->hiddenLabel(false)->tooltip(null)->icon(null)->color('gray')->button());

        self::list(UserResource::class, 'Users', fn () => User::query()->count(),
            'Everyone with an account here. A role gives someone parts of this admin side; Root Admin gives all of it.',
            ['create' => 'New user']);

        // Where support checks the PIN a person gives them (SupportPin).
        UserResource::registerCustomTabs(TabPosition::After, SupportPin::tab());

        self::list(RoleResource::class, 'Roles', fn () => Role::query()->count(),
            'What a person may see and do on this admin side, given as one set. Root Admin may do everything.',
            ['create' => 'New role']);

        self::list(BackupHostResource::class, 'Backup Hosts', fn () => BackupHost::query()->count(),
            "Where servers' backups are kept: on their node's own disk (wings), or in an S3 bucket. A node's servers use the "
            . 'host linked to it; a node linked to none uses the one linked to no nodes, shown as All Nodes.',
            ['create' => 'New backup host']);

        self::list(BackupResource::class, 'Backups', fn () => Backup::query()->count(),
            "Every server's backups, and the backup host each one is kept on.");

        self::list(DatabaseHostResource::class, 'Database Hosts', fn () => DatabaseHost::query()->count(),
            "MySQL and MariaDB servers that server owners' databases are made on. A new database goes on a host linked to "
            . "the server's node that still has room; a node linked to none uses any host.",
            ['create' => 'New database host']);

        self::list(MountResource::class, 'Mounts', fn () => Mount::query()->count(),
            "Folders on a node's own disk that servers see inside theirs, for files several servers share. Each is offered "
            . 'only to the eggs and nodes chosen for it; owners may attach one marked user mountable themselves.',
            ['create' => 'New mount']);

        self::list(WebhookResource::class, 'Webhooks', fn () => WebhookConfiguration::query()->count(),
            'Messages this panel sends when something happens, such as a server made or someone logging in: to an address '
            . 'of your own, or to a Discord channel.',
            ['create' => 'New webhook']);

        self::list(ApiKeyResource::class, 'API Keys', fn () => ApiKey::query()->where('key_type', ApiKey::TYPE_APPLICATION)->count(),
            'Keys for programs that manage this panel through its application API, such as a billing system making a '
            . 'server when one is ordered.',
            ['create' => 'New key']);

        self::list(ActivityResource::class, 'Activity', null,
            'Everything done on this panel, by anyone, newest first.');

        self::details();
    }

    /**
     * What a person's second step at login is, in a word, where Pelican draws a phone, a letter or a crossed-out lock.
     * And a backup host's two fields that decide where backups go, each with what it does to them.
     */
    public static function details(): void
    {
        UserResource::modifyTable(fn (Table $table) => self::column($table, 'mfa_email_enabled', TextColumn::make('mfa_email_enabled')
            ->label('2FA')
            ->visibleFrom('lg')
            ->state(fn (User $user) => filled($user->mfa_app_secret) ? 'App' : ($user->mfa_email_enabled ? 'Email' : 'Off'))
            ->color(fn (string $state) => $state === 'Off' ? 'gray' : null)));

        BackupHostResource::modifyForm(function (Schema $schema): Schema {
            foreach ($schema->getFlatComponents(withHidden: true) as $component) {
                if (!$component instanceof Select) {
                    continue;
                }

                match ($component->getName()) {
                    'schema' => $component->helperText("Wings keeps backups on the node's own disk, beside its servers. S3 sends them "
                        . 'to a bucket at Amazon S3, or at any service that speaks its API, such as Cloudflare R2 or Backblaze B2.'),
                    'node_ids' => $component->helperText("The nodes whose servers' backups go here. Left empty, this host takes the "
                        . 'backups of every node linked to none.'),
                    default => null,
                };
            }

            return $schema;
        });
    }

    /** A list's column by its name, swapped for another in the same place. */
    public static function column(Table $table, string $name, Column $column): Table
    {
        $columns = $table->getColumns();
        if (!array_key_exists($name, $columns)) {
            return $table;
        }

        return $table->columns(array_values(array_map(fn (Column $each) => $each->getName() === $name ? $column : $each, $columns)));
    }

    /**
     * @param class-string $resource
     * @param array<string, string> $words
     */
    private static function list(string $resource, string $title, ?\Closure $count, string $about, array $words = []): void
    {
        $resource::modifyTable(fn (Table $table) => Words::rows(
            Words::head($table, $title, $count ? fn () => (string) $count() : null, words: $words, about: $about),
            open: 'edit',
        ));
    }
}
