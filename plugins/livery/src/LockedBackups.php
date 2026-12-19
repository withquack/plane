<?php

namespace QuackHost\Livery;

use App\Models\Backup;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

/**
 * A locked backup says so in a word, in a tag beside its name, wherever backups are listed, and one that is not locked
 * says nothing. Pelican has a column of padlocks instead, shut and green or open and red: two pictures hard to tell
 * apart, the plain state in the color of a fault, and no column at all on a phone. Its lists on the admin side are made
 * where no hook of theirs reaches, so the columns are changed as they are made.
 */
final class LockedBackups
{
    public static function boot(): void
    {
        IconColumn::configureUsing(function (IconColumn $column): void {
            if ($column->getName() === 'is_locked') {
                $column->hidden(fn (Table $table) => $table->getModel() === Backup::class);
            }
        });

        TextColumn::configureUsing(function (TextColumn $column): void {
            if ($column->getName() === 'name') {
                $column->suffix(fn ($record) => $record instanceof Backup && $record->is_locked
                    ? new HtmlString(' <span class="fi-badge lv-locked">Locked</span>')
                    : null);
            }
        });
    }
}
