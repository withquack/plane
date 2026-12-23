<?php
// Runs the list of servers in the local panel as a customer, as an administrator and as one with no server of their own,
// against a made-up Wings, and checks design's drawing of its switch (Whose, Pages/AllServers): everyone's servers are
// shown to nobody whose role doesn't reach them, whatever address they ask for; "/" leads to the list last chosen; a row
// says what is known and is found by what a customer gives; and a machine that doesn't answer holds nothing up. From
// .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/whose.php
// It leaves no user, role, node, egg or server behind.
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Enums\SubuserPermission;
use App\Models\Allocation;
use App\Models\Egg;
use App\Models\Node;
use App\Models\Role;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use QuackHost\Livery\Pages\AllServers;
use QuackHost\Livery\Whose;

config(['cache.default' => 'array', 'app.debug' => false]);
Illuminate\Support\Facades\Cache::setDefaultDriver('array');
$hot = tempnam(sys_get_temp_dir(), 'whose-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Illuminate\Support\Facades\Vite::useHotFile($hot);
register_shutdown_function(fn () => @unlink($hot));

// Each machine's Wings, by its host: what it is asked is counted, and one that is down doesn't answer.
$asked = [];
$down = [];
Http::fake(function ($request) use (&$asked, &$down) {
    $host = parse_url($request->url(), PHP_URL_HOST);
    $asked[$host] = ($asked[$host] ?? 0) + 1;
    if (in_array($host, $down, true)) {
        throw new ConnectionException('no answer');
    }
    $one = ['state' => 'running', 'utilization' => ['uptime' => 60000, 'memory_bytes' => 1, 'disk_bytes' => 1]];

    return Http::response(parse_url($request->url(), PHP_URL_PATH) === '/api/servers' ? Server::query()->pluck('uuid')->map(fn ($uuid) => ['configuration' => ['uuid' => $uuid]] + $one)->all() : $one);
});

$suffix = Str::lower(Str::random(6));
$results = $made = [];
$keep = function ($model) use (&$made) {
    $made[] = $model;

    return $model;
};
$person = fn (string $name) => $keep(User::factory()->create(['username' => "$name$suffix", 'email' => "$name-$suffix@example.com", 'timezone' => 'Europe/Oslo']));

// A page as someone opens it, each a request of its own.
$get = function (User $user, string $path, ?string $chosen = null) use ($app, $kernel) {
    Illuminate\Support\Facades\Context::flush();
    $app['auth']->forgetGuards();
    $app['session']->forgetDrivers();
    $app->forgetInstance('session.store');
    $app->forgetScopedInstances();
    Illuminate\Support\Facades\Facade::clearResolvedInstance('filament');
    $app['auth']->guard()->setUser($user->fresh());
    $request = Request::create($path, 'GET', [], $chosen === null ? [] : ['lv_list' => $chosen], [], ['HTTP_ACCEPT' => 'text/html']);
    $app->instance('request', $request);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return $response;
};
// Where an address leads: its path and what it asks for, or the number of its answer.
$to = function (...$with) use ($get) {
    $response = $get(...$with);
    $location = $response->headers->get('Location');

    return $location === null ? $response->getStatusCode() : (parse_url($location, PHP_URL_PATH) ?: '/') . (($query = parse_url($location, PHP_URL_QUERY)) ? "?$query" : '');
};
// The rows of everyone's list, by the server's name: the row's own HTML.
$rows = function (string $html) {
    preg_match_all('~<a [^>]*class="lv-all-row.*?</a>~s', $html, $found);

    return collect($found[0])->mapWithKeys(fn (string $row) => [html_entity_decode(trim(strip_tags(preg_match('~lv-all-name">\s*<span>(.*?)</span>~s', $row, $m) ? $m[1] : '?')), ENT_QUOTES) => $row]);
};

try {
    $customer = $person('customer');
    $marina = $person('marina');
    DB::table('livery_names')->insert(['user_id' => $marina->id, 'name' => "Marina O'Reyes"]);
    $admin = $person('admin');
    $admin->syncRoles(Role::getRootAdmin());
    $bare = $person('bare');
    $bare->syncRoles(Role::getRootAdmin());
    // A role that reaches nothing of others' servers, as one that only reads the logs.
    $clerk = $person('clerk');
    $clerk->syncRoles($keep(Role::create(['name' => "Clerk $suffix", 'guard_name' => 'web'])));

    $nodeOf = fn (string $name) => $keep(Node::factory()->create(['name' => $name, 'fqdn' => "$name-$suffix.test", 'scheme' => 'https', 'daemon_listen' => 8080, 'daemon_connect' => 8080, 'maintenance_mode' => false]));
    $near = $nodeOf('near');
    $far = $nodeOf('far');
    $egg = $keep(Egg::factory()->create(['name' => "Pond $suffix", 'tags' => [], 'features' => [], 'startup_commands' => ['Default' => 'run'], 'docker_images' => ['One' => 'one'], 'script_install' => '']));
    $port = 25600;
    $serverOf = function (User $who, string $name, Node $node, ?string $status = null) use ($egg, $keep, &$port) {
        $main = Allocation::factory()->create(['node_id' => $node->id, 'ip' => '10.0.0.1', 'ip_alias' => '203.0.113.77', 'port' => ++$port, 'server_id' => null]);
        $server = $keep(Server::factory()->create(['name' => $name, 'owner_id' => $who->id, 'node_id' => $node->id, 'egg_id' => $egg->id, 'allocation_id' => $main->id, 'status' => $status, 'installed_at' => now(), 'startup' => 'run', 'image' => 'one']));
        $main->update(['server_id' => $server->id]);

        return $server;
    };
    $mine = $serverOf($customer, 'Customer Corner', $near);
    $harbor = $serverOf($marina, 'Harbor Lights', $near);
    $oak = $serverOf($marina, 'Old Oak', $near, 'suspended');
    $away = $serverOf($marina, 'Far Away', $far);
    $roost = $serverOf($admin, 'Admin Roost', $near);
    $works = $serverOf($clerk, 'Clerk Works', $near);

    /* Who has a word of it --------------------------------------------------------------------------------------------- */

    $home = $get($customer, '/');
    $results['a customer\'s list is as it was, with no word of everyone\'s'] = $home->getStatusCode() === 200 && str_contains($home->getContent(), 'Customer Corner') && !str_contains($home->getContent(), 'lv-whose') && !str_contains($home->getContent(), 'Harbor Lights');
    $results['nor does the address or a choice in the browser give them one'] = $get($customer, '/all')->getStatusCode() === 403 && $to($customer, '/', 'all') === 200 && $to($customer, '/?list=yours') === 200;
    $results['nor to a role that reaches no server but their own'] = $get($clerk, '/all')->getStatusCode() === 403 && $to($clerk, '/', 'all') === 200 && !str_contains($get($clerk, '/')->getContent(), 'lv-whose');

    /* The one last chosen ---------------------------------------------------------------------------------------------- */

    $results['an administrator\'s home leads to their own until they choose'] = $to($admin, '/') === '/?list=yours';
    $results['and then to the one they chose'] = $to($admin, '/', 'all') === '/all' && $to($admin, '/', 'yours') === '/?list=yours' && $to($admin, '/', 'rubbish') === '/?list=yours';
    $results['each list is at its own address, whatever was chosen, so Back goes back to it'] = $to($admin, '/?list=yours', 'all') === 200 && $to($admin, '/all', 'yours') === 200;
    $yours = $get($admin, '/?list=yours')->getContent();
    $all = $get($admin, '/all', 'all')->getContent();
    $current = fn (string $html) => preg_match('~<a [^>]*aria-current="page"[^>]*>(Yours|All)</a>~', $html, $m) ? $m[1] : null;
    $results['the switch says which is shown'] = $current($yours) === 'Yours' && $current($all) === 'All' && str_contains($yours, 'Admin Roost') && !str_contains($yours, 'Harbor Lights');
    $results['and the goose leads to the one chosen'] = preg_match('~<a [^>]*href="[^"]*/all"[^>]*class="[^"]*lv-home~', $all) === 1 || preg_match('~href="[^"]*/all"[^>]*lv-home|lv-home[^>]*href="[^"]*/all"~', $all) === 1;
    $screen = $get($admin, "/server/$harbor->uuid_short/staff", 'all')->getContent();
    $results['in a server\'s menu, the way back says Servers to an administrator, and Your servers to its owner'] = preg_match('~lv-screen-menu-last">Servers</a>~', $screen) === 1 && preg_match('~lv-screen-menu-last">Your servers</a>~', $get($customer, "/server/$mine->uuid_short/staff")->getContent()) === 1;
    $nobody = $get($bare, '/all')->getContent();
    $results['one with no server of their own has everyone\'s, and no switch'] = $to($bare, '/') === '/all' && $to($bare, '/?list=yours') === '/all' && !str_contains($nobody, 'aria-label="Whose servers"') && str_contains($nobody, 'Harbor Lights') && str_contains($nobody, 'fi-header-heading');

    /* What a server runs ------------------------------------------------------------------------------------------------ */

    $given = function (string ...$permissions) use ($customer, $harbor) {
        Subuser::query()->where('user_id', $customer->id)->delete();
        Subuser::query()->create(['user_id' => $customer->id, 'server_id' => $harbor->id, 'permissions' => $permissions]);

        return Whose::changes($customer, $harbor->fresh());
    };
    $results['what a server runs is its owner\'s to change, and of whoever has that from them'] = Whose::changes($marina, $harbor) && !$given('websocket.connect', 'backup.restore') && $given('settings.reinstall') && !Whose::changes(null, $harbor);
    Subuser::query()->where('user_id', $customer->id)->delete();
    $results['one of us, whose role lets them, reads whose it is to do'] = $admin->can(SubuserPermission::SettingsReinstall, $harbor) && !Whose::changes($admin, $harbor) && Whose::changes($admin, $roost);

    /* Its rows ---------------------------------------------------------------------------------------------------------- */

    // A machine is counted on to answer at once once it has.
    cache()->put("livery.answers.$near->id", true, 600);
    cache()->put("livery.answers.$far->id", true, 600);
    $asked = [];
    $html = $get($admin, '/all')->getContent();
    $all = $rows($html);
    $ours = $all->keys()->intersect(['Admin Roost', 'Clerk Works', 'Customer Corner', 'Far Away', 'Harbor Lights', 'Old Oak'])->values()->all();
    $results['every server is there, by name'] = $ours === ['Admin Roost', 'Clerk Works', 'Customer Corner', 'Far Away', 'Harbor Lights', 'Old Oak'];
    $row = html_entity_decode($all['Harbor Lights'], ENT_QUOTES);
    $results['a row says its state, whose it is, where it is and what it runs, and opens its console'] = str_contains($row, '>Running<') && str_contains($row, "Marina O'Reyes's") && str_contains($row, '203.0.113.77:25602') && str_contains($row, "Pond $suffix") && str_contains($row, 'Up since') && str_contains($row, "/server/$harbor->uuid_short/console");
    $results['one suspended says so'] = str_contains($all['Old Oak'], '>Suspended<');
    preg_match('~data-find="([^"]*)"~', $all['Harbor Lights'], $found);
    $find = html_entity_decode($found[1] ?? '', ENT_QUOTES);
    $results['it is found by its name and address, and by its owner\'s name and email address'] = array_filter(['harbor lights', "marina o'reyes", "marina-$suffix@example.com", '203.0.113.77'], fn (string $words) => !str_contains($find, $words)) === [];
    $results['each machine is asked once, for all of its servers'] = ($asked["near-$suffix.test"] ?? 0) === 1 && ($asked["far-$suffix.test"] ?? 0) === 1;

    /* What it asks of the database -------------------------------------------------------------------------------------- */

    $calls = function (User $user, string $path) use ($get) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $get($user, $path);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $before = [$calls($admin, '/all'), $calls($customer, '/')];
    foreach (range(1, 5) as $each) {
        $serverOf($customer, "Customer Corner $each", $near);
    }
    $more = [$calls($admin, '/all') - $before[0], $calls($customer, '/') - $before[1]];
    // What was done to it last, and once more for one nothing was ever pressed for.
    $results['five servers more are ten calls more, in either list'] = max($more) <= 10 ?: ['before' => $before, 'more' => $more];

    /* A machine that doesn't answer -------------------------------------------------------------------------------------- */

    cache()->flush();
    $asked = [];
    $html = $get($admin, '/all')->getContent();
    $all = $rows($html);
    $results['one that has not answered lately is not waited for: its servers stand there, and are asked for after'] = $asked === [] && str_contains($html, 'wire:init="ask"') && !str_contains($all['Harbor Lights'], 'lv-tag') && str_contains($all['Old Oak'], '>Suspended<');
    $down = ["far-$suffix.test"];
    $app['auth']->guard()->setUser($admin->fresh());
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('app'));
    $page = Livewire\Livewire::test(AllServers::class)->call('ask');
    $all = $rows($page->html());
    $results['asked, the one that answers says how its servers are, and the other\'s can\'t be told'] = str_contains($all['Harbor Lights'], '>Running<') && str_contains(html_entity_decode($all['Far Away'], ENT_QUOTES), ">Can't tell right now<");
    cache()->forget("nodes.$far->id.unreachable");
    $asked = [];
    $html = $get($admin, '/all')->getContent();
    $results['and the silent one is not waited for the next time either'] = !isset($asked["far-$suffix.test"]) && str_contains($html, 'wire:init="ask"') && str_contains($rows($html)['Harbor Lights'], '>Running<');
} finally {
    foreach (array_reverse($made) as $model) {
        if ($model instanceof Server) {
            Allocation::where('server_id', $model->id)->update(['server_id' => null]);
        }
        if ($model instanceof User) {
            DB::table('livery_names')->where('user_id', $model->id)->delete();
            $model->syncRoles([]);
        }
        Illuminate\Database\Eloquent\Model::withoutEvents(fn () => $model->newQuery()->whereKey($model->getKey())->toBase()->delete());
    }
    Allocation::whereIn('node_id', array_filter([$near->id ?? null, $far->id ?? null]))->delete();
}

foreach ($results as $name => $ok) {
    echo ($ok === true ? 'ok    ' : 'FAIL  ') . $name . (is_bool($ok) ? '' : ': ' . json_encode($ok, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . PHP_EOL;
}
echo count(array_filter($results, fn (mixed $ok) => $ok === true)) . ' of ' . count($results) . PHP_EOL;
exit(array_filter($results, fn (mixed $ok) => $ok !== true) === [] ? 0 : 1);
