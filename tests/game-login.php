<?php
// Runs a game whose maker wants a login first, Hytale's, in the local panel against a made-up Wings, as design's drawing has
// it (Login, WaitForLogin): what a start that waits says and to whom, wherever it can have been pressed; that its link is
// made of the maker's own page and the code, and of nothing a player or a mod can write; that Stop ends it at once; that
// nobody logging in leaves it Stopped, with the reason, and not started again; and that an account the game won't be given
// to can be put in another's place. Its log is in the lines of the script the game's image starts with. From .local/panel,
// after ./local.sh:
//   ../php/php.exe ../../tests/game-login.php
// It leaves no user, node, egg or server behind.
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Enums\SubuserPermission as May;
use App\Facades\Activity;
use App\Models\ActivityLog;
use App\Models\Allocation;
use App\Models\Egg;
use App\Models\EggVariable;
use App\Models\Node;
use App\Models\Server;
use App\Models\ServerVariable;
use App\Models\Subuser;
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
use QuackHost\Livery\Livewire\ServerHead;
use QuackHost\Livery\Login;
use QuackHost\Livery\Power;
use QuackHost\Livery\WaitForLogin;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

config(['cache.default' => 'array', 'app.debug' => false, 'session.driver' => 'array', 'queue.default' => 'database']);
Illuminate\Support\Facades\Cache::setDefaultDriver('array');
Queue::fake();
$hot = tempnam(sys_get_temp_dir(), 'game-login-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Illuminate\Support\Facades\Vite::useHotFile($hot);
register_shutdown_function(fn () => @unlink($hot));

/* What the script writes ------------------------------------------------------------------------------------------------- */

const PAGE = 'https://oauth.accounts.hytale.com/oauth2/device/verify?user_code=';
$in = fn (string $color, string $words) => "\e[{$color}m$words\e[0m";
$begins = fn (string $has = 'none') => [$in('96', "Current version : $has (unknown)"), $in('96', 'Active patchline: release'), $in('96', 'Requested build : latest')];
$asks = fn (string $code, int $seconds = 600) => [
    $in('96', '  ═══════════════════════════════════════════════════════════'),
    $in('96', '  Please visit: ' . PAGE . $code),
    $in('96', "  Or enter code: $code at https://accounts.hytale.com/device"),
    $in('96', "  Waiting for authorization (expires in {$seconds}s)..."),
    $in('96', '  ═══════════════════════════════════════════════════════════'),
];
$ranOut = [$in('91', '[auth] Authorization expired_token')];
$given = [$in('92', '[auth] ✓ Authenticated (token expires in 60m)')];
$starts = [$in('92', '[startup] Launching: 0.5.4 (release)'), $in('92', '[startup] ✓ Ready in 94s')];
$plans = [$in('96', '[update] Latest release: 0.5.4'), $in('96', '[update] Plan: api (target 0.5.4)')];
$refuses = [$in('91', '[update] Download failed for requested latest (release)')];

/* A made-up Wings: how each server is and since when, its log and its login's file, and what it was asked to change ------ */

$wings = ['states' => [], 'since' => [], 'logs' => [], 'kept' => [], 'sent' => [], 'read' => 0, 'down' => false, 'mute' => false, 'killed' => 'offline', 'disk' => 5000];
$named = ''; // as Wings names itself in each answer, without which the panel takes a refusal for no answer
Http::preventStrayRequests();
Http::fake(function ($request) use (&$wings, &$named) {
    if ($wings['down']) {
        throw new ConnectionException('no answer');
    }
    $path = (string) parse_url($request->url(), PHP_URL_PATH);
    [$uuid, $action] = explode('/', preg_replace('#^/api/servers/?#', '', $path), 2) + ['', ''];
    $answer = fn (mixed $body = '', int $status = 200) => Http::response($body, $status, ['User-Agent' => $named]);
    if ($action === 'files/delete') {
        if ($wings['mute']) {
            throw new ConnectionException('no answer');
        }
        $wings['sent'][] = 'delete ' . implode(', ', $request['files']);
        unset($wings['kept'][$uuid]);

        return $answer(status: 204);
    }
    if ($action === 'power') {
        $wings['sent'][] = "power {$request['action']}";
        $wings['states'][$uuid] = ['start' => 'starting', 'restart' => 'starting', 'stop' => 'stopping', 'kill' => $wings['killed']][$request['action']];

        return $answer(status: 202);
    }
    if ($action === 'logs') {
        $wings['read']++;

        return $answer(['data' => $wings['logs'][$uuid] ?? []]);
    }
    if ($action === 'files/list-directory') {
        $when = ($wings['kept'][$uuid] ?? null)?->toIso8601String();

        return $answer($when ? [['name' => '.hytale-auth.json', 'created' => $when, 'modified' => $when, 'mode' => '-rw-------', 'mode_bits' => '600', 'size' => 900, 'directory' => false, 'file' => true, 'symlink' => false, 'mime' => 'application/json']] : []);
    }
    $one = fn (string $uuid) => ['configuration' => ['uuid' => $uuid], 'state' => $wings['states'][$uuid] ?? 'offline', 'utilization' => ['uptime' => isset($wings['since'][$uuid]) ? (int) $wings['since'][$uuid]->diffInMilliseconds(now()) : 0, 'memory_bytes' => 0, 'disk_bytes' => $wings['disk']]];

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
// Each is a request of its own, as a browser's is. What the panel's cache keeps stays: the login's times are in it.
$fresh = function (?User $user = null) use ($app, $parts, $first) {
    Illuminate\Support\Facades\Context::flush();
    $app['auth']->forgetGuards();
    $app['session']->forgetDrivers();
    $app->forgetInstance('session.store');
    $app->forgetScopedInstances();
    Illuminate\Support\Facades\Facade::clearResolvedInstance('filament');
    (fn () => $this->renderHooks = $first)->call($parts);
    if ($user) {
        $app['auth']->guard()->setUser($user->fresh());
    }
};
$text = fn (string $html) => trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(preg_replace('#<script.*?</script>#s', '', $html)), ENT_QUOTES)));
/** A page as its text: its head, what stands at its log's foot, and where commands go in; and all of it. */
$open = function (User $user, ?Server $server = null, string $screen = 'console') use ($app, $kernel, $fresh, $text, &$wings) {
    if ($server) {
        cache()->forget("servers.$server->uuid.status");
    }
    $fresh($user);
    $request = Request::create($server ? "/server/$server->uuid_short/$screen" : '/', 'GET', server: ['HTTP_ACCEPT' => 'text/html']);
    $app->instance('request', $request);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    // Without Livewire's own marks, nor what the head keeps out of sight until it comes (late.blade.php), and with a space that
    // doesn't break (Kept) as any other.
    $html = str_replace("\u{00A0}", ' ', (string) preg_replace(['/<!--.*?-->/s', '#<button\s[^>]*\shidden\s.*?</button>#s'], '', (string) $response->getContent()));
    $part = fn (string $from, string $to) => preg_match("#$from.*?$to#s", $html, $match) ? $match[0] : '';
    $foot = $part('<div class="lv-log-foot">', '</div>\s*(?:<a .*?</a>\s*)?</div>');
    preg_match('#<div class="lv-mending"[^>]*data-of="([^"]*)" data-cause="([^"]*)"#', $html, $why);
    $prompt = $part('<div class="lv-prompt">', '<span class="lv-prompt-log"');

    return (object) [
        'status' => $response->getStatusCode(),
        'all' => html_entity_decode($html, ENT_QUOTES),
        'head' => $text($part('<header[^>]* class="lv-head', '</header>')),
        'headHtml' => $part('<header[^>]* class="lv-head', '</header>'),
        'asks' => $text($foot),
        'button' => preg_match('#<a ([^>]*)>#', $foot, $match) ? html_entity_decode($match[1], ENT_QUOTES) : '',
        'foot' => preg_match('#<p>(.*?)</p>#s', $prompt, $match) ? $text($match[1]) : '',
        'types' => str_contains($prompt, 'id="send-command"') && !str_contains($prompt, 'lv-prompt-off'),
        'other' => str_contains($prompt, 'Log in with another account'),
        'cause' => html_entity_decode($why[2] ?? '', ENT_QUOTES),
        'of' => $why[1] ?? '',
        'start' => preg_match('#<button[^>]*class="([^"]*)"[^>]*wire:click="start"#', $html, $match) ? (str_contains($match[1], 'lv-btn-main') ? 'orange' : 'outlined') : '',
    ];
};
/** What a press comes to: the refusal's number, or what the page is told. "@livery-other-login" is the console's own button. */
$press = function (User $user, Server $server, string $what = 'start', bool $onConsole = true) use ($fresh) {
    cache()->forget("servers.$server->uuid.status");
    $fresh($user);
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant($server->fresh(), isQuiet: true);
    Filament::bootCurrentPanel();
    try {
        $head = Livewire::test(ServerHead::class, ['server' => $server->fresh()]);
        $head = str_starts_with($what, '@') ? $head->dispatch(substr($what, 1)) : $head->call($what);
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
        'shows' => preg_match('#role="status">([^<]*)<#', $head->html(), $match) ? $match[1] : '',
        'html' => $head->html(),
        'page' => $head,
    ];
};
/** What the same page then shows, and what of its buttons can be pressed, once the console's connection says how its machine has it, or no more than that it has changed. */
$told = function (object $answer, ?string $state = null): string {
    $html = ($state ? $answer->page->dispatch('console-status', state: $state) : $answer->page->dispatch('console-status'))->html();
    preg_match('#role="status">([^<]*)<#', $html, $shows);
    preg_match_all('#<button(?![^>]*aria-disabled="true")[^>]*wire:click="(start|restart|stop|askForce)"#', $html, $free);

    return implode(' ', [$shows[1] ?? '', ...array_unique($free[1])]);
};
$acts = fn (Server $server, string $event) => ActivityLog::query()->where('event', $event)->whereHas('subjects', fn ($query) => $query->where('subject_id', $server->id)->where('subject_type', $server->getMorphClass()));

