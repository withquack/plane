<?php
// Follows a server that its machine started again by itself after a crash in the local panel, against a made-up Wings and a
// made-up plugin that hears of crashes (Recovery::from), as design's drawing has it (?crash=back): the line under its name
// says so for as long as it runs, each of its screens leads to why, and its console says why, and what helps, at the log's
// foot. From .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/recovered.php
// It leaves no user, node, egg or server behind.
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Enums\ServerState;
use App\Models\ActivityLog;
use App\Models\Allocation;
use App\Models\Egg;
use App\Models\Node;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Livewire;
use QuackHost\Livery\Livewire\Recovered;
use QuackHost\Livery\Power;
use QuackHost\Livery\Recaller;
use QuackHost\Livery\Recovery;
use QuackHost\Livery\Slow;
use QuackHost\Livery\Ticker;
use QuackHost\Livery\Ticks;

config(['cache.default' => 'array', 'app.debug' => false, 'session.driver' => 'array']);
Illuminate\Support\Facades\Cache::setDefaultDriver('array');
$hot = tempnam(sys_get_temp_dir(), 'recovered-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Illuminate\Support\Facades\Vite::useHotFile($hot);
register_shutdown_function(fn () => @unlink($hot));

/* A made-up Wings, and made-up plugins that hear of crashes and of ticks -------------------------------------------------- */

// Half past one, on the clock of who has the server; it crashed at 01:22 and has run since 01:23.
$now = Carbon::parse('2026-12-20 00:30:00', 'UTC');
$at = Carbon::parse('2026-12-20 00:22:14', 'UTC');
Carbon::setTestNow($now);
$states = [];
Http::preventStrayRequests();
Http::fake(function ($request) use (&$states) {
    [$uuid, $action] = explode('/', preg_replace('#^/api/servers/?#', '', (string) parse_url($request->url(), PHP_URL_PATH)), 2) + ['', ''];
    $one = fn (string $uuid) => ['configuration' => ['uuid' => $uuid], 'state' => $states[$uuid] ?? 'offline', 'utilization' => ['uptime' => 7 * 60 * 1000, 'memory_bytes' => 0, 'disk_bytes' => 5000]];

    return Http::response(match (true) {
        $uuid === '' => Server::query()->pluck('uuid')->map($one)->all(),
        $action === '' => $one($uuid),
        default => [],
    });
});

$recaller = new class() implements Recaller
{
    public ?Recovery $had = null;

    /** @var ?callable what comes of a look */
    public $finds = null;

    public int $looks = 0;

    public function of(Server $server, ?User $user): ?Recovery
    {
        return $this->had;
    }

    public function look(Server $server): void
    {
        $this->looks++;
        $this->had = $this->finds === null ? $this->had : ($this->finds)();
    }
};
$ticker = new class() implements Ticker
{
    public ?Slow $slow = null;

    public function follow(Server $server, ?User $user): ?array
    {
        return ['address' => 'https://wings.test:8445/servers/a?until=1&key=b', 'known' => true];
    }

    public function slow(Server $server): bool
    {
        return $this->slow !== null;
    }

    public function of(Server $server, ?User $user): ?Slow
    {
        return $this->slow;
    }

    public function look(Server $server): void {}

    public function do(Server $server, User $user): array
    {
        return ['said' => [], 'refusal' => null];
    }
};

/* Who asks, and what they see ------------------------------------------------------------------------------------------- */

$suffix = Str::lower(Str::random(6));
$results = $made = [];
$keep = function ($model) use (&$made) {
    $made[] = $model;

    return $model;
};
$parts = FilamentView::getFacadeRoot();
$first = (fn () => $this->renderHooks)->call($parts);
// Each is a request of its own, as a browser's is.
$fresh = function (User $user) use ($app, $parts, $first) {
    Illuminate\Support\Facades\Context::flush();
    cache()->flush();
    $app['auth']->forgetGuards();
    $app['session']->forgetDrivers();
    $app->forgetInstance('session.store');
    $app->forgetScopedInstances();
    Illuminate\Support\Facades\Facade::clearResolvedInstance('filament');
    (fn () => $this->renderHooks = $first)->call($parts);
    $app['auth']->guard()->setUser($user->fresh());
};
$bare = fn (string $html) => str_replace("\u{00A0}", ' ', (string) preg_replace('/<!--.*?-->/s', '', $html));
$text = fn (string $html) => trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(preg_replace('#<script.*?</script>#s', '', $html)), ENT_QUOTES)));
/** What the part at the log's foot has: what it says, whether it is quiet, when it crashed, and its lines for the log. */
$its = function (string $html) use ($text): object {
    preg_match('#<div[^>]* class="lv-recovered"([^>]*)>(.*?)(?=<div[^>]*(?:wire:id|data-almost-full|role="status")|$)#s', $html, $match);
    $data = fn (string $name) => preg_match("/ data-$name=\"([^\"]*)\"/", $match[1] ?? '', $value) ? html_entity_decode($value[1], ENT_QUOTES) : null;

    return (object) ['there' => $match !== [], 'says' => $text($match[2] ?? ''), 'html' => $match[2] ?? '', 'at' => $data('at'), 'line' => $data('line'), 'why' => $data('why'), 'whole' => $data('whole'), 'slow' => str_contains($match[1] ?? '', ' data-slow')];
};
/** A page: its head's words, those of its link to the console, and the part at its console's foot. */
$open = function (User $user, ?Server $server = null, string $screen = 'console') use ($app, $kernel, $fresh, $text, $bare, $its) {
    $fresh($user);
    $request = Request::create($server ? "/server/$server->uuid_short/$screen" : '/', 'GET', server: ['HTTP_ACCEPT' => 'text/html']);
    $app->instance('request', $request);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    $html = $bare((string) $response->getContent());
    $head = preg_match('#<header[^>]* class="lv-head.*?</header>#s', $html, $match) ? $match[0] : '';

    return (object) ['status' => $response->getStatusCode(), 'all' => $html, 'head' => $text($head), 'link' => preg_match('#<a [^>]*href="([^"]*)"[^>]*>See why</a>#', $head, $match) ? $match[1] : null, 'foot' => $its($html)];
};
/** The part at the foot by itself, as its reader has it. */
$foot = function (User $user, Server $server) use ($fresh) {
    $fresh($user);
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant($server->fresh(), isQuiet: true);

    return Livewire::test(Recovered::class, ['server' => $server->fresh()]);
};
$pressed = function (Server $server, User $user, Carbon $when) use ($now) {
    Carbon::setTestNow($when);
    $log = ActivityLog::query()->create(['event' => 'server:power.start', 'ip' => '127.0.0.1', 'actor_id' => $user->id, 'actor_type' => $user->getMorphClass(), 'properties' => []]);
    $log->subjects()->create(['subject_id' => $server->id, 'subject_type' => $server->getMorphClass()]);
    Carbon::setTestNow($now);
};

