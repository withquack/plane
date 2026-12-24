<?php

namespace QuackHost\Livery\Pages;

use Filament\Pages\Page;
use QuackHost\Livery\Requests;

/**
 * What an API key can ask: every request a program can send with one, said in words first, in the order of a server's tabs
 * (Requests). The API keys lead to it, and QuackVault's guide on how to use one does, by the address the panel's own page on
 * this had.
 *
 * A row opens to what its request takes and what comes back, and does so by itself: the browser's own search finds what is in a
 * closed one and opens it, as a link to it does, and it needs no script. Nothing is sent from here: a request is tried from
 * where it is to be used.
 */
class ApiRequests extends Page
{
    protected string $view = 'livery::api-requests';

    protected static ?string $slug = 'api-keys/requests';

    protected static ?string $title = 'What an API key can ask';

    protected static bool $shouldRegisterNavigation = false;

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        // The first server of its reader's own list, so what the example says is theirs to run.
        $server = user()->directAccessibleServers()->orderBy('servers.name')->first(['servers.id', 'servers.uuid_short', 'servers.name']);
        $within = (int) config('http.rate_limit.client_period');

        return [
            'groups' => Requests::groups(),
            'address' => Requests::address(),
            'server' => $server?->uuid_short ?? '1a2b3c4d',
            'name' => $server?->name,
            'often' => config('http.rate_limit.client') . ' times ' . ($within === 1 ? 'a minute' : "in $within minutes"),
        ];
    }
}