/* What Wings tells the panel, and the queue ------------------------------------------------------------------------------ */

$start = Carbon::parse('2026-12-20 04:00:00', 'UTC');
$at = fn (string $time) => Carbon::setTestNow($start->copy()->setTimeFromTimeString($time));
/** A server's start as its machine makes it: it says so, and the script writes what it writes. The queue has looks at no other then. */
$boots = function (Server $server, array $log) use (&$wings, $app, $kernel, $fresh) {
    Queue::fake();
    $wings['states'][$server->uuid] = 'starting';
    $wings['since'][$server->uuid] = now();
    $wings['logs'][$server->uuid] = $log;
    $fresh();
    $request = Request::create("/api/remote/servers/$server->uuid/container/status", 'POST', server: [
        'HTTP_AUTHORIZATION' => "Bearer {$server->node->daemon_token_id}.{$server->node->daemon_token}", 'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json',
    ], content: json_encode(['data' => ['previous_state' => 'offline', 'new_state' => 'starting']]));
    $app->instance('request', $request);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return $response->getStatusCode();
};
/** The looks that wait in the queue, each with when it is due, and none of them any more. */
$queued = function () {
    $jobs = Queue::pushed(WaitForLogin::class)->all();
    Queue::fake();

    return $jobs;
};
/** Does one, as its worker would once it is due. */
$works = function (WaitForLogin $job) use ($fresh) {
    Carbon::setTestNow(now()->addSeconds($job->delay));
    $fresh();
    unserialize(serialize($job))->handle();
};
/** Follows a start's looks until none is left, or for as many as asked: how many there were. */
$follow = function (int $most = 200) use ($queued, $works) {
    for ($looks = 0; $looks < $most && $jobs = $queued(); $looks++) {
        $works($jobs[0]);
    }

    return $looks;
};

