<?php
// Follows a server that can't keep up in the local panel, against a made-up Wings and a made-up plugin that knows its game's
// ticks (Ticks::from), as design's drawing has it (?slow=addon): its console has Tick time first among its figures and says
// at the log's foot what holds it back, with the one press that does something about it; its other screens' head leads there,
// and the list of servers says it. From .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/keeps-up.php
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
use App\Models\Egg;
use App\Models\Node;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Livewire;
use QuackHost\Livery\Livewire\KeepsUp;
use QuackHost\Livery\Livewire\ServerHead;
use QuackHost\Livery\Slow;
use QuackHost\Livery\Ticker;
use QuackHost\Livery\Ticks;

config(['cache.default' => 'array', 'app.debug' => false, 'session.driver' => 'array']);
Illuminate\Support\Facades\Cache::setDefaultDriver('array');
$hot = tempnam(sys_get_temp_dir(), 'keeps-up-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Illuminate\Support\Facades\Vite::useHotFile($hot);
register_shutdown_function(fn () => @unlink($hot));

/* A made-up Wings, and a made-up plugin that knows a game's ticks ---------------------------------------------------------- */

$wings = ['states' => [], 'power' => [], 'deaf' => false];
$named = ''; // as Wings names itself in each answer, without which the panel takes a refusal for no answer
Http::preventStrayRequests();
Http::fake(function ($request) use (&$wings, &$named) {
    $path = (string) parse_url($request->url(), PHP_URL_PATH);
    [$uuid, $action] = explode('/', preg_replace('#^/api/servers/?#', '', $path), 2) + ['', ''];
    $answer = fn (mixed $body = '', int $status = 200) => Http::response($body, $status, ['User-Agent' => $named]);
    if ($action === 'power') {
        if ($wings['deaf']) {
            throw new ConnectionException('Connection refused');
        }
        $wings['power'][] = $request['action'];

        return $answer(status: 204);
    }
    $one = fn (string $uuid) => ['configuration' => ['uuid' => $uuid], 'state' => $wings['states'][$uuid] ?? 'offline', 'utilization' => ['uptime' => 60000, 'memory_bytes' => 0, 'disk_bytes' => $wings['disk'] ?? 5000]];

    return $answer(match (true) {
        $uuid === '' => Server::query()->pluck('uuid')->map($one)->all(),
        $action === '' => $one($uuid),
        default => [],
    });
});

$ticker = new class() implements Ticker
{
    /** @var array{address: string, known: bool}|null */
    public ?array $follows = ['address' => 'https://wings.test:8445/servers/a?until=1&key=b', 'known' => true];

    public ?Slow $slow = null;

    /** @var array{said: string[], refusal: ?string} */
    public array $does = ['said' => [], 'refusal' => null];

    /** @var string[] what was asked of it, and for whom */
    public array $asked = [];

    public function follow(Server $server, ?User $user): ?array
    {
        return $this->follows;
    }

    public function slow(Server $server): bool
    {
        return $this->slow !== null;
    }

    public function of(Server $server, ?User $user): ?Slow
    {
        return $this->slow;
    }

    public function look(Server $server): void
    {
        $this->asked[] = 'look';
    }

    public function do(Server $server, User $user): array
    {
        $this->asked[] = "do for $user->username";

        return $this->does;
    }
};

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
    $app->forgetScopedInstances();
    Illuminate\Support\Facades\Facade::clearResolvedInstance('filament');
    (fn () => $this->renderHooks = $first)->call($parts);
    $app['auth']->guard()->setUser($user->fresh());
};
$text = fn (string $html) => trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(preg_replace('#<script.*?</script>#s', '', $html)), ENT_QUOTES)));
/** A page: its head, the figures it has, those hidden in brackets, and what its console says at the log's foot of a server that is slow, with the press. */
$open = function (User $user, ?Server $server = null, string $screen = 'console') use ($app, $kernel, $fresh, $text) {
    $fresh($user);
    $request = Request::create($server ? "/server/$server->uuid_short/$screen" : '/', 'GET', server: ['HTTP_ACCEPT' => 'text/html']);
    $app->instance('request', $request);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    // Without Livewire's own marks, and with a space that doesn't break (Kept) as any other.
    $html = str_replace("\u{00A0}", ' ', (string) preg_replace('/<!--.*?-->/s', '', (string) $response->getContent()));
    $part = fn (string $from, string $to) => preg_match("#$from.*?$to#s", $html, $match) ? $match[0] : '';
    preg_match_all('#<figure data-figure="(\w+)"([^>]*)>#', $html, $figures, PREG_SET_ORDER);
    $slow = $part('<div class="lv-log-foot lv-slow">', '</div>\s*(?:<(a|button) .*?</\1>\s*)?</div>');
    // What the page's script is told is in the page as Livewire has it: JSON in an attribute.
    preg_match('#wire:effects="([^"]*ticks: [^"]*)"#', $html, $effects);
    $script = implode((array) (json_decode(html_entity_decode($effects[1] ?? '', ENT_QUOTES), true)['scripts'] ?? []));

    return (object) [
        'status' => $response->getStatusCode(),
        'all' => html_entity_decode($html, ENT_QUOTES),
        'head' => $text($part('<header[^>]* class="lv-head', '</header>')),
        'figures' => implode(' ', array_map(fn (array $one) => str_contains($one[2], 'hidden') ? "($one[1])" : $one[1], $figures)),
        'follows' => preg_match('#ticks: (.*?),\r?\n#', $script, $match) ? json_decode('"' . trim($match[1], "'") . '"') : '',
        'slow' => $slow,
        'says' => $text($slow),
    ];
};
/** What stands at the log's foot by itself, as its reader has it. */
$foot = function (User $user, Server $server) use ($fresh) {
    $fresh($user);
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant($server->fresh(), isQuiet: true);

    return Livewire::test(KeepsUp::class, ['server' => $server->fresh()]);
};

