<?php
// What a page has for when nothing answers it any more, whose words are its script's (resources/js/still.js): the line under
// a server's name on each of its screens but the console, which has it at its log's foot, and the one under a list's title.
// And what makes that be noticed: a server's head asks how it is for as long as it is in sight, so one that crashed, or that
// somebody else started or stopped, is seen on every screen. In the local panel against a made-up Wings; in a browser
// it is tarmac's tests/rig/still.cjs. From .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/still.php
// It leaves no user, node, egg or server behind.
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Enums\ServerState;
use App\Enums\SubuserPermission as May;
use App\Models\ActivityLog;
use App\Models\Allocation;
use App\Models\DatabaseHost;
use App\Models\Egg;
use App\Models\Node;
use App\Models\Role;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use QuackHost\Livery\Livewire\ServerHead;
use QuackHost\Livery\Power;

config(['cache.default' => 'array', 'app.debug' => false, 'session.driver' => 'array']);
Illuminate\Support\Facades\Cache::setDefaultDriver('array');
$hot = tempnam(sys_get_temp_dir(), 'still-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Illuminate\Support\Facades\Vite::useHotFile($hot);
register_shutdown_function(fn () => @unlink($hot));

/* A made-up Wings ------------------------------------------------------------------------------------------------------- */

$wings = ['states' => [], 'away' => false, 'asked' => 0];
$named = ''; // as Wings names itself in each answer, without which the panel takes a refusal for no answer
Http::preventStrayRequests();
Http::fake(function ($request) use (&$wings, &$named) {
    if ($wings['away']) {
        throw new ConnectionException('Connection refused');
    }
    [$uuid, $action] = explode('/', preg_replace('#^/api/servers/?#', '', (string) parse_url($request->url(), PHP_URL_PATH)), 2) + ['', ''];
    $one = fn (string $uuid) => ['configuration' => ['uuid' => $uuid], 'state' => $wings['states'][$uuid] ?? 'offline', 'utilization' => ['uptime' => 60000, 'memory_bytes' => 0, 'disk_bytes' => 5000]];
    $wings['asked'] += $action === '' ? 1 : 0;

    return Http::response(match (true) {
        $uuid === '' => Server::query()->pluck('uuid')->map($one)->all(),
        $action === '' => $one($uuid),
        default => [],
    }, 200, ['User-Agent' => $named]);
});

/* Who asks, and what they see ------------------------------------------------------------------------------------------- */

$suffix = Str::lower(Str::random(6));
$results = $made = [];
$keep = function ($model) use (&$made) {
    $made[] = $model;

    return $model;
};
$person = fn (string $name) => $keep(User::factory()->create(['username' => "$name$suffix", 'email' => "$name-$suffix@example.com", 'timezone' => 'Europe/Oslo']));
$parts = FilamentView::getFacadeRoot();
$first = (fn () => $this->renderHooks)->call($parts);
// Each is a request of its own, as a browser's is.
$fresh = function (User $user) use ($app, $parts, $first) {
    Illuminate\Support\Facades\Context::flush();
    cache()->flush();
    $app['auth']->forgetGuards();
    $app['session']->forgetDrivers();
    $app->forgetInstance('session.store');
    $app->forgetInstance('redirect');
    $app->forgetScopedInstances();
    Illuminate\Support\Facades\Facade::clearResolvedInstance('filament');
    (fn () => $this->renderHooks = $first)->call($parts);
    $app['auth']->guard()->setUser($user->fresh());
};
/** A page: all of it, a server's head, and what its console's script is told about the log's files. */
$open = function (User $user, string $path) use ($app, $kernel, $fresh) {
    $fresh($user);
    $request = Request::create($path, 'GET', server: ['HTTP_ACCEPT' => 'text/html']);
    $app->instance('request', $request);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    $html = (string) preg_replace('/<!--.*?-->/s', '', (string) $response->getContent());
    preg_match('#wire:effects="([^"]*ticks: [^"]*)"#', $html, $effects);
    $script = implode((array) (json_decode(html_entity_decode($effects[1] ?? '', ENT_QUOTES), true)['scripts'] ?? []));

    return (object) [
        'status' => $response->getStatusCode(),
        'all' => $html,
        'head' => preg_match('#<header[^>]* class="lv-head.*?</header>#s', $html, $match) ? $match[0] : '',
        'logs' => preg_match('#logs: (.*?),\r?\n#', $script, $match) ? $match[1] : '',
    ];
};
/** The head by itself, as it is on a screen or on the console, with what it told the page under it as it last answered. */
$console = new class() extends ServerHead
{
    public function mount(): void
    {
        parent::mount();
        $this->onConsole = true;
    }
};
/** And on Settings, which stays open while the server is restored. */
$settings = new class() extends ServerHead
{
    public function mount(): void
    {
        parent::mount();
        $this->route = 'filament.server.pages.settings';
    }
};
$head = function (User $user, Server $server, bool $onConsole = false, bool $onSettings = false) use ($fresh, $console, $settings) {
    $fresh($user);
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant($server->fresh(), isQuiet: true);

    return Livewire::test($onConsole ? $console::class : ($onSettings ? $settings::class : ServerHead::class), ['server' => $server->fresh()]);
};
$told = fn ($head, string $event) => collect($head->effects['dispatches'] ?? [])->where('name', $event)->map(fn (array $one) => $one['params']['running'] ?? null)->values()->all();
$polls = fn ($head) => preg_match('#wire:poll\.(\S+)="(\w+)"#', $head->html(), $match) ? "$match[2] $match[1]" : '';
/** Asked again by itself fifteen seconds later, when what is known of its machine is asked for anew. */
$later = function ($head, Server $server) {
    cache()->forget("servers.$server->uuid.status");
    cache()->forget("nodes.$server->node_id.unreachable");

    return $head->call('glance');
};
$line = 'class="lv-still" role="status" wire:key="still" wire:ignore x-data x-text="$store.liveryStill?.says()"></';
/** The same in a server's head, as one of the things its line may say. */
$thing = str_replace('"lv-still"', '"lv-still lv-how-thing"', $line);

try {
    $owner = $person('gus');
    $staff = $person('pip');
    $admin = $person('robin');
    $admin->syncRoles(Role::getRootAdmin());
    $node = $keep(Node::factory()->create(['fqdn' => "wings-$suffix.test", 'scheme' => 'https', 'daemon_listen' => 8080, 'daemon_connect' => 8080, 'maintenance_mode' => false]));
    $named = "Pelican Wings/v1.0.0 (id:$node->daemon_token_id)";
    $egg = fn (string $name) => $keep(Egg::factory()->create(['name' => $name, 'tags' => ['minecraft'], 'features' => [], 'startup_commands' => ['Default' => 'run'], 'docker_images' => ['One' => 'one'], 'script_install' => '']));
    [$paper, $hytale] = [$egg('Paper'), $egg('Hytale')];
    config([
        "livery.games.$paper->uuid" => ['name' => 'Minecraft: Java Edition', 'port' => 25565, 'says' => 'own', 'saves' => 5, 'logs' => 'logs'],
        "livery.games.$hytale->uuid" => ['name' => 'Hytale', 'port' => 5520, 'says' => 'with'],
        'livery.status_url' => 'https://status.test',
    ]);
    Filament::setTenant(null, isQuiet: true);
    $server = function (string $name, Egg $egg, int $port) use ($keep, $node, $owner, $staff) {
        $main = Allocation::factory()->create(['node_id' => $node->id, 'ip' => '10.0.0.1', 'ip_alias' => '203.0.113.61', 'port' => $port, 'server_id' => null]);
        $made = $keep(Server::factory()->create(['name' => $name, 'owner_id' => $owner->id, 'node_id' => $node->id, 'egg_id' => $egg->id, 'allocation_id' => $main->id, 'memory' => 4096, 'disk' => 36864, 'status' => null, 'installed_at' => now()->subYear(), 'created_at' => now()->subYear(), 'startup' => 'run', 'image' => 'one', 'backup_limit' => 3, 'allocation_limit' => 2, 'database_limit' => 1]));
        $main->update(['server_id' => $made->id]);
        Subuser::query()->create(['user_id' => $staff->id, 'server_id' => $made->id, 'permissions' => ['websocket.connect', May::ControlConsole->value]]);

        return $made;
    };
    $island = $server('Goose Island', $paper, 25565);
    $zone = $server('Goose Zone', $hytale, 5520);
    $wings['states'] = [$island->uuid => 'running', $zone->uuid => 'running'];
    // Where its databases are made, without which Settings has none to make.
    $keep(DatabaseHost::factory()->create(['name' => "host-$suffix"]))->nodes()->attach($node);
    $at = "/server/$island->uuid_short";

    /* Where it is said ------------------------------------------------------------------------------------------------------ */

    foreach (['files', 'schedules', 'staff', 'settings'] as $screen) {
        $page = $open($owner, "$at/$screen");
        $results["$screen has the line for it in the server's head, once, with nothing in it"] = $page->status === 200 && substr_count($page->all, 'class="lv-still') === 1 && str_contains($page->head, "<span $thing") ?: "$page->status $page->head";
        $results["and $screen asks how the server is for as long as it is in sight"] = str_contains($page->head, 'wire:poll.15s="glance"') ?: $page->head;
    }
    $results['what is pressed on Settings has its own line for that there is no answer'] = str_contains($page->all, 'id="port-hint" role="status" data-answer') && str_contains($page->all, 'id="database-hint" role="status" data-answer');

    $page = $open($owner, "$at/console");
    $results['the console has it at its log\'s foot instead, hidden until something is wrong'] = !str_contains($page->all, 'class="lv-still') && (bool) preg_match('#<div role="status" wire:ignore>\s*<div class="lv-log-foot" data-still hidden>#', $page->all);
    $results['before all else that stands there'] = strpos($page->all, 'data-still') < strpos($page->all, 'data-almost-full') && strpos($page->all, 'data-still') > strpos($page->all, 'lv-log-newest');
    $results['with the way to whether the fault is ours'] = str_contains($page->all, '<span data-fault> <a href="https://status.test" class="lv-link">Service Status</a> says whether the fault is ours.</span>');
    $results['its head asks for nothing by itself, as the server\'s machine tells it'] = !str_contains($page->head, 'wire:poll') ?: $page->head;
    config(['livery.status_url' => null]);
    $results['where there is no such page, it isn\'t spoken of'] = !str_contains($all = $open($owner, "$at/console")->all, 'data-fault') && str_contains($all, 'data-still') && !str_contains($all, 'Service Status');
    config(['livery.status_url' => 'https://status.test']);

    // Quietly, as another plugin may tell a head that looks within the same second that the server is back.
    $island->forceFill(['status' => ServerState::Suspended])->saveQuietly();
    $page = $open($owner, "$at/console");
    $results['a console whose log has nothing more to come says it in the head, as any other screen'] = $page->status === 200 && str_contains($page->head, "<span $thing") && !str_contains($page->all, 'data-still') ?: "$page->status $page->head";
    $island->forceFill(['status' => null])->saveQuietly();

    $lists = ['servers' => $open($owner, '/'), 'everyone\'s servers' => $open($admin, '/all'), 'API keys' => $open($owner, '/api-keys')];
    foreach ($lists as $name => $page) {
        $results["the list of $name has it right under its title"] = $page->status === 200 && substr_count($page->all, 'class="lv-still"') === 1 && preg_match('#class="[^"]*fi-page-content[^"]*"[^>]*>\s*<p (.*?)</p>#s', $page->all, $match) === 1 && "$match[1]</" === $line ?: "$page->status " . substr($page->all, (int) strpos($page->all, 'lv-still') - 300, 500);
    }

    /* What the log had meanwhile -------------------------------------------------------------------------------------------- */

    $results['what a console had no connection for is in the server\'s log files, where its game keeps any'] = ($logs = $open($owner, "$at/console")->logs) === "'logs'" ?: $logs;
    $results['which nobody is told of who may not read them'] = ($logs = $open($staff, "$at/console")->logs) === 'null' ?: $logs;
    $may = Subuser::query()->where('server_id', $island->id)->where('user_id', $staff->id)->first();
    $may->update(['permissions' => [...$may->permissions, May::FileRead->value]]);
    $results['nor who may see what there is, and not what is in it'] = ($logs = $open($staff, "$at/console")->logs) === 'null' ?: $logs;
    $may->update(['permissions' => [...$may->permissions, May::FileReadContent->value]]);
    $results['but who may do both is'] = ($logs = $open($staff, "$at/console")->logs) === "'logs'" ?: $logs;
    $results['and where there are none, it names none'] = ($logs = $open($owner, "/server/$zone->uuid_short/console")->logs) === 'null' ?: $logs;

    /* What the head asks for by itself -------------------------------------------------------------------------------------- */

    $page = $head($owner, $island);
    $wings['asked'] = 0;
    $page->call('glance')->call('glance');
    $results['asked again, it goes by what was known of the server some seconds ago, as the lists do'] = $wings['asked'] === 0 && $told($page, 'livery-settled') === [] ?: "$wings[asked] asked";
    $page->call('look');
    $results['and asks its machine where something goes on'] = $wings['asked'] > 0;

    $page = $later($head($owner, $island), $island);
    $results['nothing is said of one that goes on as it was'] = $told($page, 'livery-settled') === [] && $polls($page) === 'glance 15s' ?: $polls($page);
    $wings['states'][$island->uuid] = 'offline';
    $page = $later($page, $island);
    $results['one that went down in between is shown so, and what is under the head hears of it'] = $told($page, 'livery-settled') === [false] && str_contains($page->html(), '>Stopped<') ?: json_encode($told($page, 'livery-settled')) . $page->html();
    $results['and once more a moment later, as only then it is known whether it crashed'] = $polls($page) === 'look 2s' && $told($page->call('look'), 'livery-settled') === [false] ?: $polls($page);
    $results['then it is asked as before'] = $told($later($page, $island), 'livery-settled') === [] && $polls($page) === 'glance 15s' ?: $polls($page);
    $wings['states'][$island->uuid] = 'running';
    $results['one somebody else started is shown so too'] = $told($later($page, $island), 'livery-settled') === [true] && str_contains($page->html(), '>Running<') && $polls($page) === 'glance 15s' ?: json_encode($told($page, 'livery-settled')) . $polls($page);
    $wings['states'][$island->uuid] = 'stopping';
    $results['while one stops it is asked for every two seconds'] = $told($later($page, $island), 'livery-settled') === [] && $polls($page) === 'look 2s' ?: $polls($page);
    $wings['states'][$island->uuid] = 'offline';
    $results['and how that ended is said once'] = $told($page->call('look'), 'livery-settled') === [false] && $told($page->call('look'), 'livery-settled') === [false] && $told($later($page, $island), 'livery-settled') === [] ?: json_encode($told($page, 'livery-settled'));

    $page = $later($head($owner, $island, onSettings: true), $island);
    $island->update(['status' => ServerState::RestoringBackup]);
    $results['one that is down and is restored by somebody else goes neither up nor down for it, and the screen hears of it'] = $told($later($page, $island), 'livery-settled') === [false] && $polls($page) === 'look 5s' ?: json_encode($told($page, 'livery-settled')) . $polls($page);
    $results['and the menu, most of whose screens are closed then'] = $told($page, 'refresh-topbar') === [null] ?: json_encode($page->effects['dispatches'] ?? []);
    $results['once, however long that takes'] = $told($page->call('look'), 'livery-settled') === [] && $told($page, 'refresh-topbar') === [] ?: json_encode($page->effects['dispatches'] ?? []);
    $island->update(['status' => null]);
    $results['and again once it is over'] = $told($page->call('look'), 'livery-settled') === [false] && $told($page, 'refresh-topbar') === [null] && $polls($page) === 'glance 15s' ?: json_encode($told($page, 'livery-settled')) . $polls($page);
    $done = null;
    Power::doneFrom(function (Server $server) use (&$done, $island) {
        return $server->is($island) ? $done : null;
    });
    $page = $later($head($owner, $island, onSettings: true), $island);
    $done = [now(), 'Restored at 01:34'];
    $results['also where all of it was between two looks'] = $told($later($page, $island), 'livery-settled') === [false] ?: json_encode($told($page, 'livery-settled'));
    // It is told by the second.
    sleep(1);
    $later($page, $island);
    sleep(1);
    $results['and not of what was done before that'] = $told($later($page, $island), 'livery-settled') === [] && $told($later($head($owner, $island, onSettings: true), $island), 'livery-settled') === [] ?: json_encode($told($page, 'livery-settled'));
    $done = null;
    $page = $later($head($owner, $island), $island);
    $island->update(['status' => ServerState::RestoringBackup]);
    $results['a screen that closes for it isn\'t told, and leads to the console'] = $told($later($page, $island), 'livery-settled') === [] && str_contains((string) ($page->effects['redirect'] ?? ''), "$at/console") ?: json_encode($page->effects['redirect'] ?? null);
    $island->update(['status' => null]);

    /* Its machine out of reach ---------------------------------------------------------------------------------------------- */

    $wings['states'][$island->uuid] = 'running';
    $page = $head($owner, $island);
    $wings['away'] = true;
    $results['that its machine doesn\'t answer is no change of the server\'s'] = $told($later($page, $island), 'livery-settled') === [] && $polls($page) === 'glance 15s' && !str_contains($page->html(), '>Stopped<') ?: json_encode($told($page, 'livery-settled'));
    $wings['away'] = false;
    $results['nor is it once it does again, with the server as it was'] = $told($later($page, $island), 'livery-settled') === [] && str_contains($page->html(), '>Running<') ?: json_encode($told($page, 'livery-settled'));
    $wings['away'] = true;
    $later($page, $island);
    [$wings['away'], $wings['states'][$island->uuid]] = [false, 'offline'];
    $results['but one that isn\'t as it was is said'] = $told($later($page, $island), 'livery-settled') === [false] ?: json_encode($told($page, 'livery-settled'));

    $wings['states'][$island->uuid] = 'running';
    $page = $head($owner, $island, onConsole: true);
    $results['the console asks for nothing while its machine tells it'] = $polls($page) === '' ?: $polls($page);
    $wings['away'] = true;
    cache()->forget("servers.$island->uuid.status");
    $page->call('look');
    $results['once that doesn\'t answer, its part for commands is told, and it is asked again'] = count($told($page, 'console-status')) === 1 && $polls($page) === 'glance 15s' ?: json_encode($page->effects['dispatches'] ?? []) . $polls($page);
    $results['that is said once'] = $told($later($page, $island), 'console-status') === [] ?: json_encode($page->effects['dispatches'] ?? []);
    $all = html_entity_decode($open($owner, "$at/console")->all, ENT_QUOTES);
    $results['and where commands go in it says what they wait for'] = str_contains($all, "Commands go in once the server's machine answers.");
    $wings['away'] = false;
    $results['and once it is there again, it is told so too, and asks for nothing more'] = count($told($later($page, $island), 'console-status')) === 1 && $polls($page) === '' ?: json_encode($page->effects['dispatches'] ?? []) . $polls($page);
    $wings['states'][$island->uuid] = 'offline';
    $page->dispatch('console-status', state: 'offline');
    $results['what its log says is said there, and not by the head as well'] = $told($page, 'livery-settled') === [] ?: json_encode($told($page, 'livery-settled'));
} finally {
    $app['auth']->forgetGuards();
    foreach (array_reverse($made) as $model) {
        if ($model instanceof Server) {
            ActivityLog::query()->whereHas('subjects', fn ($query) => $query->where('subject_id', $model->id)->where('subject_type', $model->getMorphClass()))->toBase()->delete();
            Subuser::query()->where('server_id', $model->id)->delete();
            $model->allocations()->update(['server_id' => null]);
            $model->update(['allocation_id' => null]);
        }
        if ($model instanceof Node) {
            $model->allocations()->delete();
        }
        if ($model instanceof User) {
            $model->syncRoles([]);
        }
        $model->delete();
    }
}
foreach ($results as $name => $ok) {
    echo $ok === true ? 'ok   ' : 'FAIL ', $name, $ok === true || $ok === false ? '' : ": $ok", "\n";
}
exit(in_array(false, array_map(fn ($ok) => $ok === true, $results), true) ? 1 : 0);
