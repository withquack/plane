<?php
// Runs Activity on Staff in the local panel (Acts, Pages/ServerStaff): an upload is one line, however many files it was and
// whenever their machine tells of each of them, and what else was done to the server is under it, not thousands of lines down.
// What came some other way, as by a program with a key, is a line for each run of it, and nothing else is left out. From
// .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/acts.php
// It leaves no user, node, egg or server behind.
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Enums\SubuserPermission;
use App\Models\ActivityLog;
use App\Models\Allocation;
use App\Models\Egg;
use App\Models\Node;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Livewire\Livewire;
use QuackHost\Livery\Pages\ServerStaff;
use QuackHost\Livery\People;

config(['cache.default' => 'array', 'app.debug' => false, 'session.driver' => 'array', 'livery.account_url' => null, 'livery.company' => null]);
Cache::setDefaultDriver('array');
$hot = tempnam(sys_get_temp_dir(), 'acts-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Vite::useHotFile($hot);
register_shutdown_function(fn () => @unlink($hot));
$logged = [];
Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
    if (in_array($event->level, ['error', 'critical', 'alert', 'emergency'], true)) {
        $logged[] = $event->message;
    }
});
Http::fake();

$suffix = Str::lower(Str::random(6));
$people = $results = [];
$person = function (string $name) use (&$people, $suffix) {
    $user = $people[] = User::factory()->create(['username' => strtolower($name) . $suffix, 'email' => strtolower($name) . "-$suffix@example.com", 'timezone' => 'UTC']);
    People::keep($user, $name);

    return $user;
};
$start = Carbon::parse('2026-12-20 12:00:00', 'UTC');
$pond = null;
/** What was done, so many seconds after the start, one row each time it is asked for. */
$did = function (int $at, User $who, string $event, array $properties = [], int $times = 1) use (&$pond, $start) {
    DB::transaction(function () use ($at, $who, $event, $properties, $times, &$pond, $start) {
        for ($i = 0; $i < $times; $i++) {
            $id = DB::table('activity_logs')->insertGetId(['event' => $event, 'ip' => '203.0.113.9', 'properties' => json_encode($event === 'server:file.uploaded' ? $properties + ['directory' => '/plugins', 'file' => "file-$at-$i.yml"] : (object) $properties), 'actor_id' => $who->id, 'actor_type' => $who->getMorphClass(), 'timestamp' => $start->copy()->addSeconds($at)->toDateTimeString()]);
            DB::table('activity_log_subjects')->insert(['activity_log_id' => $id, 'subject_id' => $pond->id, 'subject_type' => $pond->getMorphClass()]);
        }
    });
};
$told = fn (int $at, User $who, int $times, array $properties = []) => $did($at, $who, 'server:file.uploaded', $properties, $times);
$came = fn (int $at, User $who, int $files, string $to = '/plugins') => $did($at, $who, 'server:files.uploaded', ['directory' => $to, 'files' => array_map(fn (int $i) => "file-$i.yml", range(1, $files))]);
$clear = function () use (&$pond) {
    DB::table('activity_logs')->whereIn('id', DB::table('activity_log_subjects')->where('subject_id', $pond->id)->where('subject_type', $pond->getMorphClass())->pluck('activity_log_id'))->delete();
};
/** Staff as someone has it: a page of its own. */
$staff = function (User $who) use ($app, &$pond) {
    $app['auth']->forgetGuards();
    $app->forgetScopedInstances();
    $app['auth']->guard()->setUser($who->fresh());
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant($pond->fresh(), isQuiet: true);
    Filament::bootCurrentPanel();

    return Livewire::test(ServerStaff::class);
};
/** The lines of Activity: who and what, and whether there is more. */
$lines = function ($page): array {
    preg_match_all('~<div class="lv-row lv-act-row"[^>]*>(.*?)</div>~s', $page->html(), $rows);
    $said = array_map(fn (string $row) => preg_replace('~^\S\s+~u', '', trim(preg_replace('~\s+~', ' ', html_entity_decode(strip_tags(preg_replace('~<span class="lv-helper">.*?</span>~s', '', $row)))))), $rows[1]);

    return [...$said, ...(str_contains($page->html(), 'wire:click="older"') ? ['Show older'] : [])];
};
$is = fn (array $has, array $wants) => $has === $wants ?: $has;

