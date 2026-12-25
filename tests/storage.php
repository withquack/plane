<?php
// Fills a server's storage in the local panel, against a made-up Wings, as design's drawing has it (?state=full): what
// its head, its console, Files and the list of servers say once it is almost full, and once it is, to its owner and to
// staff; what takes the most of it, as a plugin that asks the machines says (Storage::from); that Files says there is
// room again once enough is deleted; and what the head has ready for a screen that this comes to by itself (comes.js). From .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/storage.php
// It leaves no user, node, egg or server behind.
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Enums\ContainerStatus;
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
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use QuackHost\Livery\Pages\ServerFiles;
use QuackHost\Livery\Power;
use QuackHost\Livery\Storage;

config(['cache.default' => 'array', 'app.debug' => false, 'session.driver' => 'array']);
Illuminate\Support\Facades\Cache::setDefaultDriver('array');
$hot = tempnam(sys_get_temp_dir(), 'storage-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Illuminate\Support\Facades\Vite::useHotFile($hot);
register_shutdown_function(fn () => @unlink($hot));

/* A made-up Wings: how each server is, how much its files take, and what is in it ------------------------------------------- */

const MIB = 1024 ** 2;
const GIB = 1024 ** 3;
$wings = ['states' => [], 'used' => [], 'files' => []];
$named = ''; // as Wings names itself in each answer, without which the panel takes a refusal for no answer
Http::preventStrayRequests();
Http::fake(function ($request) use (&$wings, &$named) {
    $path = (string) parse_url($request->url(), PHP_URL_PATH);
    [$uuid, $action] = explode('/', preg_replace('#^/api/servers/?#', '', $path), 2) + ['', ''];
    $answer = fn (mixed $body = '', int $status = 200) => Http::response($body, $status, ['User-Agent' => $named]);
    if ($action === 'files/delete') {
        foreach ($request['files'] as $name) {
            $wings['used'][$uuid] -= $wings['files'][$uuid][$name];
            unset($wings['files'][$uuid][$name]);
        }

        return $answer(status: 204);
    }
    if ($action === 'files/list-directory') {
        $at = '2026-12-20T03:00:00Z';

        return $answer(collect($wings['files'][$uuid] ?? [])->map(fn (int $size, string $name) => ['name' => $name, 'created' => $at, 'modified' => $at, 'mode' => 'drwxr-xr-x', 'mode_bits' => '755', 'size' => str_contains($name, '.') ? $size : 4096, 'directory' => !str_contains($name, '.'), 'file' => str_contains($name, '.'), 'symlink' => false, 'mime' => str_contains($name, '.') ? 'application/zip' : 'inode/directory'])->values()->all());
    }
    $one = fn (string $uuid) => ['configuration' => ['uuid' => $uuid], 'state' => $wings['states'][$uuid] ?? 'offline', 'utilization' => ['uptime' => 60000, 'memory_bytes' => 0, 'disk_bytes' => (int) ($wings['used'][$uuid] ?? 5000)]];

    return $answer(match (true) {
        $uuid === '' => Server::query()->pluck('uuid')->map($one)->all(),
        $action === '' => $one($uuid),
        default => [],
    });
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
    $app->forgetScopedInstances();
    Illuminate\Support\Facades\Facade::clearResolvedInstance('filament');
    (fn () => $this->renderHooks = $first)->call($parts);
    $app['auth']->guard()->setUser($user->fresh());
};
$text = fn (string $html) => trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(preg_replace('#<script.*?</script>#s', '', $html)), ENT_QUOTES)));
/** A page: its head, and at the foot of its log what is said of its storage, hidden or not, and where that leads. */
$open = function (User $user, ?Server $server = null, string $screen = 'console') use ($app, $kernel, $fresh, $text) {
    $fresh($user);
    $request = Request::create($server ? "/server/$server->uuid_short/$screen" : '/', 'GET', server: ['HTTP_ACCEPT' => 'text/html']);
    $app->instance('request', $request);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    // Without Livewire's own marks, nor what the head keeps out of sight until it comes (late.blade.php), and with a space that
    // doesn't break (Kept) as any other.
    $whole = (string) $response->getContent();
    $html = str_replace("\u{00A0}", ' ', (string) preg_replace(['/<!--.*?-->/s', '#<button\s[^>]*\shidden\s.*?</button>#s'], '', $whole));
    preg_match_all('#wire:key="late-(\w+)" hidden[^>]*>([^<]*)</button>#', $whole, $late);
    $part = fn (string $from, string $to) => preg_match("#$from.*?$to#s", $html, $match) ? $match[0] : '';
    $foot = $part('<div class="lv-log-foot" data-almost-full', '</div>\s*(?:<a .*?</a>\s*)?</div>');

    return (object) [
        'status' => $response->getStatusCode(),
        'all' => html_entity_decode($html, ENT_QUOTES),
        'head' => $text($part('<header[^>]* class="lv-head', '</header>')),
        'foot' => $text((string) preg_replace('#<span class="lv-files-unsaid".*?</span>#s', '', $foot)),
        'room' => preg_match('#<span class="lv-files-unsaid" aria-hidden="true">(.*?)</span>#s', $foot, $match) ? $text($match[1]) : '',
        'hidden' => (bool) preg_match('#^<div [^>]* hidden#', $foot),
        'button' => preg_match('#<a ([^>]*)>#', $foot, $match) ? html_entity_decode($match[1], ENT_QUOTES) : '',
        // What its head has ready for what comes by itself, and what became of that once it is over.
        'late' => array_combine($late[1], array_map(fn (string $one) => html_entity_decode($one, ENT_QUOTES), $late[2])),
        'past' => json_decode(html_entity_decode(preg_match('#data-past="([^"]*)"#', $whole, $match) ? $match[1] : '', ENT_QUOTES), true),
    ];
};
/** Files as its reader has it: each of its bands that is shown, as text, what those over its list are about, and the size each row says. */
$files = function (User $user, Server $server) use ($fresh, $text) {
    $fresh($user);
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant($server->fresh(), isQuiet: true);
    Filament::bootCurrentPanel();
    $page = Livewire::test(ServerFiles::class);
    $html = (string) preg_replace('/<!--.*?-->/s', '', $page->html());
    preg_match_all('#<span class="lv-mono">([^<]*)</span>\s*<span>([^<]*)</span>#', (string) preg_replace('#<(p|span)[^>]* x-cloak[^>]*>.*?</\1>#s', '', $html), $rows);
    // What x-cloak hides is not there yet, and of what may stand over the list the one is that its box names (comes.blade.php).
    $shown = Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
    $unseen = iterator_to_array($shown->querySelectorAll('[x-cloak], [aria-hidden], .lv-files-off'));
    foreach ($shown->querySelectorAll('[data-comes] > [data-about]') as $line) {
        $line->getAttribute('data-about') === $line->parentElement->getAttribute('data-comes') || $unseen[] = $line;
    }
    array_map(fn ($one) => $one->remove(), $unseen);

    return (object) [
        'page' => $page,
        'says' => implode(' | ', array_map(fn ($band) => $text($band->innerHTML), iterator_to_array($shown->querySelectorAll('.lv-files-amiss')))),
        'about' => $shown->querySelector('.lv-files-folder [data-comes]')?->getAttribute('data-comes'),
        'rows' => array_combine($rows[1], $rows[2]),
        'data' => json_decode(preg_match('#data-files>(.*?)</script>#s', $html, $match) ? $match[1] : '', true),
        'html' => $html,
    ];
};
$start = Carbon::parse('2026-12-20 04:00:00', 'UTC');
$at = fn (string $time) => Carbon::setTestNow($start->copy()->setTimeFromTimeString($time));

