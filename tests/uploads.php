<?php
// Runs where files are sent to in the local panel, many addresses in one answer (Uploads): as many as are asked for and no
// more than there may be, each good once and for what Pelican's own is; given to whoever may put files there and to nobody
// else, however the server is; and counted as a request by Pelican, so a big folder is a few of them, not thousands. And that
// what goes up at once is one line in Activity, by which a file that is open is known to be another (FileNews). From
// .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/uploads.php
// It leaves no user, key, node, egg or server behind.
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
$_ENV['CACHE_STORE'] = $_SERVER['CACHE_STORE'] = 'array'; // from the start, as Pelican goes on counting requests in the cache it starts with
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Enums\ServerState;
use App\Enums\SubuserPermission;
use App\Livewire\FileUploadManager;
use App\Models\ActivityLog;
use App\Models\Allocation;
use App\Models\ApiKey;
use App\Models\Egg;
use App\Models\Node;
use App\Models\Role;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use Dedoc\Scramble\Scramble;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Livewire\Livewire;
use QuackHost\Livery\FileNews;
use QuackHost\Livery\Uploads;

$sessions = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'uploads-sessions-' . bin2hex(random_bytes(4));
mkdir($sessions);
config(['cache.default' => 'array', 'app.debug' => false, 'session.driver' => 'file', 'session.files' => $sessions, 'livery.account_url' => null, 'livery.company' => null]);
Cache::setDefaultDriver('array');
$hot = tempnam(sys_get_temp_dir(), 'uploads-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Vite::useHotFile($hot);
register_shutdown_function(function () use ($hot, $sessions) {
    @unlink($hot);
    array_map('unlink', glob("$sessions/*") ?: []);
    @rmdir($sessions);
});
$logged = [];
Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
    if (in_array($event->level, ['error', 'critical', 'alert', 'emergency'], true)) {
        $logged[] = $event->message;
    }
});

