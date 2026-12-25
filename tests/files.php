<?php
// Opens Files in the local panel, against a made-up Wings, for what it knows of the server's own software: which files
// that is, by each game's start command and what else its game names (Game::startsBy); that deleting one says first what it
// is and what brings it back; and that it keeps the name the server is started by. For which archives it unzips, where a plugin
// of the panel takes only some, and what it says of the rest. And for what the page knows of files on
// their way up: how much room there is, how bigger ones come in, that every other screen has a place for how far they are,
// and that they go on from any screen to any other. From .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/files.php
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
use Filament\Pages\Page;
use Filament\Support\Facades\FilamentView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use QuackHost\Livery\Game;
use QuackHost\Livery\Pages\ServerFileEditor;
use QuackHost\Livery\Pages\ServerFiles;

config(['cache.default' => 'array', 'app.debug' => false, 'session.driver' => 'array']);
Illuminate\Support\Facades\Cache::setDefaultDriver('array');
$hot = tempnam(sys_get_temp_dir(), 'files-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Illuminate\Support\Facades\Vite::useHotFile($hot);
register_shutdown_function(fn () => @unlink($hot));

/* A made-up Wings: what is in each folder, a folder's name ending in / ------------------------------------------------------ */

$there = [];
$renamed = [];
$packed = ''; // what is in an archive
$named = ''; // as Wings names itself in each answer, without which the panel takes a refusal for no answer
Http::preventStrayRequests();
Http::fake(function ($request) use (&$there, &$renamed, &$named, &$packed) {
    // A plugin may look at an archive before it is unzipped.
    if (parse_url($request->url(), PHP_URL_PATH) === '/download/file') {
        return Http::response($packed, 206, ['Content-Range' => 'bytes 0-' . strlen($packed) - 1 . '/' . strlen($packed)]);
    }
    $action = preg_replace('#^/api/servers/[^/]*/?#', '', (string) parse_url($request->url(), PHP_URL_PATH));
    $answer = fn (mixed $body = '', int $status = 200) => Http::response($body, $status, ['User-Agent' => $named]);
    if ($action === 'files/rename') {
        foreach ($request['files'] as ['from' => $from, 'to' => $to]) {
            $renamed[] = "$from $to";
            $there[$request['root']] = str_replace($from, $to, $there[$request['root']]);
        }

        return $answer(status: 204);
    }
    if ($action === 'files/decompress') {
        return $answer(status: 204);
    }
    if ($action === 'files/list-directory') {
        $at = '2026-12-20T03:00:00Z';

        return $answer(array_map(fn (string $name) => ['name' => rtrim($name, '/'), 'created' => $at, 'modified' => $at, 'mode' => '', 'mode_bits' => '644', 'size' => 4096, 'directory' => str_ends_with($name, '/'), 'file' => !str_ends_with($name, '/'), 'symlink' => false, 'mime' => match (true) {
            str_ends_with($name, '/') => 'inode/directory',
            default => ['zip' => 'application/zip', 'gz' => 'application/gzip', '7z' => 'application/x-7z-compressed', 'rar' => 'application/x-rar-compressed'][pathinfo($name, PATHINFO_EXTENSION)] ?? 'text/plain',
        }], $there[$request['directory']] ?? []));
    }

    return $answer(['state' => 'offline', 'utilization' => ['uptime' => 0, 'memory_bytes' => 0, 'disk_bytes' => 5000]]);
});

$suffix = Str::lower(Str::random(6));
$results = $made = [];
$keep = function ($model) use (&$made) {
    $made[] = $model;

    return $model;
};
$person = fn (string $name) => $keep(User::factory()->create(['username' => "$name$suffix", 'email' => "$name-$suffix@example.com"]));
/** Files as its reader has it, with what its script is told, and what a new name is answered with. */
$files = function (User $user, Server $server) use ($app) {
    // Each is a request of its own, as a browser's is, in which what they may do is asked once.
    Illuminate\Support\Facades\Context::flush();
    cache()->flush();
    $app['auth']->forgetGuards();
    $app->forgetScopedInstances();
    $app['auth']->guard()->setUser($user->fresh());
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant($server->fresh(), isQuiet: true);
    Filament::bootCurrentPanel();
    $page = Livewire::test(ServerFiles::class);

    return (object) [
        'html' => html_entity_decode($page->html(), ENT_QUOTES),
        'data' => json_decode(preg_match('#data-files>(.*?)</script>#s', $page->html(), $match) ? $match[1] : '', true),
        'rename' => function (string $path, string $from, string $to, bool $folder = false) use ($page) {
            $told = $page->call('rename', $path, $from, $to, $folder)->effects['returns'][0];

            return $told['fault'] ?? $told['trouble'] ?? (isset($told['entries']) ? 'done' : null);
        },
    ];
};

$parts = FilamentView::getFacadeRoot();
$first = (fn () => $this->renderHooks)->call($parts);
/** A whole page, as a browser gets it at the panel's own address, within which another comes in its place. */
$open = function (User $user, string $path) use ($app, $kernel, $parts, $first) {
    Illuminate\Support\Facades\Context::flush();
    cache()->flush();
    $app['auth']->forgetGuards();
    $app['session']->forgetDrivers();
    $app->forgetInstance('session.store');
    $app->forgetScopedInstances();
    Illuminate\Support\Facades\Facade::clearResolvedInstance('filament');
    (fn () => $this->renderHooks = $first)->call($parts);
    $app['auth']->guard()->setUser($user->fresh());
    $request = Request::create(rtrim(config('app.url'), '/') . $path, 'GET', server: ['HTTP_ACCEPT' => 'text/html']);
    $app->instance('request', $request);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return html_entity_decode((string) $response->getContent(), ENT_QUOTES);
};

try {
    $owner = $person('gus');
    $staff = $person('pip');
    $node = $keep(Node::factory()->create(['fqdn' => "wings-$suffix.test", 'scheme' => 'https', 'daemon_listen' => 8080, 'daemon_connect' => 8080, 'maintenance_mode' => false]));
    $named = "Pelican Wings/v1.0.0 (id:$node->daemon_token_id)";
    $main = Allocation::factory()->create(['node_id' => $node->id, 'ip' => '10.0.0.1', 'ip_alias' => '203.0.113.61', 'port' => 25565, 'server_id' => null]);
    $eggs = [];
    /** A server of a game whose servers start by this, and whose software has these beside what that runs. */
    $runs = function (string $command, array $starts = [], bool $known = true, array $values = []) use (&$eggs, &$server, $keep, $owner, $node, $main) {
        Filament::setTenant(null, isQuiet: true); // what is made is otherwise the server's last looked at
        $egg = $keep(Egg::factory()->create(['name' => 'Honk', 'tags' => [], 'features' => [], 'startup_commands' => ['Default' => $command], 'docker_images' => ['One' => 'one'], 'script_install' => '']));
        foreach ($values as $name => $value) {
            $egg->variables()->create(['name' => $name, 'description' => '', 'env_variable' => $name, 'default_value' => $value, 'user_viewable' => true, 'user_editable' => false, 'rules' => ['string']]);
        }
        if ($known) {
            config(["livery.games.$egg->uuid" => ['name' => 'Honk', 'port' => 25565, 'says' => 'own'] + ($starts ? ['starts' => $starts] : [])]);
        }
        $server ??= $keep(Server::factory()->create(['name' => 'Goose Island', 'owner_id' => $owner->id, 'node_id' => $node->id, 'egg_id' => $egg->id, 'allocation_id' => $main->id, 'status' => null, 'installed_at' => now()->subYear(), 'image' => 'one']));
        $server->update(['egg_id' => $egg->id, 'startup' => $command]);

        return $server->fresh();
    };
    $server = null;

    /* Which files are its software ------------------------------------------------------------------------------------------- */

    $flags = 'java -Xms128M -XX:MaxRAMPercentage=95.0 -Dterminal.jline=false -Dterminal.ansi=true';
    $its = fn (string $command, mixed ...$more) => Game::startsBy($runs($command, ...$more));
    $results['a jar named by a variable'] = ($said = $its("$flags -jar {{SERVER_JARFILE}}", values: ['SERVER_JARFILE' => 'paper.jar'])) === ['paper.jar'] ?: json_encode($said);
    $results["Fabric's, and what that starts"] = ($said = $its("$flags -jar server.jar", ['minecraft-server.jar', 'libraries'])) === ['server.jar', 'minecraft-server.jar', 'libraries'] ?: json_encode($said);
    $results['a list of arguments, and the jar an older one has'] = ($said = $its("$flags \$( [[ -f unix_args.txt ]] && echo @unix_args.txt || echo -jar forge.jar )", ['libraries'])) === ['unix_args.txt', 'forge.jar', 'libraries'] ?: json_encode($said);
    $results['a program'] = ($said = $its('./bedrock_server')) === ['bedrock_server'] ?: json_encode($said);
    $results['either of two, and not the settings it reads'] = ($said = $its('if [ "{{TMODLOADER}}" = 1 ]; then exec bash tModLoader/start.sh; else exec ./TerrariaServer.bin.x86_64 -config serverconfig.txt; fi', values: ['TMODLOADER' => '0'])) === ['tModLoader/start.sh', 'TerrariaServer.bin.x86_64'] ?: json_encode($said);
    $results['nor what it loads besides'] = ($said = $its('$( [[ 1 -eq 1 ]] && echo "env DOORSTOP_TARGET_ASSEMBLY=./BepInEx/core/BepInEx.Preloader.dll LD_LIBRARY_PATH=./doorstop_libs:$LD_LIBRARY_PATH" ) ./valheim_server.x86_64 -name "Goose Island" -port 2456')) === ['valheim_server.x86_64'] ?: json_encode($said);
    $results["none of an egg we know no game of, whose files are its owner's"] = $its('java -jar honk.jar', known: false) === [];

    /* On Files ---------------------------------------------------------------------------------------------------------------- */

    $server = $runs("$flags -jar server.jar", ['minecraft-server.jar', 'libraries']);
    $there = ['/' => ['server.jar', 'minecraft-server.jar', 'server.properties', 'libraries/', 'world/'], '/libraries' => ['net/'], '/world' => ['server.jar']];
    $page = $files($owner, $server);
    $results['the page knows which they are, and what brings one back'] = [$page->data['starts'], $page->data['again']] === [['server.jar', 'minecraft-server.jar', 'libraries'], 'Set up again, in Settings, brings it back.'] ?: json_encode($page->data['starts']);
    $lets = function (May ...$may) use ($staff, $server) {
        Filament::setTenant(null, isQuiet: true);

        return Subuser::query()->updateOrCreate(['user_id' => $staff->id, 'server_id' => $server->id], ['permissions' => array_map(fn (May $one) => $one->value, $may)]);
    };
    $lets(May::FileRead, May::FileUpdate, May::FileDelete);
    $results["for staff who may not, that its owner can"] = ($said = $files($staff, $server)->data['again']) === "gus$suffix can bring it back, in Settings." ?: $said;
    $lets(May::FileRead, May::FileUpdate, May::FileDelete, May::SettingsReinstall);
    $results['and for those who may, the same as for them'] = ($said = $files($staff, $server)->data['again']) === $page->data['again'] ?: $said;

    $stays = 'The server is started by this name, so it stays.';
    $page = $files($owner, $server);
    $results['each keeps its name'] = [($page->rename)('/', 'server.jar', 'old.jar'), ($page->rename)('/', 'minecraft-server.jar', 'old.jar'), ($page->rename)('/', 'libraries', 'old', true)] === [$stays, $stays, $stays] && $renamed === [];
    $results['named as it is, nothing is asked of it'] = ($page->rename)('/', 'server.jar', 'server.jar') === 'done' && $renamed === [];
    $results['another by the same name elsewhere is not it'] = ($page->rename)('/world', 'server.jar', 'old.jar') === 'done' && ($page->rename)('/libraries', 'net', 'old', true) === 'done' && $renamed === ['server.jar old.jar', 'net old'] ?: json_encode($renamed);
    $server = $runs('exec bash tModLoader/start.sh');
    $there['/'] = ['tModLoader/', 'Worlds/'];
    $page = $files($owner, $server);
    $results['and a folder that holds it keeps its own'] = ($page->rename)('/', 'tModLoader', 'old', true) === $stays && ($page->rename)('/', 'Worlds', 'Old', true) === 'done';

    $there['/'] = ['.quackplane-download-0123abcd/', '.quackplane-world-0123abcd/', '.quackplane.json', 'logs/', 'server.jar'];
    $names = array_column($files($owner, $server)->data['first']['entries'], 'name');
    $results['what QuackPlane keeps there for a while is not in the list'] = $names === ['logs', '.quackplane.json', 'server.jar'] ?: json_encode($names);

    /* Its archives ------------------------------------------------------------------------------------------------------------- */

    $there['/'] = ['world.zip', 'world.tar.gz', '2026-12-23-1.log.gz', 'world.7z', 'world.rar'];
    $was = ServerFiles::$unzips;
    ServerFiles::$unzips = null;
    $kinds = fn () => array_column($files($owner, $server)->data['first']['entries'], 'kind', 'name');
    /** One of them opened by its address: what the first frame says of it, and whether the press to unzip it shows. */
    $opens = function (string $name) {
        $html = html_entity_decode(Livewire::test(ServerFileEditor::class, ['path' => $name])->html(), ENT_QUOTES);
        preg_match('#<p x-text="tells\(\)">(.*?)</p>#s', $html, $says);
        preg_match('#<button[^>]*x-on:click="unzip\(\)"[^>]*>#', $html, $press);

        return [$says[1] ?? null, $press !== [] && !str_contains($press[0], 'x-cloak')];
    };
    $unzips = function (string $name, string $holds) use (&$packed) {
        $packed = $holds;

        return preg_replace('#\d\d:\d\d#', '00:00', Livewire::test(ServerFiles::class)->call('unzip', '/', $name)->effects['returns'][0]['said'] ?? '');
    };
    $said = $kinds();
    ksort($said);
    $all = ['2026-12-23-1.log.gz' => 'archive', 'world.7z' => 'archive', 'world.rar' => 'archive', 'world.tar.gz' => 'archive', 'world.zip' => 'archive'];
    $results['every archive that Wings knows is one to unzip'] = $said === $all ?: json_encode($said);
    $results['and says what it unzips to'] = ($said = [$opens('world.rar'), $opens('2026-12-23-1.log.gz')]) === [
        ['world.rar is an archive of 4 KiB. Unzipped, what is in it stands in world/, beside it.', true],
        ['2026-12-23-1.log.gz is an archive of 4 KiB. Unzipped, 2026-12-23-1.log stands beside it.', true],
    ] ?: json_encode($said);
    $results['as what it unzipped to is said'] = ($said = [$unzips('world.zip', "PK\x05\x06" . str_repeat("\0", 18)), $unzips('2026-12-23-1.log.gz', gzencode('Honk'))]) === ['Unzipped world.zip into world/ at 00:00.', 'Unzipped 2026-12-23-1.log.gz as 2026-12-23-1.log at 00:00.'] ?: json_encode($said);
    $there['/'][] = 'world/';
    $results['nothing is unzipped over what has its name'] = ($said = Livewire::test(ServerFiles::class)->call('unzip', '/', 'world.zip')->effects['returns'][0]) === ['trouble' => 'world is here already, where this unzips to. Rename it first, and unzip again.'] ?: json_encode($said);
    array_pop($there['/']);
    ServerFiles::$unzips = ['application/zip', 'application/gzip'];
    $said = $kinds();
    ksort($said);
    $results['where a plugin takes only some, the others are told apart'] = $said === array_replace($all, ['world.7z' => 'sealed', 'world.rar' => 'sealed']) ?: json_encode($said);
    $results['and say so with no press for it'] = ($said = [$opens('world.7z'), $opens('world.tar.gz')]) === [
        ["world.7z can't be unzipped here, as QuackPlane opens .zip and .tar.gz files. Unzip it on your computer, and upload it as a .zip. It is 4 KiB.", false],
        ['world.tar.gz is an archive of 4 KiB. Unzipped, what is in it stands in world/, beside it.', true],
    ] ?: json_encode($said);
    ServerFiles::$unzips = $was;

    /* What goes up to it --------------------------------------------------------------------------------------------------------- */

    $short = $server->uuid_short;
    $server->update(['disk' => 100]);
    $page = $files($owner, $server);
    $room = fn (object $page) => [$page->data['storage']['free'], $page->data['storage']['whole']];
    $results['the page knows how much room there is, of how much, and how big one may be, in bytes'] = [...$room($page), $page->data['uploadLimit']] === [100 * 1024 ** 2 - 5000, 100 * 1024 ** 2, $node->upload_size * 1024 ** 2] ?: json_encode([...$room($page), $page->data['uploadLimit']]);
    /** How bigger ones come in, as the strip says it, with what leads there. */
    $bigger = function (object $page) {
        preg_match('#: bigger ones over (.*?)\.</span>#s', $page->html, $match);

        return trim(preg_replace('#<a [^>]*?href="[^"]*/([^"/]*)"[^>]*>(.*?)</a>#', '$2 ($1)', $match[1] ?? ''));
    };
    $results['bigger ones come in over SFTP, which Settings says how'] = ($said = $bigger($page)) === 'SFTP (settings#sftp)' ?: $said;
    $lets(May::FileRead, May::FileCreate);
    $page = $files($staff, $server);
    $results['for staff who have no login for that too, with no way to it'] = [$bigger($page), ...$room($page)] === ['SFTP', 100 * 1024 ** 2 - 5000, 100 * 1024 ** 2] ?: json_encode([$bigger($page), ...$room($page)]);
    $lets(May::FileRead, May::FileDelete);
    $page = $files($staff, $server);
    $results['and staff who put nothing in are told nothing of either'] = [$bigger($page), ...$room($page)] === ['', null, null] ?: json_encode([$bigger($page), ...$room($page)]);
    $server->update(['disk' => 0]);
    $results['a storage with no end to it has room for all of it'] = ($said = $room($files($owner, $server))) === [null, null] ?: json_encode($said);
    $server->update(['disk' => 100, 'status' => ServerState::Suspended]);
    $results['a suspended server lets nobody in over SFTP'] = ($said = $bigger($files($owner, $server))) === 'SFTP' ?: $said;
    $server->update(['status' => null]);

    /** What a page has for files on their way up: the places in its head by the screen they lead to, and what sends them, which is one and the same from page to page. */
    $carries = fn (string $page) => [
        preg_match_all('#href="[^"]*/server/' . $short . '/([a-z-]+)"[^>]*x-data="[^"]*\$store\.liverySends\.head\(\'([a-z-]+)\', \'' . $server->uuid . '\'\)#', $page, $match) ? array_combine($match[2], $match[1]) : [],
        substr_count($page, 'x-persist="file-upload-manager"'),
    ];
    $settings = $open($owner, "/server/$short/settings");
    $console = $open($owner, "/server/$short/console");
    $results['every other screen of the server has a place for how far they are, which leads to Files'] = [$carries($settings), $carries($console)] === [[['files' => 'files'], 1], [['files' => 'files'], 1]] ?: json_encode([$carries($settings), $carries($console)]);
    $results['Files says it itself'] = ($said = $carries($open($owner, "/server/$short/files"))) === [[], 1] ?: json_encode($said);
    $lets(May::WebsocketConnect, May::FileCreate);
    $results['and staff who may not open Files are not led there'] = ($said = $carries($open($staff, "/server/$short/console"))) === [[], 1] ?: json_encode($said);
    // Another plugin's screen that sends some of its own, as Worlds does, which not all of a server's people may open.
    $sends = new class() extends Page
    {
        protected static ?string $slug = 'add-ons';

        protected static bool $shouldRegisterNavigation = false;

        public static bool $opens = true;

        public static function canAccess(): bool
        {
            return self::$opens;
        }

        public static function getUrl(array $parameters = [], bool $isAbsolute = true, ?string $panel = null, ?Model $tenant = null, bool $shouldGuessMissingParameters = false, ?string $configuration = null): string
        {
            return "/server/$tenant->uuid_short/add-ons";
        }
    };
    Filament::getPanel('server')->pages([$sends::class]);
    $results['what another plugin sends has its place there too, with the way to its screen'] = ($said = $carries($open($owner, "/server/$short/settings"))) === [['add-ons' => 'add-ons', 'files' => 'files'], 1] ?: json_encode($said);
    $sends::$opens = false;
    $results['for whoever may open that'] = ($said = $carries($open($owner, "/server/$short/settings"))) === [['files' => 'files'], 1] ?: json_encode($said);
    $results['the servers have what sends them too, so they go on from one server to another'] = ($said = $carries($open($owner, '/'))) === [[], 1] ?: json_encode($said);
    $results["from the console another screen comes in the page's place, as from any other"] = (bool) preg_match('#<a (?=[^>]*href="[^"]*/server/' . $short . '/files")(?=[^>]*wire:navigate)#', $console);
    $version = fn (string $page) => preg_match('#<meta name="livery" content="(\w+)">#', $page, $match) ? $match[1] : null;
    $results['and each says which scripts it comes with'] = $version($console) !== null && $version($console) === $version($settings);
} finally {
    $app['auth']->forgetGuards();
    // Its server first, as an egg stays for as long as one runs it.
    foreach (collect($made)->reverse()->sortBy(fn ($model) => !$model instanceof Server) as $model) {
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
