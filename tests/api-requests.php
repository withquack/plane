<?php
// Asks, in the local panel, everything that "What an API key can ask" says a key can (Requests, resources/api-requests.json,
// Pages/ApiRequests): each request with a real key and just what its example sends, so that neither the list nor an example
// says anything that isn't so once a new Pelican is in. That the list has all there is, but what is left out here with why; what
// each takes, against the panel's own rules; what comes back, name by name; which permission somebody on the staff needs for
// it; and the numbers in its words. Then what the panel does otherwise than Pelican, nobody being put on the staff by a key and
// a port opened by its number, and the page itself, which has the place of the panel's own on its API. Wings is made up, and so
// is the host of the databases. From .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/api-requests.php
// It leaves no user, key or server behind.
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
$_ENV['CACHE_STORE'] = $_SERVER['CACHE_STORE'] = 'array'; // from the start, as Pelican goes on counting requests in the cache it starts with
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Enums\SubuserPermission;
use App\Models\ActivityLog;
use App\Models\Allocation;
use App\Models\ApiKey;
use App\Models\Backup;
use App\Models\BackupHost;
use App\Models\Database;
use App\Models\DatabaseHost;
use App\Models\Egg;
use App\Models\EggVariable;
use App\Models\Node;
use App\Models\Role;
use App\Models\Schedule;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\Task;
use App\Models\User;
use App\Services\Activity\ActivityLogTargetableService;
use App\Services\Databases\DatabaseManagementService;
use Dedoc\Scramble\Scramble;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as Asked;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Routing\Route;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;
use QuackHost\Livery\Pages\ServerStaff;
use QuackHost\Livery\Requests;

/** What Pelican's API has besides, each with why it isn't listed. */
const LEFT_OUT = [
    'GET /account/activity' => 'a key reaches its maker\'s servers, not their account (KeyAccount)',
    'GET /account/api-keys' => 'the same',
    'POST /account/api-keys' => 'the same',
    'DELETE /account/api-keys/{identifier}' => 'the same',
    'GET /account/ssh-keys' => 'the same',
    'POST /account/ssh-keys' => 'the same',
    'DELETE /account/ssh-keys/{fingerprint}' => 'the same',
    'PUT /account/username' => 'the same',
    'PUT /account/email' => 'the same',
    'PUT /account/password' => 'the same',
    'POST /servers/{server}/files/copy' => 'Files has no such button',
    'POST /servers/{server}/files/chmod' => 'nor this one',
    'POST /servers/{server}/files/pull' => 'nor this one',
    'GET /servers/{server}/files/uploads' => 'for Files alone: a program asks for one address at a time (Uploads)',
    'PUT /servers/{server}/backups/{backup}/rename' => 'a backup keeps its name on Backups',
    'POST /servers/{server}/backups/{backup}/lock' => 'none is locked there, only unlocked',
    'POST /servers/{server}/network/allocations/{allocation}' => 'a port says what it is for as it is opened, on Settings',
    'POST /servers/{server}/network/allocations/{allocation}/primary' => 'the one players join by stays',
    'POST /servers/{server}/settings/description' => 'a server has no description here',
    'PUT /servers/{server}/settings/docker-image' => 'its Java is chosen with its software',
    'POST /servers/{server}/users' => 'nobody is put on the staff by a key (StaffByInvite)',
];

/** What a request takes that isn't said of it, with why. */
const UNSAID = [
    'take-backup is_locked' => 'none is locked on Backups',
    'take-backup include_config' => 'nothing here reads it',
    'add-step delete_files' => 'an answer to a question on Pelican\'s own page',
    'change-step delete_files' => 'the same',
];

$sessions = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'requests-sessions-' . bin2hex(random_bytes(4));
mkdir($sessions);
config(['cache.default' => 'array', 'app.debug' => false, 'session.driver' => 'file', 'session.files' => $sessions, 'livery.account_url' => null, 'panel.client_features.allocations.enabled' => true, 'panel.client_features.databases.enabled' => true]);
Cache::setDefaultDriver('array');
$hot = tempnam(sys_get_temp_dir(), 'requests-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Vite::useHotFile($hot);
register_shutdown_function(function () use ($hot, $sessions) {
    @unlink($hot);
    array_map('unlink', glob("$sessions/*") ?: []);
    @rmdir($sessions);
});
Bus::fake();
Notification::fake();
$logged = [];
Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
    if (in_array($event->level, ['error', 'critical', 'alert', 'emergency'], true)) {
        $logged[] = $event->message;
    }
});

// The servers' machine: what it is asked, and what it says to that. A file there says what kind it is, as Wings' own does.
$heard = [];
$refuses = null; // 'gone' where it doesn't answer at all, or the number and the words it refuses with
$file = fn (string $name, bool $folder = false) => ['name' => $name, 'created' => '2026-12-01T09:20:11Z', 'modified' => '2026-12-20T18:03:10Z', 'mode' => $folder ? 'drwxr-xr-x' : '-rw-r--r--', 'mode_bits' => $folder ? '755' : '644', 'size' => 1312, 'directory' => $folder, 'file' => !$folder, 'symlink' => false, 'mime' => $folder ? 'inode/directory' : 'text/plain; charset=utf-8'];
Http::fake(function (Asked $asked) use (&$heard, &$refuses, $file) {
    $path = (string) parse_url($asked->url(), PHP_URL_PATH);
    $heard[] = $asked->method() . ' ' . Str::after($path, '/api/servers/') . ' ' . $asked->body();
    throw_if($refuses === 'gone', new ConnectionException('cURL error 28: Operation timed out'));
    // A plugin may look at an archive before it is unzipped: here it is an empty zip.
    if ($path === '/download/file') {
        return Http::response("PK\x05\x06" . str_repeat("\0", 18), 206, ['Content-Range' => 'bytes 0-21/22']);
    }
    if ($refuses) {
        return Http::response(['error' => $refuses[1], 'request_id' => 'made-up'], $refuses[0], ['User-Agent' => 'Pelican Wings/v1.0.0 (id:made-up)']);
    }

    return Http::response(match (true) {
        str_ends_with($path, '/files/list-directory') => [$file('plugins', true), $file('server.properties')],
        str_ends_with($path, '/files/contents') => "motd=A pond for everyone\nmax-players=20",
        str_ends_with($path, '/files/compress') => $file('my-world.zip'),
        $asked->method() === 'GET' && preg_match('~/api/servers/[^/]+$~', $path) === 1 => ['state' => 'running', 'is_suspended' => false, 'utilization' => ['memory_bytes' => 2147483648, 'memory_limit_bytes' => 4294967296, 'cpu_absolute' => 31.4, 'disk_bytes' => 5368709120, 'network' => ['rx_bytes' => 48210433, 'tx_bytes' => 190522817], 'disk_io' => ['read_bytes' => 310378496, 'write_bytes' => 84148224], 'uptime' => 5400000, 'state' => 'running']],
        default => '',
    }, $asked->method() === 'GET' || str_ends_with($path, '/files/compress') ? 200 : 204, ['User-Agent' => 'Pelican Wings/v1.0.0 (id:made-up)']);
});

