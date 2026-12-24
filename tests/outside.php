<?php
// Opens every page of the local panel, as a customer, as an admin and without a login, and sees that nothing on one comes from
// anybody else's servers: no script, stylesheet, font or picture. Whoever serves such a thing learns the address of everyone who
// opens the page, and a script of theirs can do whatever its reader can. Pelican's own pages loaded an editor from cdnjs.com and
// their list of the API from unpkg.com; livery has its own for both. Then it looks through every template the panel could draw a
// page or a modal from, and stops at one that loads from elsewhere and isn't told of here, as a new Pelican may bring. From
// .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/outside.php
// It leaves no user or server behind.
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Models\Allocation;
use App\Models\BackupHost;
use App\Models\DatabaseHost;
use App\Models\Egg;
use App\Models\Mount;
use App\Models\Node;
use App\Models\Role;
use App\Models\Schedule;
use App\Models\Server;
use App\Models\User;
use App\Models\WebhookConfiguration;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Request as Asked;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;

/** Addresses that draw no page: a file, an answer for a script, or a way on to somewhere else. */
const NO_PAGE = '~^(_scramble/|livewire-|livery/|storage/|passkeys/|user/passkeys/|sanctum/|auth/|filament/|join/|quackplane/|update/status|health$|up$|installer$|docs/api/\w+\.json)|/files/download/|^server/\{server\}/users$~';

/** Templates that load something from elsewhere, each with why no page of the panel does. */
const KNOWN = [
    'filament/components/turnstile-captcha' => 'only where a captcha of Cloudflare\'s is set up',
    'vendor/scramble/docs' => 'the panel\'s own pages on its API, which livery\'s has the place of (Requests)',
    'scramble::docs' => 'the same',
    'scramble::fabric' => 'the same',
    'health::list' => 'the package\'s own page, which the panel has no address for',
];