$home = rtrim((string) config('app.url'), '/');
// What one request leaves behind in the process, which a request of its own would not have.
$forget = function () use ($app) {
    $app['auth']->forgetGuards();
    $app['auth']->setDefaultDriver('web'); // a request with a key has another
    $app['session']->forgetDrivers();
    $app->forgetInstance('session.store');
    $app->forgetScopedInstances();
    Facade::clearResolvedInstances();
};
$ask = function (Request $request, ?User $who = null) use ($app, $kernel, $forget) {
    $forget();
    $who && $app['auth']->guard()->setUser($who->fresh());
    $app->instance('request', $request);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return $response;
};
// As a page asks, by somebody logged in or by nobody; and as a program does, with a key.
$browse = fn (?User $who, string $path) => $ask(Request::create("$home/api/client/servers/$path", 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_REFERER' => $home, 'HTTP_SEC_FETCH_SITE' => 'same-origin']), $who);
$api = fn (string $key, string $path) => $ask(Request::create("$home/api/client/servers/$path", 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => "Bearer $key"]));
$urls = fn ($response) => $response->getStatusCode() === 200 ? json_decode((string) $response->getContent(), true)['urls'] ?? null : $response->getStatusCode();
// What an address says of itself: its machine, and what its token is for, but for when it was made and what makes it one of its own.
$token = function (string $url) {
    parse_str((string) parse_url($url, PHP_URL_QUERY), $asks);
    [$head, $claims, $signed] = explode('.', $asks['token']);
    $read = fn (string $part) => json_decode(base64_decode(strtr($part, '-_', '+/')), true);

    return ['to' => Str::before($url, '?'), 'head' => $read($head), 'claims' => $read($claims), 'signed' => $signed, 'over' => "$head.$claims"];
};

$suffix = Str::lower(Str::random(6));
$people = $results = [];
$person = function (string $name) use (&$people, $suffix) {
    return $people[] = User::factory()->create(['username' => "$name$suffix", 'email' => "$name-$suffix@example.com", 'timezone' => 'Europe/Oslo']);
};

try {
    [$gus, $mallory, $jett, $robin, $duck] = array_map($person, ['gus', 'mallory', 'jett', 'robin', 'duck']);
    $robin->syncRoles(Role::getRootAdmin());
    $node = Node::factory()->create(['fqdn' => "uploads-$suffix.test", 'daemon_listen' => 8080, 'maintenance_mode' => false]);
    $egg = Egg::factory()->create(['name' => "Pond $suffix", 'tags' => [], 'features' => [], 'startup_commands' => ['Default' => 'run'], 'docker_images' => ['One' => 'one'], 'script_install' => '']);
    $place = Allocation::factory()->create(['node_id' => $node->id, 'ip' => '10.0.0.1', 'port' => 25565, 'server_id' => null]);
    $pond = Server::factory()->create(['name' => 'The Pond', 'owner_id' => $gus->id, 'node_id' => $node->id, 'egg_id' => $egg->id, 'allocation_id' => $place->id, 'status' => null, 'installed_at' => now(), 'startup' => 'run', 'image' => 'one']);
    Subuser::query()->create(['server_id' => $pond->id, 'user_id' => $mallory->id, 'permissions' => [SubuserPermission::FileRead->value, SubuserPermission::FileCreate->value]]);
    Subuser::query()->create(['server_id' => $pond->id, 'user_id' => $jett->id, 'permissions' => [SubuserPermission::FileRead->value]]);
    Http::fake();

    /* As many as are asked for ------------------------------------------------------------------------------------------------- */

    $many = $urls($browse($gus, "$pond->uuid/files/uploads?count=40"));
    $results['as many addresses come as are asked for'] = is_array($many) && count($many) === 40 ?: $many;
    $tokens = array_map($token, (array) $many);
    $results['each is good once: no two are the same'] = count(array_unique(array_map(fn (array $one) => $one['claims']['unique_id'], $tokens))) === 40;
    $counts = array_map(fn (string $asks) => count((array) $urls($browse($gus, "$pond->uuid/files/uploads$asks"))), ['', '?count=1', '?count=0', '?count=-5', '?count=many', '?count=100', '?count=101', '?count=1000000']);
    $results['never fewer than one, nor more than there may be'] = $counts === [1, 1, 1, 1, 1, Uploads::MANY, Uploads::MANY, Uploads::MANY] ?: $counts;

    // Each is what Pelican's own is, but for the moment it was made.
    $own = $token(json_decode((string) $browse($gus, "$pond->uuid/files/upload")->getContent(), true)['attributes']['url']);
    $shape = fn (array $one) => ['to' => $one['to'], 'head' => $one['head'], 'claims' => array_diff_key($one['claims'], array_flip(['unique_id', 'iat', 'nbf', 'exp']))];
    $results['each is good for what Pelican\'s own is: this server, this machine, this person, to send files to'] = $shape($tokens[0]) === $shape($own) && $shape($own)['claims']['server_uuid'] === $pond->uuid ?: [$shape($tokens[0]), $shape($own)];
    $results['for a quarter of an hour'] = array_all($tokens, fn (array $one) => abs($one['claims']['exp'] - $one['claims']['iat'] - 900) <= 1);
    $results['and is signed as its machine asks'] = array_all($tokens, fn (array $one) => $one['signed'] === rtrim(strtr(base64_encode(hash_hmac('sha256', $one['over'], $node->daemon_token, true)), '+/', '-_'), '='));

    /* Whom they are given to ---------------------------------------------------------------------------------------------------- */

    $status = fn (?User $who, string $of = '') => $browse($who, ($of ?: $pond->uuid) . '/files/uploads?count=2')->getStatusCode();
    $results['somebody on its staff who may add files has them'] = $status($mallory) === 200;
    $results['one who may only read has none'] = $status($jett) === 403;
    $results['one who isn\'t on it is told of no server'] = $status($duck) === 404;
    $results['nobody who isn\'t logged in has any'] = $status(null) === 401;
    $results['nor is there any for a server that isn\'t there'] = $status($gus, (string) Str::uuid()) === 404;
    $results['an administrator has them, as of Pelican'] = $status($robin) === $browse($robin, "$pond->uuid/files/upload")->getStatusCode();
    $key = $gus->createToken('Backups', []);
    $bearer = $key->accessToken->identifier . $key->plainTextToken;
    $results['a key of theirs asks as they do'] = $api($bearer, "$pond->uuid/files/uploads?count=2")->getStatusCode() === 200;
    // As a server is that is suspended, being set up or being moved: whatever Pelican answers of its own, and to whom.
    $wrong = [];
    foreach ([ServerState::Suspended, ServerState::Installing] as $state) {
        $pond->forceFill(['status' => $state])->saveQuietly();
        foreach (['gus' => $gus, 'mallory' => $mallory, 'robin' => $robin] as $name => $who) {
            [$mine, $theirs] = [$status($who), $browse($who, "$pond->uuid/files/upload")->getStatusCode()];
            if ($mine !== $theirs || ($name === 'gus' && $mine !== 409)) {
                $wrong[] = [$state->value, $name, $mine, $theirs];
            }
        }
    }
    $pond->forceFill(['status' => null])->saveQuietly();
    $results['while a server is suspended or set up, it is as with Pelican\'s own: none for its owner'] = $wrong ?: true;

    /* What it costs ------------------------------------------------------------------------------------------------------------- */

    config(['http.rate_limit.client' => 5]);
    Cache::flush();
    $before = array_map(fn () => $browse($gus, "$pond->uuid/files/uploads?count=100"), range(1, 6));
    $results['a hundred of them are one request of those Pelican counts'] = array_map(fn ($one) => $one->getStatusCode(), $before) === [200, 200, 200, 200, 200, 429] ?: array_map(fn ($one) => $one->getStatusCode(), $before);
    $results['and what is past that says so, as Files waits for it'] = (int) $before[5]->headers->get('Retry-After') > 0;
    config(['http.rate_limit.client' => 256]);
    Cache::flush();

    $listed = collect($app['router']->getRoutes()->getRoutes())->filter(Scramble::getGeneratorConfig('client')->routes())->map(fn ($route) => $route->uri())
        ->filter(fn (string $uri) => str_contains($uri, '/files/upload'))->values()->all();
    $results['what the panel says of its API has Pelican\'s own, and not this, which is for Files alone'] = $listed === ['api/client/servers/{server}/files/upload'] ?: $listed;

    /* One line for all that was dropped ------------------------------------------------------------------------------------------- */

    $forget();
    $app->instance('request', Request::create('/'));
    $app['request']->setLaravelSession($app['session']->driver());
    $app['auth']->guard()->setUser($gus->fresh());
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant($pond->fresh(), isQuiet: true);
    $known = FileNews::known();
    Livewire::test(FileUploadManager::class)->call('logUploadedFiles', $pond->uuid, ['config.yml', 'Homes/config.yml', 'Homes/lang/no.yml'], '/plugins');
    $row = ActivityLog::query()->where('id', '>', $known)->where('event', 'server:files.uploaded')->sole();
    $results['what was dropped at once is one line in Activity, that says how many and where to'] = str_contains(strip_tags(str_replace(['**', '`'], '', (string) $row->htmlable() !== '' ? $row->getLabel() : '')), 'Uploaded 3 files to /plugins') ?: $row->getLabel();
    $ways = (fn () => self::ways($row))->bindTo(null, FileNews::class)();
    $results['and has each by its way from there, by which one that is open is known to be another'] = $ways === ['/plugins/config.yml', '/plugins/Homes/config.yml', '/plugins/Homes/lang/no.yml'] ?: $ways;

    $results['nothing logged an error'] = $logged === [];
} catch (Throwable $e) {
    $results['the run stopped: ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine()] = false;
} finally {
    $forget();
    if ($pond ?? null) {
        Subuser::query()->where('server_id', $pond->id)->toBase()->delete();
        Illuminate\Database\Eloquent\Model::withoutEvents(fn () => Server::query()->whereKey($pond->id)->toBase()->delete());
    }
    Allocation::query()->where('node_id', $node->id ?? 0)->toBase()->delete();
    foreach ([$egg ?? null, $node ?? null] as $made) {
        $made?->newQuery()->whereKey($made->id)->toBase()->delete();
    }
    foreach ($people as $user) {
        ApiKey::query()->where('user_id', $user->id)->get()->each->delete();
        Illuminate\Support\Facades\DB::table('livery_gone_keys')->where('user_id', $user->id)->delete();
        ActivityLog::query()->where('actor_id', $user->id)->toBase()->delete();
        $user->syncRoles([]);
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