try {
    $owner = $person('gus');
    $staff = $person('pip');
    $node = $keep(Node::factory()->create(['fqdn' => "wings-$suffix.test", 'scheme' => 'https', 'daemon_listen' => 8080, 'daemon_connect' => 8080, 'maintenance_mode' => false]));
    $named = "Pelican Wings/v1.0.0 (id:$node->daemon_token_id)";
    $hytale = $keep(Egg::factory()->create(['name' => 'Hytale', 'tags' => ['hytale'], 'features' => [], 'startup_commands' => ['Default' => 'run'], 'docker_images' => ['One' => 'one'], 'script_install' => '']));
    $settings = [];
    foreach (['SERVER_VERSION' => 'latest', 'AUTO_UPDATE' => '1', 'HYTALE_API_AUTH' => '1'] as $name => $default) {
        $settings[$name] = EggVariable::query()->create(['egg_id' => $hytale->id, 'name' => $name, 'description' => '', 'env_variable' => $name, 'default_value' => $default, 'user_viewable' => true, 'user_editable' => true, 'rules' => ['required', 'string']]);
    }
    $paper = $keep(Egg::factory()->create(['name' => 'Paper', 'tags' => ['minecraft'], 'features' => [], 'startup_commands' => ['Default' => 'run'], 'docker_images' => ['One' => 'one'], 'script_install' => '']));
    config([
        "livery.games.$hytale->uuid" => config('livery.games.6dfb0986-d542-47a4-aea6-c89255926d64'),
        "livery.games.$paper->uuid" => ['name' => 'Minecraft: Java Edition', 'port' => 25565, 'says' => 'own', 'saves' => 5],
    ]);
    $crashed = null;
    Power::crashesFrom(function (Server $server) use (&$crashed) {
        return $crashed === $server->id ? now()->subMinute() : null;
    });
    $port = 5520;
    $serverOf = function (string $name, ?Egg $of = null) use ($owner, $node, $hytale, $keep, &$port) {
        Filament::setTenant(null, isQuiet: true); // what is made is otherwise the server's last pressed on
        $main = Allocation::factory()->create(['node_id' => $node->id, 'ip' => '10.0.0.1', 'ip_alias' => '203.0.113.61', 'port' => $port++, 'server_id' => null]);
        $server = $keep(Server::factory()->create(['name' => $name, 'owner_id' => $owner->id, 'node_id' => $node->id, 'egg_id' => ($of ?? $hytale)->id, 'allocation_id' => $main->id, 'memory' => 8 * 1024, 'disk' => 54 * 1024, 'status' => null, 'installed_at' => now(), 'startup' => 'run', 'image' => 'one', 'backup_limit' => 3]));
        $main->update(['server_id' => $server->id]);

        return $server;
    };
    $lets = function (Server $server, May ...$may) use ($staff) {
        Filament::setTenant(null, isQuiet: true);

        return Subuser::query()->updateOrCreate(['user_id' => $staff->id, 'server_id' => $server->id], ['permissions' => ['websocket.connect', ...array_map(fn (May $one) => $one->value, $may)]]);
    };

    /* Before its first start --------------------------------------------------------------------------------------------- */

    $at('04:20:00');
    $server = $serverOf('Orbis');
    $lets($server, May::FileRead, May::ControlConsole);
    $page = $open($owner, $server);
    $results['a new server says that its first start asks for a login'] = $page->foot === 'It has never run. Starting it the first time asks for a Hytale login, with an account that owns the game.' ?: $page->foot;
    $results['and asks for none yet'] = $page->status === 200 && $page->asks === '' && $page->cause === '' && $page->start === 'orange' && !str_contains($page->head, 'login');
    $page = $open($staff, $server);
    $results['staff who may not start it aren\'t told what starting it asks'] = $page->foot === 'The server is stopped, so it takes no commands.' ?: $page->foot;

    /* A start that waits --------------------------------------------------------------------------------------------------- */

    $at('04:29:31');
    $answer = $press($owner, $server);
    $results['Start starts it, as any other'] = $sent() === ['power start'] && $answer->fault === '' && $answer->says === [] && $answer->shows === 'Starting' ?: json_encode($answer->shows);
    $results['its machine says so, and is heard'] = $boots($server, $begins()) === 200;
    $jobs = $queued();
    $results['the start is looked at ten seconds later'] = count($jobs) === 1 && $jobs[0]->delay === WaitForLogin::AFTER && $jobs[0]->began === null ?: json_encode($jobs);
    $page = $open($owner, $server);
    $results['until the script asks, the console asks for nothing'] = $page->asks === '' && $page->types && str_contains($page->head, 'Starting') ?: $page->asks;

    $wings['logs'][$server->uuid] = [...$begins(), ...$asks('HnKQgsLT')];
    $page = $open($owner, $server);
    $results['once it does, the console says what the server needs, and until when it waits'] = str_starts_with($page->asks, "To finish starting, this server needs a Hytale login, with an account that owns the game. Nobody can join until it has one. The server waits until 05:49. Later starts don't ask, unless the last was more than 30 days ago.") ?: $page->asks;
    $results['its button leads to Hytale\'s own page with the code, in a new tab'] = str_contains($page->button, 'href="' . PAGE . 'HnKQgsLT"') && str_contains($page->button, 'target="_blank"') && str_contains($page->button, 'rel="noopener noreferrer"') && str_contains($page->button, 'aria-label="Log in to Hytale, in a new tab"') && str_contains($page->button, 'lv-btn-main') ?: $page->button;
    $results['it says where commands go in that they do once it has started'] = !$page->types && $page->foot === 'Commands go in once the server has started.' ?: $page->foot;
    $results['the head says who pressed Start, and leaves the login to the console'] = str_contains($page->head, "gus$suffix pressed Start at 05:29") && !str_contains($page->head, 'login') ?: $page->head;
    $page = $open($owner, $server, 'files');
    $results['on every other screen the head says that it needs one'] = str_contains($page->head, "gus$suffix pressed Start at 05:29 Needs a Hytale login") ?: $page->head;
    $results['and leads to the console'] = (bool) preg_match("#<a href=\"[^\"]*/server/$server->uuid_short/console\"[^>]*class=\"lv-link lv-how-thing\"[^>]*>Needs a Hytale login</a>#", $page->headHtml);
    $results['so does a phone\'s menu, beside Console'] = substr_count($page->all, 'Needs a Hytale login') === 2 ?: substr_count($page->all, 'Needs a Hytale login');
    $page = $open($owner);
    $results['and its row in the list'] = $page->status === 200 && substr_count($page->all, 'Needs a Hytale login') === 1 ?: "$page->status, " . substr_count($page->all, 'Needs a Hytale login');

    $page = $open($staff, $server);
    $results['whoever may not start it is told what it waits for, and whose it is to do'] = $page->asks === "To finish starting, this server needs a Hytale login. Nobody can join until it has one. gus$suffix can log it in." && $page->button === '' ?: $page->asks;
    $results['and gets the link from nowhere on the page'] = !str_contains($page->all, 'HnKQgsLT');
    $lets($server, May::ControlConsole, May::ControlStart);
    $page = $open($staff, $server);
    $results['whoever may start it may log it in'] = str_contains($page->button, PAGE . 'HnKQgsLT') && str_contains($page->head, "gus$suffix's server");

    /* Whose words are believed -------------------------------------------------------------------------------------------- */

    $says = function (array $log, array $set = []) use ($server, $settings, &$wings, $fresh) {
        ServerVariable::query()->where('server_id', $server->id)->delete();
        foreach ($set as $name => $value) {
            ServerVariable::query()->create(['server_id' => $server->id, 'variable_id' => $settings[$name]->id, 'variable_value' => $value]);
        }
        $wings['logs'][$server->uuid] = $log;
        $fresh();

        return Login::of($server->fresh());
    };
    $code = fn (?Login $login) => $login ? Str::after($login->link, '=') : null;
    $results['a player who says the same line is not the script'] = $says([...$begins(), "<Mallory>   Please visit: " . PAGE . 'EViLcODE']) === null;
    $results['nor is a page that isn\'t Hytale\'s'] = $says([...$begins(), '  Please visit: https://oauth.accounts.hytale.com.example.net/oauth2/device/verify?user_code=EViLcODE']) === null;
    $results['a code that is more than a code isn\'t one'] = $says([...$begins(), '  Please visit: ' . PAGE . 'EViL&redirect_uri=https://example.net']) === null && $says([...$begins(), '  Please visit: ' . PAGE . '"><script>']) === null;
    $results['nothing is read once the game itself runs, where a mod could write one'] = $says([...$begins('0.5.4'), ...$starts, ...$asks('EViLcODE')]) === null;
    $results['nor over a link the script gave, once someone has logged in'] = $says([...$begins(), ...$asks('HnKQgsLT'), ...$given, ...$starts, ...$asks('EViLcODE')]) === null;
    $results['a log longer than its machine gives tells nothing, as its beginning is gone'] = $says([...array_fill(0, 95, 'a line'), ...$asks('HnKQgsLT')]) === null;

    /* How long it waits ---------------------------------------------------------------------------------------------------- */

    $until = fn (?Login $login) => $login?->until->format('H:i:s');
    $results['a new server on the newest version waits for two links'] = $until($says([...$begins(), ...$asks('HnKQgsLT')])) === '04:49:31' ?: $until($says([...$begins(), ...$asks('HnKQgsLT')]));
    $results['one on a version of its own waits for one'] = $until($says([...$begins(), ...$asks('HnKQgsLT')], ['SERVER_VERSION' => '0.5.3'])) === '04:39:31';
    $results['one that has the game and looks for a newer waits for two'] = $until($says([...$begins('0.5.4'), ...$asks('HnKQgsLT')])) === '04:49:31';
    $results['one that has it and looks for none waits for one'] = $until($says([...$begins('0.5.4'), ...$asks('HnKQgsLT')], ['AUTO_UPDATE' => '0'])) === '04:39:31';
    $results['one set to start without a login, with the game there, waits for nobody'] = $says([...$begins('0.5.4'), ...$asks('HnKQgsLT')], ['HYTALE_API_AUTH' => '0']) === null && $says([...$begins(), ...$asks('HnKQgsLT')], ['HYTALE_API_AUTH' => '0']) !== null;
    $results['a link that works another time is waited for that long'] = $until($says([...$begins(), ...$asks('HnKQgsLT', 900)])) === '04:59:31';
    $second = $says([...$begins(), ...$asks('HnKQgsLT'), ...$ranOut, ...$asks('WdLsPnGG')]);
    $results['the second link takes the first one\'s place, and the wait ends when it did'] = $code($second) === 'WdLsPnGG' && $until($second) === '04:49:31' ?: $until($second);
    $says([...$begins(), ...$asks('HnKQgsLT')]);

    /* Stop, while it waits -------------------------------------------------------------------------------------------------- */

    $at('04:33:00');
    $sent();
    $wings['killed'] = 'stopping'; // for the second or two its machine takes to end it
    $answer = $press($owner, $server, 'stop');
    $results['Stop ends it at once, as the script hears no other'] = $sent() === ['power kill'] && $answer->shows === 'Stopped' ?: json_encode($answer->shows);
    $shown = [$told($answer, 'stopping'), $told($answer), $told($answer, 'offline')];
    $results['it stays Stopped while its machine ends it, and can be started once it has'] = $shown === ['Stopped', 'Stopped', 'Stopped start'] ?: json_encode($shown);
    [$wings['killed'], $wings['states'][$server->uuid]] = ['offline', 'offline'];
    $results['and is a stop in the server\'s activity, not a kill'] = $acts($server, 'server:power.stop')->count() === 1 && $acts($server, 'server:power.kill')->count() === 0;
    $page = $open($owner, $server);
    $results['it is Stopped then, by whoever pressed it'] = str_contains($page->head, "Stopped by $owner->username at 05:33") && $page->asks === '' && $page->cause === '' ?: $page->head;
    $results['and its next start asks again'] = $page->foot === 'It has never run. Starting it the first time asks for a Hytale login, with an account that owns the game.' ?: $page->foot;
    $results['the look at the start that was stopped comes to nothing'] = (function () use ($jobs, $works, $queued, $sent) {
        $works($jobs[0]);

        return $queued() === [] && $sent() === [];
    })();

    /* Nobody logs in -------------------------------------------------------------------------------------------------------- */

    $at('04:29:31');
    $press($owner, $server);
    $sent();
    $boots($server, $begins());
    $follow(3);
    $results['until the script asks it is looked at every quarter of a minute'] = now()->format('H:i:s') === '04:30:11' ?: now()->format('H:i:s');
    $wings['logs'][$server->uuid] = [...$begins(), ...$asks('HnKQgsLT')];
    $works($queued()[0]);
    $jobs = $queued();
    $results['once it does, it is looked at again just before it gives up'] = count($jobs) === 1 && now()->addSeconds($jobs[0]->delay)->format('H:i:s') === '04:49:23' && $jobs[0]->began === $start->copy()->setTimeFromTimeString('04:29:31')->timestamp && $sent() === [] ?: json_encode([$jobs, now()]);
    $wings['logs'][$server->uuid] = [...$begins(), ...$asks('HnKQgsLT'), ...$ranOut, ...$asks('WdLsPnGG')];
    $works($jobs[0]);
    $results['with nobody logged in by then, the start is ended'] = $sent() === ['power kill'] && $queued() === [];
    $missed = $acts($server, Login::MISSED)->first();
    $results['which is when it stopped, for its players too'] = $missed && Power::stopped($server->fresh())?->equalTo($missed->timestamp) ?: (string) Power::stopped($server->fresh());
    $results['by nobody, for its activity, with the reason'] = $missed?->actor_id === null && $missed?->properties->all() === ['to' => 'Hytale', 'new' => true, 'minutes' => 20] ?: json_encode($missed);
    $results['which says so in words'] = str_contains($text((string) $missed?->htmlable()), 'Stopped the server, as nobody logged in to Hytale') ?: $text((string) $missed?->htmlable());
    $page = $open($owner, $server);
    $results['the server is Stopped, not Crashed, and its head says why'] = str_contains($page->head, 'Orbis Stopped') && str_contains($page->head, 'Stopped at 05:49, as nobody logged in') ?: $page->head;
    $results['the log is given the reason once, with the time'] = $page->cause === 'Nobody logged in to Hytale in 20 minutes, so the server stopped at 05:49:23. Its next start asks again' && $page->of === (string) $missed?->id ?: $page->cause;
    $results['and the foot of it says what Start asks for'] = $page->foot === 'It has never run. Starting it the first time asks for a Hytale login, with an account that owns the game.' && $page->start === 'orange' ?: $page->foot;
    $lets($server, May::ControlConsole);
    $page = $open($staff, $server);
    $results['whoever may not start it has the reason too, and what it leads to is left to others'] = str_starts_with($page->cause, 'Nobody logged in to Hytale') && $page->foot === 'The server is stopped, so it takes no commands.' ?: $page->foot;

    /* Its machine starts it again by itself --------------------------------------------------------------------------------- */

    $at('04:50:00');
    $boots($server, [...$begins(), ...$asks('NoBoDyHe')]);
    $looks = $follow();
    $results['a second start that waits, which nobody pressed, is ended at once'] = $looks === 1 && $sent() === ['power kill'] && now()->format('H:i:s') === '04:50:10' ?: json_encode([$looks, now()]);
    $page = $open($owner, $server);
    $results['and says no minutes that it didn\'t wait'] = $page->cause === 'Nobody logged in to Hytale, so the server stopped at 05:50:10. Its next start asks again' ?: $page->cause;
    $at('05:00:00');
    $press($owner, $server);
    $sent();
    $boots($server, [...$begins(), ...$asks('PrEsSeDb')]);
    $follow(1);
    $results['one that somebody presses waits its time again'] = $sent() === [] && ($jobs = $queued()) && now()->addSeconds($jobs[0]->delay)->format('H:i:s') === '05:19:52';

    /* Somebody does ---------------------------------------------------------------------------------------------------------- */

    $wings['logs'][$server->uuid] = [...$begins(), ...$asks('PrEsSeDb'), ...$given, ...$plans];
    $page = $open($owner, $server);
    $results['logged in, the console asks no more, and it goes on starting'] = $page->asks === '' && str_contains($page->head, 'Starting') && !str_contains($page->all, 'Needs a Hytale') ?: $page->asks;
    $results['the look at it ends there'] = (function () use ($jobs, $works, $queued, $sent) {
        $works($jobs[0]);

        return $queued() === [] && $sent() === [];
    })();
    $wings['states'][$server->uuid] = 'running';
    $wings['logs'][$server->uuid] = [...$begins('0.5.4'), ...$starts, 'Hytale Server Booted! [Multiplayer]'];
    $page = $open($owner, $server);
    $results['once it runs it is as any other'] = $page->types && $page->asks === '' && str_contains($page->head, 'Running') && $page->cause === '';
    $at('06:00:00');
    $boots($server, [...$begins('0.5.4'), ...$starts]);
    $results['a start that has its login is looked at once, and left alone'] = $follow() === 1 && $sent() === [];
    $wings['states'][$server->uuid] = 'stopping';
    $wings['since'][$server->uuid] = null;
    $page = $open($owner, $server);
    $results['stopped by its machine alone, the head names nobody'] = !str_contains($page->head, 'pressed Stop');
    $press($owner, $server, 'restart');
    $sent();
    $wings['states'][$server->uuid] = 'stopping';
    $results['restarted, it says who pressed it'] = str_contains($open($owner, $server)->head, "gus$suffix pressed Restart at 07:00") ?: $open($owner, $server)->head;
    $press($owner, $server, 'stop');
    $wings['states'][$server->uuid] = 'offline';
    $page = $open($owner, $server);
    $results['stopped, it promises no login where its last start asked for none'] = $page->foot === 'The server is stopped, so it takes no commands.' && $page->cause === '' ?: $page->foot;

    /* An account that may not own the game ------------------------------------------------------------------------------------ */

    $other = $serverOf('Zone Four');
    $lets($other, May::ControlConsole);
    $at('07:00:00');
    $press($owner, $other);
    $boots($other, [...$begins(), ...$asks('HnKQgsLT'), ...$given, ...$plans, $in('96', '[api] Remote: 0.5.4'), $in('93', "[api] Attempt 1/3 failed: 'url'"), $in('93', "[api] Attempt 2/3 failed: 'url'"), $in('93', "[api] Attempt 3/3 failed: 'url'"), ...$refuses]);
    $wings['states'][$other->uuid] = 'offline';
    $wings['kept'][$other->uuid] = now();
    $crashed = $other->id;
    $sent();
    $page = $open($owner, $other);
    $results['a login Hytale gives no download for: the console offers another, in orange'] = $page->other && $page->start === 'outlined' && $page->foot === 'Start tries the same account again.' ?: "$page->start: $page->foot";
    // In a script in the page's own data, so in quotes three deep.
    $results['its last log is there as the page opens, as its machine sends none of a server that is down'] = str_contains(str_replace('\\', '', $page->all), "last: JSON.parse('[") && str_contains(str_replace('\\', '', $page->all), '[api] Attempt 3/3 failed: u0027urlu0027');
    $wings['disk'] = 55 * 1024 ** 3;
    cache()->forget("servers.$other->uuid.resources");
    $full = $open($owner, $other);
    $wings['disk'] = 5000;
    cache()->forget("servers.$other->uuid.resources");
    $results['with its storage full no login helps, so room is made first'] = !$full->other && $full->start === 'outlined' && str_contains($full->all, 'Make room on Files') && str_contains($full->foot, 'Its storage is full, 54 of 54 GiB') ?: "$full->start: $full->foot";
    $results['and the log says what is likely'] = $page->cause === 'Hytale gave the server no download. The account it is logged in with may not own the game.' && str_starts_with($page->of, 'refused-') ?: $page->cause;
    $results['Start is outlined on its other screens too'] = ($page = $open($owner, $other, 'files'))->start === 'outlined' ?: "$page->status, $page->start: $page->head";
    $page = $open($staff, $other);
    $results['whoever may not start it has the reason, and no button'] = !$page->other && str_starts_with($page->cause, 'Hytale gave the server no download.') && $page->foot === 'The server crashed, so it takes no commands.' ?: $page->foot;
    $results['nor does a press of theirs do anything'] = $press($staff, $other, '@livery-other-login') === 403 && $sent() === [];
    $wings['mute'] = true;
    $answer = $press($owner, $other, '@livery-other-login');
    $wings['mute'] = false;
    $results['while its machine doesn\'t answer, nothing changed and it says so'] = str_contains($answer->fault, "The machine Zone Four runs on didn't answer, so nothing changed.") && $sent() === [] && $acts($other, 'server:login.forget')->count() === 0 ?: $answer->fault;
    $at('07:05:00');
    $answer = $press($owner, $other, '@livery-other-login');
    $results['pressed, the server forgets its login and starts'] = $sent() === ['delete .hytale-auth.json', 'power start'] && $answer->shows === 'Starting' && $answer->fault === '';
    $results['the log is told who had it do so'] = $answer->says === ["gus$suffix had the server forget its Hytale login"] ?: json_encode($answer->says);
    $results['and so is its activity'] = str_contains($text((string) $acts($other, 'server:login.forget')->first()?->htmlable()), 'Had the server forget its Hytale login') ?: $text((string) $acts($other, 'server:login.forget')->first()?->htmlable());
    $crashed = null;
    $boots($other, [...$begins(), ...$asks('WdLsPnGG')]);
    $page = $open($owner, $other);
    $results['it asks for another then, and says what would give it the same one twice'] = str_contains($page->asks, 'The server waits until 08:25. If your browser is still logged in to Hytale with the other account, log out there first.') && !str_contains($page->asks, "Later starts don't ask") ?: $page->asks;
    $results['pressed once more meanwhile, it does nothing'] = $press($owner, $other, '@livery-other-login')->fault === '' && $sent() === [];
    foreach ([
        'too little room on the disk' => $in('91', '[api] Insufficient space: 1200 MB free, 2100 MB needed'),
        'a download that broke off' => "\r[api] 120.0/1400.0 MB (9%)\r[api] 121.0/1400.0 MB (9%)",
        'a connection that failed' => $in('93', "[api] Attempt 3/3 failed: HTTPSConnectionPool(host='account-data.hytale.com', port=443): Max retries exceeded"),
    ] as $what => $line) {
        $wings['states'][$other->uuid] = 'offline';
        $wings['logs'][$other->uuid] = [...$begins(), ...$asks('HnKQgsLT'), ...$given, ...$plans, $in('96', '[api] Remote: 0.5.4'), $line, ...$refuses];
        $page = $open($owner, $other);
        $results["$what isn't blamed on the account"] = !$page->other && $page->cause === '' && $page->start === 'orange';
    }

    /* Where the panel was away as the time was up ------------------------------------------------------------------------------ */

    $old = $serverOf('Old Orbis');
    $at('08:00:00');
    $press($owner, $old);
    $sent();
    $boots($old, [...$begins('0.5.3'), ...$asks('HnKQgsLT')]);
    $follow(1);
    [$late] = $queued();
    $wings['logs'][$old->uuid] = [...$begins('0.5.3'), ...$asks('HnKQgsLT'), ...$ranOut, ...$asks('WdLsPnGG'), ...$ranOut, $in('93', '[auth] Continuing without pre-acquired tokens'), ...$starts];
    $works($late);
    $results['one that went on without a login is looked at until it runs'] = count($more = $queued()) === 1 && $sent() === [];
    $wings['states'][$old->uuid] = 'running';
    $works($more[0]);
    $results['then stopped, as nobody could join it, and as any other, as its world is open'] = $sent() === ['power stop'] && $queued() === [] && $acts($old, Login::MISSED)->first()?->properties->all() === ['to' => 'Hytale', 'new' => false, 'minutes' => 0];
    $wings['states'][$old->uuid] = 'offline';
    $page = $open($owner, $old);
    $results['its next start asks for a login, though it isn\'t its first'] = $page->foot === 'Starting it asks for a Hytale login, with an account that owns the game.' && str_starts_with($page->cause, 'Nobody logged in to Hytale, so the server stopped at ') ?: $page->foot;

    $at('09:00:00');
    $press($owner, $old);
    $sent();
    $boots($old, [...$begins('0.5.3'), ...$asks('GiVeNLaT')]);
    $follow(1);
    [$late] = $queued();
    $wings['kept'][$old->uuid] = now()->addMinutes(3);
    $wings['states'][$old->uuid] = 'running';
    $wings['logs'][$old->uuid] = array_fill(0, 100, 'a line');
    $works($late);
    $results['one that somebody did log in is left alone, though its log says so no more'] = $sent() === [] && $queued() === [];
    $wings['kept'][$old->uuid] = $start->copy();
    $wings['since'][$old->uuid] = now()->subMinute();
    $works($late);
    $results['and so is another start since'] = $sent() === [] && $queued() === [];
    $over = function (?Carbon $kept, bool $down = false) use (&$wings, $old) {
        [$wings['kept'][$old->uuid], $wings['down']] = [$kept, $down];
        $over = Login::over($old->fresh());
        $wings['down'] = false;

        return $over;
    };
    $results['one it keeps is over once its days are, which its file\'s date tells, as long as its machine does'] = [$over(now()->subDays(29)), $over(now()->subDays(31)), $over(null), $over(now(), down: true)] === [false, true, true, null] ?: json_encode([$over(now()->subDays(29)), $over(now()->subDays(31)), $over(null), $over(now(), down: true)]);

    /* Every other game ---------------------------------------------------------------------------------------------------------- */

    $pond = $serverOf('Smol Pond', $paper);
    $wings['read'] = 0;
    $at('10:00:00');
    $page = $open($owner, $pond);
    $results['a game that asks for none has nothing of it'] = $page->foot === 'The server is stopped, so it takes no commands.' && !str_contains($page->all, 'Hytale') && $page->asks === '' ?: $page->foot;
    $press($owner, $pond);
    $boots($pond, [...$begins(), ...$asks('EViLcODE')]);
    $page = $open($owner, $pond);
    $results['nor has its start, whatever its log says, and nothing reads that'] = $page->asks === '' && $queued() === [] && $wings['read'] === 0 && !str_contains($page->all, 'EViLcODE') && Login::over($pond->fresh()) === false;
    config(['queue.default' => 'sync']);
    $boots($other, [...$begins(), ...$asks('WdLsPnGG')]);
    $results['where no queue can wait, a start isn\'t looked for all at once'] = $queued() === [];
} finally {
    Carbon::setTestNow();
    $app['auth']->forgetGuards();
    foreach (array_reverse($made) as $model) {
        if ($model instanceof Server) {
            ActivityLog::query()->whereHas('subjects', fn ($query) => $query->where('subject_id', $model->id)->where('subject_type', $model->getMorphClass()))->delete();
            Subuser::query()->where('server_id', $model->id)->delete();
            ServerVariable::query()->where('server_id', $model->id)->delete();
            $model->allocations()->update(['server_id' => null]);
            $model->update(['allocation_id' => null]);
        }
        if ($model instanceof Node) {
            $model->allocations()->delete();
        }
        if ($model instanceof Egg) {
            EggVariable::query()->where('egg_id', $model->id)->delete();
        }
        $model->delete();
    }
}
foreach ($results as $name => $ok) {
    echo $ok === true ? 'ok   ' : 'FAIL ', $name, $ok === true || $ok === false ? '' : ": $ok", "\n";
}
exit(in_array(false, array_map(fn ($ok) => $ok === true, $results), true) ? 1 : 0);
