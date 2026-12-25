<?php
// Follows a server whose game has a newer version out than it has in the local panel, against a made-up Wings and a made-up
// plugin that keeps servers on their game's newest (Newer::from), as design's drawing has it (?newer): what stands at its
// log's foot, to its owner and to others, and what its two presses come to; which button is the one to press; the line under
// its name, the menu and the list of servers; how its console hears that something took the server, and what was done to it
// meanwhile (Power::doneFrom); and what stands on Settings where such a plugin's part has the place of Software, or one
// with how its game is played stands under that, and the port that a game takes beside its own. From .local/panel, after
// ./local.sh:
//   ../php/php.exe ../../tests/newer.php
// It leaves no user, node, egg or server behind.
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Enums\ContainerStatus;
use App\Enums\ServerState;
use App\Models\ActivityLog;
use App\Models\Allocation;
use App\Models\Egg;
use App\Models\Node;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use Dom\Element;
use Dom\HTMLDocument;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use QuackHost\Livery\Fix;
use QuackHost\Livery\Fixer;
use QuackHost\Livery\Keeper;
use QuackHost\Livery\Livewire\Behind;
use QuackHost\Livery\Livewire\Navbar;
use QuackHost\Livery\Livewire\ServerHead;
use QuackHost\Livery\Network;
use QuackHost\Livery\Newer;
use QuackHost\Livery\Pages\ServerSettings;
use QuackHost\Livery\Players;
use QuackHost\Livery\Power;
use QuackHost\Livery\SetUpAgain;
use QuackHost\Livery\Version;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

