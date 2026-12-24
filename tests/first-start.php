<?php
// Runs a new server from its order to its first start in the local panel, against a made-up Wings, as design's drawing has
// it (NewServer, Eula): what its head and its console say as it is set up and until it is started, that its first Start
// accepts Minecraft's EULA and says so wherever Start is, what Start does where the file has it already, can't be read or
// can't be written, that nobody accepts it without a press, and what a server says that stopped for it, as a schedule had
// started it, until someone presses Start; and what becomes of one whose installer fails, once and
// twice (SetUpAgain). From .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/first-start.php
// It leaves no user, node, egg or server behind.
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Enums\ServerState;
use App\Enums\SubuserPermission as May;
use App\Events\Server\Installed;
use App\Extensions\Features\FeatureService;
use App\Jobs\Schedule\RunTaskJob;
use App\Models\ActivityLog;
use App\Models\Allocation;
use App\Models\Backup;
use App\Models\Egg;
use App\Models\EggVariable;
use App\Models\Node;
use App\Models\Schedule;
use App\Models\Server;
use App\Models\ServerVariable;
use App\Models\Subuser;
use App\Models\Task;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use QuackHost\Livery\Eula;
use QuackHost\Livery\InstallerAgain;
use QuackHost\Livery\Livewire\ServerHead;
use QuackHost\Livery\NewServer;
use QuackHost\Livery\Pages\ServerSettings;
use QuackHost\Livery\Power;
use QuackHost\Livery\SetUpAgain;
use QuackHost\Livery\Version;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

