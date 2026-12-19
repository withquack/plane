<?php

namespace QuackHost\Livery\Pages;

use App\Filament\App\Resources\Servers\Pages\ListServers;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Tables\Table;

/**
 * Pelican's list of servers, with tabs that say what someone has, each a row in the list down the left (LiveryTheme).
 * A customer sees their own servers and the ones shared with them; Pelican's third tab, all of them, is those two
 * again, so it is for admins alone, for whom it is every server in the panel. The list opens on the tab with servers
 * in it. While someone's own list is empty, it says what to
 * do next: launch a server. LiveryProvider puts this in Pelican's page's place.
 */
class ServerList extends ListServers
{
    /** Titled as the list down the left names it, a page's name. */
    public function getTitle(): string
    {
        return 'Servers';
    }

    public function table(Table $table): Table
    {
        return parent::table($table)
            ->emptyState(fn () => $this->activeTab === 'other' ? null : view('livery::no-servers'));
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        $tabs = parent::getTabs();

        if ($tabs === [] || user()?->isRootAdmin()) {
            return $tabs;
        }

        unset($tabs['all']);
        $tabs['my']->label('Your servers');
        $tabs['other']->label('Shared with you');

        return $tabs;
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return self::defaultTab();
    }

    /**
     * The list someone lands on: their own servers, or, while they own none, those shared with them. With neither, it is
     * their own, whose empty list says what to do next.
     */
    public static function defaultTab(): string
    {
        $user = user();

        return $user && !$user->accessibleServers()->where('owner_id', $user->id)->exists()
            && $user->accessibleServers()->whereNot('owner_id', $user->id)->exists() ? 'other' : 'my';
    }

    /** Filament knows a resource's pages by class: this one answers to the name of the page it stands in for. */
    protected static function resolveResourcePageName(): string
    {
        return ListServers::getResourcePageName();
    }
}
