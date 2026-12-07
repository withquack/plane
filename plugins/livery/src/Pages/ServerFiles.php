<?php

namespace QuackHost\Livery\Pages;

use App\Filament\Server\Resources\Files\Pages\ListFiles;
use App\Models\File;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use QuackHost\Livery\Words;

/**
 * Pelican's file manager, as the drawing's Files: the folder's path at the head of its box with how many items it
 * holds, each step of the path a way back up; names in Plex Mono, a folder's ending in "/", with no pictures; sizes as
 * "1.2 KiB" and times as "Today, 01:19". The toolbar is in words where Pelican shows colored pictures, with one
 * search, for this folder, and no SFTP link; a row's actions are one menu, Delete last in it. LiveryProvider puts this in Pelican's page's place.
 */
class ServerFiles extends ListFiles
{
    public function table(Table $table): Table
    {
        $table = parent::table($table);

        // The folder's files come with the page, not in a second request after it: from far away that request is one
        // more round trip to the panel, about half a second of the folder's opening, and a page fetched ahead of a
        // click (warm.blade.php) then has its files already. Pelican waits for them so the page can show while Wings
        // is slow; so does this while the node is marked as not answering, as Pelican marks it for 15 seconds when a
        // call to it fails (the server's state in the head, drawn above the list, is one).
        $table->deferLoading(fn () => Filament::getTenant()?->node->isUnreachable() ?? false);

        // One search, the box, for this folder: Pelican's button that searches every folder beside it read as a second
        // search box. And no SFTP button: an sftp:// link opens only where an SFTP app has claimed it, and the
        // server's settings give its SFTP address to copy.
        foreach ($table->getToolbarActions() as $action) {
            if ($action instanceof Action && in_array($action->getName(), ['search', 'connect_sftp'], true)) {
                $action->hidden();
            }
        }

        // The rest in words at the head's far end; the path heads its near end (below).
        $table = Words::head($table, '', main: 'uploadFile')->searchPlaceholder('Search this folder');

        foreach ($table->getColumns() as $column) {
            if (!$column instanceof TextColumn) {
                continue;
            }

            match ($column->getName()) {
                'name' => $column
                    ->icon(null)
                    ->fontFamily(FontFamily::Mono)
                    ->formatStateUsing(fn (string $state, File $file) => $file->is_directory ? "$state/" : $state),
                'size' => $column->width('7rem')->alignEnd()->formatStateUsing(fn ($state) => $state === null ? '' : self::bytes((int) $state)),
                'modified_at' => $column->width('11rem')->label('Modified')->formatStateUsing(fn ($state) => self::when($state)),
                default => null,
            };
        }

        // A row opens what it is, so its own actions are the rest, in one menu of words, Delete at its foot.
        $actions = $table->getRecordActions();
        $menu = collect($actions)->first(fn ($action) => $action instanceof ActionGroup);
        $delete = collect($actions)->first(fn ($action) => $action instanceof DeleteAction);

        if ($menu && $delete) {
            foreach ($menu->getActions() as $action) {
                $action->icon(null);
            }

            $menu->actions([...$menu->getActions(), $delete->icon(null)->label('Delete')]);
            $table->recordActions(array_values(array_filter($actions, fn ($action) => $action !== $delete)));
        }

        return $table
            ->heading(fn () => new HtmlString(view('livery::files-head', [
                'parts' => array_values(array_filter(explode('/', $this->path), 'strlen')),
                'count' => $this->isTableLoaded() ? $this->getAllTableRecordsCount() : null,
                'url' => fn (string $path) => self::getUrl(['path' => $path]),
            ])->render()))
            // As the drawing's: a strip under the path that says files can be dropped (anywhere on the page, as
            // Pelican has it), and opens the file picker when clicked.
            ->description(new HtmlString(view('livery::files-drop')->render()))
            ->emptyStateHeading('Nothing here yet')
            ->emptyStateDescription('Drop files anywhere on this page to upload them here.');
    }

    /** Upload, in words, as the rest of the toolbar. */
    public function fileUploadAction(): Action
    {
        return parent::fileUploadAction()->label('Upload')->hiddenLabel(false)->tooltip(null)->icon(null)->color('primary')->button()
            ->extraAttributes(['class' => 'lv-upload'], merge: true);
    }

    /** The folder's path heads the list, each step of it a link, so the trail above the page would say it twice. */
    public function getBreadcrumbs(): array
    {
        return [];
    }

    /** "158 B", "1.2 KiB", "214 MiB": binary units, three figures at most. */
    public static function bytes(int $bytes): string
    {
        $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
        $step = 0;
        $value = (float) $bytes;

        while ($value >= 1024 && $step < count($units) - 1) {
            $value /= 1024;
            $step++;
        }

        return ($step === 0 ? (string) $bytes : number_format($value, $value < 100 ? 1 : 0)) . ' ' . $units[$step];
    }

    /** As the drawing writes times: "Today, 01:19", "Yesterday, 04:00", "Saturday, 18:20", "November 12". */
    public static function when(mixed $state): string
    {
        if (blank($state)) {
            return '';
        }

        $timezone = user()?->timezone ?? config('app.timezone', 'UTC');
        $at = Carbon::parse($state)->setTimezone($timezone);
        $now = Carbon::now($timezone);

        return match (true) {
            $at->isSameDay($now) => 'Today, ' . $at->format('H:i'),
            $at->isSameDay($now->copy()->subDay()) => 'Yesterday, ' . $at->format('H:i'),
            $at->greaterThan($now->copy()->subDays(6)->startOfDay()) => $at->format('l, H:i'),
            default => $at->format($at->year === $now->year ? 'F j' : 'F j, Y'),
        };
    }

    /** Filament knows a resource's pages by class: this one answers to the name of the page it stands in for. */
    protected static function resolveResourcePageName(): string
    {
        return ListFiles::getResourcePageName();
    }
}