/** What a plugin that asks the machines says of each: when it was stopped, what takes the most, and whether it was asked. */
$stopped = null;
$sizes = null;
$asked = [];

try {
    $owner = $person('gus');
    $staff = $person('pip');
    $node = $keep(Node::factory()->create(['fqdn' => "wings-$suffix.test", 'scheme' => 'https', 'daemon_listen' => 8080, 'daemon_connect' => 8080, 'maintenance_mode' => false]));
    $named = "Pelican Wings/v1.0.0 (id:$node->daemon_token_id)";
    $paper = $keep(Egg::factory()->create(['name' => 'Paper', 'tags' => ['minecraft'], 'features' => [], 'startup_commands' => ['Default' => 'run'], 'docker_images' => ['One' => 'one'], 'script_install' => '']));
    config(["livery.games.$paper->uuid" => ['name' => 'Minecraft: Java Edition', 'port' => 25565, 'says' => 'own', 'saves' => 5]]);
    Storage::from(function (Server $server) use (&$stopped) {
        return $stopped;
    }, function (Server $server, bool $ask) use (&$sizes, &$asked) {
        $asked[] = $ask;

        return $ask ? $sizes : null;
    });
    $port = 25565;
    $serverOf = function (string $name, array $with = []) use ($owner, $node, $paper, $keep, &$port) {
        Filament::setTenant(null, isQuiet: true); // what is made is otherwise the server's last looked at
        $main = Allocation::factory()->create(['node_id' => $node->id, 'ip' => '10.0.0.1', 'ip_alias' => '203.0.113.61', 'port' => $port++, 'server_id' => null]);
        $server = $keep(Server::factory()->create($with + ['name' => $name, 'owner_id' => $owner->id, 'node_id' => $node->id, 'egg_id' => $paper->id, 'allocation_id' => $main->id, 'memory' => 4 * 1024, 'disk' => 36 * 1024, 'status' => null, 'installed_at' => now()->subYear(), 'created_at' => now()->subYear(), 'startup' => 'run', 'image' => 'one', 'backup_limit' => 3]));
        $main->update(['server_id' => $server->id]);

        return $server;
    };
    $lets = function (Server $server, May ...$may) use ($staff) {
        Filament::setTenant(null, isQuiet: true);

        return Subuser::query()->updateOrCreate(['user_id' => $staff->id, 'server_id' => $server->id], ['permissions' => ['websocket.connect', ...array_map(fn (May $one) => $one->value, $may)]]);
    };
    $uses = function (Server $server, float $bytes) use (&$wings) {
        $wings['used'][$server->uuid] = (int) $bytes;
        cache()->flush();

        return $server->fresh();
    };

    /* How much of it is in use --------------------------------------------------------------------------------------------- */

    $at('04:00:00');
    $server = $serverOf('Goose Island');
    $wings['states'][$server->uuid] = 'running';
    $says = fn (float $gib) => [Storage::room($uses($server, $gib * GIB)), Storage::said($server->fresh())];
    $results['under nine tenths there is room'] = $says(32.39) === ['', '32.4 of 36 GiB'];
    $results['from there on it is almost full'] = $says(32.41) === ['little', '32.4 of 36 GiB'];
    $results['which is never said to be all of it while some is left'] = $says(35.99) === ['little', '35.9 of 36 GiB'] && $says(36) === ['little', '35.9 of 36 GiB'];
    $results['and past the end of it, it is no more than there is'] = $says(36.4) === ['none', '36 of 36 GiB'];
    $results['less than one of those is told in the next smaller'] = Storage::said($uses($server, 214 * MIB)) === '214 MiB of 36 GiB' ?: Storage::said($server);
    $small = $serverOf('Smol Pond', ['disk' => 500]);
    $results['a small one is told in MiB'] = Storage::said($uses($small, 460.3 * MIB)) === '460.3 of 500 MiB' ?: Storage::said($small);
    $endless = $serverOf('No End', ['disk' => 0]);
    $results['one without an end never fills'] = Storage::room($uses($endless, 900 * GIB)) === '' && Storage::full($endless) === null;
    $results['nor does one whose machine hasn\'t said'] = Storage::room($uses($server, 0)) === '';

    /* What comes by itself while a screen is open --------------------------------------------------------------------------- */

    $uses($server, 20 * GIB);
    $page = $open($owner, $server, 'files');
    $ready = ['cause' => "Can't restart: see why", 'room' => 'Storage is almost full: make room', 'left' => 'Not every plugin can load: see why', 'waits' => 'A change waits for a restart: see which'];
    $results['a screen\'s head has a line ready for each thing that may come by itself, out of sight, the most pressing first'] = $page->late === $ready ?: json_encode($page->late);
    $results['and Files is told nothing is in the way, from its first frame on'] = $files($owner, $server)->about === '';
    $results['the console, whose foot says it, and the list of servers have none'] = $open($owner, $server)->late === [] && $open($owner)->late === [];
    // Up for a minute, as its machine says.
    $past = ['up' => now()->subMinute()->getTimestamp(), 'cause' => ['The server started, and has been up since 04:59.', 'What kept the server from starting again is put right.'], 'room' => 'There is room in its storage again.',
        'left' => 'Every plugin can load again.', 'waits' => ['Nothing waits any more: the server has been up since 04:59.', 'Nothing waits any more.']];
    $results['once it is over, what became of it, and since when the server is up'] = $page->past === $past ?: json_encode($page->past);
    $wings['states'][$server->uuid] = 'starting';
    $page = $open($owner, $server, 'files');
    $results['which one that is starting says too'] = [$page->past['up'], $page->past['cause'], $page->past['waits']] === [0, 'The server is starting. The console shows how it goes.', 'Nothing waits any more: the server is starting.'] ?: json_encode($page->past);
    $wings['states'][$server->uuid] = 'offline';
    $page = $open($owner, $server, 'files');
    $results['one that is down waits for its next start'] = [$page->late['cause'], $page->late['waits'], $page->past['up'], $page->past['cause'][1]] === ["Can't start: see why", 'A change waits for the next start: see which', 0, 'What kept the server from starting is put right.'] ?: json_encode([$page->late, $page->past]);
    $wings['states'][$server->uuid] = 'running';

    // The screen is told once as it fills up, and once as there is room again, by the head's own look.
    $fresh($owner);
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant($uses($server, 20 * GIB), isQuiet: true);
    Filament::bootCurrentPanel();
    $head = Livewire::test(QuackHost\Livery\Livewire\ServerHead::class, ['server' => $server->fresh()]);
    $told = [];
    foreach ([20, 33, 33.5, 36.2, 20, 20.1] as $gib) {
        $uses($server, $gib * GIB);
        $head->call('glance');
        $told[] = array_values(array_filter(array_map(fn (array $one) => $one['name'] === 'livery-room' ? $one['params']['room'] : null, $head->effects['dispatches'] ?? []), fn (?string $one) => $one !== null));
    }
    $results['a screen is told as its storage fills up, and as there is room again, once each'] = $told === [[], ['little'], [], ['none'], [''], []] ?: json_encode($told);

    /* Almost full, while it runs ------------------------------------------------------------------------------------------- */

    $uses($small, 100 * MIB);
    $uses($endless, 0);
    $uses($server, 20 * GIB);
    $page = $open($owner, $server);
    $results['with room, the console has the words by it, hidden, for when there is little'] = $page->hidden && str_starts_with($page->foot, 'Its storage is almost full: 20 of 36 GiB in use.') ?: $page->foot;
    $results['and no other screen says a thing'] = !str_contains($open($owner, $server, 'settings')->all, 'almost full') && !str_contains($open($owner)->all, 'almost full');
    $uses($server, 33.1 * GIB);
    $page = $open($owner, $server);
    $results['the console says so at the foot of its log, and what comes of it'] = !$page->hidden && $page->foot === "Its storage is almost full: 33.1 of 36 GiB in use. Once it is full, the server is stopped, and can't start until there is room. Make room on Files" ?: $page->foot;
    $results['with the way to Files, in orange, as nothing else there is to be done'] = str_contains($page->button, 'lv-btn-main') && str_contains($page->button, "/server/$server->uuid_short/files") ?: $page->button;
    $results['with room for nothing longer, as it is the longest'] = $page->room === '' ?: $page->room;
    $results['which its head leaves to it'] = !str_contains($page->head, 'almost full') ?: $page->head;
    $results['the head of its other screens says it in a line'] = str_contains($head = $open($owner, $server, 'settings')->head, 'Storage is almost full: make room') ?: $head;
    $results['but not on Files, which has it over the folder'] = !str_contains($head = $open($owner, $server, 'files')->head, 'almost full') ?: $head;
    $results['the list of servers has it on its row'] = substr_count($open($owner)->all, 'Storage is almost full') === 1;

    $lets($server, May::ControlConsole);
    $page = $open($staff, $server);
    $results['staff who may not delete files read who can'] = !$page->hidden && str_ends_with($page->foot, "can't start until there is room. gus$suffix can make some.") && $page->button === '' ?: $page->foot;
    $lets($server, May::FileRead, May::SettingsRename);
    $results['and have no way to it in the head'] = !str_contains($head = $open($staff, $server, 'files')->head . $open($staff, $server, 'settings')->head, 'make room') ?: $head;
    $results['nor anything over their Files'] = ($page = $files($staff, $server))->says === '' && $page->data['storage']['room'] === '' && $page->data['most'] === null ?: $page->says;

    /* On Files ------------------------------------------------------------------------------------------------------------- */

    $wings['files'][$server->uuid] = ['world' => (int) (18.4 * GIB), 'old-backups' => (int) (12.1 * GIB), 'plugins' => (int) (1.2 * GIB), 'old.zip' => (int) (1.1 * GIB), 'logs' => 60 * MIB];
    $sizes = ['world/' => (int) (18.4 * GIB), 'world/region/' => (int) (17.9 * GIB), 'old-backups/' => (int) (12.1 * GIB), 'plugins/' => (int) (1.2 * GIB), 'plugins/dynmap/' => GIB, 'old.zip' => (int) (1.1 * GIB)];
    $settings = App\Filament\Server\Pages\Settings::getUrl(panel: 'server', tenant: $server);
    $asked = [];
    $page = $files($owner, $server);
    $says = "Its storage is almost full: 33.1 of 36 GiB in use. Once it is full, the server is stopped, and can't start until there is room. Delete what it can do without, or give the server a bigger size. %s";
    $results['Files says the same over the folder, while what takes the most is asked for'] = $page->says === sprintf($says, 'Measuring what takes the most.') ?: $page->says;
    $results['in the place kept for it'] = $page->about === 'room' ?: $page->about;
    $results['which is only looked up as the page is drawn'] = $asked === [false];
    $results['a bigger size is on Settings'] = str_contains($page->html, 'href="' . e("$settings#size") . '" class="lv-link">a bigger size</a>');
    $most = $page->page->instance()->most();
    $results['it then says the two that take the most'] = $most['says'] === 'The most is in world/, 18.4 GiB, and old-backups/, 12.1 GiB.' && $asked === [false, true] ?: $most['says'];
    $results['and how much each large folder takes, however deep'] = $most['sizes'] === ['world/' => '18.4 GiB', 'world/region/' => '17.9 GiB', 'old-backups/' => '12.1 GiB', 'plugins/' => '1.2 GiB', 'plugins/dynmap/' => '1 GiB'] ?: json_encode($most['sizes']);

    // From here on they are known as the page is drawn.
    Storage::from(function (Server $server) use (&$stopped) {
        return $stopped;
    }, function () use (&$sizes) {
        return $sizes;
    });
    $page = $files($owner, $server);
    $results['once known, the page opens with it'] = $page->says === sprintf($says, 'The most is in world/, 18.4 GiB, and old-backups/, 12.1 GiB.') ?: $page->says;
    $results['with those sizes in its list, where a folder has none'] = $page->rows === ['logs/' => '', 'old-backups/' => '12.1 GiB', 'plugins/' => '1.2 GiB', 'world/' => '18.4 GiB', 'old.zip' => '1.1 GiB'] ?: json_encode($page->rows);

    $words = function (array $gib) use (&$sizes, $server) {
        $sizes = array_map(fn (float $size) => (int) ($size * GIB), $gib);

        return Storage::most($server->fresh())['says'];
    };
    $results['nearly all of plugins/ in one of them names that one'] = ($said = $words(['world/' => 9, 'plugins/' => 21, 'plugins/dynmap/' => 20, 'plugins/dynmap/web/' => 20])) === 'The most is in plugins/dynmap/, 20 GiB, and world/, 9 GiB.' ?: $said;
    $results['and spread over many, the folder'] = ($said = $words(['world/' => 9, 'plugins/' => 21, 'plugins/dynmap/' => 8, 'plugins/CoreProtect/' => 9])) === 'The most is in plugins/, 21 GiB, and world/, 9 GiB.' ?: $said;
    $results['a world is named whole, wherever in it that is'] = ($said = $words(['world/' => 30, 'world/region/' => 29.5])) === 'The most is in world/, 30 GiB.' ?: $said;
    $results['a large file at the top is named too'] = ($said = $words(['world/' => 9, 'old.zip' => 21, 'backups/old.zip' => 0.9, 'backups/' => 0.9])) === 'The most is in old.zip, 21 GiB, and world/, 9 GiB.' ?: $said;
    $results['a download on its way isn\'t'] = ($said = $words(['world/' => 9, ServerFiles::PACKED . '1a2b/' => 21])) === 'The most is in world/, 9 GiB.' ?: $said;
    $results['nothing under a gibibyte is'] = ($said = $words(['world/' => 30, 'logs/' => 0.9])) === 'The most is in world/, 30 GiB.' && $words(['a/' => 0.9, 'b/' => 0.8]) === '' ?: $said;
    $sizes = ['world/' => 300 * MIB, 'logs/' => 60 * MIB, 'cache/' => 40 * MIB];
    $results['or, in a small storage, under a tenth of it'] = ($said = Storage::most($uses($small, 470 * MIB))['says']) === 'The most is in world/, 300 MiB, and logs/, 60 MiB.' ?: $said;
    $sizes = [];
    $page = $files($owner, $server);
    $results['where its machine can\'t say, Files goes without'] = $page->says === trim(sprintf($says, '')) ?: $page->says;

    /* Room made ------------------------------------------------------------------------------------------------------------- */

    $page = $files($owner, $server);
    $page->page->call('remove', '/', 'old.zip');
    $told = $page->page->effects['returns'][0];
    $results['something deleted from it, Files has what is in use now'] = [$told['disk'], $told['storage']] === ['32 of 36 GiB in use.', ['room' => '', 'said' => '32 of 36 GiB', 'free' => 4 * GIB, 'whole' => 36 * GIB, 'down' => false, 'starts' => false]] ?: json_encode($told);
    $page->page->assertNotDispatched('livery-mends')->assertNotDispatched('livery-changed');

    /* Full, and stopped for it ---------------------------------------------------------------------------------------------- */

    $wings['files'][$server->uuid]['old.zip'] = 5 * GIB;
    $uses($server, 36.4 * GIB);
    $wings['states'][$server->uuid] = 'offline';
    $stopped = now()->subMinutes(31);
    $since = fn () => Power::since($server->fresh(), ContainerStatus::Offline);
    $results['stopped by its machine, it says when, and why'] = $since() === 'Stopped at 04:29, as its storage is full' ?: $since();
    $results['and when, for its players'] = Power::stopped($server->fresh())?->equalTo($stopped) ?: (string) Power::stopped($server->fresh());
    $page = $open($owner, $server);
    $results['and is the first of what may come by itself, as it can\'t start then'] = ($said = array_slice($open($owner, $server, 'settings')->late, 0, 2)) === ['cause' => "Can't start: see why", 'room' => 'Storage is full: make room'] ?: json_encode($said);
    $results['the head has it, and the console the way to Files, once'] = str_contains($page->head, 'Stopped at 04:29, as its storage is full') && $page->hidden && substr_count($page->all, "Its storage is full, 36 of 36 GiB, so it can't start.") >= 1 ?: $page->head;
    $page = $files($owner, $server);
    $results['and Files says so over the folder, in red, with what takes the most'] = str_starts_with($page->says, "Its storage is full, 36 of 36 GiB, so it can't start.") && str_contains($page->says, 'Delete what it can do without') && !str_contains($page->says, 'almost') ?: $page->says;
    $page->page->call('remove', '/', 'old.zip');
    $told = $page->page->effects['returns'][0];
    $results['deleted enough, it can start'] = [$told['amiss'], $told['storage']] === [null, ['room' => '', 'said' => '31.4 of 36 GiB', 'free' => 36 * GIB - (int) (31.4 * GIB), 'whole' => 36 * GIB, 'down' => true, 'starts' => true]] ?: json_encode($told);
    $results['and its last stop was for a storage that was full'] = $since() === 'Stopped at 04:29, as its storage was full' ?: $since();
    $results['the head looks again after a change on Files of one that is down, as that may be in the way of its next start'] = ($said = array_column($page->page->effects['dispatches'] ?? [], 'name')) === ['livery-changed'] ?: json_encode($said);
    $stopped = null;

    $uses($server, 34 * GIB);
    $page = $open($owner, $server);
    $results['almost full while it is down, it says what then comes of it, beside Start in orange'] = !$page->hidden && str_starts_with($page->foot, "Its storage is almost full: 34 of 36 GiB in use. Once it is full, the server can't start until there is room.") && str_contains($page->button, 'lv-btn-second') ?: "$page->foot $page->button";
    $results['in the room of what it says while it runs, so the log over it stays where it is as it goes down'] = $page->room === "Once it is full, the server is stopped, and can't start until there is room." ?: $page->room;
    $page = $files($owner, $server);
    $results['and so does Files'] = str_starts_with($page->says, "Its storage is almost full: 34 of 36 GiB in use. Once it is full, the server can't start until there is room.") ?: $page->says;

    $server->update(['status' => ServerState::Suspended]);
    $page = $open($owner, $server);
    $results['nor has its head anything ready, as it stands still'] = ($said = $open($owner, $server, 'files')->late) === [] ?: json_encode($said);
    $results['of a suspended one nothing is said'] = $page->foot === '' && $files($owner, $server)->says === '' && !str_contains($open($owner, $server, 'files')->all, 'almost full: make room') ?: $page->foot;
    $server->update(['status' => null]);
} finally {
    Carbon::setTestNow();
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
