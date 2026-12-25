<?php
// Follows what plugins have to say of a server's starts in the local panel, against a made-up Wings and made-up plugins: what
// would keep one that runs from starting again (Foresees), which its head says while it is still up; a start or a restart that
// isn't made, as it would cost what can't be had back (Withheld), and why, where it was pressed; one before which something is
// put in place, for which the server is held; and a server that is down of nothing of its own and is started again by itself
// (Power::returnsFrom), until somebody presses Stop. From .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/starts.php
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
use App\Repositories\Daemon\DaemonServerRepository;
use Dom\Element;
use Dom\HTMLDocument;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use GuzzleHttp\Psr7\Response as Answer;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use QuackHost\Livery\Fix;
use QuackHost\Livery\Fixer;
use QuackHost\Livery\Foresees;
use QuackHost\Livery\Livewire\ServerHead;
use QuackHost\Livery\Power;
use QuackHost\Livery\Withheld;

config(['cache.default' => 'array', 'app.debug' => false, 'session.driver' => 'array']);
Illuminate\Support\Facades\Cache::setDefaultDriver('array');
$hot = tempnam(sys_get_temp_dir(), 'starts-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Illuminate\Support\Facades\Vite::useHotFile($hot);
register_shutdown_function(fn () => @unlink($hot));

/* A made-up Wings, and made-up plugins ----------------------------------------------------------------------------------- */

// Half past one, on the clock of who has the server.
Carbon::setTestNow(Carbon::parse('2026-12-20 00:30:00', 'UTC'));
$wings = ['states' => [], 'sent' => []];
$named = ''; // as Wings names itself in each answer, without which the panel takes a refusal for no answer
Http::preventStrayRequests();
Http::fake(function ($request) use (&$wings, &$named) {
    [$uuid, $action] = explode('/', preg_replace('#^/api/servers/?#', '', (string) parse_url($request->url(), PHP_URL_PATH)), 2) + ['', ''];
    $one = fn (string $uuid) => ['configuration' => ['uuid' => $uuid], 'state' => $wings['states'][$uuid] ?? 'offline', 'utilization' => ['uptime' => 7 * 60 * 1000, 'memory_bytes' => 0, 'disk_bytes' => 5000]];
    if ($action === 'power') {
        $wings['sent'][] = $request['action'];
        $wings['states'][$uuid] = ['start' => 'starting', 'restart' => 'stopping'][$request['action']] ?? 'offline';
    }

    return Http::response(match (true) {
        $uuid === '' => Server::query()->pluck('uuid')->map($one)->all(),
        $action === '' => $one($uuid),
        default => [],
    }, 200, ['User-Agent' => $named]);
});

/** What the panel tells a server's machine, as a plugin that minds a server's starts has it. */
$minds = new class() extends DaemonServerRepository
{
    /** @var ?Closure(Server): void what it does of a start or a restart in place of having it sent */
    public static ?Closure $does = null;

    public function power(string $action): Response
    {
        if (self::$does === null || !in_array($action, ['start', 'restart'], true)) {
            return parent::power($action);
        }
        (self::$does)($this->server);

        return new Response(new Answer(204));
    }
};
$app->bind(DaemonServerRepository::class, $minds::class);

/** One that finds what is in the way of a start only once the server is down. */
$fixer = new class() implements Fixer
{
    public ?Fix $has = null;

    public function of(Server $server, ?User $user): ?Fix
    {
        return $this->has;
    }

    public function stands(Server $server): bool
    {
        return $this->has !== null;
    }

    public function look(Server $server, bool $again = false): void {}

    public function do(Server $server, User $user, bool $other): array
    {
        return ['done' => true, 'said' => [], 'refusal' => null, 'then' => null];
    }
};
/** And one that knows it before. */
$knows = new class() implements Foresees
{
    /** @var ?Closure(Server, ?User): ?Fix */
    public ?Closure $ahead = null;

    public function ahead(Server $server, ?User $user): ?Fix
    {
        return $this->ahead ? ($this->ahead)($server, $user) : null;
    }

    public function of(Server $server, ?User $user): ?Fix
    {
        return null;
    }

    public function stands(Server $server): bool
    {
        return false;
    }

    public function look(Server $server, bool $again = false): void {}

    public function do(Server $server, User $user, bool $other): array
    {
        return ['done' => true, 'said' => [], 'refusal' => null, 'then' => null];
    }
};

/* Who asks, and what they see ------------------------------------------------------------------------------------------- */

$suffix = Str::lower(Str::random(6));
$results = $made = [];
$keep = function ($model) use (&$made) {
    $made[] = $model;

    return $model;
};
$person = fn (string $name) => $keep(User::factory()->create(['username' => "$name$suffix", 'email' => "$name-$suffix@example.com", 'timezone' => 'Europe/Oslo', 'language' => 'en']));
$parts = FilamentView::getFacadeRoot();
$first = (fn () => $this->renderHooks)->call($parts);
// Each is a request of its own, as a browser's is.
$fresh = function (User $user, Server $server) use ($app, $parts, $first) {
    Illuminate\Support\Facades\Context::flush();
    cache()->flush();
    $app['auth']->forgetGuards();
    $app['session']->forgetDrivers();
    $app->forgetInstance('session.store');
    $app->forgetScopedInstances();
    Illuminate\Support\Facades\Facade::clearResolvedInstance('filament');
    (fn () => $this->renderHooks = $first)->call($parts);
    $app['auth']->guard()->setUser($user->fresh());
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant($server->fresh(), isQuiet: true);
    Filament::bootCurrentPanel();
};
/** The head by itself, as it is on one of a server's screens, which it tells by the page's address. */
$heads = [
    'files' => new class() extends ServerHead
    {
        public function mount(): void
        {
            parent::mount();
            $this->route = 'filament.server.resources.files.index';
        }
    },
    'schedules' => new class() extends ServerHead
    {
        public function mount(): void
        {
            parent::mount();
            $this->route = 'filament.server.resources.schedules.index';
        }
    },
    'console' => new class() extends ServerHead
    {
        public function mount(): void
        {
            parent::mount();
            [$this->onConsole, $this->route] = [true, 'filament.server.pages.console'];
        }
    },
];
$head = function (User $user, Server $server, string $screen = 'files') use ($fresh, $heads) {
    $fresh($user, $server);

    return Livewire::test($heads[$screen]::class, ['server' => $server->fresh()]);
};
$read = fn (Testable $page) => HTMLDocument::createFromString("<!DOCTYPE html><html><body>{$page->html()}</body></html>", LIBXML_NOERROR);
$text = fn (?Element $part) => trim((string) preg_replace('/\s+/', ' ', str_replace("\u{00A0}", ' ', $part->textContent ?? '')));
$word = fn (Testable $page) => $text($read($page)->querySelector('.lv-head-name .lv-tag'));
$since = fn (Testable $page) => $text($read($page)->querySelector('.lv-how-since'));
/** What its line says beyond that, but for what comes only by its scripts: words, and where they lead, if they are a link. */
$line = fn (Testable $page) => array_map(fn (Element $one) => [$text($one), $one->localName === 'a' ? (string) $one->getAttribute('href') : null], iterator_to_array($read($page)->querySelectorAll('.lv-how-thing:not([hidden]):not(.lv-still)')));
/** The buttons that can be pressed. */
$on = fn (Testable $page) => array_values(array_map($text, array_filter(iterator_to_array($read($page)->querySelectorAll('.lv-head-power button')), fn (Element $button) => $button->getAttribute('aria-disabled') !== 'true')));
/** What a refused press says under the head. */
$band = fn (Testable $page) => $text($read($page)->querySelector('.lv-head-band'));
/** What the page was told as it last answered, each with what it said. */
$told = fn (Testable $page) => array_map(fn (array $one) => trim("$one[name] " . ($one['params']['words'] ?? '')), $page->effects['dispatches'] ?? []);
$sent = function () use (&$wings) {
    [$was, $wings['sent']] = [$wings['sent'], []];

    return $was;
};
$did = fn (Server $server) => ActivityLog::query()->where('event', 'like', 'server:power.%')->whereHas('subjects', fn ($query) => $query->where('subject_id', $server->id)->where('subject_type', $server->getMorphClass()))->orderBy('id')->pluck('event')->all();

try {
    $owner = $person('gus');
    $staff = $person('pip');
    $node = $keep(Node::factory()->create(['fqdn' => "wings-$suffix.test", 'scheme' => 'https', 'daemon_listen' => 8080, 'daemon_connect' => 8080, 'maintenance_mode' => false]));
    $named = "Pelican Wings/v1.0.0 (id:$node->daemon_token_id)";
    $egg = $keep(Egg::factory()->create(['name' => 'Bedrock', 'tags' => [], 'features' => [], 'startup_commands' => ['Default' => 'run'], 'docker_images' => ['One' => 'one'], 'script_install' => '']));
    config(["livery.games.$egg->uuid" => ['name' => 'Minecraft: Bedrock Edition', 'port' => 19132, 'says' => 'apart']]);
    $main = Allocation::factory()->create(['node_id' => $node->id, 'ip' => '10.0.0.1', 'ip_alias' => '203.0.113.61', 'port' => 19132, 'server_id' => null]);
    $server = $keep(Server::factory()->create(['name' => 'Goose Island', 'owner_id' => $owner->id, 'node_id' => $node->id, 'egg_id' => $egg->id, 'allocation_id' => $main->id, 'memory' => 4 * 1024, 'disk' => 36 * 1024, 'status' => null, 'installed_at' => now()->subYear(), 'created_at' => now()->subYear(), 'startup' => 'run', 'image' => 'one', 'backup_limit' => 3]));
    $main->update(['server_id' => $server->id]);
    $mine = Subuser::query()->create(['user_id' => $staff->id, 'server_id' => $server->id, 'permissions' => ['websocket.connect', 'control.console', 'control.start']]);
    $wings['states'][$server->uuid] = 'running';
    Fix::from($knows, first: true);
    Fix::from($fixer, first: true);

    /* What would keep it from starting again ------------------------------------------------------------------------------- */

    $results['of a server that nothing would keep down its head says no more'] = ($said = $line($head($owner, $server))) === [] ?: json_encode($said);
    $fixer->has = new Fix('one', null, 'Something is in the way.', 'Put it right', lead: ["Can't start: see why", '/one']);
    $results['nor of what is only known once it is down'] = ($said = $line($head($owner, $server))) === [] ?: json_encode($said);
    // Whoever may not open the screen where that is put right is told all the same.
    $knows->ahead = fn (Server $its, ?User $user) => new Fix('lost', null, 'Goose Guard is gone.', lead: ["Can't start again: an add-on is gone", $user?->id === $its->owner_id ? '/add-ons' : null], on: ['schedules']);
    $results['what would keep it down is said while it still runs, with the way to where that is put right'] = ($said = $line($head($owner, $server))) === [["Can't start again: an add-on is gone", '/add-ons']] ?: json_encode($said);
    $results['on its console as well'] = ($said = $line($head($owner, $server, 'console'))) === [["Can't start again: an add-on is gone", '/add-ons']] ?: json_encode($said);
    $results['and without the way there, to whoever may not go it'] = ($said = $line($head($staff, $server))) === [["Can't start again: an add-on is gone", null]] ?: json_encode($said);
    $results['a screen that says it itself has it once'] = ($said = $line($head($owner, $server, 'schedules'))) === [] ?: json_encode($said);
    $wings['states'][$server->uuid] = 'starting';
    $results['one on its way up is let come up first'] = ($said = $line($head($owner, $server))) === [] ?: json_encode($said);
    $wings['states'][$server->uuid] = 'offline';
    $results['and once it is down, what is in the way of its start is said in its place'] = ($said = $line($head($owner, $server))) === [["Can't start: see why", '/one']] ?: json_encode($said);
    $fixer->has = $knows->ahead = null;

    /* A start that isn't made ------------------------------------------------------------------------------------------------ */

    $why = "Goose Guard isn't on the server, and without it every item from it in the world is lost for good.";
    $minds::$does = fn () => throw new Withheld($why);
    $wings['states'][$server->uuid] = 'running';
    $page = $head($owner, $server)->call('restart');
    $results['a restart that isn\'t made says why under the head, and the server runs on'] = [$band($page), $word($page), $on($page), $sent(), $did($server)] === [$why, 'Running', ['Restart', 'Stop'], [], []] ?: json_encode([$band($page), $word($page), $on($page), $did($server)]);
    $results['what led to the press goes on, and nothing waits for a restart'] = ($said = $told($page)) === ['console-status'] ?: json_encode($said);
    $results['which is over with the next press'] = ($said = $band($page->call('stop'))) === '' && $sent() === ['stop'] ?: $said;
    $page = $head($owner, $server, 'console')->call('start');
    $results['on the console its log says it, as anything that is done there'] = [$told($page), $band($page), $word($page)] === [["livery-says The server isn't started: " . rtrim($why, '.'), 'console-status'], '', 'Stopped'] ?: json_encode([$told($page), $band($page), $word($page)]);
    $wings['states'][$server->uuid] = 'running';
    $page = $head($owner, $server, 'console')->call('restart');
    $results['and of a restart, that it isn\'t restarted'] = ($said = $told($page)[0] ?? null) === "livery-says The server isn't restarted: " . rtrim($why, '.') ?: json_encode($said);

    /* Something put in place before it --------------------------------------------------------------------------------------- */

    $minds::$does = fn (Server $its) => Server::query()->whereKey($its->id)->update(['status' => ServerState::Installing]);
    $page = $head($owner, $server, 'console')->call('restart');
    $results['a restart before which something is put in place has the server held at once'] = [$word($page), $on($page), $sent()] === ['Setting up', [], []] ?: json_encode([$word($page), $on($page)]);
    $results['and its page is told that it was pressed'] = in_array('livery-power', $told($page), true) ?: json_encode($told($page));
    // Let go of with the server down, as its start didn't come up.
    $wings['states'][$server->uuid] = 'offline';
    Server::query()->whereKey($server->id)->update(['status' => null]);
    $page->call('look');
    $results['let go of, it is as its machine has it, and not what the press would have led to'] = [$word($page), $on($page)] === ['Stopped', ['Start']] ?: json_encode([$word($page), $on($page)]);
    $page = $head($owner, $server)->call('start');
    $said = [$word($page), $on($page)];
    Server::query()->whereKey($server->id)->update(['status' => null]);
    $page->call('look');
    $results['nor is it on its way up where it was down, and nothing could be put in place'] = [$said, $word($page), $on($page)] === [['Setting up', []], 'Stopped', ['Start']] ?: json_encode([$said, $word($page), $on($page)]);
    $minds::$does = null;
    $page = $head($owner, $server)->call('start');
    $results['a start that goes out is waited for, as ever'] = [$word($page), $on($page), $sent()] === ['Starting', ['Stop'], ['start']] ?: json_encode([$word($page), $on($page)]);

    /* Started again by itself ------------------------------------------------------------------------------------------------- */

    ActivityLog::query()->whereHas('subjects', fn ($query) => $query->where('subject_id', $server->id)->where('subject_type', $server->getMorphClass()))->toBase()->delete();
    $wings['states'][$server->uuid] = 'offline';
    $results['a server that is down has nothing to stop'] = ($said = $on($head($owner, $server))) === ['Start'] ?: json_encode($said);
    // Until somebody stops it, and only while it is down: which server is asked about, too.
    $asked = [];
    Power::returnsFrom(function (Server $its) use (&$asked, $did) {
        $asked[] = $its->name;

        return in_array('server:power.stop', $did($its), true) ? null : now()->addMinutes(7);
    }, fn () => null);
    $results['one that is started again by itself has Stop, beside Start'] = ($said = [$on($head($owner, $server)), $asked]) === [['Start', 'Stop'], ['Goose Island']] ?: json_encode($said);
    $results['nobody has it who may not stop a server'] = ($said = $on($head($staff, $server))) === ['Start'] ?: json_encode($said);
    $page = $head($owner, $server)->call('stop');
    $results['pressed, it is told to its machine as any other, and noted, so nothing starts it'] = ($said = [$sent(), $did($server)]) === [['stop'], ['server:power.stop']] ?: json_encode($said);
    $results['and the head says at once who had it stay down, and that there is no more to stop'] = ($said = [$word($page), $since($page), $on($page)]) === ['Stopped', "Stopped by gus$suffix at 01:30", ['Start']] ?: json_encode($said);
    ActivityLog::query()->whereHas('subjects', fn ($query) => $query->where('subject_id', $server->id)->where('subject_type', $server->getMorphClass()))->toBase()->delete();
    $results['on the console the foot of its log hears of it at once, as its machine has nothing to tell'] = ($said = $told($head($owner, $server, 'console')->call('stop'))) === ['livery-power', 'console-status'] ?: json_encode($said);
    $wings['states'][$server->uuid] = 'running';
    $results['and of one that runs its machine tells it'] = ($said = $told($head($owner, $server, 'console')->call('stop'))) === ['livery-power'] ?: json_encode($said);
    $wings['states'][$server->uuid] = 'offline';
    ActivityLog::query()->whereHas('subjects', fn ($query) => $query->where('subject_id', $server->id)->where('subject_type', $server->getMorphClass()))->toBase()->delete();
    $server->update(['status' => ServerState::RestoringBackup]);
    $results['while something else has the server nothing can be pressed'] = ($said = $on($head($owner, $server))) === [] ?: json_encode($said);
    $server->update(['status' => null]);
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