// The host of the databases: Pelican's own service, but for what it does on a real one.
$app->bind(DatabaseManagementService::class, fn ($app) => new class($app->make(Illuminate\Database\ConnectionInterface::class), $app->make(App\Services\Activity\ActivityLogService::class)) extends DatabaseManagementService
{
    public function create(Server $server, array $data): Database
    {
        return $this->createModel([...$data, 'server_id' => $server->id, 'username' => "u{$server->id}_kX3bq0", 'password' => 'its-password']);
    }

    public function rotatePassword(Database $database): void
    {
        $database->update(['password' => 'its-next-password']);
    }

    public function delete(Database $database): ?bool
    {
        return $database->delete();
    }
});

$home = rtrim((string) config('app.url'), '/');
// What one request leaves behind in the process, which a request of its own would not have.
$forget = function () use ($app) {
    $app['auth']->forgetGuards();
    $app['auth']->setDefaultDriver('web'); // a request with a key has another
    $app['session']->forgetDrivers();
    $app->forgetInstance('session.store');
    $app->forgetInstance('redirect');
    $app->forgetScopedInstances();
    Context::flush(); // what somebody may do on a server is kept there
    Facade::clearResolvedInstance('auth');
    Facade::clearResolvedInstance('request');
    Facade::clearResolvedInstance(ActivityLogTargetableService::class);
    Filament\Facades\Filament::setTenant(null, isQuiet: true);
};
$ask = function (Request $request, ?User $who = null) use ($app, $kernel, $forget) {
    $forget();
    $who && $app['auth']->guard()->setUser($who->fresh());
    $app->instance('request', $request);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return $response;
};
$keyOf = fn (User $who) => ($key = $who->createToken('A bot', []))->accessToken->identifier . $key->plainTextToken;
// A program's request with a key: what goes in the address there, and the body as JSON, or as text.
$api = fn (string $key, string $method, string $path, array $address = [], mixed $body = null) => $ask(Request::create("$home/api/client$path" . ($address ? '?' . http_build_query($address) : ''), $method, [], [], [], [
    'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => "Bearer $key", 'REMOTE_ADDR' => '198.51.100.24', 'CONTENT_TYPE' => is_string($body) ? 'text/plain' : 'application/json',
], is_string($body) ? $body : ($body === null ? null : json_encode($body))));
$browse = fn (?User $who, string $path) => $ask(Request::create("$home$path", 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html', 'HTTP_REFERER' => $home, 'HTTP_SEC_FETCH_SITE' => 'same-origin']), $who);
$why = fn ($response) => json_decode((string) $response->getContent(), true)['errors'][0]['detail'] ?? null;
$to = fn ($response) => $response->getStatusCode() === 302 ? str_replace($home, '', (string) $response->headers->get('Location')) : $response->getStatusCode();

$suffix = Str::lower(Str::random(6));
$people = [];
$person = function (string $name) use (&$people, $suffix) {
    return $people[] = User::factory()->create(['username' => "$name$suffix", 'email' => "$name-$suffix@example.com", 'timezone' => 'UTC']);
};
$results = [];
$kept = []; // what is made besides, and goes at the end

try {
    [$gus, $mallory, $wren, $robin] = array_map($person, ['gus', 'mallory', 'wren', 'robin']);
    $robin->syncRoles(Role::getRootAdmin());
    $list = Requests::all();

    /* All there is ------------------------------------------------------------------------------------------------------------- */

    $routes = collect($app['router']->getRoutes()->getRoutes())->filter(fn (Route $route) => str_starts_with($route->uri(), 'api/client'))
        ->keyBy(fn (Route $route) => $route->methods()[0] . ' ' . (Str::after($route->uri(), 'api/client') ?: '/'));
    $listed = collect($list)->keyBy(fn (stdClass $one) => "$one->method $one->address");
    $results['every request of the panel\'s API is listed, or left out with why'] = $routes->keys()->diff($listed->keys())->diff(array_keys(LEFT_OUT))->values()->all() ?: true;
    $results['nothing is listed that it hasn\'t got'] = $listed->keys()->merge(array_keys(LEFT_OUT))->diff($routes->keys())->values()->all() ?: true;
    $results['nor is anything both'] = $listed->keys()->intersect(array_keys(LEFT_OUT))->values()->all() ?: count($list) > 40;
    $file_ = $routes->filter(Scramble::getGeneratorConfig('client')->routes())->keys();
    $results['the panel\'s own list of it for programs has the same'] = $file_->diff($listed->keys())->merge($listed->keys()->diff($file_))->values()->all() ?: true;

    /* A server that has some of everything ---------------------------------------------------------------------------------------- */

    $node = Node::factory()->create(['fqdn' => "requests-$suffix.test", 'daemon_listen' => 8080, 'daemon_connect' => 8080, 'maintenance_mode' => false, 'upload_size' => 100]);
    $egg = Egg::factory()->create(['name' => "Pond $suffix", 'tags' => [], 'features' => ['eula'], 'startup_commands' => ['Default' => 'run {{VERSION}}'], 'docker_images' => ['Java 25' => 'one'], 'script_install' => '#!/bin/sh']);
    $kept[] = $variable = EggVariable::factory()->create(['egg_id' => $egg->id, 'name' => 'Minecraft version', 'description' => 'The version of Minecraft the server runs.', 'env_variable' => 'MINECRAFT_VERSION', 'default_value' => 'latest', 'user_viewable' => true, 'user_editable' => true, 'rules' => ['required', 'string', 'max:20']]);
    $place = Allocation::factory()->create(['node_id' => $node->id, 'ip' => '203.0.113.20', 'ip_alias' => 'teal.quack.host', 'port' => 25565, 'server_id' => null]);
    $pond = Server::factory()->create(['name' => 'Goose Island', 'owner_id' => $gus->id, 'node_id' => $node->id, 'egg_id' => $egg->id, 'allocation_id' => $place->id, 'status' => null, 'installed_at' => now(), 'startup' => 'run {{VERSION}}', 'image' => 'one', 'allocation_limit' => 10, 'database_limit' => 9, 'backup_limit' => 9]);
    $place->update(['server_id' => $pond->id]);
    $pond->serverVariables()->create(['variable_id' => $variable->id, 'variable_value' => '26.4.1']);
    $host = $node->backupHosts()->first() ?? BackupHost::doesntHave('nodes')->first() ?? ($kept[] = BackupHost::factory()->create());
    $kept[] = $databases = DatabaseHost::factory()->create(['host' => 'teal.quack.host', 'port' => 3306, 'max_databases' => null]);
    $databases->nodes()->sync([$node->id]);
    $all = array_values(array_filter(array_map(fn (SubuserPermission $one) => $one->value, SubuserPermission::cases())));
    $may = function (User $who, array $permissions) use ($pond) {
        return Subuser::withoutGlobalScopes()->updateOrCreate(['user_id' => $who->id, 'server_id' => $pond->id], ['permissions' => array_values($permissions)]);
    };
    $may($wren, ['control.start', 'websocket.connect']);

    // One of each to do something with, made anew for each request, as some of them take it away. As old as a backup need be to
    // not count against how many may be taken in ten minutes.
    $made = function (string $what) use ($pond, $host, $databases, $wren, $node, $may) {
        $schedule = fn () => Schedule::factory()->create(['server_id' => $pond->id, 'name' => 'Restart each morning', 'cron_minute' => '0', 'cron_hour' => '5', 'cron_day_of_month' => '*', 'cron_month' => '*', 'cron_day_of_week' => '*', 'is_active' => true, 'only_when_online' => true, 'is_processing' => false, 'next_run_at' => now()->addDay(), 'last_run_at' => now()->subDay()]);
        $task = fn (Schedule $of) => Task::factory()->create(['schedule_id' => $of->id, 'sequence_id' => 1, 'action' => 'power', 'payload' => 'restart', 'time_offset' => 0, 'is_queued' => false, 'continue_on_failure' => false]);

        return match ($what) {
            '{backup}' => ['{backup}' => Backup::factory()->create(['server_id' => $pond->id, 'server_uuid' => $pond->uuid, 'node_id' => $node->id, 'backup_host_id' => $host->id, 'name' => 'Before the update', 'is_successful' => true, 'is_locked' => false, 'checksum' => 'sha256:5c1f0a7e', 'completed_at' => now()->subHour(), 'created_at' => now()->subHour()])->uuid],
            '{schedule}' => ['{schedule}' => ($one = $schedule())->id, '{task}' => $task($one)->id],
            '{database}' => ['{database}' => Database::factory()->create(['server_id' => $pond->id, 'database_host_id' => $databases->id, 'database' => "s{$pond->id}_coreprotect_" . Str::lower(Str::random(4)), 'remote' => '%', 'max_connections' => null])->id],
            '{allocation}' => ['{allocation}' => Allocation::factory()->create(['node_id' => $node->id, 'ip' => '203.0.113.20', 'ip_alias' => 'teal.quack.host', 'port' => random_int(30000, 60000), 'notes' => 'Dynmap', 'server_id' => $pond->id])->id],
            '{user}' => ['{user}' => $may($wren, ['control.start', 'websocket.connect'])->user->uuid],
            default => [],
        };
    };
    // What a request that takes something in the address is asked with; what is in the examples goes in the body.
    $address = [
        'list-servers' => ['filter' => ['*' => 'Goose'], 'type' => 'owner', 'page' => 1, 'per_page' => 50], 'list-files' => ['directory' => '/plugins'], 'read-file' => ['file' => '/server.properties'],
        'write-file' => ['file' => '/server.properties'], 'download-file' => ['file' => '/world/level.dat'], 'list-backups' => ['page' => 1, 'per_page' => 20],
        'activity' => ['sort' => '-timestamp', 'include' => 'actor', 'filter' => ['event' => 'server:power'], 'page' => 1, 'per_page' => 25], 'list-databases' => ['include' => 'password'],
    ];
    // Any of them by somebody's key, with the list's own example of what is sent, or something else.
    $sends = function (string $key, stdClass $one, array $with = []) use ($api, $made, $pond, $address, $forget) {
        Cache::flush();
        Server::query()->whereKey($pond->id)->update(['status' => null]);
        // Two of the lists have nothing in them otherwise, and a third time in ten minutes no backup is taken.
        $in = ['list-backups' => '{backup}', 'list-schedules' => '{schedule}', 'list-databases' => '{database}'][$one->id] ?? null;
        $in && $made($in);
        $one->id === 'take-backup' && Backup::query()->where('server_id', $pond->id)->toBase()->delete();
        $one->id === 'make-database' && Database::query()->where('server_id', $pond->id)->toBase()->delete();
        $one->id === 'open-port' && Allocation::withoutGlobalScopes()->where('server_id', $pond->id)->where('port', 8123)->toBase()->delete();
        $named = ['{server}' => $pond->uuid_short];
        preg_match_all('/\{(?!server)\w+\}/', $one->address, $found);
        foreach ($found[0] as $what) {
            $named += isset($named[$what]) ? [] : $made($what);
        }

        return $api($key, $one->method, strtr($one->address, $named), $address[$one->id] ?? [], $with['body'] ?? json_decode(json_encode($one->sends ?? null), true) ?? $one->text ?? null);
    };

    /* What each takes --------------------------------------------------------------------------------------------------------------- */

    $key = $keyOf($gus);
    // The rules its request is held to, by the name of what they are of; none of what goes further into it.
    $rules = function (stdClass $one) use ($listed, $routes, $app, $pond) {
        [$class, $method] = explode('@', $routes["$one->method $one->address"]->getActionName()) + [1 => '__invoke'];
        $asks = collect((new ReflectionMethod($class, $method))->getParameters())->map(fn (ReflectionParameter $of) => $of->getType()?->getName())->first(fn (?string $type) => $type !== null && is_a($type, Request::class, true));
        if ($asks === null) {
            return collect();
        }
        $request = $asks::create('/');
        $request->setRouteResolver(fn () => tap($routes["$one->method $one->address"], fn (Route $route) => $route->bind($request) && $route->setParameter('server', $pond)));

        return collect(method_exists($request, 'rules') ? $request->rules() : [])->filter(fn (mixed $rules, string $name) => !str_contains($name, '.'))
            ->map(fn (mixed $rules) => array_map(fn (mixed $rule) => is_string($rule) ? Str::before($rule, ':') : class_basename($rule), is_string($rules) ? explode('|', $rules) : Arr::flatten([$rules])));
    };
    $wrong = [];
    foreach ($list as $one) {
        $asked = rescue(fn () => $rules($one), fn (Throwable $no) => collect(['unknown' => [$no->getMessage()]]), false);
        $said = collect($one->takes)->flatMap(fn (stdClass $field) => array_map(fn (string $name) => [$name, $field], explode(', ', $field->name)))->mapWithKeys(fn (array $pair) => [$pair[0] => $pair[1]]);
        foreach ($asked as $name => $held) {
            if (isset(UNSAID["$one->id $name"])) {
                continue;
            }
            $field = $said[$name] ?? null;
            // One that has to be there, though it may be empty, can't be left out either.
            $must = array_intersect(['required', 'present'], $held) && !in_array('sometimes', $held, true);
            $kind = match (true) {
                in_array('array', $held, true) => 'list', in_array('boolean', $held, true) => 'true or false', (bool) array_intersect(['numeric', 'integer'], $held) => 'number', default => 'text',
            };
            if (!$field || $must === ($field->optional ?? false) || $kind !== $field->kind) {
                $wrong[] = "$one->id $name: " . ($field ? "$field->kind" . ($field->optional ?? false ? ', can be left out' : '') : 'unsaid') . ' and not ' . implode('|', $held);
            }
        }
        // What the panel has no rules for is only what goes in the address, a file's text, and what ours take otherwise.
        $more = $said->reject(fn (stdClass $field, string $name) => $asked->has($name) || $name === '' || (($field->in ?? '') === 'address' && isset($address[$one->id])))->keys()->all();
        if ($more && $one->id !== 'open-port') {
            $wrong[] = "$one->id takes " . implode(', ', $more) . ', which it has no rule for';
        }
    }
    $results['what each takes, what kind that is and whether it can be left out are the panel\'s own rules'] = $wrong ?: true;

    /* What each answers ------------------------------------------------------------------------------------------------------------- */

    // What an example has otherwise than what came: a name too many or too few, or something of another kind. Where either has
    // nothing in a place, that says nothing of what may be there.
    $free = ['properties', 'docker_images', 'links'];
    $differs = function (mixed $said, mixed $came, string $at = '') use (&$differs, $free): array {
        if ($said instanceof stdClass && $came instanceof stdClass) {
            [$one, $other] = [get_object_vars($said), get_object_vars($came)];
            $names = [...array_map(fn (string $name) => "$at.$name isn't there", array_keys(array_diff_key($one, $other))), ...array_map(fn (string $name) => "$at.$name isn't said", array_keys(array_diff_key($other, $one)))];

            return array_merge($names, ...array_values(array_map(fn (string $name) => in_array($name, $free, true) ? [] : $differs($one[$name], $other[$name], "$at.$name"), array_keys(array_intersect_key($one, $other)))));
        }
        if (is_array($said) && is_array($came)) {
            return $said && $came ? $differs($said[0], $came[0], "$at.0") : [];
        }
        $kind = fn (mixed $value) => is_int($value) || is_float($value) ? 'number' : get_debug_type($value);

        return $said === null || $came === null || $kind($said) === $kind($came) ? [] : ["$at is {$kind($came)} and not {$kind($said)}"];
    };
    // Whether a name the list gives is one of what came, on its own or in what there is of each thing.
    $found = function (mixed $came, string $name): bool {
        $came = json_decode(json_encode($came), true);

        return collect([$came, $came['attributes'] ?? null, $came['data'][0]['attributes'] ?? null])->contains(fn (mixed $in) => is_array($in) && Arr::has($in, $name));
    };
    $ActivityFor = fn () => $sends($key, $list['power']);
    [$wrong, $unnamed, $codes] = [[], [], []];
    foreach ($list as $one) {
        $one->id === 'activity' && $ActivityFor();
        $came = $sends($key, $one);
        if ($came->getStatusCode() !== ($one->gives->status ?? 200)) {
            $codes[] = "$one->id: {$came->getStatusCode()} " . ($why($came) ?? '');

            continue;
        }
        $given = Requests::given($one);
        $text = (string) $came->getContent();
        if (isset($one->gives->text)) {
            $given === $text || $wrong[] = "$one->id: $text";

            continue;
        }
        if ($given === '') {
            in_array($text, ['', '[]', '{}'], true) || $wrong[] = "$one->id says nothing comes back, and there is $text";

            continue;
        }
        $wrong = [...$wrong, ...array_map(fn (string $of) => "$one->id$of", $differs(json_decode($given), json_decode($text)))];
        foreach ($one->gives->fields ?? [] as $field) {
            $before = '';
            foreach (explode(', ', $field->name) as $name) {
                $found(json_decode($text), $name) || $found(json_decode($text), "$before$name") || $unnamed[] = "$one->id $name";
                $before = str_contains($name, '.') ? Str::beforeLast($name, '.') . '.' : '';
            }
        }
    }
    $results['each is answered as the list says, sent just as its example has it'] = $codes ?: true;
    $results['what comes back has the names its example has, and the same kind of thing by each'] = $wrong ?: true;
    $results['and each name that is said of it is there'] = $unnamed ?: true;

    /* Who may ------------------------------------------------------------------------------------------------------------------------ */

    $hers = $keyOf($mallory);
    [$open, $shut] = [[], []];
    foreach ($list as $one) {
        if (!str_starts_with($one->address, '/servers/')) {
            continue;
        }
        // Each by itself where there are several, with what is sent for it.
        foreach ($one->permission ?: [null] as $permission) {
            $with = $one->id === 'power' ? ['body' => ['signal' => Str::after($permission, 'control.')]] : [];
            if ($permission !== null) {
                $may($mallory, array_diff($all, [$permission]));
                ($came = $sends($hers, $one, $with))->getStatusCode() === 403 || $open[] = "$one->id without $permission: {$came->getStatusCode()}";
            }
            // A step does nothing its maker may not do themselves, and nobody gives what they haven't got.
            $besides = ['add-step' => ['control.console'], 'change-step' => ['control.console'], 'change-staff' => $one->sends->permissions ?? []][$one->id] ?? [];
            $may($mallory, array_filter([$permission, ...$besides]));
            $came = $sends($hers, $one, $with);
            in_array($came->getStatusCode(), [200, 202, 204], true) || $shut[] = "$one->id with " . ($permission ?? 'nothing') . ": {$came->getStatusCode()} " . $why($came);
        }
    }
    $results['somebody on the staff is refused without the permission a request says it takes'] = $open ?: true;
    $results['and needs no other'] = $shut ?: true;
    $may($mallory, ['schedule.update', 'user.update']);
    $results['but to have a step do what they may not, or to give it to somebody'] = array_map(fn (string $id) => $sends($hers, $list[$id])->getStatusCode(), ['add-step', 'change-step', 'change-staff']) === [403, 403, 403];
    $may($mallory, ['control.start', 'control.restart']);
    $stop = $sends($hers, $list['power'], ['body' => ['signal' => 'kill']]);
    $results['to force a stop takes what a stop does'] = $stop->getStatusCode() === 403 ?: $stop->getStatusCode();
    $boxes = ServerStaff::permissions();
    $in = fn (string $group) => collect(Requests::groups())->firstWhere('id', $group);
    $of = fn (string $box) => collect($boxes)->firstWhere('name', $box)['of'] ?? [];
    $takes = fn (string $group) => collect($in($group)->requests)->flatMap(fn (stdClass $one) => $one->permission);
    $results['a group\'s line names the box on Staff that gives what its requests take'] = array_filter([
        'files' => $takes('files')->diff($of('Manage files'))->isNotEmpty() || !str_contains($in('files')->may, '“Manage files”'),
        'backups' => $takes('backups')->diff($of('Take and restore backups'))->isNotEmpty() || !str_contains($in('backups')->may, '“Take and restore backups”'),
        'power' => array_diff($list['power']->permission, $of('Start, restart and stop')) !== [] || !str_contains($in('console')->may, '“Start, restart and stop”'),
        'command' => array_diff($list['command']->permission, $of('Send commands')) !== [] || !str_contains($in('console')->may, '“Send commands”'),
    ]) ?: true;
    $given = collect($boxes)->flatMap(fn (array $box) => $box['of']);
    $results['and where there is none, that it is for the owner'] = collect(['schedules', 'staff', 'settings'])->filter(fn (string $group) => $takes($group)->intersect($given)->isNotEmpty() || !str_starts_with($in($group)->may, 'For the server\'s owner.'))->all() ?: true;
    $names = json_decode((string) $sends($key, $list['permissions'])->getContent(), true)['attributes']['permissions'];
    $results['what staff can be let do has every name the list has'] = collect($list)->flatMap(fn (stdClass $one) => $one->permission)->unique()->diff($names)->values()->all() ?: true;

    /* What its words say ---------------------------------------------------------------------------------------------------------------- */

    $says = fn (string $id) => $list[$id]->says . ' ' . collect([...$list[$id]->takes, ...($list[$id]->gives->fields ?? [])])->pluck('words')->implode(' ') . ' ' . $list[$id]->gives->words;
    $size = fn (int $bytes) => $bytes / 1024 ** 2 . ' MiB';
    $words = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten'];
    $numbers = [
        'read-file' => 'up to ' . $size((int) config('panel.files.max_edit_size')),
        'upload-files' => "up to $node->upload_size MiB",
        'add-step' => $words[(int) config('panel.client_features.schedules.per_schedule_task_limit')] . ' at the most',
        'take-backup' => 'after ' . $words[(int) config('backups.throttles.limit')] . ' within ' . $words[(int) config('backups.throttles.period') / 60] . ' minutes',
        'restore-backup' => ucfirst($words[(int) config('http.rate_limit.backup_restore')]) . ' within ' . config('http.rate_limit.backup_restore_period') . ' minutes',
        'follow' => 'up to ' . $words[(int) config('http.rate_limit.websocket')] . ' times a minute',
        'make-database' => ucfirst($words[(int) config('http.rate_limit.database_create')]) . ' a minute are the most',
        'make-schedule' => ($two = ucfirst($words[(int) config('http.rate_limit.default')]) . ' a minute are the most'),
        'open-port' => $two,
    ];
    $results['its numbers are the panel\'s'] = array_filter($numbers, fn (string $part, string $id) => !str_contains($says($id), $part), ARRAY_FILTER_USE_BOTH) ?: Arr::only(config('http.rate_limit'), ['websocket_period', 'database_create_period', 'default_period']) === ['websocket_period' => 1, 'database_create_period' => 1, 'default_period' => 1];
    // How many come to a page, by how many there are.
    $pages = fn (string $id, array $asked) => json_decode((string) $api($key, 'GET', str_replace('{server}', $pond->uuid_short, $list[$id]->address), $asked)->getContent(), true)['meta']['pagination']['per_page'] ?? null;
    $results['and how many come to a page'] = array_filter(['list-servers' => [50, 100], 'list-backups' => [20, 50], 'activity' => [25, 100]], fn (array $of, string $id) => [$pages($id, []), $pages($id, ['per_page' => 500])] !== $of || !str_contains($says($id), "How many to a page: $of[0], or up to $of[1]."), ARRAY_FILTER_USE_BOTH) ?: true;
    $heard = [];
    Cache::flush();
    foreach ([1, 2] as $twice) {
        $api($key, 'GET', "/servers/$pond->uuid_short/resources");
    }
    $results['how a server is, is kept for the time it says'] = count($heard) === 1 && str_contains($says('resources'), 'kept for 20 seconds') ?: $heard;
    Illuminate\Support\Carbon::setTestNow(now()->addSeconds(21));
    $api($key, 'GET', "/servers/$pond->uuid_short/resources");
    Illuminate\Support\Carbon::setTestNow();
    $results['and no longer'] = count($heard) === 2;
    $token = json_decode((string) $sends($key, $list['follow'])->getContent(), true)['data']['token'];
    $claims = json_decode(base64_decode(strtr(explode('.', $token)[1], '-_', '+/')), true);
    $results['what lets one into the console is good for as long as it says'] = (int) round($claims['exp'] - now()->timestamp) === 600 && str_contains($says('follow'), 'good for ten minutes') ?: $claims['exp'] - now()->timestamp;
    foreach (['download-file', 'upload-files'] as $id) {
        parse_str((string) parse_url(json_decode((string) $sends($key, $list[$id])->getContent(), true)['attributes']['url'], PHP_URL_QUERY), $asked);
        $claims = json_decode(base64_decode(strtr(explode('.', $asked['token'])[1], '-_', '+/')), true);
        $results["and so is the address of $id"] = (int) round(($claims['exp'] - now()->timestamp) / 60) === 15 && str_contains($says($id), 'within 15 minutes') ?: $claims['exp'] - now()->timestamp;
    }

    // A schedule's own clock, what is left out of one, and where a step goes.
    $sends($key, $list['make-schedule'], ['body' => Arr::except((array) $list['make-schedule']->sends, ['is_active', 'only_when_online'])]);
    $newest = Schedule::query()->where('server_id', $pond->id)->latest('id')->first();
    $results['a schedule made with a key goes by UTC, and is turned off where nothing says it is on'] = !$newest->is_active && !$newest->only_when_online && $newest->next_run_at->utc()->format('H:i') === '05:00' ?: [$newest->is_active, $newest->next_run_at?->toIso8601String()];
    $three = array_map(fn (int $i) => Task::factory()->create(['schedule_id' => $newest->id, 'sequence_id' => $i, 'action' => 'command', 'payload' => "say $i", 'time_offset' => 0]), [1, 2, 3]);
    $api($key, 'POST', "/servers/$pond->uuid_short/schedules/$newest->id/tasks", body: ['action' => 'command', 'payload' => 'say last', 'time_offset' => 0]);
    $order = fn () => Task::query()->where('schedule_id', $newest->id)->orderBy('sequence_id')->pluck('payload', 'sequence_id')->all();
    $results['a step with no place of its own is the last'] = $order() === [1 => 'say 1', 2 => 'say 2', 3 => 'say 3', 4 => 'say last'] ?: $order();
    $api($key, 'DELETE', "/servers/$pond->uuid_short/schedules/$newest->id/tasks/{$three[0]->id}");
    $results['and those after one that is deleted move up'] = $order() === [1 => 'say 2', 2 => 'say 3', 3 => 'say last'] ?: $order();
    $off = $made('{backup}')['{backup}'];
    Backup::query()->where('uuid', $off)->update(['is_locked' => true]);
    $results['a backup that is locked stays'] = $api($key, 'DELETE', "/servers/$pond->uuid_short/backups/$off")->getStatusCode() >= 400 && Backup::query()->where('uuid', $off)->exists();
    $made('{allocation}');
    $close = $api($key, 'DELETE', "/servers/$pond->uuid_short/network/allocations/$place->id");
    $results['the port players join by can\'t be closed, though others are open'] = $close->getStatusCode() === 400 && $why($close) === 'Players join by port 25565, so it stays open.' && $place->fresh()->server_id === $pond->id && $pond->fresh()->allocation_id === $place->id ?: [$close->getStatusCode(), $why($close)];
    $results['nobody on the staff changes what they may do themselves'] = $may($mallory, ['user.update', 'control.start']) && $api($hers, 'POST', "/servers/$pond->uuid_short/users/$mallory->uuid", body: ['permissions' => ['control.start', 'file.read']])->getStatusCode() === 403;
    $hasNow = $may($wren, ['control.start', 'websocket.connect']);
    $api($hers, 'POST', "/servers/$pond->uuid_short/users/$wren->uuid", body: ['permissions' => ['control.start', 'file.read']]);
    $results['nor gives what they haven\'t got'] = $hasNow->fresh()->permissions === ['control.start', 'websocket.connect'] ?: $hasNow->fresh()->permissions;

    /* When it is refused --------------------------------------------------------------------------------------------------------------- */

    $code = fn ($response) => $response->getStatusCode();
    $results['a key that isn\'t known is 401'] = $code($api('pacc_nobodys', 'GET', '/')) === 401;
    $results['a server that isn\'t in the list is 404, as is one there is none of'] = [$code($api($keyOf($wren), 'GET', '/servers/00000000')), $code($api(($other = $keyOf($person('drake'))), 'GET', "/servers/$pond->uuid_short"))] === [404, 404];
    Server::query()->whereKey($pond->id)->update(['status' => 'installing']);
    $results['one that is being set up is 409, but for how it is'] = [$code($api($key, 'GET', "/servers/$pond->uuid_short/files/list")), $code($api($key, 'GET', "/servers/$pond->uuid_short"))] === [409, 200];
    Server::query()->whereKey($pond->id)->update(['status' => null]);
    $answer = json_decode((string) $api($key, 'POST', "/servers/$pond->uuid_short/power", body: ['signal' => 'honk'])->getContent(), true)['errors'][0] ?? [];
    $results['what isn\'t right in it is 422, with its name'] = [$answer['status'] ?? null, $answer['meta']['source_field'] ?? null] === ['422', 'signal'] ?: $answer;
    config(['http.rate_limit.client' => 1]);
    $many = array_map(fn () => $api($key, 'GET', '/permissions'), range(1, 3));
    config(['http.rate_limit.client' => 256]);
    $results['too often is 429, with when to ask again'] = $code(end($many)) === 429 && (int) end($many)->headers->get('Retry-After') > 0 ?: array_map($code, $many);

    // Its machine: what it doesn't answer, and what it turns down, by each request that asks it something.
    $told = function (array $ids, mixed $with) use (&$refuses, $sends, $key, $list, $code, $why) {
        $refuses = $with;
        $came = collect($ids)->mapWithKeys(fn (string $id) => [$id => [$code($answer = $sends($key, $list[$id])), $why($answer)]]);
        $refuses = null;

        return $came->unique(fn (array $one) => json_encode($one))->count() === 1 ? $came->first() : $came->all();
    };
    $asks = ['list-files', 'read-file', 'write-file', 'new-folder', 'move-files', 'delete-files', 'zip-files', 'unzip', 'power', 'command', 'take-backup', 'restore-backup', 'delete-backup', 'set-up-again'];
    $results['where the server\'s machine doesn\'t answer it is 504, and says so'] = ($it = $told($asks, 'gone')) === [504, 'The server\'s machine didn\'t answer. Ask again in a minute.'] ?: $it;
    $results['but for how the server is, which is then missing'] = json_decode((string) (function () use (&$refuses, $sends, $key, $list) {
        $refuses = 'gone';
        $came = $sends($key, $list['resources']);
        $refuses = null;

        return $came;
    })()->getContent(), true)['attributes']['current_state'] === 'missing' && str_contains($says('resources'), '`missing` is where its machine didn\'t answer');
    $results['where it fails at it, 502'] = ($it = $told(array_diff($asks, ['command']), [500, 'An unexpected error was encountered while processing this request'])) === [502, 'The server\'s machine couldn\'t do it. Ask again in a minute.'] ?: $it;
    $results['each of which the log has'] = count($logged) >= 2 * count($asks) - 1 ?: count($logged);
    $logged = [];
    $results['a file that isn\'t there is 404'] = ($it = [$told(['read-file'], [404, 'The requested resource was not found on the system.']), $told(['list-files', 'move-files', 'zip-files'], [404, 'The requested resource was not found on the system.'])]) === [[404, 'There is no such file on the server.'], [404, 'There is no such file or folder on the server.']] ?: $it;
    $results['what can\'t be done with one is 400, with why'] = ($it = [
        $told(['read-file'], [400, 'Cannot perform that action: file is a directory.']), $told(['write-file', 'new-folder'], [400, 'There is not enough disk space available to perform that action.']),
        $told(['move-files'], [400, 'Cannot move or rename file, destination already exists.']), $told(['write-file'], [403, 'This file cannot be modified: present in egg denylist.']),
    ]) === [
        [400, 'That is a folder, not a file.'], [400, 'It couldn\'t be written: something else has that name, the name is too long, or the server\'s storage is full.'],
        [400, 'Cannot move or rename file, destination already exists.'], [403, 'QuackPlane keeps this file as the game needs it.'],
    ] ?: $it;
    $before = ActivityLog::query()->where('event', 'server:console.command')->count();
    $results['a command to a server that isn\'t running is 502, and not in Activity'] = ($it = $told(['command'], [502, 'Cannot send commands to a stopped server instance.'])) === [502, 'The server isn\'t running, so it takes no command.'] && ActivityLog::query()->where('event', 'server:console.command')->count() === $before ?: $it;
    $sends($key, $list['command']);
    $results['one that was sent is'] = ActivityLog::query()->where('event', 'server:console.command')->count() === $before + 1;
    $results['and of what only can\'t be had the log has nothing'] = array_filter($logged, fn (string $line) => !str_contains($line, '502')) ?: true;
    $logged = [];

    /* Otherwise than Pelican ------------------------------------------------------------------------------------------------------------ */

    [$users, $staff] = [User::query()->count(), Subuser::withoutGlobalScopes()->count()];
    $add = $api($key, 'POST', "/servers/$pond->uuid_short/users", body: ['email' => "nobody-$suffix@example.com", 'permissions' => ['control.start']]);
    $results['nobody is put on the staff with a key, which says where they are invited'] = $code($add) === 403 && $why($add) === "Nobody is added to the staff with an API key. Invite them on Staff: $home/server/$pond->uuid_short/staff" ?: $why($add);
    $add = $api($key, 'POST', "/servers/$pond->uuid_short/users", body: ['email' => $people[4]->email, 'permissions' => ['control.start']]);
    $results['nor is anyone who has an account'] = $code($add) === 403 && [$users, $staff] === [User::query()->count(), Subuser::withoutGlobalScopes()->count()];
    $port = function (array $body) use ($api, $key, $pond) {
        Cache::flush(); // two a minute

        return $api($key, 'POST', "/servers/$pond->uuid_short/network/allocations", body: $body);
    };
    $results['a port is opened by its number, with what it is for'] = $code($port(['port' => 19132, 'notes' => ' Bedrock players '])) === 200 && Allocation::withoutGlobalScopes()->where('server_id', $pond->id)->where('port', 19132)->value('notes') === 'Bedrock players';
    $results['or by the number as text, with nothing said of it'] = $code($port(['port' => '8124'])) === 200 && Allocation::withoutGlobalScopes()->where('server_id', $pond->id)->where('port', 8124)->sole()->notes === null;
    $faults = fn (array $body) => collect(json_decode((string) $port($body)->getContent(), true)['errors'] ?? [])->mapWithKeys(fn (array $one) => [$one['meta']['source_field'] ?? $one['code'] => $one['detail']])->all();
    $results['without one, or with one that can\'t be, it says what Settings would'] = array_filter([
        'none' => $faults([]) !== ['port' => 'Write the port\'s number, from 1024 to 65535.'],
        'a word' => $faults(['port' => 'honk']) !== ['port' => 'A port is a number from 1024 to 65535: “honk” is not a number.'],
        'too low' => $faults(['port' => 80]) !== ['port' => 'A port is a number from 1024 to 65535: 80 is below it, among the ports kept for the system.'],
        'open' => $faults(['port' => 19132]) !== ['port' => '19132 is open already.'],
        'the machine\'s' => $faults(['port' => 8080]) !== ['port' => 'Port 8080 is the machine\'s own. Choose another.'],
        'a list' => $faults(['port' => [8125]]) !== ['port' => 'Write the port\'s number, from 1024 to 65535.'],
        'too long' => $faults(['port' => 8125, 'notes' => str_repeat('honk', 11)]) !== ['notes' => 'What it is for can have up to 40 letters: this has 44.'],
    ]) ?: true;
    $results['which is in Activity, as done with a key'] = ActivityLog::query()->where('event', 'server:allocation.create')->where('actor_id', $gus->id)->whereNotNull('api_key_id')->count() >= 2;
    Server::query()->whereKey($pond->id)->update(['allocation_limit' => Allocation::withoutGlobalScopes()->where('server_id', $pond->id)->count()]);
    $results['and none beyond what the server can have, as Settings says it'] = [$code($none = $port(['port' => 8126])), $why($none)] === [400, ($most = $pond->fresh()->allocation_limit) . ' ports are open, the most this server has. Close one to open another.'] ?: [$code($none), $why($none)];

    /* The page -------------------------------------------------------------------------------------------------------------------------- */

    $opened = $browse($gus, '/api-keys/requests');
    $html = (string) $opened->getContent();
    $page = Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
    $texts = fn (string $select) => array_map(fn ($one) => trim((string) preg_replace('/\s+/u', ' ', $one->textContent)), [...$page->querySelectorAll($select)]);
    $results['the page opens, with every request in a row of its own'] = $opened->getStatusCode() === 200 && $texts('.lv-request > summary > span:first-child > span:first-child') === collect($list)->pluck('words')->values()->all();
    $results['closed, each says what it does, and how and where it is asked'] = $texts('.lv-request > summary > .lv-mono') === collect($list)->map(fn (stdClass $one) => "$one->method $one->address")->values()->all() && $page->querySelector('.lv-request[open]') === null;
    $results['and that it can\'t be undone, where it can\'t'] = count($texts('.lv-request > summary .lv-helper:not(.lv-mono)')) === collect($list)->where('final', true)->count() && collect($list)->where('final', true)->every(fn (stdClass $one) => $one->method === 'DELETE' || $one->id === 'delete-files');
    $links = [...$page->querySelectorAll('.lv-requests a')];
    $results['every link on it to a part of it leads to one'] = array_values(array_filter(array_map(fn ($one) => $one->getAttribute('href'), $links), fn (string $to) => $to[0] === '#' && $page->getElementById(substr($to, 1)) === null)) ?: true;
    $ids = array_count_values(array_map(fn ($one) => $one->getAttribute('id'), [...$page->querySelectorAll('[id]')]));
    $results['which there is one of'] = array_keys(array_filter($ids, fn (int $times) => $times > 1)) ?: true;
    $results['the rows stand in a server\'s own order'] = $texts('.lv-requests .lv-panel-head h2') === ['How to ask', 'Your servers', 'Console', 'Files', 'Backups', 'Schedules', 'Staff', 'Settings', 'When it is refused'] ?: $texts('.lv-requests .lv-panel-head h2');
    $codes = array_map(fn ($one) => $one->textContent, [...$page->querySelectorAll('.lv-code pre')]);
    $results['its examples are the ones that were asked with here, to the letter'] = array_values(array_diff(collect($list)->flatMap(fn (stdClass $one) => [Requests::sent($one), Requests::given($one)])->filter()->values()->all(), $codes)) ?: (count($codes) > 50 ?: count($codes));
    $results['the one over them asks of the reader\'s own server'] = str_contains($codes[0], "curl $home/api/client/servers/$pond->uuid_short/command") && str_contains($texts('.lv-request-pairs')[0], "That of Goose Island is $pond->uuid_short.");
    $results['and says how often, for all their keys'] = str_contains($texts('.lv-request-pairs')[0], 'Up to ' . config('http.rate_limit.client') . ' times a minute, all your keys together.');
    $none = $browse($people[4], '/api-keys/requests');
    $results['somebody with no server has one that is made up'] = $none->getStatusCode() === 200 && str_contains((string) $none->getContent(), '/servers/1a2b3c4d/command') && !str_contains((string) $none->getContent(), 'That of ');
    $results['the keys lead to it'] = str_contains((string) $browse($gus, '/api-keys')->getContent(), "href=\"$home/api-keys/requests\"");
    $results['nobody sees it without a login'] = is_string($to($browse(null, '/api-keys/requests')));
    $results['where the panel had its own, it leads here, or to the list as a file'] = array_map(fn (string $path) => $to($browse($gus, $path)), ['/docs/api', '/docs/api/client', '/docs/api/application']) === ['/api-keys/requests', '/api-keys/requests', '/docs/api/application.json'];
    $results['for somebody without a login too, who is sent to that first'] = $to($browse(null, '/docs/api/client')) === '/api-keys/requests';
    $spec = json_decode((string) $browse($gus, '/docs/api/client.json')->getContent(), true);
    $told = collect($spec['paths'] ?? [])->flatMap(fn (array $of, string $path) => array_map(fn (string $method) => strtoupper($method) . ' ' . ($path === '/' ? '/' : rtrim($path, '/')), array_keys(Arr::except($of, ['parameters']))));
    $results['which has the same requests'] = $told->diff($listed->keys())->merge($listed->keys()->diff($told))->values()->all() ?: true;
    $its = fn (stdClass $one) => $spec['paths'][$one->address][strtolower($one->method)] ?? [];
    $results['in the same words, whose links lead to the page'] = collect($list)->reject(fn (stdClass $one) => ($its($one)['summary'] ?? null) === $one->words && ($its($one)['description'] ?? '') === str_replace(['{panel}', '](#'], [$home, "]($home/api-keys/requests#"], $one->says))->keys()->all() ?: true;
    // What a schema there says, with those it is made of.
    $whole = function (array $schema) use (&$whole, $spec): array {
        $of = isset($schema['$ref']) ? [data_get($spec, str_replace('/', '.', Str::after($schema['$ref'], '#/')))] : [];

        return array_merge_recursive(Arr::except($schema, ['$ref', 'allOf']), ...array_map($whole, [...$of, ...$schema['allOf'] ?? []]));
    };
    $body = fn (stdClass $one) => $whole($its($one)['requestBody']['content']['application/json']['schema'] ?? []);
    $results['and with what is sent, by the same names'] = collect($list)->reject(function (stdClass $one) use ($body) {
        $names = collect($one->takes)->reject(fn (stdClass $field) => ($field->in ?? '') === 'address')->flatMap(fn (stdClass $field) => explode(', ', $field->name));

        return isset($one->text) || $names->diff(array_keys($body($one)['properties'] ?? []))->isEmpty();
    })->map(fn (stdClass $one) => array_keys($body($one)['properties'] ?? []))->all() ?: true;
    $results['the port\'s number among them, as a number it has to have'] = [$body($list['open-port'])['properties']['port']['type'] ?? null, $body($list['open-port'])['required'] ?? null] === ['integer', ['port']] ?: $body($list['open-port']);
    $results['nothing logged an error'] = $logged === [];
} catch (Throwable $e) {
    $results['the run stopped: ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine()] = false;
} finally {
    Illuminate\Support\Carbon::setTestNow();
    $forget();
    Model::withoutEvents(function () use ($pond, $node, $egg, $kept) {
        if ($pond ?? null) {
            $schedules = Schedule::query()->where('server_id', $pond->id)->pluck('id');
            Task::query()->whereIn('schedule_id', $schedules)->toBase()->delete();
            Schedule::query()->whereKey($schedules)->toBase()->delete();
            foreach ([Backup::class, Database::class] as $of) {
                $of::query()->where('server_id', $pond->id)->toBase()->delete();
            }
            Subuser::withoutGlobalScopes()->where('server_id', $pond->id)->toBase()->delete();
            DB::table('server_variables')->where('server_id', $pond->id)->delete();
            Server::query()->whereKey($pond->id)->toBase()->delete();
        }
        Allocation::withoutGlobalScopes()->where('node_id', $node->id ?? 0)->toBase()->delete();
        foreach (array_filter([...array_reverse($kept), $egg ?? null, $node ?? null]) as $made) {
            $made->newQuery()->whereKey($made->getKey())->toBase()->delete();
        }
    });
    foreach ($people as $user) {
        ApiKey::query()->where('user_id', $user->id)->get()->each->delete();
        DB::table('livery_gone_keys')->where('user_id', $user->id)->delete();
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
