<?php

namespace QuackHost\Livery\Pages;

use App\Filament\Admin\Pages\ListLogs;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QuackHost\Livery\Words;

/**
 * The panel's own log, a file a day, headed as every list in QuackPlane is (Admin.php has the rest): its columns say
 * which kind of line they count, where the log viewer draws a picture for each, and a day's file is opened by a click
 * on its row, downloaded, or uploaded to Pelican's paste site to show someone, in words where it draws three pictures.
 * LiveryProvider puts this in Pelican's page's place.
 */
class AdminLogs extends ListLogs
{
    private const LEVELS = ['all' => 'Lines', 'error' => 'Errors', 'warning' => 'Warnings', 'notice' => 'Notices', 'info' => 'Info', 'debug' => 'Debug'];

    public static function table(Table $table): Table
    {
        $table = parent::table($table);

        // LevelColumn makes plain text columns, labeled with a picture of their level.
        foreach ($table->getColumns() as $column) {
            if ($column instanceof TextColumn && isset(self::LEVELS[$column->getName()])) {
                $column->label(self::LEVELS[$column->getName()])->tooltip(null);
            }
        }

        return Words::rows(Words::head($table, 'Panel Logs',
            about: "This panel's own log, a file a day: what went wrong, and what it noted as it ran. Upload puts a day's file "
                . "on logs.pelican.dev, to show Pelican's people when asking them for help.",
        ), words: ['download' => 'Download', 'uploadLogs' => 'Upload', 'delete' => 'Delete']);
    }
}