try {
    $owner = $keep(User::factory()->create(['username' => "gus$suffix", 'email' => "gus-$suffix@example.com", 'timezone' => 'Europe/Oslo', 'language' => 'en']));
    $node = $keep(Node::factory()->create(['fqdn' => "wings-$suffix.test", 'scheme' => 'https', 'daemon_listen' => 8080, 'daemon_connect' => 8080, 'maintenance_mode' => false]));
    $paper = $keep(Egg::factory()->create(['name' => 'Paper', 'tags' => ['minecraft'], 'features' => [], 'startup_commands' => ['Default' => 'run'], 'docker_images' => ['One' => 'one'], 'script_install' => '']));
    config(["livery.games.$paper->uuid" => ['name' => 'Minecraft: Java Edition', 'port' => 25565, 'says' => 'own', 'saves' => 5]]);
    Recovery::from($recaller);
    Ticks::from($ticker);
    Filament::setTenant(null, isQuiet: true);
    $main = Allocation::factory()->create(['node_id' => $node->id, 'ip' => '10.0.0.1', 'ip_alias' => '203.0.113.61', 'port' => 25565, 'server_id' => null]);
    $server = $keep(Server::factory()->create(['name' => 'Goose Island', 'owner_id' => $owner->id, 'node_id' => $node->id, 'egg_id' => $paper->id, 'allocation_id' => $main->id, 'memory' => 4 * 1024, 'disk' => 36 * 1024, 'status' => null, 'installed_at' => now()->subYear(), 'created_at' => now()->subYear(), 'startup' => 'run', 'image' => 'one', 'backup_limit' => 3]));
    $main->update(['server_id' => $server->id]);
    $states[$server->uuid] = 'running';
    $up = 'Up since 01:23';
    $cause = 'The server ran out of memory: all 4 GiB of it.';
    $then = new HtmlString('It may run for hours before it does again: <a href="https://vault.test/crashes/" class="lv-link">Fixing a crashed server</a> has what helps.');

    /* While it runs --------------------------------------------------------------------------------------------------------- */

    $page = $open($owner, $server);
    $results['a server that had not crashed says nothing of one'] = str_contains($page->head, $up) && !str_contains($page->all, 'after a crash') && $page->foot->there && $page->foot->says === '' && $page->foot->at === '' ?: $page->head;

    $recaller->had = new Recovery($at, cause: $cause, then: $then);
    $page = $open($owner, $server);
    $results['one its machine started again after a crash says so for as long as it runs'] = str_contains($page->head, "$up, after a crash") ?: $page->head;
    $results['its console says why at the log\'s foot, and what helps'] = $page->foot->says === "$cause It may run for hours before it does again: Fixing a crashed server has what helps." && str_contains($page->foot->html, '<a href="https://vault.test/crashes/" class="lv-link">Fixing a crashed server</a>') ?: $page->foot->html;
    $results['quietly, with nothing to press, and not read aloud, as the log has just been'] = str_contains($page->foot->html, '<p class="lv-secondary">') && !preg_match('/<button|lv-btn|role="/', $page->foot->html) ?: $page->foot->html;
    $results['has the line and the cause for the log, with when that was'] = [$page->foot->at, $page->foot->line, $page->foot->why, $page->foot->whole] === [(string) $at->getTimestampMs(), 'The server crashed at 01:22:14, and is started again', $cause, ''] ?: json_encode($page->foot);
    $results['and its head doesn\'t lead to where one is'] = $page->link === null;
    $results['before what else stands at the foot'] = strpos($page->all, 'lv-recovered') < strpos($page->all, 'data-almost-full');
    $page = $open($owner, $server, 'files');
    $results['its other screens say it too, and lead to why'] = str_contains($page->head, "$up, after a crash See why") && str_contains((string) $page->link, "/server/$server->uuid_short/console") && !$page->foot->there ?: $page->head;
    $recaller->had = new Recovery($at, cause: $cause, on: ['files']);
    $results['but for one that says it itself'] = $open($owner, $server, 'files')->link === null && str_contains($open($owner, $server, 'files')->head, "$up, after a crash") && $open($owner, $server, 'settings')->link !== null;

    $helper = $keep(User::factory()->create(['username' => "helper$suffix", 'email' => "helper-$suffix@example.com", 'timezone' => 'Europe/Oslo', 'language' => 'en']));
    $may = $keep(Subuser::query()->create(['user_id' => $helper->id, 'server_id' => $server->id, 'permissions' => ['websocket.connect', 'file.sftp']]));
    $recaller->had = new Recovery($at, cause: $cause, on: ['settings']);
    $links = [$open($owner, $server, 'settings')->link, $open($helper, $server, 'settings')->link];
    $may->update(['permissions' => ['websocket.connect', 'file.sftp', 'startup.read']]);
    $results['Settings says it over the software, so whoever isn\'t shown that is led on from there too'] = [$links[0], str_contains((string) $links[1], "/server/$server->uuid_short/console"), $open($helper, $server, 'settings')->link] === [null, true, null] ?: json_encode($links);

    $recaller->had = new Recovery($at);
    $page = $open($owner, $server);
    $results['where nobody can tell why, there is only that it crashed'] = str_contains($page->head, "$up, after a crash") && $page->foot->says === '' && $page->foot->line === 'The server crashed at 01:22:14, and is started again' && $page->foot->why === '' && $open($owner, $server, 'files')->link === null ?: json_encode($page->foot);
    $recaller->had = new Recovery($at, did: 'ran out of memory, all 4 GiB of it,', cause: $cause);
    $results['one whose line says why has nothing under it in the log'] = [$open($owner, $server)->foot->line, $open($owner, $server)->foot->whole] === ['The server ran out of memory, all 4 GiB of it, at 01:22:14, and is started again', '1'];
    $recaller->had = new Recovery($at, cause: '<b>GeeseHomes</b> held the server back.', then: 'GeeseHomes <i>3.2.0</i> is out.');
    $results['a name is only ever words'] = str_contains($open($owner, $server)->foot->html, '&lt;b&gt;GeeseHomes&lt;/b&gt; held the server back. GeeseHomes &lt;i&gt;3.2.0&lt;/i&gt; is out.') ?: $open($owner, $server)->foot->html;

    $recaller->had = new Recovery($at, sure: false, cause: $cause, then: $then);
    $page = $open($owner, $server);
    $results['one that may have ended in order isn\'t said to have crashed'] = str_contains($page->head, $up) && !str_contains($page->all, 'after a crash') && [$page->foot->says, $page->foot->at] === ['', ''] && $open($owner, $server, 'files')->link === null ?: $page->head;

    // It can't keep up again.
    $slow = new Slow("The server can't keep up, so the game goes at 78% of its speed.", 'A tick has 50 ms and takes 64, and GeeseHomes takes 46 of them. Turning it off takes a restart.', 'Turn GeeseHomes off and restart');
    $both = function () use ($open, $owner, $server): array {
        $page = $open($owner, $server);

        return [(bool) preg_match('#<div[^>]* role="status"[^>]* data-slow[^>]*>#', $page->all), $page->foot->slow, $page->foot->says !== ''];
    };
    $recaller->had = new Recovery($at, cause: 'GeeseHomes held the server back until it fell a minute behind, so Minecraft shut it down.', then: 'GeeseHomes 3.2.0 is out.', slow: true);
    $keeps = $both();
    $ticker->slow = $slow;
    $falls = $both();
    $recaller->had = new Recovery($at, cause: $cause, then: $then);
    $other = $both();
    $ticker->slow = null;
    $results['of one that can\'t keep up again only that is shown, where it had crashed of the same'] = [$keeps, $falls, $other] === [[false, true, true], [true, true, true], [true, false, true]]
        && preg_match('/\[data-slow\] ~ \.lv-recovered\[data-slow\] > \.lv-log-foot \{\s*display: none;/', (string) file_get_contents(__DIR__ . '/../plugins/livery/resources/css/screens.css')) ?: json_encode([$keeps, $falls, $other]);

    // Unheard, as a plugin may start one again that ran as it was suspended, and say so.
    $server->forceFill(['status' => ServerState::Suspended])->saveQuietly();
    $page = $open($owner, $server);
    $results['nor is anything said of one that is suspended'] = $page->status === 200 && !str_contains($page->all, 'after a crash') && $page->foot->says === '' ?: $page->head;
    $server->forceFill(['status' => null])->saveQuietly();
    $list = $text((string) strstr($open($owner)->all, '<main'));
    $results['the list of servers has the same line'] = str_contains($list, "Goose Island Running Running 203.0.113.61 $up, after a crash") ?: $list;

    /* On its way up ---------------------------------------------------------------------------------------------------------- */

    $pressed($server, $owner, $at->copy()->subMinutes(4));
    $states[$server->uuid] = 'starting';
    $page = $open($owner, $server);
    $results['while its machine starts it, that is said, and not who had started it before'] = str_contains($page->head, 'Crashed at 01:22, starting again') && !str_contains($page->head, 'pressed Start') && $page->foot->says === '' && $page->foot->line !== '' && $open($owner, $server, 'files')->link === null ?: $page->head;
    $recaller->had = new Recovery($at, sure: false);
    $page = $open($owner, $server);
    $results['nor who had, while it isn\'t certain that it crashed'] = !str_contains($page->head, 'pressed Start') && !str_contains($page->head, 'rashed') && str_contains($page->head, 'Starting') ?: $page->head;
    $recaller->had = new Recovery($at);
    $done = $at->copy()->addMinutes(2);
    Power::doneFrom(function (Server $of) use (&$done, $server) {
        return $done !== null && $of->id === $server->id ? [$done, 'Restored at 01:24'] : null;
    });
    $held = $open($owner, $server)->head;
    $done = $at->copy()->subMinutes(2);
    $crashed = $open($owner, $server)->head;
    $done = null;
    $results['after what held it, of the two what came last'] = str_contains($held, 'Restored at 01:24') && !str_contains($held, 'Crashed') && str_contains($crashed, 'Crashed at 01:22, starting again') && !str_contains($crashed, 'Restored') ?: [$held, $crashed];
    $recaller->had = null;
    $page = $open($owner, $server);
    $results['one that somebody starts says who'] = str_contains($page->head, "gus$suffix pressed Start at 01:18") ?: $page->head;

    /* As it goes on ---------------------------------------------------------------------------------------------------------- */

    $recaller->had = new Recovery($at, sure: false, looking: true);
    $recaller->looks = 0;
    $page = $foot($owner, $server);
    $results['what isn\'t known yet is looked for once the page is there'] = str_contains($page->html(), 'wire:init="look"') && !str_contains($page->html(), 'wire:poll') && $recaller->looks === 0;
    $page->call('look')->assertNotDispatched('livery-mends');
    $results['and again every two seconds'] = str_contains($page->html(), 'wire:poll.2s="look"') && !str_contains($page->html(), 'wire:init') && $recaller->looks === 1 ?: $page->html();
    $recaller->finds = fn () => new Recovery($at, looking: true);
    $page->call('look')->assertNotDispatched('livery-mends');
    $results['that it crashed is said as soon as that is known'] = $its($bare($page->html()))->line === 'The server crashed at 01:22:14, and is started again' && str_contains($page->html(), 'wire:poll') ?: $page->html();
    $recaller->finds = fn () => new Recovery($at, cause: $cause, then: $then);
    $page->call('look')->assertDispatched('livery-mends');
    $results['then why, which the head hears of, and nothing more is looked for'] = $its($bare($page->html()))->why === $cause && !str_contains($page->html(), 'wire:poll') && $recaller->looks === 3 ?: $page->html();
    $results['at its foot only once it runs'] = $its($bare($page->html()))->says === '' && str_starts_with($its($bare($page->dispatch('console-status', state: 'running')->html()))->says, $cause) ?: $page->html();
    $results['until it goes down'] = $its($bare($page->dispatch('console-status', state: 'stopping')->html()))->says === '' && $its($bare($page->html()))->at === '';

    $recaller->had = new Recovery($at, looking: true);
    $recaller->finds = null;
    $states[$server->uuid] = 'running';
    $page = $foot($owner, $server);
    for ($look = 1; $look < 45; $look++) {
        $page->call('look');
    }
    $goes = str_contains($page->html(), 'wire:poll');
    $page->call('look')->assertDispatched('livery-mends');
    $results['what never comes isn\'t looked for forever'] = $goes && !str_contains($page->html(), 'wire:poll');
    $results['but once more as the server comes up'] = str_contains($page->dispatch('console-status', state: 'starting')->html(), 'wire:init="look"') ?: $page->html();
    $states[$server->uuid] = 'offline';
    cache()->flush();
    $results['a server that is down has it elsewhere'] = $its($bare($page->dispatch('console-status')->html()))->at === '' && !str_contains($page->html(), 'wire:init');
} finally {
    Carbon::setTestNow();
    $app['auth']->forgetGuards();
    foreach (array_reverse($made) as $model) {
        if ($model instanceof Server) {
            ActivityLog::query()->whereHas('subjects', fn ($query) => $query->where('subject_id', $model->id)->where('subject_type', $model->getMorphClass()))->toBase()->delete();
            $model->allocations()->update(['server_id' => null]);
            $model->update(['allocation_id' => null]);
        }
        if ($model instanceof Node) {
            $model->allocations()->delete();
        }
        $model->delete();
    }
}
foreach ($results as $name => $ok) {
    echo $ok === true ? 'ok   ' : 'FAIL ', $name, $ok === true || $ok === false ? '' : ": $ok", "\n";
}
exit(in_array(false, array_map(fn ($ok) => $ok === true, $results), true) ? 1 : 0);
