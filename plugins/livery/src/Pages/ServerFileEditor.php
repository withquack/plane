<?php

namespace QuackHost\Livery\Pages;

use App\Enums\SubuserPermission;
use App\Filament\Server\Resources\Files\Pages\EditFiles;

/**
 * Files with a file open from the first frame: what the address of a file leads to, from a bookmark, another screen or
 * the page loaded again. The folder it is in stands beside it. LiveryProvider puts this in Pelican's editor's place.
 */
class ServerFileEditor extends ServerFiles
{
    public function mount(): void
    {
        $this->allow(SubuserPermission::FileReadContent);
        $steps = self::steps($this->path);
        $name = (string) array_pop($steps);
        $this->path = '/' . implode('/', $steps);

        parent::mount();

        $entry = collect($this->first['entries'] ?? [])->first(fn (array $entry) => $entry['name'] === $name);

        if ($entry && $entry['kind'] !== 'folder') {
            // As it is read it may turn out to be something else than text, or not to be there any more.
            $read = $entry['kind'] === 'text' ? $this->read(self::clean("$this->path/$name")) : [];
            if (isset($read['trouble'])) {
                $this->first['missing'] = $read['trouble'];
            } else {
                $this->first['open'] = $read + $entry + ['dir' => $steps];
            }
        } elseif (isset($this->first['entries']) && $name !== '') {
            $this->first['missing'] = "$name is not there any more.";
        }
    }

    protected static function resolveResourcePageName(): string
    {
        return EditFiles::getResourcePageName();
    }
}