try {
    [$gus, $mallory] = array_map($person, ['Gus', 'Mallory']);
    $node = Node::factory()->create(['fqdn' => "acts-$suffix.test", 'daemon_listen' => 8080, 'maintenance_mode' => false]);
    $egg = Egg::factory()->create(['name' => "Pond $suffix", 'tags' => [], 'features' => [], 'startup_commands' => ['Default' => 'run'], 'docker_images' => ['One' => 'one'], 'script_install' => '']);
    $place = Allocation::factory()->create(['node_id' => $node->id, 'ip' => '10.0.0.1', 'port' => 25565, 'server_id' => null]);
    $pond = Server::factory()->create(['name' => 'The Pond', 'owner_id' => $gus->id, 'node_id' => $node->id, 'egg_id' => $egg->id, 'allocation_id' => $place->id, 'status' => null, 'installed_at' => now(), 'startup' => 'run', 'image' => 'one']);
    Subuser::query()->create(['server_id' => $pond->id, 'user_id' => $mallory->id, 'permissions' => [SubuserPermission::ActivityRead->value, SubuserPermission::UserRead->value]]);

    /* On Files ------------------------------------------------------------------------------------------------------------------ */

    $did(0, $mallory, 'server:power.restart');
    $came(60, $gus, 1);
    $told(90, $gus, 1);
    $results['one file sent up on Files is one line'] = $is($lines($staff($gus)), ['Gus uploaded /plugins/file-1.yml', 'Mallory restarted the server']);

    $clear();
    $did(0, $mallory, 'server:power.restart');
    foreach ([60, 120, 180] as $at) {
        $told($at, $gus, 100);
    }
    $results['a folder on its way is one line, with how many are there by now'] = $is($lines($staff($gus)), ['Gus uploaded 300 files', 'Mallory restarted the server']);
    $came(200, $gus, 312);
    $results['which says where to once all of it is there'] = $is($lines($staff($gus)), ['Gus uploaded 12 files', 'Gus uploaded 312 files to /plugins/', 'Mallory restarted the server']) !== true
        && $is($lines($staff($gus)), ['Gus uploaded 312 files to /plugins/', 'Mallory restarted the server']);
    $told(240, $gus, 12);
    $results['and is that one line still when their machine has told of the last of them'] = $is($lines($staff($gus)), ['Gus uploaded 312 files to /plugins/', 'Mallory restarted the server']);

    $clear();
    foreach ([100 => '/plugins', 101 => '/mods', 102 => '/world'] as $at => $to) {
        $came($at, $gus, 40, $to);
    }
    $told(130, $gus, 100);
    $told(190, $gus, 20);
    $results['what went to three folders is three lines, and no more'] = $is($lines($staff($gus)), ['Gus uploaded 40 files to /world/', 'Gus uploaded 40 files to /mods/', 'Gus uploaded 40 files to /plugins/']);

    $clear();
    $came(100, $gus, 30);
    $came(110, $mallory, 20, '/mods');
    $told(120, $gus, 30);
    $told(120, $mallory, 20);
    $results['two people at once have a line each'] = $is($lines($staff($gus)), ['Mallory uploaded 20 files to /mods/', 'Gus uploaded 30 files to /plugins/']);

    /* Some other way ------------------------------------------------------------------------------------------------------------- */

    $clear();
    $told(0, $gus, 100);
    $did(30, $mallory, 'server:power.restart');
    $told(60, $gus, 100);
    $told(120, $gus, 50);
    $told(180, $mallory, 1);
    $results['a program\'s, which Files tells nothing of, is a line for each run of it'] = $is($lines($staff($gus)), ['Mallory uploaded /plugins/file-180-0.yml', 'Gus uploaded 150 files', 'Mallory restarted the server', 'Gus uploaded 100 files']);

    $clear();
    $came(0, $gus, 5);
    $told(30, $gus, 5);
    $told(1200, $gus, 7);
    $results['a program\'s after an upload on Files is a line of its own'] = $is($lines($staff($gus)), ['Gus uploaded 7 files', 'Gus uploaded 5 files to /plugins/']);

    $clear();
    $told(0, $gus, 6);
    $came(20000, $gus, 5);
    $results['one that their machine never told of takes none of those from hours before'] = $is($lines($staff($gus)), ['Gus uploaded 5 files to /plugins/', 'Gus uploaded 6 files']);

    $clear();
    $came(0, $gus, 3);
    $told(20, $gus, 3);
    $told(25, $gus, 4);
    $results['of what a program sends right after, as many as Files told of are its own'] = $is($lines($staff($gus)), ['Gus uploaded 4 files', 'Gus uploaded 3 files to /plugins/']);

    /* However many ----------------------------------------------------------------------------------------------------------------- */

    $clear();
    foreach (range(1, 14) as $i) {
        $did($i, $mallory, 'server:console.command', ['command' => "say $i"]);
    }
    $told(100, $gus, 1500);
    $told(160, $gus, 1400);
    $came(200, $gus, 3000);
    $told(220, $gus, 100);
    $page = $staff($gus);
    $first = $lines($page);
    $results['under a folder of 3,000 is what was done before it, on the first page'] = count($first) === 11 && $first[0] === 'Gus uploaded 3000 files to /plugins/' && str_contains($first[1], 'say 14') && str_contains($first[9], 'say 6') && $first[10] === 'Show older' ?: $first;
    $page->call('older');
    $all = $lines($page);
    $results['and Show older has the rest, with nothing twice or left out'] = count($all) === 15 && array_slice($all, 0, 10) === array_slice($first, 0, 10) && str_contains($all[14], 'say 1') && !in_array('Show older', $all, true) ?: $all;
    $goes = collect($page->effects['dispatches'] ?? [])->firstWhere('name', 'livery-go-to');
    preg_match_all('~id="(act-\d+)"~', $page->html(), $ids);
    $results['with the focus on the first of those it brought, as the button is gone'] = ($goes['params']['id'] ?? null) === $ids[1][10] ?: [$goes, $ids[1]];

    $clear();
    $did(0, $mallory, 'server:power.restart');
    $told(100, $gus, 700);
    foreach (range(1, 12) as $i) {
        $did(200 + $i, $mallory, 'server:console.command', ['command' => "say $i"]);
    }
    $page = $staff($gus);
    $page->call('older');
    $results['a run is counted whole, however far back it goes'] = array_slice($lines($page), -2) === ['Gus uploaded 700 files', 'Mallory restarted the server'] ?: $lines($page);

    // As a plugin does that sends one big file as many small ones, which nobody chose nor knows of.
    $clear();
    $did(0, $mallory, 'server:power.restart');
    $told(10, $gus, 60, ['directory' => '/.pieces']);
    ActivityLog::addGlobalScope('pieces', fn ($rows) => $rows->where('activity_logs.properties', 'not like', '%.pieces%'));
    $page = $staff($gus);
    $none = $lines($page);
    $told(20, $gus, 60, ['directory' => '/.pieces']);
    $page->call('look');
    $results['what another plugin leaves out of Activity is in no line, nor counted'] = $is($none, ['Mallory restarted the server']) === true && $page->get('news') === 0 ?: [$none, $page->get('news')];
    ActivityLog::addGlobalScope('pieces', fn ($rows) => $rows);

    $clear();
    $results['with nothing done, it says so'] = str_contains($staff($gus)->html(), 'Nothing yet.');

    /* What comes while it is open ------------------------------------------------------------------------------------------------- */

    $did(0, $mallory, 'server:power.restart');
    $came(10, $gus, 3);
    $page = $staff($gus);
    $was = $lines($page);
    $page->call('look');
    $results['nothing has come yet, and nothing is said'] = $page->get('news') === 0;
    $told(40, $gus, 3);
    $page->call('look');
    $results['nor is what their machine tells of files that are there already'] = $page->get('news') === 0 ?: $page->get('news');
    $did(50, $mallory, 'server:power.stop');
    $told(60, $mallory, 40);
    $page->call('look');
    $results['what somebody does since is counted, an upload as one'] = $page->get('news') === 2 ?: $page->get('news');
    $results['and moves no row'] = $is($lines($page), $was);
    $page->call('show');
    $results['Show has it with the rest, from the top'] = $is($lines($page), ['Mallory uploaded 40 files', 'Mallory stopped the server', ...$was]);
    $results['says no more of it, and gives the title the focus'] = $page->get('news') === 0 && (collect($page->effects['dispatches'] ?? [])->firstWhere('name', 'livery-go-to')['params']['id'] ?? null) === 'activity-title';

    $did(70, $mallory, 'server:power.start');
    $page->call('look');
    $page->call('toggle', ServerStaff::row($mallory->email), 'power', true);
    $now = $lines($page);
    $results['what they do here is first there at once, and what has come is with it'] = count($now) === 6 && str_starts_with($now[0], 'Gus ') && $now[1] === 'Mallory started the server' && $page->get('news') === 0 ?: $now;
    // A press and the page's own look may go in one request, in either order.
    foreach (['a look asked for with a press' => [0, 1], 'or a press with a look' => [1, 0]] as $what => $order) {
        $before = count($lines($page));
        $did(75, $mallory, 'server:power.restart');
        $both = [['method' => 'toggle', 'params' => [ServerStaff::row($mallory->email), 'power', $order[0] === 1]], ['method' => 'look', 'params' => [], 'metadata' => ['type' => 'poll']]];
        $page->update(calls: array_map(fn (int $i) => $both[$i] + ['metadata' => [], 'path' => ''], $order));
        $has = $lines($page);
        $results["$what leaves what the press did in sight, and counts nothing"] = count($has) === $before + 2 && $page->get('news') === 0 ?: [$has, $page->get('news')];
    }
    $now = $lines($page);
    $page->call('askRemove', ServerStaff::row($mallory->email));
    $did(80, $mallory, 'server:power.kill');
    $page->call('hush');
    $results['a question asked and closed again brings nothing'] = $is($lines($page), $now);

    $clear();
    foreach (range(1, 25) as $i) {
        $did($i, $mallory, 'server:console.command', ['command' => "say $i"]);
    }
    $page = $staff($gus);
    foreach (range(26, 28) as $i) {
        $did($i, $mallory, 'server:console.command', ['command' => "say $i"]);
    }
    $page->call('older');
    $twenty = $lines($page);
    $results['Show older brings what was under it, and none of what has come'] = count($twenty) === 21 && str_contains($twenty[0], 'say 25') && str_contains($twenty[19], 'say 6') ?: $twenty;

    $reads = Subuser::query()->where('server_id', $pond->id)->sole();
    $reads->forceFill(['permissions' => [SubuserPermission::UserRead->value]])->saveQuietly();
    $none = $staff($mallory);
    $did(29, $gus, 'server:console.command', ['command' => 'say 29']);
    $results['who may not read it has none of it, nor how many there are'] = !str_contains($none->html(), 'activity-title') && !str_contains($none->html(), 'wire:poll') && $none->call('look')->get('news') === 0 && (bool) $staff($mallory)->call('show')->assertForbidden();

    $results['nothing logged an error'] = $logged === [];
} catch (Throwable $e) {
    $results['the run stopped: ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine()] = false;
} finally {
    $app['auth']->forgetGuards();
    if ($pond) {
        $clear();
        Subuser::query()->where('server_id', $pond->id)->toBase()->delete();
        Illuminate\Database\Eloquent\Model::withoutEvents(fn () => Server::query()->whereKey($pond->id)->toBase()->delete());
    }
    Allocation::query()->where('node_id', $node->id ?? 0)->toBase()->delete();
    foreach ([$egg ?? null, $node ?? null] as $made) {
        $made?->newQuery()->whereKey($made->id)->toBase()->delete();
    }
    foreach ($people as $user) {
        ActivityLog::query()->where('actor_id', $user->id)->toBase()->delete();
        $user->delete();
    }
}

foreach ($results as $name => $ok) {
    echo ($ok === true ? 'ok    ' : 'FAIL  ') . $name . (is_bool($ok) ? '' : ': ' . json_encode($ok, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . PHP_EOL;
}
foreach (array_slice(array_unique($logged), 0, 5) as $line) {
    echo "      $line" . PHP_EOL;
}
echo count(array_filter($results, fn (mixed $ok) => $ok === true)) . ' of ' . count($results) . PHP_EOL;
exit(array_filter($results, fn (mixed $ok) => $ok !== true) === [] ? 0 : 1);