$sessions = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'outside-sessions-' . bin2hex(random_bytes(4));
mkdir($sessions);
config(['cache.default' => 'array', 'app.debug' => false, 'session.driver' => 'file', 'session.files' => $sessions]);
Cache::setDefaultDriver('array');
$hot = tempnam(sys_get_temp_dir(), 'outside-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Vite::useHotFile($hot);
register_shutdown_function(function () use ($hot, $sessions) {
    @unlink($hot);
    array_map('unlink', glob("$sessions/*") ?: []);
    @rmdir($sessions);
});
Bus::fake();
// Its machine has one file, and nobody else answers at all, so what a page has from another's list is as where that is away.
Http::fake(fn (Asked $asked) => match (true) {
    !str_contains($asked->url(), '.test:8080/') => Http::response('', 503),
    str_ends_with((string) parse_url($asked->url(), PHP_URL_PATH), '/files/contents') => Http::response("motd=A pond\n", 200, ['User-Agent' => 'Pelican Wings/v1.0.0 (id:made-up)']),
    str_ends_with((string) parse_url($asked->url(), PHP_URL_PATH), '/files/list-directory'), str_ends_with((string) parse_url($asked->url(), PHP_URL_PATH), '/files/search') => Http::response([['name' => 'server.properties', 'created' => '2026-12-01T09:20:11Z', 'modified' => '2026-12-20T18:03:10Z', 'mode' => '-rw-r--r--', 'mode_bits' => '644', 'size' => 12, 'directory' => false, 'file' => true, 'symlink' => false, 'mime' => 'text/plain']], 200, ['User-Agent' => 'Pelican Wings/v1.0.0 (id:made-up)']),
    default => Http::response(['state' => 'offline', 'utilization' => []], 200, ['User-Agent' => 'Pelican Wings/v1.0.0 (id:made-up)']),
});

// The list of eggs to choose from, which the panel fetches each day: without one it would do so on the page.
cache()->forever('eggs.index', ['minecraft' => ['https://example.com/pond.yaml' => 'Pond']]);

$home = rtrim((string) config('app.url'), '/');
// Filament has the container put a panel's parts into every page drawn after, so each page would have those of all before it.
$later = (fn () => $this->afterResolvingCallbacks)->call($app);
$browse = function (?User $who, string $path) use ($app, $kernel, $home, $later) {
    (function () use ($later) {
        $this->afterResolvingCallbacks = $later;
    })->call($app);
    $app['auth']->forgetGuards();
    $app['auth']->setDefaultDriver('web');
    $app['session']->forgetDrivers();
    $app->forgetInstance('session.store');
    $app->forgetInstance('redirect');
    $app->forgetScopedInstances();
    Context::flush();
    Facade::clearResolvedInstances(); // each would go on with the one of the request before
    $who && $app['auth']->guard()->setUser($who->fresh());
    $request = Request::create("$home/$path", 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html', 'HTTP_REFERER' => $home, 'HTTP_SEC_FETCH_SITE' => 'same-origin']);
    $app->instance('request', $request);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return $response;
};

/** The hosts a browser asks for something as it draws a page, or runs what is in it; a link that is only there to press isn't one. */
$loads = function (string $html) use ($home): array {
    $page = Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
    $from = [];
    foreach ($page->querySelectorAll('script[src], img[src], iframe[src], source[src], video[src], audio[src], embed[src], input[src], object[data], video[poster], img[srcset], source[srcset], use[href], image[href], link[href]') as $one) {
        if ($one->localName === 'link' && in_array(strtolower((string) $one->getAttribute('rel')), ['canonical', 'alternate', 'author', 'license', 'help', 'next', 'prev'], true)) {
            continue;
        }
        foreach (['src', 'href', 'data', 'poster', 'srcset'] as $in) {
            $from = [...$from, ...array_map(fn (string $part) => trim($part), $one->hasAttribute($in) ? explode(',', $one->getAttribute($in)) : [])];
        }
    }
    // What a stylesheet or a script in the page would load, also one that is kept in an attribute for later.
    preg_match_all('~(?:@import\s+|url\(\s*|import\(\s*|fetch\(\s*|\.src\s*=\s*|<(?:script|link|img|iframe)\b[^>]*?\s(?:src|href)=)["\'\\\\]*((?:https?:)?//[^"\'\\\\)\s]+)~i', html_entity_decode($html, ENT_QUOTES), $found);

    return collect([...$from, ...$found[1]])->map(fn (string $url) => preg_match('~^(?:https?:)?//([^/:?#]+)~i', $url, $of) ? strtolower($of[1]) : null)
        ->filter(fn (?string $host) => $host !== null && !in_array($host, [parse_url($home, PHP_URL_HOST), '127.0.0.1'], true))->unique()->values()->all();
};

$suffix = Str::lower(Str::random(6));
[$people, $kept, $results] = [[], [], []];
try {
    foreach (['gus', 'robin'] as $name) {
        $people[] = User::factory()->create(['username' => "$name$suffix", 'email' => "$name-$suffix@example.com"]);
    }
    [$gus, $robin] = $people;
    $robin->syncRoles(Role::getRootAdmin());
    $kept[] = $node = Node::factory()->create(['fqdn' => "outside-$suffix.test", 'daemon_listen' => 8080, 'daemon_connect' => 8080]);
    $kept[] = $egg = Egg::factory()->create(['name' => "Pond $suffix", 'tags' => ['minecraft'], 'features' => ['eula'], 'startup_commands' => ['Default' => 'run'], 'docker_images' => ['Java 25' => 'one'], 'script_install' => '#!/bin/sh']);
    $kept[] = $place = Allocation::factory()->create(['node_id' => $node->id, 'ip' => '203.0.113.20', 'port' => 25565, 'server_id' => null]);
    $kept[] = $pond = Server::factory()->create(['owner_id' => $gus->id, 'node_id' => $node->id, 'egg_id' => $egg->id, 'allocation_id' => $place->id, 'status' => null, 'installed_at' => now(), 'startup' => 'run', 'image' => 'one', 'allocation_limit' => 10, 'database_limit' => 3, 'backup_limit' => 3]);
    $place->update(['server_id' => $pond->id]);
    $kept[] = $schedule = Schedule::factory()->create(['server_id' => $pond->id]);
    $kept[] = $backups = BackupHost::factory()->create();
    $kept[] = $databases = DatabaseHost::factory()->create();
    $kept[] = $mount = Mount::query()->create(['uuid' => (string) Str::uuid(), 'name' => "pond-$suffix", 'source' => "/srv/pond-$suffix", 'target' => '/pond', 'read_only' => true, 'user_mountable' => false]);
    $kept[] = $role = Role::create(['name' => "Pond keeper $suffix", 'guard_name' => 'web']);
    $kept[] = $hook = WebhookConfiguration::factory()->create();
    $records = ['backup-hosts' => $backups->id, 'database-hosts' => $databases->id, 'eggs' => $egg->id, 'mounts' => $mount->id, 'nodes' => $node->id, 'roles' => $role->id, 'servers' => $pond->id, 'users' => $gus->id, 'webhooks' => $hook->id, 'schedules' => $schedule->id];

    /* Every page ------------------------------------------------------------------------------------------------------------------- */

    $pages = collect($app['router']->getRoutes()->getRoutes())
        ->filter(fn (Route $route) => in_array('GET', $route->methods(), true) && !str_starts_with($route->uri(), 'api/') && !preg_match(NO_PAGE, $route->uri()))
        ->map(fn (Route $route) => preg_replace_callback('~\{(\w+)(?::\w+)?\??\}~', fn (array $in) => match ($in[1]) {
            'tenant' => $pond->uuid_short,
            'record' => collect($records)->first(fn (int $id, string $of) => str_contains($route->uri(), "/$of/")) ?? date('Y-m-d'),
            'path' => str_contains($route->uri(), '/files/edit/') ? 'server.properties' : '',
            default => 'honk',
        }, $route->uri()))->unique()->sort()->values();
    [$outside, $broken, $opened] = [[], [], []];
    foreach (['a customer' => $gus, 'an admin' => $robin, 'nobody' => null] as $as => $who) {
        foreach ($pages as $path) {
            $came = $browse($who, $path);
            $code = $came->getStatusCode();
            if ($code >= 500) {
                $broken[] = "$path for $as: $code";
            }
            if (!str_contains((string) $came->headers->get('Content-Type'), 'text/html') || $code >= 300 && $code < 400) {
                continue;
            }
            $code === 200 && $opened[$as][] = $path;
            foreach ($loads((string) $came->getContent()) as $host) {
                $outside[] = "$path for $as, from $host";
            }
        }
    }
    $results['no page has anything from anybody else\'s servers'] = $outside ?: true;
    $results['none of them breaks'] = $broken ?: true;
    $results['an admin was shown nearly all there are, a customer their own, and without a login the way in'] = count($opened['an admin']) >= 60 && count($opened['a customer']) >= 12 && in_array('login', $opened['nobody'], true) ?: array_map('count', $opened);
    $mine = array_filter($opened['a customer'], fn (string $path) => str_starts_with($path, 'admin') || str_starts_with($path, 'logs'));
    $results['none of the admin\'s among a customer\'s'] = array_values($mine) ?: true;
    $results['the panel\'s own pages on its API are gone'] = array_map(fn (string $path) => $browse($gus, $path)->getStatusCode(), ['docs/api', 'docs/api/client', 'docs/api/application']) === [302, 302, 302];

    // It finds one where there is one.
    $results['which it would find in a tag, a stylesheet and a script'] = $loads('<script src="https://a.example/x.js"></script><link rel="stylesheet" href="//b.example/x.css"><style>@import "https://c.example/x"; p { background: url(https://d.example/x.png) }</style><div wire:effects="{&quot;x&quot;:&quot;<script src=\&quot;https://e.example/x.js\&quot;>&quot;}"></div><script>el.src = \'https://f.example/x.js\'; import("https://g.example/x")</script><a href="https://not.example">A link</a>') === ['a.example', 'b.example', 'c.example', 'd.example', 'e.example', 'f.example', 'g.example'];

    /* Every template ----------------------------------------------------------------------------------------------------------------- */

    $finder = view()->getFinder();
    $folders = [...array_map(fn (string $path) => ['', $path], $finder->getPaths())];
    foreach (Arr::except($finder->getHints(), ['__components']) as $of => $paths) { // those are made out of the others
        $folders = [...$folders, ...array_map(fn (string $path) => ["$of::", $path], $paths)];
    }
    $found = [];
    foreach ($folders as [$of, $folder]) {
        if (!is_dir($folder)) {
            continue;
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (!str_ends_with($file->getFilename(), '.php')) {
                continue;
            }
            $name = $of . str_replace('\\', '/', Str::beforeLast(Str::after(realpath($file->getPathname()), realpath($folder) . DIRECTORY_SEPARATOR), '.'));
            $name = Str::beforeLast($name, '.blade');
            // One that another is drawn in the place of is never drawn.
            if ($of === '' && rescue(fn () => realpath($finder->find($name)), report: false) !== realpath($file->getPathname())) {
                continue;
            }
            $text = file_get_contents($file->getPathname());
            preg_match('~//[\w-]+\.\w~', $text) && $loads($text) && $found[] = $name;
        }
    }
    $results['no template loads from elsewhere that isn\'t told of here'] = array_values(array_diff(array_unique($found), array_keys(KNOWN))) ?: true;
    $results['nor is one told of that doesn\'t'] = array_values(array_diff(array_keys(KNOWN), $found)) ?: true;
    $results['the editor for the admin\'s scripts is livery\'s own'] = str_contains(str_replace('\\', '/', $finder->find('filament.components.monaco-editor')), 'livery/resources/views/pelican/');
} catch (Throwable $e) {
    $results['the run stopped: ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine()] = false;
} finally {
    Model::withoutEvents(function () use ($kept) {
        foreach (array_reverse($kept) as $one) {
            $one->newQueryWithoutScopes()->whereKey($one->getKey())->toBase()->delete();
        }
    });
    $app['auth']->forgetGuards(); // nobody deletes themselves
    foreach ($people as $user) {
        DB::table('activity_logs')->where('actor_id', $user->id)->delete();
        $user->syncRoles([]);
        $user->delete();
    }
}

foreach ($results as $name => $ok) {
    echo ($ok === true ? 'ok    ' : 'FAIL  ') . $name . (is_bool($ok) ? '' : ': ' . json_encode($ok, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . PHP_EOL;
}
echo count(array_filter($results, fn (mixed $ok) => $ok === true)) . ' of ' . count($results) . PHP_EOL;
exit(array_filter($results, fn (mixed $ok) => $ok !== true) === [] ? 0 : 1);
