<?php

namespace QuackHost\Livery\Pages;

use App\Filament\Server\Resources\Files\Pages\DownloadFiles;
use Filament\Support\Components\Attributes\Unexposed;

/**
 * The way to one of a server's files, as Pelican has it: the address Files sends the browser to, which leads on to the
 * machine the file is on. Open wherever Files is, so a suspended server's files download too (Standing). LiveryProvider
 * puts this in Pelican's place.
 */
class ServerFileDownload extends DownloadFiles
{
    #[Unexposed]
    public static function canAccess(array $parameters = []): bool
    {
        return ServerFiles::canAccess($parameters);
    }

    #[Unexposed]
    public static function authorizeResourceAccess(): void
    {
        ServerFiles::authorizeResourceAccess();
    }

    /** Filament knows a resource's pages by class: this one answers to the name of the page it stands in for. */
    protected static function resolveResourcePageName(): string
    {
        return DownloadFiles::getResourcePageName();
    }
}
