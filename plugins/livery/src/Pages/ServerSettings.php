<?php

namespace QuackHost\Livery\Pages;

use App\Enums\SubuserPermission;
use App\Filament\Server\Pages\ServerFormPage;
use App\Filament\Server\Pages\Settings;
use App\Models\Server;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

/**
 * A server's settings, lean: what its owner can change, then what it is, in as little room as it needs.
 * - Name and description, saved as they are left. Pelican's picture for a server is not here: QuackPlane shows it
 *   nowhere, so choosing one would change nothing.
 * - Size: CPU in threads ("2 threads", where Pelican writes "200%"), memory, disk, and how many backups, databases
 *   and ports the server has of how many it may, as figures, not as grayed-out fields; beside the title, the way to
 *   change it: the Client Portal, where a size is ordered, or an email to us for a server made by hand, which has no
 *   order. The Client Portal gives each server it makes its order's number as external_id, so one without is ours.
 * - SFTP: the address and username to copy, and which password.
 * - Under them, in small print, the server's ID, node and UUID.
 * Pelican's page also has email notifications (QuackPlane sends no mail yet) and Reinstall, which stands on Startup,
 * beside the settings it acts on. Pelican's own methods save the name and description. LiveryProvider puts this in
 * Pelican's page's place.
 */
class ServerSettings extends Settings
{
    public function form(Schema $schema): Schema
    {
        $can = fn (SubuserPermission $permission) => fn (Server $server) => (bool) user()?->can($permission, $server);

        return ServerFormPage::form($schema)->components([
            Section::make(config('panel.editable_server_descriptions') ? 'Name and description' : 'Name')
                ->columnSpanFull()
                ->schema([
                    TextInput::make('name')
                        ->label('Name')
                        ->required()
                        // 32 at most: the top of the list down the left shows it beside QuackPlane.
                        ->maxLength(32)
                        ->disabled(fn (Server $server) => !$can(SubuserPermission::SettingsRename)($server))
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn ($state, Server $server) => $this->updateName($state, $server)),
                    Textarea::make('description')
                        ->label('Description')
                        ->hidden(!config('panel.editable_server_descriptions'))
                        ->disabled(fn (Server $server) => !$can(SubuserPermission::SettingsDescription)($server))
                        ->autosize()
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn ($state, Server $server) => $this->updateDescription($state ?? '', $server)),
                ]),
            Section::make(fn (Server $server) => new HtmlString(view('livery::size-legend', ['server' => $server])->render()))
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('size')
                        ->hiddenLabel()
                        ->state(fn (Server $server) => new HtmlString(view('livery::size-facts', ['facts' => self::sizeFacts($server)])->render())),
                ]),
            Section::make('SFTP')
                ->columnSpanFull()
                ->hidden(fn (Server $server) => !$can(SubuserPermission::FileSftp)($server))
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    TextInput::make('connection')
                        ->label('Address')
                        ->disabled()
                        ->copyable()
                        ->formatStateUsing(fn (Server $server) => $server->getSftpUrl()),
                    TextInput::make('username')
                        ->label('Username')
                        ->disabled()
                        ->copyable()
                        ->formatStateUsing(fn (Server $server) => user()?->username . '.' . $server->uuid_short),
                    TextEntry::make('password')
                        ->hiddenLabel()
                        ->columnSpanFull()
                        ->state('The password is the one you log in to QuackPlane with.'),
                ]),
            TextEntry::make('details')
                ->hiddenLabel()
                ->columnSpanFull()
                ->extraAttributes(['class' => 'lv-small-print'])
                ->state(fn (Server $server) => "ID {$server->uuid_short} · Node {$server->node->name} · UUID {$server->uuid}"),
        ]);
    }

    /**
     * The server's size, figure by figure: "2 threads", "2.0 GiB", and "1 of 5" for what it may have more of.
     *
     * @return array<string, string>
     */
    public static function sizeFacts(Server $server): array
    {
        $size = fn (int $mebibytes) => $mebibytes > 0 ? ServerFiles::bytes($mebibytes * 1024 * 1024) : 'Unlimited';

        return [
            'CPU' => $server->cpu > 0 ? self::threads($server->cpu) : 'Unlimited',
            'Memory' => $size((int) $server->memory),
            'Disk' => $size((int) $server->disk),
            'Backups' => $server->backups()->count() . ' of ' . (int) $server->backup_limit,
            'Databases' => $server->databases()->count() . ' of ' . (int) $server->database_limit,
            'Ports' => $server->allocations()->count() . ' of ' . (int) $server->allocation_limit,
        ];
    }

    /** 100 is one thread: "1 thread", "1.5 threads", "2 threads". */
    public static function threads(int|float $cpu): string
    {
        $threads = round($cpu / 100, 2);

        return format_number($threads) . ($threads == 1 ? ' thread' : ' threads');
    }
}