try {
    $owner = $person('gus');
    $staff = $person('pip');
    $node = $keep(Node::factory()->create(['fqdn' => "wings-$suffix.test", 'scheme' => 'https', 'daemon_listen' => 8080, 'daemon_connect' => 8080, 'maintenance_mode' => false]));
    $named = "Pelican Wings/v1.0.0 (id:$node->daemon_token_id)";
    $paper = $keep(Egg::factory()->create(['name' => 'Paper', 'tags' => ['minecraft'], 'features' => [], 'startup_commands' => ['Default' => 'run'], 'docker_images' => ['One' => 'one'], 'script_install' => '']));
    config(["livery.games.$paper->uuid" => ['name' => 'Minecraft: Java Edition', 'port' => 25565, 'says' => 'own', 'saves' => 5]]);
    Ticks::from($ticker);
    Filament::setTenant(null, isQuiet: true);
    $main = Allocation::factory()->create(['node_id' => $node->id, 'ip' => '10.0.0.1', 'ip_alias' => '203.0.113.61', 'port' => 25565, 'server_id' => null]);
    $server = $keep(Server::factory()->create(['name' => 'Goose Island', 'owner_id' => $owner->id, 'node_id' => $node->id, 'egg_id' => $paper->id, 'allocation_id' => $main->id, 'memory' => 4 * 1024, 'disk' => 36 * 1024, 'status' => null, 'installed_at' => now()->subYear(), 'created_at' => now()->subYear(), 'startup' => 'run', 'image' => 'one', 'backup_limit' => 3]));
    $main->update(['server_id' => $server->id]);
    Subuser::query()->create(['user_id' => $staff->id, 'server_id' => $server->id, 'permissions' => ['websocket.connect', May::ControlConsole->value]]);
    $wings['states'][$server->uuid] = 'running';

    /* Its figures ----------------------------------------------------------------------------------------------------------- */

    $page = $open($owner, $server);
    $results['how long a tick takes is the first of its figures'] = $page->figures === 'ticks cpu memory network disk' && str_contains($page->all, 'Tick time') ?: $page->figures;
    $results['which the page follows at the address it is given'] = $page->follows === $ticker->follows['address'] ?: json_encode($page->follows);
    $results['while it keeps up, nothing is said of it'] = $page->slow === '' && !str_contains($page->head, 'keep up') && !str_contains($open($owner, $server, 'settings')->head, 'keep up') && !str_contains($open($owner)->all, "Can't keep up");
    $ticker->follows['known'] = false;
    $page = $open($owner, $server);
    $results['where nothing is known of them yet, the figure waits, hidden, for the page to hear of them'] = $page->figures === '(ticks) cpu memory network disk' && $page->follows === $ticker->follows['address'] ?: $page->figures;
    $follows = $ticker->follows;
    $ticker->follows = null;
    $page = $open($owner, $server);
    $results['and where nobody tells them, it has the others alone'] = $page->figures === 'cpu memory network disk' && $page->follows === 'null' && !str_contains($page->all, 'livery-keeps-up') ?: "$page->figures $page->follows";
    $ticker->follows = ['known' => true] + $follows;

    /* What holds it back ---------------------------------------------------------------------------------------------------- */

    $says = "The server can't keep up, so the game goes at 78% of its speed.";
    $why = 'A tick has 50 ms and takes 64, and GeeseHomes takes 46 of them. Turning it off takes a restart.';
    $ticker->slow = new Slow($says, $why, 'Turn GeeseHomes off and restart');
    $page = $open($owner, $server);
    $results['its console says that it can\'t keep up, what takes the most of a tick, and what is done about it'] = $page->says === "$says $why Turn GeeseHomes off and restart" ?: $page->says;
    $results['in orange, as that is the thing to press'] = str_contains($page->slow, 'lv-btn-main') && substr_count($page->slow, '<button') === 1;
    $results['which is read aloud as it comes'] = (bool) preg_match('#<div[^>]* role="status"[^>]*>\s*<div class="lv-log-foot lv-slow">#', $page->all);
    $results['before what else stands at the foot'] = strpos($page->all, 'lv-log-foot lv-slow') < strpos($page->all, 'data-almost-full');
    $results['its head leaves that to it'] = !str_contains($page->head, "Can't keep up") ?: $page->head;
    $page = $open($owner, $server, 'settings');
    $results['the head of its other screens leads there'] = str_contains($page->head, "Can't keep up: see why") && preg_match('#<a ([^>]*)>Can\'t keep up: see why#', $page->all, $link) && str_contains($link[1], "/server/$server->uuid_short/console") ?: $page->head;
    $results['and the list of servers says it on its row'] = substr_count($open($owner)->all, "Can't keep up") === 1;
    // One thing at a time is seen there (screens.css, .lv-how), the first of them, so what stops it comes before what slows it.
    $wings['disk'] = 35 * 1024 ** 3;
    $page = $open($owner, $server, 'settings');
    $results['after that its storage is almost full, as that can stop it'] = str_contains($page->head, "Storage is almost full: make room Can't keep up: see why") && preg_match('#Storage is almost full</span>.*Can\'t keep up</span>#s', $open($owner)->all) === 1 ?: $page->head;
    unset($wings['disk']);
    $ticker->slow = new Slow($says, new HtmlString('A tick has 50 ms and takes 64. <a href="https://vault.test/lag/" class="lv-link">Fixing a laggy server</a> has what helps.'));
    $page = $open($staff, $server);
    $results['with nothing to press, it says what helps, and where'] = str_contains($page->slow, '<a href="https://vault.test/lag/" class="lv-link">Fixing a laggy server</a>') && !str_contains($page->slow, '<button') && !str_contains($page->slow, 'lv-btn') ?: $page->slow;
    $ticker->slow = new Slow($says, $why, 'Find Chunky on Mods', "/server/$server->uuid_short/mods?find=Chunky");
    $page = $open($owner, $server);
    $results['one that is done on another screen leads there'] = str_contains($page->slow, "<a href=\"/server/$server->uuid_short/mods?find=Chunky\" class=\"lv-btn lv-btn-sm lv-btn-main\">Find Chunky on Mods</a>") ?: $page->slow;
    $ticker->slow = new Slow($says, 'and <b>GeeseHomes</b> takes 46 of them.');
    $results['a name is only ever words'] = str_contains($open($owner, $server)->slow, 'and &lt;b&gt;GeeseHomes&lt;/b&gt; takes');

    $ticker->slow = new Slow($says, $why, 'Turn GeeseHomes off and restart');
    $wings['states'][$server->uuid] = 'starting';
    $results['what held it back is over once it is started again'] = $open($owner, $server)->slow === '' && !str_contains($open($owner, $server, 'settings')->head, 'keep up') && !str_contains($open($owner)->all, "Can't keep up");
    $server->update(['status' => ServerState::Suspended]);
    $page = $open($owner, $server);
    $results['a suspended one follows nothing'] = $page->follows === 'null' && $page->slow === '' && $page->status === 200 ?: json_encode($page->follows);
    $server->update(['status' => null]);

    /* The press ------------------------------------------------------------------------------------------------------------- */

    $wings['states'][$server->uuid] = 'running';
    $page = $foot($owner, $server);
    $ticker->asked = [];
    $ticker->does = ['said' => ['turned off GeeseWarps', 'turned off GeeseHomes'], 'refusal' => null];
    $page->call('press');
    $results['its press does what it says'] = $ticker->asked === ['look', "do for gus$suffix"] ?: json_encode($ticker->asked);
    $page->assertDispatched('livery-says', words: "gus$suffix turned off GeeseWarps")->assertDispatched('livery-says', words: "gus$suffix turned off GeeseHomes")->assertDispatched('livery-restart');
    $results['says so in the log, has the server restarted, and goes'] = !str_contains($page->html(), 'keep up') ?: $page->html();

    $page = $foot($owner, $server);
    $ticker->slow = new Slow($says, $why, 'Turn Dynmap off and restart');
    $ticker->asked = [];
    $page->call('press');
    $results['one that has become another since is drawn anew, and does nothing'] = $ticker->asked === ['look'] && str_contains($page->html(), 'Turn Dynmap off and restart') ?: json_encode($ticker->asked);
    $page->assertNotDispatched('livery-restart');
    $ticker->does = ['said' => [], 'refusal' => 'Dynmap was turned off meanwhile. The list is read again.'];
    $page->call('press');
    $results['one that couldn\'t be done says why, where it was pressed'] = str_contains($text($page->html()), "$says Dynmap was turned off meanwhile. The list is read again. Turn Dynmap off and restart") ?: $text($page->html());
    $page->assertNotDispatched('livery-restart');
    $results['until it looks anew'] = str_contains($page->dispatch('livery-ticks')->html(), 'and GeeseHomes takes 46 of them') ?: $text($page->html());
    $page = $foot($owner, $server);
    $ticker->slow = new Slow($says, $why, 'Find Chunky on Mods', '/server/a/mods');
    $ticker->asked = [];
    $page->dispatch('livery-ticks')->call('press');
    $results['nor is there anything to do here where it is done elsewhere'] = !in_array("do for gus$suffix", $ticker->asked, true) ?: json_encode($ticker->asked);

    /* As it goes on ---------------------------------------------------------------------------------------------------------- */

    $ticker->slow = null;
    $page = $foot($owner, $server);
    $results['it is there before it speaks'] = str_contains($page->html(), 'role="status"') && !str_contains($page->html(), 'lv-slow');
    $ticker->slow = new Slow($says, $why, 'Turn GeeseHomes off and restart');
    $results['it comes as the page hears that something holds the server back'] = str_contains($page->dispatch('livery-ticks')->html(), 'keep up');
    $page->assertNotDispatched('livery-follow');
    $ticker->slow = null;
    $results['and goes as it keeps up again'] = !str_contains($page->dispatch('livery-ticks')->html(), 'keep up');
    $ticker->follows['address'] = 'https://wings.test:8445/servers/a?until=2&key=c';
    $page->dispatch('livery-ticks', address: true)->assertDispatched('livery-follow', address: $ticker->follows['address']);
    $ticker->follows = null;
    $page->dispatch('livery-ticks', address: true)->assertDispatched('livery-follow', address: null);
    $results['a page whose address has run out has another, for as long as its reader may'] = true;
    $ticker->slow = new Slow($says, $why, 'Turn GeeseHomes off and restart');
    $page = $foot($owner, $server);
    $page->dispatch('livery-power');
    $results['whatever was pressed in the head, it goes'] = !str_contains($page->html(), 'keep up');
    $page->dispatch('console-status', state: 'stopping')->dispatch('console-status', state: 'starting');
    $results['and stays away until the server runs again'] = !str_contains($page->html(), 'keep up') && str_contains($page->dispatch('console-status', state: 'running')->html(), 'keep up');

    /* The restart ------------------------------------------------------------------------------------------------------------ */

    $fresh($owner);
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant($server->fresh(), isQuiet: true);
    $head = Livewire::test(ServerHead::class, ['server' => $server->fresh()]);
    $head->dispatch('livery-restart');
    $results['the head restarts it, as its own button does'] = $wings['power'] === ['restart'] ?: json_encode($wings['power']);
    $head->assertDispatched('livery-power');
    $wings['deaf'] = true;
    $head = Livewire::test(ServerHead::class, ['server' => $server->fresh()]);
    $head->dispatch('livery-restart')->assertDispatched('console-status')->assertNotDispatched('livery-power');
    $results['and says so where its machine doesn\'t answer'] = str_contains($text($head->html()), "didn't answer, so nothing changed") ?: $text($head->html());
    $page = $foot($owner, $server);
    $ticker->does = ['said' => ['turned off GeeseHomes'], 'refusal' => null];
    $page->call('press');
    $results['when what holds it back is said again, as it goes on'] = !str_contains($page->html(), 'keep up') && str_contains($page->dispatch('console-status')->html(), 'keep up');
    $wings['deaf'] = false;
    $fresh($staff);
    Filament::setTenant($server->fresh(), isQuiet: true);
    Livewire::test(ServerHead::class, ['server' => $server->fresh()])->dispatch('livery-restart')->assertForbidden();
    $results['nobody restarts it who may not'] = $wings['power'] === ['restart'] ?: json_encode($wings['power']);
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
        $model->delete();
    }
}
foreach ($results as $name => $ok) {
    echo $ok === true ? 'ok   ' : 'FAIL ', $name, $ok === true || $ok === false ? '' : ": $ok", "\n";
}
exit(in_array(false, array_map(fn ($ok) => $ok === true, $results), true) ? 1 : 0);
