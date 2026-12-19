<?php

namespace QuackHost\Livery\Pages;

use App\Filament\Server\Pages\Console;
use App\Filament\Server\Widgets\ServerCpuChart;
use App\Filament\Server\Widgets\ServerDiskIoChart;
use App\Filament\Server\Widgets\ServerMemoryChart;
use App\Filament\Server\Widgets\ServerNetworkChart;
use App\Filament\Server\Widgets\ServerOverview;
use App\Models\Server;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use Livewire\Attributes\On;
use QuackHost\Livery\Whitelist;

/**
 * Pelican's console, as the drawing's: the log, the line for commands at its foot and what the server uses under it
 * (views/pelican/filament/components/server-console). LiveryProvider puts this in Pelican's page's place.
 */
class ServerConsolePage extends Console
{
    /**
     * What the console offers when the server prints a line it knows, as Pelican opens it, but for a player turned away
     * by the whitelist: that offer names the player, read from the line Wings sends with the match.
     */
    #[On('mount-feature')]
    public function mountFeature(string $data): void
    {
        $match = json_decode($data);

        if (data_get($match, 'key') !== 'whitelist') {
            parent::mountFeature($data);

            return;
        }

        /** @var Server $server */
        $server = Filament::getTenant();
        $feature = $this->featureService->get('whitelist');

        if (!$feature?->authorize(user(), $server)) {
            return;
        }

        $arguments = ['player' => Whitelist::player((string) data_get($match, 'line', ''))];

        if ($this->getMountedAction()) {
            $this->replaceMountedAction('whitelist', $arguments);
        } else {
            $this->mountAction('whitelist', $arguments);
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
