<?php

namespace QuackHost\Livery\Pages;

use App\Extensions\Features\FeatureService;
use App\Filament\Server\Pages\Console;
use App\Filament\Server\Widgets\ServerCpuChart;
use App\Filament\Server\Widgets\ServerDiskIoChart;
use App\Filament\Server\Widgets\ServerMemoryChart;
use App\Filament\Server\Widgets\ServerNetworkChart;
use App\Filament\Server\Widgets\ServerOverview;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use QuackHost\Livery\Standing;

/**
 * Pelican's console, as the drawing's: the log, the line for commands at its foot and what the server uses under it
 * (views/pelican/filament/components/server-console). LiveryProvider puts this in Pelican's page's place.
 */
class ServerConsolePage extends Console
{
    /**
     * What holds a server, as being set up, restored, moved or suspended does, is said by its head and at the foot of its
     * log, so it needs no banner over them, and a new one least of all: Pelican's asks its owner to try again later.
     */
    public function mount(): void
    {
        if (!Filament::getTenant()->isInConflictState()) {
            parent::mount();
        }
    }

    /** What Pelican offers to put right, such as an EULA to accept, writes to the server's files, which a suspended one keeps. */
    public function boot(FeatureService $featureService): void
    {
        $this->featureService = $featureService;

        if (!Standing::of(Filament::getTenant())) {
            parent::boot($featureService);
        }
    }

    /** The buttons that start and stop the server are in its head, on every screen (Livewire\ServerHead). */
    protected function getDefaultHeaderActions(): array
    {
        return [];
    }

    /**
     * Pelican's parts but its overview, whose state and address the server's head says, and its four charts, which are
     * the tiles under the log (server-console.blade.php): each was a part of its own, asked of the panel apart.
     *
     * @return class-string<Widget>[]
     */
    public function getWidgets(): array
    {
        $left = [ServerOverview::class, ServerCpuChart::class, ServerMemoryChart::class, ServerNetworkChart::class, ServerDiskIoChart::class];

        return array_values(array_diff(parent::getWidgets(), $left));
    }
}