config(['cache.default' => 'array', 'app.debug' => false, 'session.driver' => 'array']);
Illuminate\Support\Facades\Cache::setDefaultDriver('array');
$hot = tempnam(sys_get_temp_dir(), 'first-start-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Illuminate\Support\Facades\Vite::useHotFile($hot);
register_shutdown_function(fn () => @unlink($hot));

/* A made-up Wings: how each server is, its eula.txt, and what it was asked to change ------------------------------------ */

const FILE = "#By changing the setting below to TRUE you are indicating your agreement to our EULA (https://aka.ms/MinecraftEULA).\neula=true\n";
$wings = ['states' => [], 'eula' => [], 'sent' => [], 'down' => false, 'full' => false];
$named = ''; // as Wings names itself in each answer, without which the panel takes a refusal for no answer
Http::preventStrayRequests();
Http::fake(function ($request) use (&$wings, &$named) {
    if ($wings['down']) {
        throw new ConnectionException('no answer');
    }
    $path = (string) parse_url($request->url(), PHP_URL_PATH);
    parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
    [$uuid, $action] = explode('/', preg_replace('#^/api/servers/?#', '', $path), 2) + ['', ''];
    $answer = fn (mixed $body = '', int $status = 200) => Http::response($body, $status, ['User-Agent' => $named]);
    if ($action === 'files/write') {
        if ($wings['full']) {
            return $answer(['error' => 'There is not enough disk space available to perform that action.'], 409);
        }
        $wings['sent'][] = "write {$query['file']}";
        $wings['eula'][$uuid] = $request->body();

        return $answer(status: 204);
    }
    if ($request->method() !== 'GET') {
        $wings['sent'][] = trim("$action " . ($request['action'] ?? ''));
        if ($action === 'power') {
            $wings['states'][$uuid] = 'starting';
        }

        return $answer(status: 202);
    }
    if ($action === 'files/contents') {
        return $query['file'] === 'eula.txt' && isset($wings['eula'][$uuid]) ? $answer($wings['eula'][$uuid]) : $answer(['error' => 'The requested file was not found on the instance.'], 404);
    }
    $one = fn (string $uuid) => ['configuration' => ['uuid' => $uuid], 'state' => $wings['states'][$uuid] ?? 'offline', 'utilization' => ['uptime' => 0, 'memory_bytes' => 0, 'disk_bytes' => 5000]];

    return $answer(match (true) {
        $uuid === '' => Server::query()->pluck('uuid')->map($one)->all(),
        $action === '' => $one($uuid),
        default => [],
    });
});
$sent = function () use (&$wings) {
    [$was, $wings['sent']] = [$wings['sent'], []];

    return $was;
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
// Each is a request of its own, as a browser's is, and finds nothing in the cache, unless what was kept there is looked at.
$keeps = false;
$fresh = function (User $user) use ($app, $parts, $first, &$keeps) {
    Illuminate\Support\Facades\Context::flush();
    $keeps || cache()->flush();
    $app['auth']->forgetGuards();
    $app['session']->forgetDrivers();
    $app->forgetInstance('session.store');
    $app->forgetScopedInstances();
    Illuminate\Support\Facades\Facade::clearResolvedInstance('filament');
    (fn () => $this->renderHooks = $first)->call($parts);
    $app['auth']->guard()->setUser($user->fresh());
};
/** A page as its text, with its script's own words kept apart: what it says to the reader, and all of it. */
$open = function (User $user, Server $server, string $screen = 'console') use ($app, $kernel, $fresh) {
    $fresh($user);
    $request = Request::create("/server/$server->uuid_short/$screen", 'GET', server: ['HTTP_ACCEPT' => 'text/html']);
    $app->instance('request', $request);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    // Without what the head keeps out of sight until it comes (late.blade.php).
    $html = (string) preg_replace('#<button\s[^>]*\shidden\s.*?</button>#s', '', (string) $response->getContent());
    $part = function (string $from, string $to) use ($html) {
        $found = preg_match("#$from.*?$to#s", $html, $match) ? $match[0] : '';

        return trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(preg_replace('#<script.*?</script>#s', '', $found)), ENT_QUOTES)));
    };

    return (object) [
        'status' => $response->getStatusCode(),
        'all' => html_entity_decode($html, ENT_QUOTES),
        'head' => $part('<header[^>]* class="lv-head', '</header>'),
        'mend' => $part('<div class="lv-mend[ "]', '</div>'),
        'foot' => preg_match('#<div class="lv-prompt">.*?<p>(.*?)</p>#s', $html, $match) ? trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($match[1]), ENT_QUOTES))) : '',
        'picture' => preg_match('#lv-log-picture.*?/([\w-]+)\.svg#s', $html, $match) ? $match[1] : '',
    ];
};
/** A press on Settings, with what is chosen there first: the refusal's number, or the page. */
$settings = function (User $user, Server $server, string $what, array $set = []) use ($fresh) {
    $fresh($user);
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant($server->fresh(), isQuiet: true);
    Filament::bootCurrentPanel();
    try {
        return Livewire::test(ServerSettings::class)->set($set)->call($what);
    } catch (HttpExceptionInterface $exception) {
        return $exception->getStatusCode();
    }
};
/** What a press in the head of a server's screens comes to: the refusal's number, or what the page is told. */
$press = function (User $user, Server $server, string $what = 'start') use ($fresh, $kernel) {
    $fresh($user);
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant($server->fresh(), isQuiet: true);
    Filament::bootCurrentPanel();
    try {
        $head = Livewire::test(ServerHead::class, ['server' => $server->fresh()])->call($what);
        $status = (fn () => $this->lastState->getResponse()->getStatusCode())->call($head);
        if ($status >= 400) {
            return $status;
        }
    } catch (HttpExceptionInterface $exception) {
        return $exception->getStatusCode();
    }

    return (object) [
        'says' => collect($head->effects['dispatches'] ?? [])->where('name', 'livery-says')->pluck('params.words')->all(),
        'fault' => $head->get('fault'),
    ];
};
$did = fn (Server $server, string $event) => ActivityLog::query()->where('event', $event)->whereHas('subjects', fn ($query) => $query->where('subject_id', $server->id)->where('subject_type', $server->getMorphClass()))->count();

$start = Carbon::parse('2026-12-20 04:00:00', 'UTC');
$at = fn (string $time) => Carbon::setTestNow($start->copy()->setTimeFromTimeString($time));