config(['cache.default' => 'array', 'app.debug' => false, 'session.driver' => 'array']);
Illuminate\Support\Facades\Cache::setDefaultDriver('array');
$hot = tempnam(sys_get_temp_dir(), 'newer-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Illuminate\Support\Facades\Vite::useHotFile($hot);
register_shutdown_function(fn () => @unlink($hot));

/* A made-up Wings, and made-up plugins ----------------------------------------------------------------------------------- */

// Half past one, on the clock of who has the server.
$now = Carbon::parse('2026-12-20 00:30:00', 'UTC');
Carbon::setTestNow($now);
$wings = ['states' => [], 'logs' => [], 'away' => false];
$named = ''; // as Wings names itself in each answer, without which the panel takes a refusal for no answer
Http::preventStrayRequests();
Http::fake(function ($request) use (&$wings, &$named) {
    if ($wings['away']) {
        throw new ConnectionException('no answer');
    }
    [$uuid, $action] = explode('/', preg_replace('#^/api/servers/?#', '', (string) parse_url($request->url(), PHP_URL_PATH)), 2) + ['', ''];
    $one = fn (string $uuid) => ['configuration' => ['uuid' => $uuid], 'state' => $wings['states'][$uuid] ?? 'offline', 'utilization' => ['uptime' => 7 * 60 * 1000, 'memory_bytes' => 0, 'disk_bytes' => 5000]];

    return Http::response(match (true) {
        $uuid === '' => Server::query()->pluck('uuid')->map($one)->all(),
        $action === '' => $one($uuid),
        $action === 'logs' => ['data' => $wings['logs'][$uuid] ?? []],
        default => [],
    }, 200, ['User-Agent' => $named]);
});

$keeper = new class() implements Keeper
{
    /** What it says to who has the server, and to anyone else. */
    public ?Newer $owners = null;

    public ?Newer $others = null;

    /** @var string[] how the server was each time it was asked, and whether someone was on it: "running, someone on" */
    public array $asked = [];

    /** @var string[] what was pressed: "gus update" */
    public array $pressed = [];

    /** @var array{said: string[], refusal: ?string, then: ?string} what a press comes to, after which it says $after to its owner */
    public array $comes = ['said' => [], 'refusal' => null, 'then' => null];

    public ?Newer $after = null;

    /** Whether it is just finding out which version the server has. */
    public bool $finds = false;

    public function looks(Server $server): bool
    {
        return $this->finds;
    }

    public function of(Server $server, ?User $user, ContainerStatus $status, bool $someone): ?Newer
    {
        $this->asked[] = $status->value . ($someone ? ', someone on' : '');

        return $user?->id === $server->owner_id ? $this->owners : $this->others;
    }

    public function do(Server $server, User $user, string $what): array
    {
        $this->pressed[] = "$user->username $what";
        $this->owners = $this->after;

        return $this->comes;
    }
};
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
// How many are on, who can't be told where it is null; and what was last done to the server, with when it ended, or without while it goes on.
$playing = 0;
$done = null;
// What stands on Settings in Software's place, of a plugin's own.
$part = new class() extends Component
{
    public Server $server;

    public function render(): string
    {
        return '<section class="lv-panel" id="software"><h2>Software</h2><p>Made up</p></section>';
    }
};
Livewire::component('newer-part', $part::class);
// And one under that, with how the game is played.
$plays = new class() extends Component
{
    public Server $server;

    public function render(): string
    {
        return '<section class="lv-panel" id="game"><h2>Game settings</h2><p>Made up too</p></section>';
    }
};
Livewire::component('newer-plays', $plays::class);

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
$fresh = function (User $user, ?Server $server = null) use ($app, $parts, $first) {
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
    if ($server) {
        Filament::setCurrentPanel(Filament::getPanel('server'));
        Filament::setTenant($server->fresh(), isQuiet: true);
        Filament::bootCurrentPanel();
    }
};
$read = fn (string $html) => HTMLDocument::createFromString(str_contains($html, '<html') ? $html : "<!DOCTYPE html><html><body>$html</body></html>", LIBXML_NOERROR);
$text = fn (?Element $part) => trim((string) preg_replace('/\s+/', ' ', str_replace("\u{00A0}", ' ', $part->textContent ?? '')));
/** Each button of a part, with how it looks, and whether it is out of use: "Start, orange". */
$buttons = fn (?Element $part) => array_map(fn (Element $button) => $text($button) . ', ' . match (true) {
    $button->classList->contains('lv-btn-main') => 'orange',
    $button->classList->contains('lv-btn-quiet') => 'quiet',
    default => 'outlined',
} . ($button->getAttribute('aria-disabled') === 'true' ? ', off' : ''), $part ? iterator_to_array($part->querySelectorAll('button.lv-btn')) : []);
/** What stands at the log's foot of it, as someone has it: the part, and what a request of its own makes of it. */
$foot = function (User $user, Server $server) use ($fresh) {
    $fresh($user, $server);

    return Livewire::test(Behind::class, ['server' => $server->fresh()]);
};
$says = fn (Testable $page) => $text($read($page->html())->body);
$acts = fn (Testable $page) => $buttons($read($page->html())->body);
$has = fn (Testable $page, string $what) => $read($page->html())->querySelector($what) !== null;
/** What a page told the others on its screen, as it last answered, each with what it said. */
$told = fn (Testable $page) => collect($page->effects['dispatches'] ?? [])->map(fn (array $one) => trim($one['name'] . ' ' . ($one['params']['words'] ?? '') . (($one['params']['over'] ?? false) ? ' (over)' : '') . (isset($one['params']['fell']) ? " ({$one['params']['fell']})" : '')))->all();
/** The head by itself, as it is on a screen or on the console, which it tells by the page's address. */
$console = new class() extends ServerHead
{
    public function mount(): void
    {
        parent::mount();
        [$this->onConsole, $this->route] = [true, 'filament.server.pages.console'];
    }
};
$head = function (User $user, Server $server, bool $onConsole = false) use ($fresh, $console) {
    $fresh($user, $server);

    return Livewire::test($onConsole ? $console::class : ServerHead::class, ['server' => $server->fresh()]);
};
$start = fn (Testable $page) => collect($acts($page))->first(fn (string $button) => str_starts_with($button, 'Start, '));
$line = fn (Testable $page) => $text($read($page->html())->querySelector('.lv-head-line'));
/** A whole page. */
$open = function (User $user, ?Server $server = null, string $screen = 'console') use ($app, $kernel, $fresh, $read) {
    $fresh($user);
    $request = Request::create($server ? "/server/$server->uuid_short/$screen" : '/', 'GET', server: ['HTTP_ACCEPT' => 'text/html']);
    $app->instance('request', $request);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return $read((string) $response->getContent());
};
/** What the menu says beside each screen, on a phone. */
$notes = function (HTMLDocument $page) use ($text) {
    $notes = [];
    foreach ($page->querySelectorAll('nav a > span, .lv-screens a > span') as $note) {
        $notes[trim(str_replace($note->textContent, '', $note->parentElement->textContent))] = $text($note);
    }

    return $notes;
};
/** What the list of servers says of one, under its name. */
$listed = fn (HTMLDocument $page, Server $server) => collect($page->querySelectorAll('.lv-server'))->first(fn (Element $row) => str_contains($row->getAttribute('href'), $server->uuid_short))?->querySelector('.lv-server-name > span:last-child');
$settings = function (User $user, Server $server) use ($fresh) {
    $fresh($user, $server);

    return Livewire::test(ServerSettings::class);
};
$status = function (callable $does) {
    try {
        return (fn () => $this->lastState->getResponse()->getStatusCode())->call($does());
    } catch (HttpExceptionInterface $exception) {
        return $exception->getStatusCode();
    }
};

try {
    $owner = $person('gus');
    $staff = $person('pip');
    $node = $keep(Node::factory()->create(['fqdn' => "wings-$suffix.test", 'scheme' => 'https', 'daemon_listen' => 8080, 'daemon_connect' => 8080, 'maintenance_mode' => false]));
    $named = "Pelican Wings/v1.0.0 (id:$node->daemon_token_id)";
    $egg = fn (string $name, string $script = '') => $keep(Egg::factory()->create(['name' => $name, 'tags' => [], 'features' => [], 'startup_commands' => ['Default' => 'run {{WORLD}}'], 'docker_images' => ['One' => 'one'], 'script_install' => $script]));
    [$bedrock, $hytale] = [$egg('Bedrock', 'fetch $GAME_VERSION'), $egg('Hytale')];
    config([
        "livery.games.$bedrock->uuid" => ['name' => 'Minecraft: Bedrock Edition', 'port' => 19132, 'says' => 'apart', 'software' => 'Bedrock Dedicated Server'],
        "livery.games.$hytale->uuid" => ['name' => 'Hytale', 'port' => 5520, 'says' => 'with', 'login' => ['page' => 'https://hytale.test/verify?user_code=', 'keeps' => '.auth', 'days' => 30]],
    ]);
    foreach (['GAME_VERSION' => ['Version', 'latest', ['required', 'string']], 'WORLD' => ['World Name', 'Geese', ['required', 'string', 'between:1,20', 'regex:/^[^\/. ]+$/']]] as $name => [$called, $value, $rules]) {
        $bedrock->variables()->create(['name' => $called, 'description' => '', 'env_variable' => $name, 'default_value' => $value, 'user_viewable' => true, 'user_editable' => true, 'rules' => $rules]);
    }
    $port = 19132;
    $serverOf = function (string $name, Egg $of) use ($owner, $staff, $node, $keep, &$port, &$wings) {
        $main = Allocation::factory()->create(['node_id' => $node->id, 'ip' => '10.0.0.1', 'ip_alias' => '203.0.113.61', 'port' => $port++, 'server_id' => null]);
        $server = $keep(Server::factory()->create(['name' => $name, 'owner_id' => $owner->id, 'node_id' => $node->id, 'egg_id' => $of->id, 'allocation_id' => $main->id, 'memory' => 4 * 1024, 'disk' => 36 * 1024, 'status' => null, 'installed_at' => now()->subYear(), 'created_at' => now()->subYear(), 'startup' => 'run {{WORLD}}', 'image' => 'one', 'backup_limit' => 3]));
        $main->update(['server_id' => $server->id]);
        Subuser::query()->create(['user_id' => $staff->id, 'server_id' => $server->id, 'permissions' => ['websocket.connect', 'control.console', 'control.start', 'control.stop', 'startup.read']]);
        $wings['states'][$server->uuid] = 'running';

        return $server;
    };
    $server = $serverOf('Goose Island', $bedrock);
    Filament::setTenant(null, isQuiet: true);

    $out = 'Minecraft 26.70';
    $newer = fn (...$with) => new Newer(...$with + [
        'out' => $out, 'sure' => true, 'stays' => false,
        'says' => "$out is out. Players whose Minecraft has updated can't join until this server has it too.",
        'then' => 'It updates by itself after tonight\'s backup, at 04:00. To have it now takes a backup first, and a minute or two.',
        'act' => 'Back up and update', 'stay' => 'Stay on 26.66',
    ]);
    $theirs = $newer(then: 'It updates by itself after tonight\'s backup, at 04:00, or gus can update it now.', act: null, stay: null);

    /* Without a plugin that knows of any --------------------------------------------------------------------------------- */

    (fn () => self::$by = null)->bindTo(null, Newer::class)();
    $page = $open($owner, $server);
    $results['livery alone knows no game\'s versions, and says nothing of one'] = !Newer::known() && Newer::of($server) === null && !Newer::looks($server) && $page->querySelector('.lv-log') !== null && $page->querySelector('[wire\:name="livery-behind"]') === null && $listed($open($owner), $server) !== null;
    Newer::from($keeper);
    Fix::from($fixer, first: true);
    Players::from(function () use (&$playing) {
        return ['playing' => $playing, 'places' => 10, 'names' => [], 'asking' => 0];
    }, fn () => true);
    Power::doneFrom(function () use (&$done) {
        return $done;
    });

    /* At its log's foot --------------------------------------------------------------------------------------------------- */

    $page = $foot($owner, $server);
    $results['a server on its game\'s newest has a place for it, with nothing in it'] = $has($page, '[role="status"]') && $says($page) === '' && !$has($page, '.lv-log-foot') ?: $page->html();
    $page = $open($owner, $server);
    $foots = array_map(fn (Element $one) => $one->getAttribute('wire:name') ?? ($one->querySelector('[data-almost-full]') ? 'almost-full' : ''), iterator_to_array($page->querySelectorAll('.lv-log-box > *')));
    $results['on its console, after why it had crashed, and before its storage'] = array_values(array_intersect($foots, ['livery-recovered', 'livery-behind', 'almost-full'])) === ['livery-recovered', 'livery-behind', 'almost-full'] ?: json_encode($foots);

    $keeper->owners = $newer();
    $keeper->others = $theirs;
    $page = $foot($owner, $server);
    $lines = array_map($text, iterator_to_array($read($page->html())->querySelectorAll('[role="status"] .lv-log-foot p')));
    $results['once a newer one is out it says so, and what becomes of it'] = $lines === [$keeper->owners->says, $keeper->owners->then] ?: json_encode($lines);
    $results['with its owner\'s two answers, neither of them the one to press while it comes by itself'] = $acts($page) === ['Back up and update, outlined', 'Stay on 26.66, quiet'] ?: json_encode($acts($page));
    $page = $foot($staff, $server);
    $results['to anyone else it is said alone, with whose it is to do'] = str_ends_with($says($page), 'or gus can update it now.') && $acts($page) === [] && !$has($page, '.lv-log-acts') ?: $page->html();
    $results['nor can they press it'] = ($page->call('press', 'update') && $keeper->pressed === []) ?: json_encode($keeper->pressed);
    $keeper->owners = $newer(waits: true, act: 'Update now', stay: null);
    $results['where nothing happens without it, its press is the one to make'] = $acts($foot($owner, $server)) === ['Update now, orange'] ?: json_encode($acts($foot($owner, $server)));
    $keeper->owners = $newer(failed: 'It couldn\'t be updated at 01:12, as Minecraft\'s downloads didn\'t answer.');
    $wrong = $read($foot($owner, $server)->html())->querySelector('.lv-secondary > .lv-wrong');
    $results['that the last try stopped is said before what comes, in red'] = $text($wrong) === $keeper->owners->failed && !$wrong->hasAttribute('role') && str_starts_with($text($wrong->parentElement), "{$keeper->owners->failed} It updates by itself") ?: $text($wrong);
    $keeper->owners = $newer(says: '<b>Minecraft</b> 26.70 is out.', then: 'Goose & <i>Pond</i>');
    $results['a name is only ever words'] = $says($foot($owner, $server)) === '<b>Minecraft</b> 26.70 is out. Goose & <i>Pond</i> Back up and update Stay on 26.66' ?: $says($foot($owner, $server));
    $keeper->owners = $newer(stays: true, act: null, stay: null);
    $results['one whose owner has it stay says nothing there'] = $says($foot($owner, $server)) === '' ?: $says($foot($owner, $server));
    $keeper->owners = $newer();
    $server->update(['status' => ServerState::Installing]);
    $held = $says($foot($owner, $server));
    $server->update(['status' => null]);
    $wings['away'] = true;
    $away = $says($foot($owner, $server));
    $wings['away'] = false;
    $results['nor does one that is held by something, or whose machine doesn\'t answer'] = [$held, $away] === ['', ''] ?: json_encode([$held, $away]);
    $again = '[wire\:poll\.3s="weigh"]';
    [$keeper->owners, $keeper->finds] = [null, true];
    $page = $foot($owner, $server);
    $waits = $has($page, $again) && $says($page) === '';
    [$keeper->owners, $keeper->finds] = [$newer(), false];
    $page->call('weigh');
    $results['while it is just being found out which one a server has, that is asked again a moment later, until it is known'] = $waits && !$has($page, $again) && str_starts_with($says($page), "$out is out.") ?: $page->html();
    $keeper->finds = true;
    $wings['states'][$server->uuid] = 'starting';
    $down = $has($foot($owner, $server), $again);
    $wings['states'][$server->uuid] = 'running';
    $server->update(['status' => ServerState::Installing]);
    $held = $has($foot($owner, $server), $again);
    $server->update(['status' => null]);
    $keeper->finds = false;
    $results['but not of one that isn\'t up, or that something holds'] = [$down, $held] === [false, false] ?: json_encode([$down, $held]);

    /* Who is on, as an update sends them off ------------------------------------------------------------------------------- */

    $keeper->asked = [];
    $page = $foot($owner, $server);
    $results['who is on is asked once the page is there, where there is something to press'] = $has($page, '[wire\:init="count"]') && $keeper->asked === ['running'] && !$has($foot($staff, $server), '[wire\:init="count"]') ?: json_encode($keeper->asked);
    $on = function (?int $many) use ($foot, $owner, $server, $keeper, &$playing) {
        $playing = $many;
        $page = $foot($owner, $server);
        $page->call('count');

        return array_last($keeper->asked);
    };
    $results['and said to what keeps the server, also where the game doesn\'t tell'] = [$on(0), $on(3), $on(null)] === ['running', 'running, someone on', 'running, someone on'] ?: json_encode([$on(0), $on(3), $on(null)]);
    $playing = 3;
    $page = $foot($owner, $server);
    $page->dispatch('livery-players');
    $on = array_last($keeper->asked);
    $page->dispatch('console-status', state: 'offline');
    $results['as the console sees them come and go, until the server is down'] = [$on, array_last($keeper->asked), $has($page, '[wire\:init="count"]')] === ['running, someone on', 'offline', false] ?: json_encode([$on, array_last($keeper->asked)]);

    /* Which button is the one to press -------------------------------------------------------------------------------------- */

    $results['on a server that is down its press starts it too, so it is the one'] = $acts($page) === ['Back up and update, orange', 'Stay on 26.66, quiet'] ?: json_encode($acts($page));
    $page->dispatch('console-status', state: 'starting');
    $results['and is out of use while the server starts or stops'] = $acts($page) === ['Back up and update, outlined, off', 'Stay on 26.66, quiet'] && $acts($page->dispatch('console-status', state: 'stopping'))[0] === 'Back up and update, outlined, off' ?: json_encode($acts($page));
    $wings['states'][$server->uuid] = 'offline';
    $starts = [$start($head($owner, $server, onConsole: true)), $start($head($owner, $server)), $start($head($staff, $server, onConsole: true))];
    $results['the head\'s Start gives it the orange there, and nowhere else'] = $starts === ['Start, outlined', 'Start, orange', 'Start, orange'] ?: json_encode($starts);
    $keeper->owners = $newer(stays: true, act: null, stay: null);
    $results['nor where the server is to stay on what it runs'] = $start($head($owner, $server, onConsole: true)) === 'Start, orange';
    // One that the server didn't come up on would most likely come to the same, up or down.
    $keeper->owners = $newer(waits: true, balks: true, then: new HtmlString('Put its newest version in <a href="/there">mods/</a> first.'));
    $page = $foot($owner, $server);
    $down = [$acts($page), $start($head($owner, $server, onConsole: true))];
    $results['one that it didn\'t come up on leaves the orange to Start'] = $down === [['Back up and update, outlined', 'Stay on 26.66, quiet'], 'Start, orange'] ?: json_encode($down);
    $results['and what is to be done first may lead there'] = str_contains($page->html(), 'Put its newest version in <a href="/there">mods/</a> first.') ?: $page->html();
    $wings['states'][$server->uuid] = 'running';
    $results['nor is it orange while the server runs, though it waits'] = $acts($foot($owner, $server)) === ['Back up and update, outlined', 'Stay on 26.66, quiet'] ?: json_encode($acts($foot($owner, $server)));
    $wings['states'][$server->uuid] = 'offline';
    $keeper->owners = $newer();
    $fixer->has = new Fix('one', 'It crashed.', 'Something is in its way.', 'Put it right');
    $both = [$acts($foot($owner, $server))[0], $start($head($owner, $server, onConsole: true))];
    $fixer->has = null;
    $results['where something else is in the way of a start, what puts that right has it'] = $both === ['Back up and update, outlined', 'Start, outlined'] ?: json_encode($both);
    $page = $foot($owner, $server);
    $fixer->has = new Fix('two', 'It crashed.', 'Only the newest plays its world.', 'Back up and update');
    $page->dispatch('livery-mends');
    $both = [$says($page), $says($foot($owner, $server)), $says($foot($staff, $server)) !== ''];
    $wings['states'][$server->uuid] = 'running';
    $both[] = $acts($foot($owner, $server))[0] ?? null;
    $wings['states'][$server->uuid] = 'offline';
    $fixer->has = null;
    $results['and where that is this very press, it isn\'t said twice, from when it is found'] = $both === ['', '', true, 'Back up and update, outlined'] && $acts($page->dispatch('livery-mends'))[0] === 'Back up and update, orange' ?: json_encode([$both, $acts($page)]);
    $hall = $serverOf('Goose Hall', $hytale);
    [$wings['states'][$hall->uuid], $wings['logs'][$hall->uuid]] = ['offline', ['[auth] ✓ Authenticated', '[update] Download failed for requested latest']];
    $both = [$acts($foot($owner, $hall))[0], $start($head($owner, $hall, onConsole: true))];
    $results['and so has another login, where the last one gave no game'] = $both === ['Back up and update, outlined', 'Start, outlined'] ?: json_encode($both);

    /* A press ---------------------------------------------------------------------------------------------------------------- */

    $wings['states'][$server->uuid] = 'running';
    $page = $foot($owner, $server);
    $keeper->comes = ['said' => ['began updating to Minecraft 26.70'], 'refusal' => null, 'then' => 'set-up'];
    $keeper->after = $newer();
    $page->call('press', 'update');
    $results['pressed, its log says who did what, and the head begins to watch it'] = $keeper->pressed === ["gus$suffix update"] && $told($page) === ["livery-says gus$suffix began updating to Minecraft 26.70", 'livery-set-up'] ?: json_encode([$keeper->pressed, $told($page)]);
    $keeper->pressed = [];
    $keeper->comes = ['said' => ['set the server to stay on Minecraft 26.66'], 'refusal' => null, 'then' => null];
    $keeper->after = $newer(stays: true, act: null, stay: null);
    $page->call('press', 'stay');
    $results['staying takes it away, and the head and the menu hear of it'] = $keeper->pressed === ["gus$suffix stay"] && $says($page) === '' && $told($page) === ["livery-says gus$suffix set the server to stay on Minecraft 26.66", 'livery-mends'] ?: json_encode([$keeper->pressed, $told($page), $says($page)]);
    $keeper->pressed = [];
    $page->call('press', 'stay');
    $results['pressed once more in between, it does nothing'] = [$keeper->pressed, $told($page)] === [[], []] ?: json_encode([$keeper->pressed, $told($page)]);
    $keeper->owners = $newer();
    $page = $foot($owner, $server);
    $keeper->owners = $newer(out: 'Minecraft 26.80', act: 'Back up and update');
    $page->call('press', 'update');
    $results['nor where it has come to mean something else since it was drawn: then it is drawn anew'] = $keeper->pressed === [] && $told($page) === ['livery-mends'] ?: json_encode([$keeper->pressed, $told($page)]);
    $keeper->comes = ['said' => [], 'refusal' => 'Its backup can\'t be taken right now. Try again in a minute.', 'then' => null];
    $keeper->after = $newer(out: 'Minecraft 26.80', failed: 'It couldn\'t be updated at 01:12.');
    $page->call('press', 'update');
    $wrong = $read($page->html())->querySelector('.lv-wrong');
    $results['why it couldn\'t be done is said there, and read aloud'] = $text($wrong) === $keeper->comes['refusal'] && $wrong->getAttribute('role') === 'alert' && $told($page) === [] && $acts($page)[0] === 'Back up and update, outlined' ?: json_encode([$text($wrong), $told($page)]);
    $page->dispatch('console-status', state: 'running');
    $keeper->owners = null;
    $page->dispatch('console-status');
    $results['answered on another screen, the head and the menu hear of it too'] = $says($page) === '' && $told($page) === ['livery-mends'] ?: json_encode($told($page));
    $page->dispatch('console-status');
    $results['once'] = $told($page) === [] ?: json_encode($told($page));

    /* Under its name, in the menu and in the list ---------------------------------------------------------------------------- */

    $keeper->owners = $newer();
    $page = $open($owner, $server, 'files');
    $results['the menu says it beside Console, whichever screen is open'] = ($notes($page)['Console'] ?? null) === 'Minecraft 26.70 is out' ?: json_encode($notes($page));
    $results['and the head nothing, while something is to be done about it'] = !str_contains($line($head($owner, $server)), 'Minecraft 26.70') ?: $line($head($owner, $server));
    $results['the list of servers says whom it keeps out'] = str_contains($text($listed($open($owner), $server)), "Minecraft 26.70 can't join yet") ?: $text($listed($open($owner), $server));
    $keeper->owners = $newer(sure: false);
    $results['or that it is out, while nobody knows'] = str_ends_with($text($listed($open($owner), $server)), 'Minecraft 26.70 is out') ?: $text($listed($open($owner), $server));
    // The strip as this request has it, and what the head told its page: that alone, for what is said of another part.
    $strip = fn (Testable $menu) => $menu->viewData('screens')->mapWithKeys(fn (array $screen) => [$screen['label'] => $screen['note']])->filter()->all();
    $tells = fn (Testable $page) => collect($page->effects['dispatches'] ?? [])->map(fn (array $one) => $one['name'] . (isset($one['component']) ? ' to ' . class_basename($one['component']) : ''))->all();
    $page = $head($owner, $server);
    $menu = Livewire::test(Navbar::class);
    $was = [$strip($menu), $tells($page->call('look'))];
    $keeper->owners = null;
    $gone = [$tells($page->call('look')), $strip($menu->dispatch('refresh-topbar')), $tells($page->call('look'))];
    $results['gone while a screen is open, as a restart there has put it on, the head has the menu drawn anew, once'] = [$was, $gone] === [[['Console' => 'Minecraft 26.70 is out'], []], [['refresh-topbar to Navbar'], [], []]] ?: json_encode([$was, $gone]);
    $keeper->owners = $newer();
    $results['and as it comes back, where that start didn\'t'] = [$tells($page->call('glance')), $strip($menu->dispatch('refresh-topbar'))] === [['refresh-topbar to Navbar'], ['Console' => 'Minecraft 26.70 is out']] ?: json_encode([$tells($page), $strip($menu)]);
    $keeper->owners = null;
    $by = [$tells($page->dispatch('livery-mends')), $tells($page->call('look'))];
    $keeper->owners = $newer();
    $by = [...$by, $tells($page->dispatch('refresh-topbar')), $tells($page->call('look'))];
    $results['not where the menu hears of it by itself'] = $by === [[], [], [], []] ?: json_encode($by);
    $keeper->owners = null;
    $page->call('look');
    // Down, which its screen is told twice, as whether it crashed is known a moment later.
    $wings['states'][$server->uuid] = 'offline';
    $page->call('look')->call('look');
    $fixer->has = new Fix('one', null, 'Something is in the way.', todo: ['files']);
    $came = [$tells($page->call('look')), $strip($menu->dispatch('refresh-topbar'))];
    $wings['states'][$server->uuid] = 'starting';
    $went = [$tells($page->call('look')), $strip($menu->dispatch('refresh-topbar'))];
    $results['nor is it left saying that there is something to do, once the server starts all the same'] = [$came, $went] === [[['refresh-topbar to Navbar'], ['Files' => 'Something to do']], [['refresh-topbar to Navbar'], []]] ?: json_encode([$came, $went]);
    $fixer->has = null;
    $wings['states'][$server->uuid] = 'running';
    $keeper->owners = $newer(stays: true, act: null, stay: null);
    $keeper->others = $newer(stays: true, act: null, stay: null);
    $page = $open($owner, $server, 'files');
    $results['one that is to stay has no word of it in either'] = !isset($notes($page)['Console']) && !str_contains($text($listed($open($owner), $server)), '26.70') ?: json_encode($notes($page));
    $link = $read($head($owner, $server)->html())->querySelector('.lv-head-line a[href*="#software"]');
    $results['but under its name, on every screen, with the way to change it'] = $text($link) === "Minecraft 26.70 can't join" && str_contains($link->getAttribute('href'), "/server/$server->uuid_short/settings#software") && str_ends_with($line($head($owner, $server, onConsole: true)), "Minecraft 26.70 can't join") ?: $line($head($owner, $server));
    $page = $head($staff, $server);
    $results['which only its owner has'] = str_ends_with($line($page), "Minecraft 26.70 can't join") && !$has($page, '.lv-head-line a[href*="#software"]') ?: $page->html();
    $server->update(['status' => ServerState::Suspended]);
    $results['nothing is said of a suspended one'] = !str_contains($line($head($owner, $server)), '26.70') && !str_contains($text($listed($open($owner), $server)), '26.70') && $open($owner, $server)->querySelector('[wire\:name="livery-behind"]') === null ?: $line($head($owner, $server));
    $server->update(['status' => null]);
    $wings['away'] = true;
    $results['nor of one whose machine doesn\'t answer'] = !str_contains($line($head($owner, $server)), '26.70') ?: $line($head($owner, $server));
    $wings['away'] = false;

    /* While something holds the server --------------------------------------------------------------------------------------- */

    // On the clock itself, as the head has it.
    Carbon::setTestNow();
    $ended = fn (int $at, string $what) => [$at = Carbon::createFromTimestamp($at), "$what " . Power::when($at, 'at ')];
    // One that is out isn't said in the menu meanwhile, which is told so once.
    $keeper->owners = $newer();
    $page = $head($owner, $server, onConsole: true);
    $done = $ended(time() - 300, 'Restored to Nightly backup');
    $results['what was done to it before isn\'t said again'] = [$told($page), $told($page->call('look'))] === [[], []] ?: json_encode($told($page));
    $server->update(['status' => ServerState::Installing]);
    $done = [null, 'Updating to Minecraft 26.70, from 01:30'];
    $results['as something takes the server its console and the menu hear of it'] = $told($page->call('look')) === ['console-status', 'refresh-topbar'] ?: json_encode($told($page));
    $results['once, for as long as that goes on'] = $told($page->call('look')) === [] && str_contains($line($page), 'Updating to Minecraft 26.70, from 01:30') ?: json_encode([$told($page), $line($page)]);
    $server->update(['status' => null]);
    $done = $ended($page->get('heldFrom'), 'Updated to Minecraft 26.70');
    $results['as it lets go, they do again, and its log says what was done, above that it starts'] = $told($page->call('look')) === ['console-status', 'refresh-topbar', 'livery-says Updated to Minecraft 26.70 (over)'] ?: json_encode($told($page));
    $results['which is said once, too'] = $told($page->call('look')) === [] ?: json_encode($told($page));
    $done = $ended(time() - 60, 'Updated to Minecraft 26.70');
    $server->update(['status' => ServerState::RestoringBackup]);
    $page->call('look');
    $server->update(['status' => null]);
    $late = $told($page->call('look'));
    $done = $ended(time(), 'Restored to Nightly backup');
    $results['and a moment later, where that isn\'t known at once'] = [$late, $told($page->call('look'))] === [['console-status', 'refresh-topbar'], ['livery-says Restored to Nightly backup (over)']] ?: json_encode([$late, $told($page)]);
    $server->update(['status' => ServerState::Installing]);
    $page->call('look');
    $server->update(['status' => null]);
    $done = [...$ended(time(), 'Updating to Minecraft 26.70'), 'Starting the server again, which puts Minecraft 26.70 on'];
    $results['or in words of its own, where a log has more to say of it than the head'] = $told($page->call('look')) === ['console-status', 'refresh-topbar', 'livery-says Starting the server again, which puts Minecraft 26.70 on (over)'] ?: json_encode($told($page));
    // What is done by itself after a crash may be over before the head looks again, and the crash's own line ends in it then.
    $page = $head($owner, $server, onConsole: true);
    $page->call('look');
    $done = [...$ended(time(), 'Putting Minecraft 26.66 back'), 'Minecraft 26.66, which it ran on before, is put back', 'never came up on Minecraft 26.70'];
    $results['what put the version before back is said though nobody saw it hold the server, with how the crash ended'] = $told($page->call('look')) === ['livery-says Minecraft 26.66, which it ran on before, is put back (over) (never came up on Minecraft 26.70)'] ?: json_encode($told($page));
    $results['and that once'] = $told($page->call('look')) === [] ?: json_encode($told($page));
    $results['nor to whoever comes later'] = $told($head($owner, $server, onConsole: true)) === [];
    $page = $head($owner, $server);
    $server->update(['status' => ServerState::Installing]);
    $page->call('glance');
    $results['another screen is left for the console instead'] = $told($page) === [] && str_contains((string) ($page->effects['redirect'] ?? ''), "/server/$server->uuid_short/console") ?: json_encode($page->effects);
    $server->update(['status' => null]);
    $done = null;
    Carbon::setTestNow($now);

    /* What of Settings a plugin's part leaves ------------------------------------------------------------------------------- */

    // Without the plugins that are here.
    (fn () => self::$game = [])->bindTo(null, ServerSettings::class)();
    $panels = fn (Testable $page) => collect($read($page->html())->querySelectorAll('section.lv-panel[id]'))->mapWithKeys(fn (Element $panel) => [$panel->id => array_map($text, iterator_to_array($panel->querySelectorAll('h2, dt, dd, label:not(.fi-sr-only), button.lv-btn')))])->only(['software', 'game', 'rest'])->all();
    $page = $settings($owner, $server);
    $results['a game\'s own settings are its Software, by the name its maker gives that'] = $panels($page) === ['software' => ['Software', 'Game', 'Minecraft: Bedrock Edition', 'Software', 'Bedrock Dedicated Server', 'Version', 'World Name', 'Save', 'Set up again']] ?: json_encode($panels($page));
    $sets = fn () => ['GAME_VERSION'];
    ServerSettings::softwareFrom(fn (Server $server) => $server->egg_id === $bedrock->id ? 'newer-part' : null, function () use (&$sets) {
        return $sets();
    });
    $page = $settings($owner, $server);
    $results['where a plugin\'s part has its place, what that leaves stands under it, with a Save of its own'] = $panels($page) === ['software' => ['Software'], 'game' => ['Game settings', 'World Name', 'Save']] ?: json_encode($panels($page));
    $world = $bedrock->variables()->where('env_variable', 'WORLD')->first()->id;
    $types = function (string $name) use ($settings, $owner, $server, $world, $read, $text) {
        $page = $settings($owner, $server);
        $page->set("values.$world", $name)->call('saveSoftware');

        return [$text($read($page->html())->querySelector('#game [aria-invalid="true"] ~ *, #game .lv-field-fault, #game .lv-wrong')), $text($read($page->html())->querySelector('#game .lv-answer')), $server->fresh()->serverVariables()->where('variable_id', $world)->value('variable_value')];
    };
    $saved = $types('Ducks');
    $results['saved, it takes effect once the server has restarted, and nothing is set up for it'] = $saved === ['', 'Saved at 01:30. It takes effect once the server has restarted.', 'Ducks'] && $server->fresh()->status === null ?: json_encode($saved);
    $results['a letter it can\'t have is named'] = [$types('Ducks/Geese')[0], $types('.Ducks')[0], $types('Big Ducks')[0]] === ['“Ducks/Geese” can\'t be the World Name: leave out the “/”.', '“.Ducks” can\'t be the World Name: leave out the “.”.', '“Big Ducks” can\'t be the World Name: leave out the space.'] ?: json_encode([$types('Ducks/Geese'), $types('.Ducks'), $types('Big Ducks')]);
    $results['and with more than one, or none left, only that it can\'t'] = [$types('A/B.C')[0], $types('/')[0]] === ['“A/B.C” is not a World Name the software takes.', '“/” is not a World Name the software takes.'] ?: json_encode([$types('A/B.C'), $types('/')]);
    $results['one that is too long is told how long it may be'] = $types(str_repeat('Duck', 6))[0] === 'World Name is 1 to 20 characters: this one has 24.' ?: json_encode($types(str_repeat('Duck', 6)));
    $sets = fn () => ['WORLD'];
    $version = $bedrock->variables()->where('env_variable', 'GAME_VERSION')->first()->id;
    $page = $settings($owner, $server)->set("values.$version", '26.66')->call('saveSoftware');
    $results['nor for anything else there, whatever it is that reads it'] = [$page->get('asking'), $server->fresh()->status, $server->fresh()->serverVariables()->where('variable_id', $version)->value('variable_value')] === ['', null, '26.66'] ?: json_encode([$page->get('asking'), $server->fresh()->status]);
    $sets = fn () => ['GAME_VERSION'];
    $page = $settings($owner, $server);
    $server->update(['status' => ServerState::Installing]);
    Filament::setTenant($server->fresh(), isQuiet: true);
    $page->set("values.$world", 'Geese')->call('saveSoftware');
    $results['nothing is saved while the server is set up'] = $text($read($page->html())->querySelector('#game .lv-answer')) === 'The server is being set up. Save it once that is done.' && $server->fresh()->serverVariables()->where('variable_id', $world)->value('variable_value') !== 'Geese' ?: $text($read($page->html())->querySelector('#game'));
    $server->update(['status' => null]);
    $sets = fn () => ['GAME_VERSION', 'WORLD'];
    $results['where the part has them all, nothing stands under it'] = array_keys($panels($settings($owner, $server))) === ['software'] ?: json_encode($panels($settings($owner, $server)));
    $page = $settings($staff, $server);
    $sets = fn () => ['GAME_VERSION'];
    $results['someone who may see them has no Save'] = $panels($settings($staff, $server)) === ['software' => ['Software'], 'game' => ['Game settings', 'World Name']] ?: json_encode($panels($settings($staff, $server)));
    (fn () => self::$software = [[fn (Server $server) => 'newer-part', null]])->bindTo(null, ServerSettings::class)();
    $results['and a part that leaves nothing to say so has nothing saved beside it'] = [array_keys($panels($settings($owner, $server))), $status(fn () => $settings($owner, $server)->set("values.$world", 'Geese')->call('saveSoftware'))] === [['software'], 403] ?: json_encode($status(fn () => $settings($owner, $server)->call('saveSoftware')));

    /* Where a plugin has how its game is played ---------------------------------------------------------------------------- */

    $hint = fn (Testable $page) => $text($read($page->html())->querySelector('#name-hint'));
    $results['only its owner and its staff see a server\'s name, and that is all there is to say of it'] = $hint($settings($owner, $server)) === 'Only you and your staff see it.' ?: $hint($settings($owner, $server));
    (fn () => self::$software = [])->bindTo(null, ServerSettings::class)();
    ServerSettings::softwareFrom(fn (Server $server) => $server->egg_id === $bedrock->id ? 'newer-part' : null, fn () => ['GAME_VERSION']);
    $play = ['part' => 'newer-plays', 'has' => ['WORLD'], 'seen' => 'The name players see'];
    ServerSettings::gameFrom(fn (Server $server) => null);
    ServerSettings::gameFrom(function (Server $server) use (&$play, $bedrock) {
        return $server->egg_id === $bedrock->id ? $play : null;
    });
    $page = $settings($owner, $server);
    $results['that stands under Software, and where it has the rest, nothing under it'] = $panels($page) === ['software' => ['Software'], 'game' => ['Game settings']] ?: json_encode($panels($page));
    $results['and by the server\'s name stands where what its players see is set'] = $hint($page) === 'Only you and your staff see it. The name players see is under Game settings.' ?: $hint($page);
    $play = ['part' => 'newer-plays', 'out' => ['WORLD']];
    $results['nor for what it leaves out on purpose'] = $panels($settings($owner, $server)) === ['software' => ['Software'], 'game' => ['Game settings']] ?: json_encode($panels($settings($owner, $server)));
    $play = ['part' => 'newer-plays', 'has' => ['GAME_VERSION'], 'rest' => 'World'];
    $page = $settings($owner, $server);
    $results['what neither has stands under both, by what it is about'] = $panels($page) === ['software' => ['Software'], 'game' => ['Game settings'], 'rest' => ['World', 'World Name', 'Save']] ?: json_encode($panels($page));
    $page->set("values.$world", 'Swans')->call('saveSoftware');
    $results['and is saved there'] = $text($read($page->html())->querySelector('#rest .lv-answer')) === 'Saved at 01:30. It takes effect once the server has restarted.' && $server->fresh()->serverVariables()->where('variable_id', $world)->value('variable_value') === 'Swans' ?: json_encode($panels($page));
    $results['a game that no plugin knows has none'] = [array_keys($panels($settings($owner, $hall))), $hint($settings($owner, $hall))] === [['software'], 'Only you and your staff see it.'] ?: json_encode($panels($settings($owner, $hall)));
    $may = Subuser::query()->withoutGlobalScopes()->firstWhere(['user_id' => $staff->id, 'server_id' => $server->id]);
    $can = $may->permissions;
    $may->update(['permissions' => ['websocket.connect', 'allocation.read']]);
    $results['nor does someone who may not see how it is set up'] = array_keys($panels($settings($staff, $server))) === [] ?: json_encode($panels($settings($staff, $server)));
    $may->update(['permissions' => $can]);
    // Where Software is the page's own: a container's image is chosen with how it runs, or in Software.
    (fn () => self::$software = [])->bindTo(null, ServerSettings::class)();
    $bedrock->update(['docker_images' => ['One' => 'one', 'Two' => 'two']]);
    $server->update(['image' => 'one']);
    $play = ['part' => 'newer-plays', 'has' => ['WORLD', 'GAME_VERSION'], 'image' => true];
    $page = $settings($owner, $server);
    $order = array_keys($panels($page));
    $results['under a Software of the page\'s own too, which leaves what it runs in to that'] = $order === ['software', 'game'] && !in_array('Runs in', $panels($page)['software'], true) && $read($page->html())->querySelector('#software select') === null ?: json_encode($panels($page));
    $page->set('image', 'two')->call('saveSoftware');
    $results['and can\'t be made to change it'] = $server->fresh()->image === 'one' ?: $server->fresh()->image;
    unset($play['image']);
    $page = $settings($owner, $server);
    $results['but where that doesn\'t have it, it is there'] = $read($page->html())->querySelector('#software select') !== null ?: json_encode($panels($page));
    $play = ['part' => 'newer-plays', 'has' => ['WORLD'], 'out' => ['GAME_VERSION']];
    $page = $settings($owner, $server)->set("values.$version", '26.67')->call('saveSoftware');
    $results['and so is what that leaves out, as nothing else would set its version'] = [count($page->get('values')), $server->fresh()->serverVariables()->where('variable_id', $version)->value('variable_value')] === [1, '26.67'] || $page->get('asking') === 'change' ?: json_encode([$page->get('values'), $page->get('asking'), $panels($page)]);
    $bedrock->update(['docker_images' => ['One' => 'one']]);

    /* The port a game takes beside its own ----------------------------------------------------------------------------------- */

    $server->update(['allocation_limit' => 2]);
    $first = $server->allocation->port;
    $ports = fn (Testable $page) => array_map($text, iterator_to_array($read($page->html())->querySelectorAll('#ports .lv-row, #ports .lv-panel-head > span')));
    Allocation::query()->withoutGlobalScopes()->where('node_id', $node->id)->where('port', $first + 1)->where('server_id', null)->delete();
    $taken = Allocation::query()->withoutGlobalScopes()->where('node_id', $node->id)->where('port', $first + 1)->first();
    $results['the port beside another server\'s can\'t be opened with it, and that is said'] = $taken !== null && Network::openBeside($server->fresh()) === 'Port ' . ($first + 1) . ", which players need beside $first, isn't free on this address." && Network::beside($server->fresh()) === null ?: json_encode([$taken?->server_id, Network::beside($server->fresh())]);
    $server->allocation->update(['port' => 25900]);
    $server->unsetRelation('allocation');
    $results['a free one is'] = Network::openBeside($server->fresh()) === null && Network::beside($server->fresh())?->port === 25901 ?: json_encode(Network::beside($server->fresh()));
    $results['once, however often'] = Network::openBeside($server->fresh()) === null && $server->allocations()->count() === 2 ?: $server->allocations()->count();
    $page = $settings($owner, $server);
    $results['it stands with the port it goes with, not as one of those the server has'] = $ports($page) === ['1 of 2', '203.0.113.61:25900 Minecraft: players join here, with 25901 open beside it'] ?: json_encode($ports($page), JSON_UNESCAPED_SLASHES);
    $beside = Network::beside($server->fresh());
    $page->call('closePort', $beside->id);
    $results['nobody closes it by hand'] = $beside->fresh()->server_id === $server->id ?: json_encode($beside->fresh());
    $results['and it takes the place of none that may be opened'] = Network::full($server->fresh()) === null ?: Network::full($server->fresh());
    Network::open($server->fresh(), 25950, 'Voice chat');
    $results['which there are as many of as ever'] = Network::full($server->fresh()) === '2 ports are open, the most this server has. Close one to open another.' ?: (Network::full($server->fresh()) ?? 'not full');
    Network::closeBeside($server->fresh());
    $results['closed, it is free again, and the others stay'] = Network::beside($server->fresh()) === null && $server->allocations()->pluck('port')->sort()->values()->all() === [25900, 25950] ?: json_encode($server->allocations()->pluck('port'));
    Allocation::query()->withoutGlobalScopes()->where('node_id', $node->id)->where('port', 25901)->delete();
    $server->allocations()->where('port', 25950)->update(['port' => 25901]);
    $results['one that was open already for something else is that from now on'] = [Network::openBeside($server->fresh()), Network::beside($server->fresh())?->port, $server->allocations()->count()] === [null, 25901, 2] ?: json_encode($server->allocations()->get());

    /* Of several plugins ------------------------------------------------------------------------------------------------------- */

    Version::from(fn (Server $server) => $server->egg_id === $bedrock->id ? '26.66' : null, fn (Server $server) => $server->egg_id === $bedrock->id ? '26.6' : null);
    Version::from(fn (Server $server) => $server->egg_id === $hytale->id ? '0.8.3' : null);
    $results['each says the version of its own game\'s servers'] = [Version::of($server), Version::kept($server), Version::of($hall), Version::kept($hall)] === ['26.66', '26.6', '0.8.3', null] ?: json_encode([Version::of($server), Version::kept($server), Version::of($hall), Version::kept($hall)]);
    $results['and the list has it after what runs it'] = str_contains($text($listed($open($owner), $server)?->parentElement->parentElement), 'Minecraft: Bedrock Edition Bedrock Dedicated Server 26.66') ?: $text($listed($open($owner), $server)?->parentElement->parentElement);
    $carried = [];
    foreach ([$hytale->id => 'one', $bedrock->id => 'other'] as $id => $by) {
        SetUpAgain::carriedOutBy(function (Server $server) use (&$carried, $id, $by) {
            $carried[] = $by;

            return $server->egg_id === $id ? "Not now, says the $by." : false;
        });
    }
    $results['and each sets up its own'] = SetUpAgain::begin($server->fresh(), $owner) === 'Not now, says the other.' && array_slice($carried, -2) === ['one', 'other'] && SetUpAgain::begin($hall->fresh(), $owner) === 'Not now, says the one.' && array_last($carried) === 'one' ?: json_encode($carried);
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