try {
    $owner = $person('gus');
    $staff = $person('pip');
    $node = $keep(Node::factory()->create(['fqdn' => "wings-$suffix.test", 'scheme' => 'https', 'daemon_listen' => 8080, 'daemon_connect' => 8080, 'maintenance_mode' => false]));
    $named = "Pelican Wings/v1.0.0 (id:$node->daemon_token_id)";
    $egg = fn (string $name, array $features) => $keep(Egg::factory()->create(['name' => $name, 'tags' => ['minecraft'], 'features' => $features, 'startup_commands' => ['Default' => 'run'], 'docker_images' => ['One' => 'one'], 'script_install' => '']));
    $paper = $egg('Paper', ['eula', 'java_version', 'pid_limit']);
    $bedrock = $egg('Bedrock', ['pid_limit']);
    config(["livery.games.$paper->uuid" => ['name' => 'Minecraft: Java Edition', 'port' => 25565, 'says' => 'own', 'saves' => 5]]);
    Version::from(fn (Server $server) => $server->egg_id === $paper->id ? '26.3' : null);
    $crashed = $stopped = null;
    Power::crashesFrom(function (Server $server) use (&$crashed) {
        return $crashed === $server->id ? now()->subMinute() : null;
    });
    Eula::stopsFrom(function (Server $server) use (&$stopped) {
        return $stopped === $server->id ? now()->subMinute() : null;
    });
    $port = 25565;
    $serverOf = function (string $name, ?Egg $of = null, array $with = []) use ($owner, $node, $paper, $keep, &$port) {
        $main = Allocation::factory()->create(['node_id' => $node->id, 'ip' => '10.0.0.1', 'ip_alias' => '203.0.113.61', 'port' => $port++, 'server_id' => null]);
        $server = $keep(Server::factory()->create($with + ['name' => $name, 'owner_id' => $owner->id, 'node_id' => $node->id, 'egg_id' => ($of ?? $paper)->id, 'allocation_id' => $main->id, 'memory' => 6 * 1024, 'disk' => 54 * 1024, 'status' => null, 'installed_at' => now(), 'startup' => 'run', 'image' => 'one', 'backup_limit' => 3]));
        $main->update(['server_id' => $server->id]);

        return $server;
    };

    /* Being set up ------------------------------------------------------------------------------------------------------ */

    $at('04:00:00');
    $flock = $serverOf('Creative Flock', with: ['status' => ServerState::Installing, 'installed_at' => null]);
    $page = $open($owner, $flock);
    $results['a server just ordered is being set up, and is ready in under two minutes'] = $page->status === 200 && str_contains($page->head, 'Setting up') && str_contains($page->head, 'Ready in under two minutes') && !str_contains($page->head, 'Ordered') ?: $page->head;
    $results['its log begins with what is set up and with how much'] = str_contains($page->all, 'Setting up Creative Flock at 05:00:00: Paper, with 6 GiB of memory and 54 GiB of storage');
    $results['with the crane in its corner'] = $page->picture === 'setup';
    $results['its foot says when commands go in, and sends nobody to Settings'] = $page->foot === 'The server is being set up. Commands go in once it has started.' ?: $page->foot;
    $results['nothing asks its owner to try again later'] = !str_contains($page->all, trans('exceptions.server.marked_as_failed'));
    $at('04:03:00');
    $results['one that takes longer promises nothing more, and says since when it is'] = str_contains($page = $open($owner, $flock)->head, 'Ordered at 05:00') && !str_contains($page, 'Ready in') ?: $page;

    /* Set up, and never started ------------------------------------------------------------------------------------------ */

    $at('04:00:43');
    $flock->forceFill(['status' => null, 'installed_at' => now()])->save();
    $at('04:02:00');
    $page = $open($owner, $flock);
    $results['once set up it is Stopped, and was never started'] = str_contains($page->head, 'Stopped') && str_contains($page->head, 'Set up at 05:00, never started');
    $results['its log ends on how long that took, and names the version'] = str_contains($page->all, 'data-ready="Creative Flock is set up, in 43 seconds, and stopped, ready to start"') && str_contains($page->all, 'at 05:00:00: Paper for Minecraft 26.3, with 6 GiB');
    $results['with the goose asleep in its corner'] = $page->picture === 'stopped';
    $results['the foot of its log says what its first Start accepts'] = $page->foot === 'It has never run. Starting it the first time accepts the Minecraft EULA.' ?: $page->foot;
    $results['which the head leaves to it there'] = !str_contains($page->head, 'EULA');
    $results['and says itself on every other screen'] = str_contains($open($owner, $flock, 'files')->head, 'Set up at 05:00, never started Starting it accepts the Minecraft EULA');
    $took = function (int $seconds) use ($flock) {
        $one = $flock->replicate();
        $one->created_at = now();
        $one->installed_at = now()->addSeconds($seconds);

        return NewServer::ready($one);
    };
    $results['a set-up of a minute and more is said in both'] = $took(72) === 'Creative Flock is set up, in 1 minute 12 seconds, and stopped, ready to start' ?: $took(72);
    $results['one set up again before its first start says no time that isn\'t its own'] = $took(1500) === 'Creative Flock is set up and stopped, ready to start' ?: $took(1500);

    /* Its first Start ----------------------------------------------------------------------------------------------------- */

    $sent();
    $wings['down'] = true;
    $answer = $press($owner, $flock);
    $results['while its machine doesn\'t answer, Start says so and accepts nothing'] = str_contains($answer->fault, "didn't answer, so nothing changed") && $answer->says === [] && $did($flock, 'server:eula.accept') === 0;
    $wings['down'] = false;
    $results['and it was still never started'] = Power::untouched($flock->fresh());
    $answer = $press($owner, $flock);
    $results['Start writes eula.txt in Minecraft\'s own words, then starts it'] = $sent() === ['write eula.txt', 'power start'] && $wings['eula'][$flock->uuid] === FILE;
    $results['the log is told who accepted it'] = $answer->says === ["gus$suffix accepted the Minecraft EULA by starting the server: eula.txt says eula=true"] ?: json_encode($answer);
    $results['and so is the server\'s activity'] = $did($flock, 'server:eula.accept') === 1 && $did($flock, 'server:power.start') === 1;
    $wings['states'][$flock->uuid] = 'offline';
    $page = $open($owner, $flock);
    $results['stopped after that, it is as any other that is stopped'] = $page->foot === 'The server is stopped, so it takes no commands.' && $page->picture === '' && !str_contains($page->all, 'never started') && !str_contains($page->all, 'Setting up Creative Flock') ?: $page->foot;
    $sent();
    $press($owner, $flock);
    $results['and its next Start only starts it'] = $sent() === ['power start'];

    $brought = $serverOf('Brought In');
    $wings['eula'][$brought->uuid] = "#Mon Dec 14\nEULA = TRUE\n";
    $answer = $press($owner, $brought);
    $results['a file that has it already is left as it is'] = $sent() === ['power start'] && $answer->says === [] && $did($brought, 'server:eula.accept') === 0;
    $full = $serverOf('Full Pond');
    $wings['full'] = true;
    $answer = $press($owner, $full);
    $wings['full'] = false;
    $results['one its machine won\'t write is no reason not to start'] = $sent() === ['power start'] && $answer->says === [] && $answer->fault === '';

    /* Who and what accepts nothing ---------------------------------------------------------------------------------------- */

    $still = $serverOf('Still Pond');
    Filament::setTenant(null, isQuiet: true); // what is made is otherwise the server's last pressed on
    $member = Subuser::create(['user_id' => $staff->id, 'server_id' => $still->id, 'permissions' => ['websocket.connect', May::FileRead->value, May::ControlConsole->value]]);
    $page = $open($staff, $still);
    $results['staff who may not start it aren\'t told what starting it accepts'] = $page->foot === 'The server is stopped, so it takes no commands.' && !str_contains($page->all, 'MinecraftEULA') && str_contains($page->head, 'never started') ?: $page->foot;
    $results['and accept nothing by asking for it'] = $press($staff, $still) === 403 && $sent() === [];
    $schedule = Schedule::factory()->create(['server_id' => $still->id, 'is_active' => true]);
    $task = Task::factory()->create(['schedule_id' => $schedule->id, 'action' => 'power', 'payload' => 'start', 'sequence_id' => 1, 'time_offset' => 0, 'continue_on_failure' => false]);
    $app['auth']->forgetGuards();
    $app->call([new RunTaskJob($task, true), 'handle']);
    $results['a schedule\'s start is nobody\'s, and accepts nothing'] = $sent() === ['power start'] && !isset($wings['eula'][$still->uuid]);
    // It then stops, as Minecraft writes its file and asks for it to be changed, and its log says so.
    $wings['states'][$still->uuid] = 'offline';
    $wings['eula'][$still->uuid] = "#By changing the setting below to TRUE …\neula=false\n";
    $stopped = $still->id;
    $page = $open($owner, $still);
    $results['a server that stopped for it is Stopped, and says since when, and that Start accepts it'] = str_contains($page->head, 'Still Pond Stopped') && str_contains($page->head, "Stopped at 05:01: the EULA isn't accepted")
        && $page->foot === 'The server stopped, as nobody has accepted the Minecraft EULA yet. Start accepts it.' ?: [$page->head, $page->foot];
    $results['and so does each of its other screens'] = str_contains($head = $open($owner, $still, 'files')->head, "Stopped at 05:01: the EULA isn't accepted Starting it accepts the Minecraft EULA") ?: $head;
    $page = $open($staff, $still);
    $results['staff who may not start it are told why it stopped, and no more'] = str_contains($page->head, "the EULA isn't accepted") && $page->foot === 'The server is stopped, so it takes no commands.' && !str_contains($page->all, 'MinecraftEULA') ?: [$page->head, $page->foot];
    $wings['eula'][$still->uuid] = "eula=true\n";
    $page = $open($owner, $still);
    $results['once someone has written in its file that they accept it, nothing asks for that any more'] = str_contains($page->head, "the EULA wasn't accepted") && $page->foot === 'The server is stopped, so it takes no commands.' ?: [$page->head, $page->foot];
    $wings['down'] = true;
    $results['nor while its machine doesn\'t say'] = !str_contains($open($owner, $still)->all, 'Start accepts it');
    $wings['down'] = false;
    $wings['eula'][$still->uuid] = "eula=false\n";
    $stopped = null;
    $crashed = $still->id;
    $page = $open($owner, $still);
    $results['one that crashed before it came to that crashed, and its Start accepts it all the same'] = str_contains($page->head, 'Still Pond Crashed') && str_contains($page->foot, 'crashed') && str_ends_with($page->foot, ' Starting it the first time accepts the Minecraft EULA.') ?: [$page->head, $page->foot];
    $results['which it does'] = count($press($owner, $still)->says) === 1 && $sent() === ['write eula.txt', 'power start'];
    $wings['states'][$still->uuid] = 'offline';
    $results['and one that crashed with it accepted says nothing of it'] = $open($owner, $still)->foot === 'The server crashed, so it takes no commands.';
    $crashed = null;

    $slime = $serverOf('Slime Pond', $bedrock);
    $page = $open($owner, $slime);
    $results['a game that asks for none has none'] = $page->foot === 'The server is stopped, so it takes no commands.' && str_contains($page->head, 'never started') && !str_contains($page->all, 'MinecraftEULA') ?: $page->foot;
    $press($owner, $slime);
    $results['nor does its Start write one'] = $sent() === ['power start'];
    $old = $serverOf('Old Oak');
    $old->forceFill(['created_at' => now()->subDays(config('activity.prune_days', 90) + 1), 'installed_at' => now()->subDays(config('activity.prune_days', 90) + 1)])->save();
    $results['one older than the panel\'s memory of starts isn\'t called new'] = !str_contains($open($owner, $old)->all, 'never started');

    /* Its software couldn't be put on --------------------------------------------------------------------------------------- */

    $keeps = true;
    Queue::fake([InstallerAgain::class]);
    /** What its machine says of an installer, as Pelican takes it (ServerInstallController), and what of that is told to its owner. */
    $installer = function (Server $server, bool $well, bool $again) use ($owner) {
        $server->refresh();
        $first = $server->installed_at === null;
        $server->forceFill(['status' => $well ? null : ($again ? ServerState::ReinstallFailed : ServerState::InstallFailed), 'installed_at' => now()])->save();
        $before = $owner->notifications()->count();
        event(new Installed($server, $well, $first));

        return $owner->notifications()->count() - $before;
    };
    $tried = fn () => Queue::pushed(InstallerAgain::class)->count();
    /** The next of them, as the queue runs it a few seconds later. */
    $runs = fn (Server $server) => $app->call([new InstallerAgain($server->fresh()), 'handle']);

    $at('04:20:00');
    $nest = $serverOf('Reed Nest', with: ['status' => ServerState::Installing, 'installed_at' => null]);
    $version = $keep(EggVariable::factory()->create(['egg_id' => $paper->id, 'name' => 'Version', 'env_variable' => 'MC_VERSION', 'default_value' => 'latest', 'user_viewable' => true, 'user_editable' => true, 'rules' => ['required', 'string', 'max:20']]));
    ServerVariable::query()->create(['server_id' => $nest->id, 'variable_id' => $version->id, 'variable_value' => 'latest']);
    $at('04:20:41');
    $told = $installer($nest, false, false);
    $results['an installer that fails is run once more by itself, and nobody is told'] = $told === 0 && $tried() === 1 && Queue::pushed(InstallerAgain::class)->first()->delay === InstallerAgain::AFTER;
    $page = $open($owner, $nest);
    $results['meanwhile the server is still being set up, for the first time'] = str_contains($page->head, 'Setting up') && str_contains($page->head, 'Ready in under two minutes') && $page->foot === 'The server is being set up. Commands go in once it has started.' && $page->picture === 'setup' ?: "$page->head / $page->foot";
    $sent();
    $runs($nest);
    $results['its machine is asked, and it is as it was'] = $sent() === ['reinstall'] && NewServer::comes($nest->fresh());
    $at('04:21:31');
    $told = $installer($nest, false, true);
    $results['one that fails twice is not run a third time, and its owner is told'] = $told === 1 && $tried() === 1 && $nest->fresh()->status === ServerState::InstallFailed ?: "$told, {$tried()}, {$nest->fresh()->status?->value}";
    $at('04:25:00');
    $page = $open($owner, $nest);
    $results['the head says since when its set-up has stopped'] = str_contains($page->head, 'Setup stopped at 05:21') && preg_match_all('~<button[^>]*aria-disabled="true"[^>]*>(Start|Restart|Stop)</button>~', $page->all) === 3 ?: $page->head;
    $results['its log ends on why, with no picture'] = str_contains($page->all, 'at 05:20:00: Paper for Minecraft 26.3, with 6 GiB') && str_contains($page->all, 'data-ready="Paper 26.3 couldn\'t be put on, as its installer failed twice at 05:21:31"') && $page->picture === '';
    $results['and its foot has the way on, right there, or with other software'] = str_contains($page->mend, "The server's software couldn't be put on. Set up again Change its software") && str_contains($page->all, "dispatch('livery-again')") && str_contains($page->all, 'settings#software') ?: $page->mend;
    $results['nothing is said twice'] = !str_contains($page->all, trans('exceptions.server.marked_as_failed'));
    $results['the menu says so beside Settings'] = preg_match('~Settings\s*<span>Setup stopped</span>~', (string) preg_replace('/<!--.*?-->/s', '', $page->all)) === 1;
    Filament::setTenant(null, isQuiet: true);
    Subuser::create(['user_id' => $staff->id, 'server_id' => $nest->id, 'permissions' => ['websocket.connect', May::ControlConsole->value]]);
    $page = $open($staff, $nest);
    $results['staff who may not read who can'] = $page->foot === "The server's software couldn't be put on. gus$suffix can set it up again." && $page->mend === '' ?: $page->foot;
    $results['and can\'t by asking for it'] = $press($staff, $nest, 'again') === 403 && $sent() === [];

    $at('04:30:04');
    $answer = $press($owner, $nest, 'again');
    $results['a press there sets it up again, with no backup, and the log says who began it'] = $sent() === ['reinstall'] && $answer->fault === '' && $answer->says === ["gus$suffix began setting up Paper 26.3"] && Backup::query()->where('server_id', $nest->id)->doesntExist() ?: json_encode($answer);
    $page = $open($owner, $nest, 'console');
    $results['which the head says, and since when'] = str_contains($page->head, 'Setting up Paper, from 05:30') ?: $page->head;
    $results['and the foot, with where it is followed'] = $page->foot === 'The server is being set up. Settings says how far it has got.' && str_contains($page->all, 'at 05:20:00: Paper for Minecraft 26.3') && $page->picture === 'setup' ?: $page->foot;
    // Another plugin may hold a server as if it were set up, for something its own screen asks for.
    $its = true;
    SetUpAgain::followedFrom(function (Server $server) use (&$its) {
        return $its ? ['Ponds', 'https://pond.test/ponds'] : null;
    });
    ServerHead::$open['ponds'] = function (Server $server) use (&$its) {
        return $its;
    };
    $page = $open($owner, $nest, 'console');
    $kept = [ServerHead::keeps($nest->fresh(), 'ponds')];
    $its = false;
    $kept[] = ServerHead::keeps($nest->fresh(), 'ponds');
    $results['a plugin that holds one as if it were set up says which screen follows it, and that is open for as long'] = [$page->foot, str_contains($page->all, '<a href="https://pond.test/ponds" class="lv-link">Ponds</a>'), $kept, $open($owner, $nest, 'console')->foot]
        === ['The server is being set up. Ponds says how far it has got.', true, [true, false], 'The server is being set up. Settings says how far it has got.'] ?: json_encode([$page->foot, $kept]);
    unset(ServerHead::$open['ponds']);
    $results['a second press does nothing more'] = $press($owner, $nest, 'again')->fault === '' && $sent() === [];
    $told = $installer($nest, false, true);
    $results['this one is run twice as well'] = $told === 0 && $tried() === 2 && SetUpAgain::line($nest->fresh())['text'] === 'Setting up Paper, from 05:30: its installer failed, so it is run once more.' ?: SetUpAgain::line($nest->fresh())['text'];
    $runs($nest);
    $at('04:31:09');
    $told = $installer($nest, false, true);
    $results['and then says so where it was asked for alone'] = $told === 0 && $sent() === ['reinstall'] && $nest->fresh()->status === ServerState::InstallFailed && SetUpAgain::line($nest->fresh()) === ['text' => "Paper 26.3 couldn't be put on. Set up again tries once more.", 'refused' => true] ?: json_encode(SetUpAgain::line($nest->fresh()));
    $results['the log is told of it anew'] = str_contains($open($owner, $nest)->all, 'failed twice at 05:31:09');

    $at('04:40:00');
    $page = $open($owner, $nest, 'settings');
    $results['Settings has one button, in orange, and says why'] = preg_match('~class="lv-btn lv-btn-main"[^>]*wire:click="askAgain"[^>]*>Set up again</button>~', $page->all) === 1 && !str_contains($page->all, 'wire:key="save-') && str_contains($page->all, "Paper 26.3 couldn't be put on. Set up again tries once more.");
    $answer = $settings($owner, $nest, 'askAgain', ["values.$version->id" => '1.21.4']);
    $results['which asks nothing, and sets it up as chosen'] = !is_int($answer) && $answer->get('asking') === '' && $sent() === ['reinstall'] && ServerVariable::query()->where('server_id', $nest->id)->where('variable_id', $version->id)->value('variable_value') === '1.21.4' ?: json_encode($answer);
    $at('04:41:00');
    $told = $installer($nest, true, true);
    $page = $open($owner, $nest);
    $results['set up at last, it is as any new server is'] = $told === 0 && str_contains($page->head, 'Set up at 05:41, never started') && str_contains($page->all, 'data-ready="Reed Nest is set up and stopped, ready to start"') && $page->picture === 'stopped' && $sent() === [] ?: $page->head;
    $page = $open($owner, $nest, 'settings');
    $results['Settings says what that came to, with no word of a backup'] = str_contains($page->all, 'Set up Paper at 05:41.') && !str_contains($page->all, 'is on Backups');

    // Its machine doesn't answer as the second one is asked for.
    $at('04:50:00');
    $marsh = $serverOf('Marsh', with: ['status' => ServerState::Installing, 'installed_at' => null]);
    cache()->flush();
    $installer($marsh, false, false);
    $wings['down'] = true;
    $before = $owner->notifications()->count();
    $runs($marsh);
    $wings['down'] = false;
    $results['one whose machine is gone as it is to be run again has stopped too, and its owner is told'] = $marsh->fresh()->status === ServerState::InstallFailed && $marsh->fresh()->installed_at !== null && $owner->notifications()->count() === $before + 1;
    $sent();
    $wings['down'] = true;
    $answer = $press($owner, $marsh, 'again');
    $wings['down'] = false;
    $results['a press while it is still gone says so, and it stays as it was'] = $answer->fault === "The machine Marsh runs on didn't answer, so nothing was changed. Try again in a minute." && $answer->says === []
        && $marsh->fresh()->status === ServerState::InstallFailed && SetUpAgain::asked($marsh) === null && $sent() === [] ?: json_encode($answer);
    $marsh->forceFill(['status' => ServerState::Suspended, 'installed_at' => null])->save();
    $results['and one that was suspended meanwhile is left as it is'] = $runs($marsh) === null && $sent() === [] ?: json_encode($wings['sent']);

    $keeps = false;

    /* Pelican's own ways of asking, and its banner ------------------------------------------------------------------------ */

    $features = $app->make(FeatureService::class);
    $left = array_keys($features->getMappings(['eula', 'java_version', 'pid_limit', 'steam_disk_space']));
    $results['Pelican\'s windows for the EULA, for Java, and for a machine out of threads or room never open'] = $left === ['whitelist'] ?: json_encode($left);
    $foots = [
        'being set up again' => [['status' => ServerState::Installing], 'The server is being set up. Settings says how far it has got.', 'marked_as_failed'],
        'whose software couldn\'t be put on' => [['status' => ServerState::ReinstallFailed], "The server's software couldn't be put on.", 'marked_as_failed'],
        'being restored' => [['status' => ServerState::RestoringBackup], 'The server is being restored.', 'restoring_backup'],
    ];
    foreach ($foots as $what => [$is, $words, $banner]) {
        $old->update($is);
        $page = $open($owner, $old);
        $results["a server $what says so once, at the log's foot"] = str_starts_with($page->foot ?: $page->mend, $words) && !str_contains($page->all, trans("exceptions.server.$banner")) ?: $page->foot;
    }
    $old->update(['status' => ServerState::ReinstallFailed]);
    $page = $open($owner, $old);
    $results['one that has something of its owner\'s is set up again in Settings, where it is asked'] = str_contains($page->mend, 'Set it up again') && !str_contains($page->mend, 'Change its software') && !str_contains($page->all, "dispatch('livery-again')") ?: $page->mend;
    $old->update(['status' => null]);
    $node->update(['maintenance_mode' => true]);
    $page = $open($owner, $old);
    $results['one whose machine is under maintenance too'] = $page->foot === 'The machine the server runs on is under maintenance.' && !str_contains($page->all, trans('exceptions.server.maintenance')) ?: $page->foot;
    $node->update(['maintenance_mode' => false]);
} finally {
    Carbon::setTestNow();
    $app['auth']->forgetGuards();
    foreach (array_reverse($made) as $model) {
        if ($model instanceof Server) {
            ActivityLog::query()->whereHas('subjects', fn ($query) => $query->where('subject_id', $model->id)->where('subject_type', $model->getMorphClass()))->delete();
            Subuser::query()->where('server_id', $model->id)->delete();
            Schedule::query()->where('server_id', $model->id)->delete();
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
    echo $ok === true ? 'ok   ' : 'FAIL ', $name, is_bool($ok) ? '' : ': ' . (is_string($ok) ? $ok : json_encode($ok, JSON_UNESCAPED_UNICODE)), "\n";
}
exit(in_array(false, array_map(fn ($ok) => $ok === true, $results), true) ? 1 : 0);
