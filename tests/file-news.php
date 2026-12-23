<?php
// What Files knows of a file that is open there and isn't any more as the page had it (src/FileNews.php), against a made-up
// Wings with a disk and a clock of its own: whether it is another, has another name or is gone, who did that and when, where
// anybody is known to have, and that nothing is saved over what somebody else has put in it. And what the page makes of that
// (resources/js/news.js): thousands of files that two have changed, put together, and each thing it says. Needs node.
// From .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/file-news.php
// It leaves no user, node, egg or server behind.
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Enums\SubuserPermission as May;
use App\Models\ActivityLog;
use App\Models\Allocation;
use App\Models\Egg;
use App\Models\Node;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Livewire\Livewire;
use QuackHost\Livery\Pages\ServerFiles;
use QuackHost\Livery\People;

config(['cache.default' => 'array', 'app.debug' => false, 'session.driver' => 'array', 'activity.hide_admin_activity' => false]);
Cache::setDefaultDriver('array');
$hot = tempnam(sys_get_temp_dir(), 'file-news-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Illuminate\Support\Facades\Vite::useHotFile($hot);
register_shutdown_function(fn () => @unlink($hot));
// A minute passes here in no time, a wait too.
Sleep::fake(syncWithCarbon: true);
$passes = fn (int $seconds) => Carbon::setTestNow(now()->addSeconds($seconds));

/* A made-up Wings: its files, by their ways from the top, each with what is in it and its two times ------------------------- */

$disk = [];
$ahead = 0; // how far its clock is ahead of the panel's, in seconds
$asked = []; // what was written, renamed or deleted
$answers = true;
$named = ''; // as Wings names itself in each answer, without which the panel takes a refusal for no answer
$puts = function (string $path, ?string $text, ?int $written = null) use (&$disk, &$ahead) {
    $now = now()->getTimestamp() + $ahead;
    $disk[$path] = ['text' => $text ?? $disk[$path]['text'], 'written' => $written ?? $now, 'put' => $now];
};
$moves = function (string $from, string $to) use (&$disk, &$ahead) {
    foreach (array_keys($disk) as $path) {
        if (str_starts_with("$path/", "$from/")) {
            $disk[$to . substr($path, strlen($from))] = ['put' => now()->getTimestamp() + $ahead] + $disk[$path];
            unset($disk[$path]);
        }
    }
};
Http::preventStrayRequests();
Http::fake(function ($request) use (&$disk, &$ahead, &$asked, &$answers, &$named, $puts, $moves) {
    if (!$answers) {
        throw new Illuminate\Http\Client\ConnectionException('No answer');
    }
    parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
    $action = preg_replace('#^/api/servers/[^/]*/?#', '', (string) parse_url($request->url(), PHP_URL_PATH));
    $answer = fn (mixed $body = '', int $status = 200, array $more = []) => Http::response($body, $status, ['User-Agent' => $named, 'Date' => now()->addSeconds($ahead)->toRfc7231String()] + $more);
    $way = fn (string $in, string $name) => '/' . trim("$in/$name", '/');
    $clean = fn (string $path) => '/' . trim($path, '/');
    if ($action === 'files/contents') {
        $file = $disk[$clean($query['file'])] ?? null;

        return $file ? $answer($file['text'], more: ['Content-Length' => (string) strlen($file['text'])]) : $answer(['error' => 'Not found'], 404);
    }
    if ($action === 'files/write') {
        $asked[] = 'write ' . $clean($query['file']);
        $puts($clean($query['file']), $request->body());

        return $answer(status: 204);
    }
    if ($action === 'files/rename') {
        foreach ($request['files'] as ['from' => $from, 'to' => $to]) {
            $asked[] = "rename $from $to";
            $moves($way($request['root'], $from), $way($request['root'], $to));
        }

        return $answer(status: 204);
    }
    if ($action === 'files/delete') {
        foreach ($request['files'] as $name) {
            $asked[] = "delete $name";
            $disk = array_filter($disk, fn (string $path) => !str_starts_with("$path/", $way($request['root'], $name) . '/'), ARRAY_FILTER_USE_KEY);
        }

        return $answer(status: 204);
    }
    if ($action === 'files/list-directory') {
        $in = rtrim($clean($request['directory']), '/') . '/';
        $entries = [];
        foreach ($disk as $path => $file) {
            if (str_starts_with($path, $in)) {
                $name = explode('/', substr($path, strlen($in)))[0];
                $folder = $path !== $in . $name;
                $entries[$name] = ['name' => $name, 'created' => gmdate('Y-m-d\TH:i:s\Z', $file['put']), 'modified' => gmdate('Y-m-d\TH:i:s\Z', $file['written']), 'mode' => '', 'mode_bits' => '644', 'size' => $folder ? 4096 : strlen($file['text']), 'directory' => $folder, 'file' => !$folder, 'symlink' => false, 'mime' => $folder ? 'inode/directory' : 'text/plain'];
            }
        }

        return $entries || $in === '/' ? $answer(array_values($entries)) : $answer(['error' => 'Not found'], 404);
    }

    return $answer(['state' => 'offline', 'utilization' => ['uptime' => 0, 'memory_bytes' => 0, 'disk_bytes' => 5000]]);
});

$suffix = Str::lower(Str::random(6));
$results = $made = [];
$keep = function ($model) use (&$made) {
    $made[] = $model;

    return $model;
};
$person = function (string $name, array $more = []) use ($keep, $suffix) {
    $user = $keep(User::factory()->create(['username' => strtolower($name) . $suffix, 'email' => strtolower($name) . "-$suffix@example.com", 'timezone' => 'UTC'] + $more));
    People::keep($user, $name);

    return $user;
};
$last = fn () => (int) ActivityLog::query()->max('id');
/** What a page asks, as this person has it, each a request of its own, or what that is refused with. */
$asks = function (User $user, string $what, mixed ...$with) use ($app, &$server) {
    Illuminate\Support\Facades\Context::flush();
    $app['auth']->forgetGuards();
    $app->forgetScopedInstances();
    $app['auth']->guard()->setUser($user->fresh());
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant($server->fresh(), isQuiet: true);
    Filament::bootCurrentPanel();
    $page = Livewire::test(ServerFiles::class)->call($what, ...$with);

    return $page->effects['returns'][0] ?? (fn () => $this->lastState->getResponse()->getStatusCode())->call($page);
};
/** What the server's machine tells of now, which Pelican's own controller puts in Activity with the time of that. */
$tells = function (string $event, User $user, array $properties) use (&$server) {
    $row = ActivityLog::query()->forceCreate(['event' => $event, 'ip' => '203.0.113.9', 'properties' => $properties, 'actor_id' => $user->id, 'actor_type' => $user->getMorphClass()]);
    $row->subjects()->create(['subject_id' => $server->id, 'subject_type' => $server->getMorphClass()]);
};
/** Who it was and when, as it comes to the page. */
$who = fn (?array $news) => implode(' ', array_filter([$news['by'] ?? '-', ($news['you'] ?? false) ? '(you)' : '', $news['how'] ?? '', $news['at'] ?? ''])) ?: 'nobody';

try {
    Carbon::setTestNow('2026-12-23 20:41:10');
    $gus = $person('Gus');
    $mallory = $person('Mallory');
    $pip = $person('Pip');
    $node = $keep(Node::factory()->create(['fqdn' => "wings-$suffix.test", 'scheme' => 'https', 'daemon_listen' => 8080, 'daemon_connect' => 8080, 'maintenance_mode' => false]));
    $named = "Pelican Wings/v1.0.0 (id:$node->daemon_token_id)";
    $main = Allocation::factory()->create(['node_id' => $node->id, 'ip' => '10.0.0.1', 'ip_alias' => '203.0.113.61', 'port' => 25565, 'server_id' => null]);
    $egg = $keep(Egg::factory()->create(['name' => 'Honk', 'tags' => [], 'features' => [], 'startup_commands' => ['Default' => './honk'], 'docker_images' => ['One' => 'one'], 'script_install' => '']));
    $server = $keep(Server::factory()->create(['name' => 'Goose Island', 'owner_id' => $gus->id, 'node_id' => $node->id, 'egg_id' => $egg->id, 'allocation_id' => $main->id, 'status' => null, 'installed_at' => now()->subYear(), 'image' => 'one', 'disk' => 1000]));
    $all = [May::FileRead, May::FileReadContent, May::FileUpdate, May::FileCreate, May::FileDelete];
    $lets = function (User $user, May ...$may) use (&$server) {
        Filament::setTenant(null, isQuiet: true); // what is made is otherwise the server's last looked at

        return Subuser::query()->updateOrCreate(['user_id' => $user->id, 'server_id' => $server->id], ['permissions' => array_map(fn (May $one) => $one->value, $may)]);
    };
    $lets($mallory, ...$all);
    $lets($pip, ...$all);

    $file = '/server.properties';
    $was = "#Minecraft server properties\ndifficulty=easy\nmotd=The pond\nview-distance=10\n";
    $theirs = str_replace('easy', 'hard', $was);
    /** The file as it was an hour ago, opened by gus as a minute begins, whose page has this mark of it then. */
    $opened = function (string $path = '/server.properties') use (&$disk, &$ahead, &$asked, $asks, $gus, $was, $puts, $passes): string {
        Carbon::setTestNow(now()->startOfMinute()->addMinutes(2));
        [$disk, $ahead] = [[], 0];
        $puts($path, $was, now()->getTimestamp() - 3600);
        $puts('/config/honk.yml', "honk: 1\n", now()->getTimestamp() - 3600);
        $mark = $asks($gus, 'read', $path)['mark'];
        $asked = [];
        $passes(5);

        return $mark;
    };
    $time = fn (?Carbon $at = null) => 'at ' . ($at ?? now())->format('H:i');

    /* Whether it is as it was ------------------------------------------------------------------------------------------------- */

    $mark = $opened();
    $results['a file is opened with a mark of how it is'] = (bool) preg_match('/^\d+\.\d+\.' . strlen($was) . '\.' . md5($was) . '$/', $mark) ?: $mark;
    $before = $last();
    $said = $asks($gus, 'meanwhile', $file, $mark);
    $results['as it was, there is a new mark and nothing to say'] = array_keys($said) === ['mark'] && str_ends_with($said['mark'], md5($was)) ?: json_encode($said);
    $results['and looking puts nothing in Activity'] = $last() === $before;
    $results['a mark that is none has no answer'] = [$asks($gus, 'meanwhile', $file, ''), $asks($gus, 'meanwhile', $file, "1.2.3.' or 1")] === [[], []];
    $answers = false;
    $results["and nothing is said where its machine doesn't answer"] = ($said = $asks($gus, 'meanwhile', $file, $mark)) === [] ?: json_encode($said);
    $answers = true;
    $server->node->update(['maintenance_mode' => false]);
    Cache::flush();

    /* Who it was, and when ---------------------------------------------------------------------------------------------------- */

    $mark = $opened();
    $asks($mallory, 'save', $file, $theirs, $asks($mallory, 'read', $file)['mark']);
    $then = now();
    $passes(1);
    $results['a file that was written this second is left alone at first'] = ($said = $asks($gus, 'meanwhile', $file, $mark)) === ['busy' => true] ?: json_encode($said);
    $passes(70);
    $said = $asks($gus, 'meanwhile', $file, $mark);
    $results['then what is in it comes, by the name of who saved it, and when'] = [$said['text'], $who($said)] === [$theirs, 'Mallory ' . $time($then)] ?: json_encode($said);
    $results['with how big it is now and when it was changed, for its row'] = [$said['size'], $said['modified'] ?? ''] === [ServerFiles::bytes(strlen($theirs)), ServerFiles::when($then)] ?: json_encode($said);
    $results['and with a mark of that, with which there is nothing to say again'] = array_keys($asks($gus, 'meanwhile', $file, $said['mark'])) === ['mark'];

    $mark = $opened();
    $asks($gus, 'save', $file, $theirs, $mark);
    $passes(5);
    $results['their own, from another page, is theirs'] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === 'Gus (you) ' . $time(now()->subSeconds(5)) ?: $said;

    $mark = $opened();
    $asks($mallory, 'save', $file, $theirs, '');
    ActivityLog::query()->whereKey($last())->toBase()->update(['api_key_id' => 1]);
    $passes(5);
    $results['and what a program did for somebody says so'] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === 'Mallory key ' . $time(now()->subSeconds(5)) ?: $said;

    $mark = $opened();
    $asks($mallory, 'save', $file, $theirs, '');
    $passes(30);
    $asks($pip, 'save', $file, str_replace('pond', 'lake', $theirs), '');
    $passes(5);
    $results['of two, neither is named'] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === $time(now()->subSeconds(5)) ?: $said;

    $mark = $opened();
    $passes(300);
    $puts($file, $theirs);
    $passes(5);
    $results['nor is anybody where the server wrote it itself'] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === $time(now()->subSeconds(5)) ?: $said;

    $mark = $opened();
    $asks($mallory, 'save', $file, $theirs, '');
    $passes(300);
    $puts($file, str_replace('view-distance=10', 'view-distance=8', $theirs));
    $passes(5);
    $results['nor where it wrote it after somebody had'] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === $time(now()->subSeconds(5)) ?: $said;

    $mark = $opened();
    $asks($mallory, 'save', $file, $theirs, '');
    $passes(8);
    $puts($file, str_replace('view-distance=10', 'view-distance=8', $theirs)); // as it does as it starts, which they pressed next
    $passes(5);
    $results['not even seconds after'] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === $time() ?: $said;

    $mark = $opened();
    $asks($mallory, 'save', $file, $theirs, '');
    $then = now();
    $passes(300);
    $disk[$file]['put'] = now()->getTimestamp(); // as Wings gives each file to its own user as it starts a server
    $passes(5);
    $results['a start of the server since takes nothing from that'] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === 'Mallory ' . $time($then) ?: $said;

    /* Over SFTP, and what came up, which its machine tells of a minute later --------------------------------------------------- */

    $mark = $opened();
    $puts($file, $theirs);
    $then = now();
    $passes(5);
    $results['over SFTP nobody is known at first'] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === $time($then) ?: $said;
    $passes(60);
    $tells('server:sftp.write', $mallory, ['files' => ['/world/level.dat', $file]]);
    $results['and then they are, with the time that it was done, not told'] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === 'Mallory sftp ' . $time($then) ?: $said;

    $mark = $opened();
    $tells('server:sftp.write', $mallory, ['files' => [$file]]);
    $passes(120);
    $puts($file, $theirs);
    $passes(5);
    $results['what was told only now but done before says nothing of who did it since'] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === $time() ?: $said;

    $mark = $opened();
    $puts($file, $theirs);
    $passes(600);
    $tells('server:sftp.write', $mallory, ['files' => [$file]]);
    $results['nor does what was told long after, as by a machine that had no way to'] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === $time(now()->subSeconds(600)) ?: $said;

    $mark = $opened();
    $passes(300);
    $puts($file, $theirs, now()->subDays(3)->getTimestamp());
    $then = now();
    $passes(70);
    $results['a file that kept the time it had elsewhere is as new as it is here'] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === $time($then) ?: $said;
    $tells('server:sftp.create', $mallory, ['files' => [$file]]);
    $results['and whose it is is known by that too'] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === 'Mallory sftp ' . $time($then) ?: $said;

    $mark = $opened('/config/geese.yml');
    $puts('/config/geese.yml', $theirs);
    $tells('server:file.uploaded', $mallory, ['file' => 'geese.yml', 'directory' => 'config']);
    $passes(5);
    $results['one that came up over it is by who sent it'] = ($said = $who($asks($gus, 'meanwhile', '/config/geese.yml', $mark))) === 'Mallory ' . $time(now()->subSeconds(5)) ?: $said;

    $sent = ['directory' => '/', 'files' => ['whitelist.json', 'server.properties']];
    $mark = $opened();
    $puts($file, $theirs);
    $then = now();
    $passes(3);
    $tells('server:files.uploaded', $mallory, $sent);
    $results['and that at once, as the page they sent it from tells'] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === 'Mallory ' . $time($then) ?: $said;
    $passes(40);
    $tells('server:file.uploaded', $mallory, ['file' => 'server.properties', 'directory' => '/']);
    $results['with its machine telling it too, a while after'] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === 'Mallory ' . $time($then) ?: $said;

    $mark = $opened();
    $puts($file, $theirs);
    $then = now();
    $passes(50);
    $tells('server:file.uploaded', $mallory, ['file' => 'server.properties', 'directory' => '/']);
    $passes(600);
    $tells('server:files.uploaded', $mallory, $sent);
    $results['or long before, where much more went up with it'] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === 'Mallory ' . $time($then) ?: $said;

    $opened();
    $puts($file, $theirs);
    $tells('server:files.uploaded', $mallory, $sent);
    $passes(5);
    $mark = $asks($gus, 'read', $file)['mark'];
    $passes(20);
    $asks($pip, 'save', $file, $was, '');
    $passes(5);
    $tells('server:file.uploaded', $mallory, ['file' => 'server.properties', 'directory' => '/']);
    $results['an upload that the page had already, told only now, takes nothing from who saved it since'] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === 'Pip ' . $time(now()->subSeconds(5)) ?: $said;

    foreach ([600 => 'ahead', -600 => 'behind'] as $by => $how) {
        $mark = $opened();
        $ahead = $by;
        $passes(300);
        $puts($file, $theirs);
        $passes(5);
        $results["on a machine whose clock is $how it is the time that it was here"] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === $time() ?: $said;
        $puts($file, $was . "#Honk\n");
        $results["and one written just now is left alone, $how as that is"] = $asks($gus, 'meanwhile', $file, $mark) === ['busy' => true];
    }

    /* Another name -------------------------------------------------------------------------------------------------------------- */

    $mark = $opened();
    $asks($mallory, 'rename', '/', 'server.properties', 'old.properties', false);
    $passes(5);
    $said = $asks($gus, 'meanwhile', $file, $mark);
    $results['given another name, it is followed there'] = [$said['named']['was'], $said['named']['now'], $said['named']['name'], $said['named']['dir'], $who($said['named']), isset($said['text'])] === ['server.properties', 'old.properties', 'old.properties', [], 'Mallory ' . $time(), false] ?: json_encode($said);
    $results['with what its folder has now'] = ($names = array_column($said['entries'], 'name')) === ['config', 'old.properties'] ?: json_encode($names);
    $results['and it is as it was by that name'] = array_keys($asks($gus, 'meanwhile', '/old.properties', $said['mark'])) === ['mark'];

    $mark = $opened();
    $asks($mallory, 'rename', '/', 'server.properties', 'old.properties', false);
    $passes(5);
    $puts($file, "#Minecraft server properties\n");
    $passes(5);
    $results['also where the server has made one anew by the old name'] = ($said = $asks($gus, 'meanwhile', $file, $mark)['named']['now'] ?? null) === 'old.properties' ?: json_encode($said);

    $mark = $opened();
    $asks($mallory, 'rename', '/', 'server.properties', 'old.properties', false);
    // Into another folder, as Pelican's API lets a program do.
    $moves('/old.properties', '/config/older.properties');
    $tells('server:file.rename', $pip, ['directory' => '/', 'files' => [['from' => 'old.properties', 'to' => 'config/older.properties']]]);
    $passes(5);
    $said = $asks($gus, 'meanwhile', $file, $mark)['named'];
    $results['twice, by two, it is where it is now, and by neither'] = [$said['was'], $said['now'], $said['dir'], $who($said)] === ['server.properties', 'config/older.properties', ['config'], $time()] ?: json_encode($said);

    $mark = $opened('/config/geese/honk.properties');
    $asks($mallory, 'rename', '/config', 'geese', 'ducks', true);
    $passes(5);
    $said = $asks($gus, 'meanwhile', '/config/geese/honk.properties', $mark)['named'];
    $results['or its folder was given one'] = [$said['was'], $said['now'], $said['name'], $said['dir'], $who($said)] === ['geese/', 'ducks/', 'honk.properties', ['config', 'ducks'], 'Mallory ' . $time()] ?: json_encode($said);

    $mark = $opened();
    $asks($mallory, 'rename', '/', 'server.properties', 'old.properties', false);
    $asks($mallory, 'save', '/old.properties', $theirs, '');
    $passes(5);
    $said = $asks($gus, 'meanwhile', $file, $mark);
    $results['and saved after, it is both'] = [$said['named']['now'], $said['text'], $who($said)] === ['old.properties', $theirs, 'Mallory ' . $time()] ?: json_encode($said);

    $mark = $opened();
    $moves($file, '/old.properties');
    $passes(5);
    $said = $asks($gus, 'meanwhile', $file, $mark);
    $results['over SFTP it is found by what is in it'] = [$said['named']['was'], $said['named']['now'], $who($said['named'])] === ['server.properties', 'old.properties', $time()] ?: json_encode($said);

    $mark = $opened();
    $puts('/copy.properties', $was, now()->getTimestamp() - 3600);
    $disk['/copy.properties']['put'] = now()->getTimestamp() - 3600;
    unset($disk[$file]);
    $results['but a copy that was there before is not it'] = ($said = $asks($gus, 'meanwhile', $file, $mark)['gone'] ?? null) === true ?: json_encode($said);

    $mark = $opened();
    $asks($mallory, 'save', '/new.properties', $theirs, '');
    $passes(300);
    $asks($mallory, 'remove', '/', 'server.properties');
    $asks($mallory, 'rename', '/', 'new.properties', 'server.properties', false);
    $passes(5);
    $said = $asks($gus, 'meanwhile', $file, $mark);
    $results['another put in its place is what is in it now, from then on'] = [$said['text'], isset($said['named']), $who($said)] === [$theirs, false, 'Mallory ' . $time()] ?: json_encode($said);

    /* Gone, and back ------------------------------------------------------------------------------------------------------------ */

    $mark = $opened();
    $asks($mallory, 'remove', '/', 'server.properties');
    $passes(5);
    $said = $asks($gus, 'meanwhile', $file, $mark);
    $results['deleted, it says so, by who and when, with what its folder has now'] = [$said['gone'], $who($said), array_column($said['entries'], 'name')] === [true, 'Mallory ' . $time(), ['config']] ?: json_encode($said);
    $results['and says it once'] = array_keys($asks($gus, 'meanwhile', $file, $said['mark'])) === ['mark'];
    $puts($file, $theirs);
    $passes(5);
    $said = $asks($gus, 'meanwhile', $file, $said['mark']);
    $results['until it is there again, which its folder has too'] = [$said['text'], $said['back'], array_column($said['entries'], 'name')] === [$theirs, true, ['config', 'server.properties']] ?: json_encode($said);

    $mark = $opened('/config/geese/honk.properties');
    $asks($mallory, 'remove', '/', 'config');
    $passes(5);
    $said = $asks($gus, 'meanwhile', '/config/geese/honk.properties', $mark);
    $results['with the folder it was in'] = [$said['gone'], $who($said), $said['entries']] === [true, 'Mallory ' . $time(), null] ?: json_encode($said);

    $mark = $opened();
    unset($disk[$file]);
    $results['gone with nobody known to have deleted it, it was just now, where it was seen just before'] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === $time() ?: $said;
    $passes(3600);
    $results['or at no time that is known'] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === 'nobody' ?: $said;

    /* What the editor doesn't open --------------------------------------------------------------------------------------------- */

    $mark = $opened();
    $puts($file, mb_convert_encoding($theirs, 'UTF-16LE'));
    $disk[$file]['text'] = "\xFF\xFE" . $disk[$file]['text'];
    $passes(5);
    $results['one in another alphabet of bytes is read as it is meant'] = ($said = $asks($gus, 'meanwhile', $file, $mark)['text'] ?? null) === $theirs ?: json_encode($said);
    $puts($file, "PK\x03\x04\0\0honk");
    $passes(5);
    $results['one that is no text any more is said nothing of'] = ($said = $asks($gus, 'meanwhile', $file, $mark)) === ['held' => 'other'] ?: json_encode($said);
    $said = $asks($gus, 'save', $file, $was . 'honk=1', $mark);
    $results['until it is saved, which it isn\'t the first time'] = [$said['trouble'], $said['mark'], $asked] === ["server.properties isn't saved yet: on the server it is no text any more. Save once more puts yours in its place.", '', []] ?: json_encode($said);
    $results['and is the second'] = isset($asks($gus, 'save', $file, $was . 'honk=1', $said['mark'])['at']) && $disk[$file]['text'] === $was . 'honk=1';
    config(['panel.files.max_edit_size' => 100]);
    $mark = $opened();
    $puts($file, str_repeat("honk=1\n", 100));
    $passes(5);
    $results['so is one that is too big by now'] = [$asks($gus, 'meanwhile', $file, $mark), $asks($gus, 'save', $file, $was . '#', $mark)['trouble'] ?? null] === [['held' => 'big'], "server.properties isn't saved yet: on the server it is bigger than the editor opens. Save once more puts yours in its place."];
    config(['panel.files.max_edit_size' => 1024 * 1024 * 4]);

    /* As it is saved ------------------------------------------------------------------------------------------------------------ */

    /** Whether that is the answer to a file that was saved, and not what has come of it. */
    $saved = fn (?array $said) => isset($said['size'], $said['at'], $said['mark']) && !array_intersect_key($said, ['text' => 0, 'gone' => 0, 'named' => 0, 'trouble' => 0]);
    $mine = $was . "white-list=true\n";
    $mark = $opened();
    $said = $asks($gus, 'save', $file, $mine, $mark);
    $results['a file that is as it was is saved, and has a mark of that'] = [$disk[$file]['text'], str_ends_with($said['mark'], md5($mine)), $said['at']] === [$mine, true, now()->format('H:i')] ?: json_encode($said);
    $passes(1);
    $results['and again right after, with no wait'] = $saved($asks($gus, 'save', $file, $mine . '#', $said['mark'])) && $asked === ["write $file", "write $file"] ?: json_encode($asked);

    $mark = $opened();
    $asks($mallory, 'save', $file, $theirs, '');
    $asked = [];
    $before = $last();
    $said = $asks($gus, 'save', $file, $mine, $mark);
    $results['one that somebody else has saved since is not saved over, but is the answer'] = [$said['text'], $said['by'], isset($said['at'], $said['mark']), $asked, $last()] === [$theirs, 'Mallory', true, [], $before] ?: json_encode($said);
    $results['and with both in it, and the mark of theirs, it is'] = $saved($asks($gus, 'save', $file, $both = str_replace('easy', 'hard', $mine), $said['mark'])) && $disk[$file]['text'] === $both;

    $mark = $opened();
    $asks($gus, 'save', $file, $mine, $mark);
    $passes(5);
    $results['one that is just what is to be saved is saved, as where the answer was lost'] = $saved($said = $asks($gus, 'save', $file, $mine, $mark)) ?: json_encode($said);

    $mark = $opened();
    $asks($mallory, 'remove', '/', 'server.properties');
    $asked = [];
    $said = $asks($gus, 'save', $file, $mine, $mark);
    $results['one that was deleted is not put back before that is said'] = [$said['gone'] ?? null, $asked] === [true, []] ?: json_encode($said);
    $results['and then is'] = $saved($asks($gus, 'save', $file, $mine, $said['mark'])) && $disk[$file]['text'] === $mine;

    $mark = $opened();
    $asks($mallory, 'rename', '/', 'server.properties', 'old.properties', false);
    $asked = [];
    $said = $asks($gus, 'save', $file, $mine, $mark);
    $results['one that was given another name is not made anew by the old one'] = [$said['named']['name'] ?? null, $asked] === ['old.properties', []] ?: json_encode($said);
    $results['but saved by the new one'] = $saved($asks($gus, 'save', '/old.properties', $mine, $said['mark'])) && !isset($disk[$file]) && $disk['/old.properties']['text'] === $mine;

    $mark = $opened();
    $disk[$file] = ['text' => 'honk', 'written' => now()->getTimestamp() + 60, 'put' => now()->getTimestamp()];
    $from = now();
    $said = $asks($gus, 'save', $file, $mine, $mark);
    $results['one that something writes to all the time is given three seconds'] = [$said, $from->diffInSeconds(now()), $asked] === [['trouble' => "server.properties wasn't saved: something is writing to it right now. Try again in a moment."], 3.0, []] ?: json_encode([$said, $from->diffInSeconds(now()), $asked]);

    $mark = $opened();
    $lock = Cache::lock("livery.file.$server->id." . md5($file), 60);
    $lock->get();
    $said = $asks($gus, 'save', $file, $mine, $mark);
    $results['two that are saved at once wait for each other, and not forever'] = [$said, $asked] === [['trouble' => "server.properties wasn't saved: something is writing to it right now. Try again in a moment."], []] ?: json_encode($said);
    $lock->release();
    $results['and the next is saved'] = $saved($asks($gus, 'save', $file, $mine, $mark));

    $mark = $opened();
    $asks($mallory, 'save', $file, $theirs, '');
    $results['a page from before this, which sends no mark, saves as it did'] = $saved($asks($gus, 'save', $file, $mine)) && $disk[$file]['text'] === $mine;

    /* Who is told what ---------------------------------------------------------------------------------------------------------- */

    $mark = $opened();
    $lets($pip, May::FileRead, May::FileUpdate);
    $asks($mallory, 'save', $file, $theirs, '');
    $said = $asks($pip, 'save', $file, $mine, $mark);
    $results["staff who may write a file and not read it are told nothing of it"] = $saved($said) && $disk[$file]['text'] === $mine ?: json_encode($said);
    $results['nor may they ask'] = ($said = $asks($pip, 'meanwhile', $file, $mark)) === 403 ?: json_encode($said);
    $lets($pip, ...$all);

    $mark = $opened();
    $admin = $person('Root');
    $admin->syncRoles(App\Models\Role::getRootAdmin());
    $asks($admin, 'save', $file, $theirs, '');
    $passes(5);
    config(['activity.hide_admin_activity' => true]);
    $results['where what admins do is kept out of Activity, they are not named here'] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === $time() ?: $said;
    config(['activity.hide_admin_activity' => false]);
    $results['and else they are'] = ($said = $who($asks($gus, 'meanwhile', $file, $mark))) === 'Root ' . $time() ?: $said;
} finally {
    Carbon::setTestNow();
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
        if ($model instanceof User) {
            $model->syncRoles([]);
        }
        $model->delete();
    }
}
/* What the page makes of it (resources/js/news.js) ------------------------------------------------------------------------ */

$script = 'file://' . (DIRECTORY_SEPARATOR === '\\' ? '/' : '') . str_replace('\\', '/', realpath(__DIR__ . '/../plugins/livery/resources/js/news.js'));
$node = proc_open(['node', '--input-type=module', '-'], [['pipe', 'r'], ['pipe', 'w'], STDERR], $pipes);
fwrite($pipes[0], 'import { bothRows, joined, marksOf, merge, newsWords, onlyRemarks, placer, typedOn, useOther, useWords } from ' . json_encode($script, JSON_UNESCAPED_SLASHES) . ';' . <<<'JS'

const results = {};
const holds = (name, wrong) => (results[name] = wrong ? JSON.stringify(wrong) : true);

/* Thousands of texts, each changed by two */

let seed = 20261223;
const any = (below) => (seed = (seed * 48271) % 2147483647) % below;
const lines = ['a=1', 'b=2', 'c=3', 'd=4', '', '# honk', '  - quack'];
const some = (count) => Array.from({ length: count }, () => (any(3) ? lines[any(lines.length)] : 'line ' + any(1000)));
const change = (text) => {
    const now = text.split('\n');
    for (let times = any(4); times >= 0; times -= 1) now.splice(any(now.length + 1), any(3), ...some(any(3)));
    return now.join('\n');
};
/** All that is in a text, in whatever order, but for lines with nothing on them. */
const sorted = (text) => text.split('\n').filter(Boolean).sort().join('\n');
const wrong = {};
for (let at = 0; at < 4000; at += 1) {
    const was = some(1 + any(14)).join('\n');
    const [mine, theirs] = [change(was), change(was)];
    const is = (name, ok) => ok || (wrong[name] ??= { was, mine, theirs });
    const both = merge(was, mine, theirs);
    const text = both.text.split('\n');
    const other = new Set(theirs.split('\n'));
    const nothing = (one) => !one.marked.length && !one.less && !one.both.length;
    is('mine', merge(was, mine, was).text === mine && nothing(merge(was, mine, was)));
    is('theirs', merge(was, was, theirs).text === theirs && !merge(was, was, theirs).both.length);
    is('same', merge(was, theirs, theirs).text === theirs && nothing(merge(was, theirs, theirs)));
    is('order', both.both.length > 0 || sorted(both.text) === sorted(merge(was, theirs, mine).text));
    is('marked', both.marked.every(({ line, count }) => text.slice(line - 1, line - 1 + count).every((one) => other.has(one))));
    is('both', both.both.every(({ line, count, theirs: has }) => has.every((one) => other.has(one)) && text.slice(line - 1, line - 1 + count).length === count));

    const own = mine.split('\n');
    const further = own.flatMap((one) => [...some(any(3)), one]);
    const place = placer(mine, further.join('\n'));
    is('place', own.every((one, line) => further[place(line)] === one));

    const news = { by: 'Mallory', you: false, how: '', at: '', ...both };
    const from = any(text.length);
    const typed = [...text.slice(0, from), ...some(any(3)), ...text.slice(from + any(3))].join('\n');
    const on = typedOn(news, both.text, typed);
    is('typed', !on || on.marked.every(({ line, count }) => typed.split('\n').slice(line - 1, line - 1 + count).every((one) => other.has(one))));
    const used = useOther(news, both.text);
    is('used', used.news.both.length === 0 && both.both.every(({ theirs: has }) => used.text.split('\n').join('\n').includes(has.join('\n'))));

    const next = change(theirs);
    const more = merge(theirs, both.text, next);
    const after = joined(news, { by: 'Mallory', you: false, how: '', at: '', ...more }, { was: theirs, before: both.text, after: more.text, theirs: next });
    const ever = new Set([...other, ...next.split('\n')]);
    is('again', !after || after.marked.every(({ line, count }) => more.text.split('\n').slice(line - 1, line - 1 + count).every((one) => ever.has(one))));
}
holds('4,000 files that nobody else has changed stay as they were typed', wrong.mine);
holds('and that only somebody else has changed are as they left them', wrong.theirs);
holds('and that both changed alike have nothing to say', wrong.same);
holds('and that each changed elsewhere have all of both, whoever is asked', wrong.order);
holds('what is marked is theirs', wrong.marked);
holds('and what both changed is said with theirs', wrong.both);
holds('as lines come in, each that was there is found again where it went', wrong.place);
holds('typed on, what is marked is theirs still', wrong.typed);
holds("with one press theirs is in the text, and nothing is asked any more", wrong.used);
holds('and as more comes in too', wrong.again);

const long = Array.from({ length: 20000 }, (_, at) => 'line ' + at + ' = ' + ((at * 7919) % 1000));
const [here, there] = [long.with(10, 'mine'), long.with(19000, 'theirs')].map((one) => one.join('\n'));
const began = performance.now();
const big = merge(long.join('\n'), here, there);
const took = Math.round(performance.now() - began);
holds('20,000 lines take no time to speak of', big.text === long.with(10, 'mine').with(19000, 'theirs').join('\n') && took < 1000 ? null : { took });
const fewer = merge('a\nb\nc\nd\ne', 'a\nb\nc\nd\nf', 'a\nd\ne');
holds('how many lines are gone is known, and nothing is marked for them', fewer.less === 2 && !fewer.marked.length && fewer.text === 'a\nd\nf' ? null : fewer);
holds('a date in a remark is only a remark, and a setting is not', onlyRemarks('#Wed\na=1\n\n', '#Thu\n\na=1') && onlyRemarks('// a\n{}', '{}') && !onlyRemarks('a=1', 'a=2') ? null : {});

/* Each thing it says */

const news = (more) => ({ by: 'Mallory', you: false, how: '', at: 'at 20:41', marked: [], less: 0, both: [], ...more });
const line = (number, count = 1) => ({ line: number, count });
const says = (name, about, { typed = false, saves = true } = {}, is) => {
    const { says: first, means } = newsWords(about, { typed, saves });
    const said = [first, means].join(' ').trim().replaceAll('\u00a0', ' ');
    results['it says: ' + name] = said === is ? true : said;
};
const own = { by: 'Gus', you: true };
const clash = { both: [{ ...line(19), theirs: ['motd=The pond'] }] };
says('a line', news({ marked: [line(27)] }), {}, 'Mallory changed line 27 at 20:41. It is marked.');
says('two, and what was typed', news({ marked: [line(25), line(27)] }), { typed: true }, 'Mallory changed lines 25 and 27 at 20:41. They are marked, and Save keeps what you typed too.');
says('some in a row', news({ marked: [line(12, 4), line(20)] }), {}, 'Mallory changed lines 12 to 15 and 20 at 20:41. They are marked.');
says('many', news({ marked: [line(1), line(3), line(5), line(7, 3)] }), {}, 'Mallory changed 6 lines at 20:41. They are marked.');
says('by nobody known', news({ by: '', marked: [line(27)] }), {}, 'Line 27 changed on the server at 20:41. It is marked.');
says('at no time known', news({ at: '', marked: [line(27)] }), {}, 'Mallory changed line 27. It is marked.');
says('some of it deleted', news({ marked: [line(3)], less: 2 }), {}, 'Mallory changed line 3 and deleted 2 more at 20:41. Line 3 is marked.');
says('only deleted', news({ less: 1 }), { typed: true }, 'Mallory deleted 1 line from it at 20:41. Save keeps what you typed too.');
says('only deleted, by nobody known', news({ by: '', less: 2 }), {}, '2 lines were deleted from it on the server at 20:41.');
says('saved with it', news({ marked: [line(27)], asSaved: 'both' }), {}, 'Mallory changed line 27 at 20:41. It is marked, and saved with yours.');
says('the same line', news(clash), { typed: true }, 'Mallory changed line 19 at 20:41. You changed it too, and Save keeps yours.');
says('found as it is saved', news({ ...clash, asSaved: 'not yet' }), { typed: true }, "It isn't saved yet. Mallory changed line 19 at 20:41. You changed it too, and Save once more keeps yours.");
says('the same and another', news({ ...clash, marked: [line(27)] }), { typed: true }, 'Mallory changed lines 19 and 27 at 20:41. You changed line 19 too, and Save keeps yours. Line 27 is marked.');
says('their own', news({ ...own, marked: [line(27)] }), {}, 'You changed line 27 at 20:41, on another page. It is marked.');
says('their own over SFTP', news({ ...own, how: 'sftp', ...clash }), { typed: true }, 'You changed line 19 at 20:41, over SFTP. You changed it here too, and Save keeps what is here.');
says('by a program of theirs', news({ ...own, how: 'key', marked: [line(27)] }), {}, 'You changed line 27 at 20:41, with an API key. It is marked.');
says('what they sent up over it', news({ by: '', how: 'upload', marked: [line(27)] }), {}, 'The upload changed line 27 at 20:41. It is marked.');
says('deleted', news({ gone: true }), {}, 'Mallory deleted it at 20:41. Save puts it back, as it is here.');
says('deleted, to somebody who only reads it', news({ gone: true }), { saves: false }, 'Mallory deleted it at 20:41.');
says('deleted, found as it is saved', news({ gone: true, by: '', at: '', asSaved: 'not yet' }), { typed: true }, "It isn't saved yet. It was deleted on the server. Save once more puts it back, as it is here.");
says('another name', news({ named: { was: 'commands.yml', now: 'commands-old.yml', by: 'Mallory', you: false, how: '', at: 'at 20:41' } }), { typed: true }, 'Mallory renamed commands.yml to commands-old.yml at 20:41. What you typed is still here.');
says('another name and another line', news({ marked: [line(3)], named: { was: 'old/', now: 'new/', by: '', you: false, how: '', at: '' } }), {}, 'old/ was renamed to new/ on the server. Mallory changed line 3 at 20:41. It is marked.');

const text = ['a=1', 'motd=Honk', 'b=2'];
const asked = news({ both: [{ ...line(2), theirs: ['motd=The pond'] }] });
const taken = useOther(asked, text.join('\n'));
holds('both of a line stand under it, and one press takes the other', JSON.stringify(bothRows(asked, text).map(({ name, text: has }) => [name, has])) === '[["Mallory\'s","motd=The pond"],["Yours","motd=Honk"]]' && useWords(asked) === "Use Mallory's" && taken.text === 'a=1\nmotd=The pond\nb=2' ? null : [bothRows(asked, text), taken]);
says('taken', taken.news, {}, 'Line 2 is now as Mallory has it, and marked.');
holds('and the way to it is there', JSON.stringify(marksOf(taken.news)) === '[2]' ? null : marksOf(taken.news));
holds('two who changed it are nobody', joined(news({ marked: [line(1)] }), { ...news({ by: 'Pip', marked: [line(3)] }) }, { was: 'x\nb\nc', before: 'x\nb\nc', after: 'x\nb\ny', theirs: 'x\nb\ny' }).by === '' ? null : {});
process.stdout.write(JSON.stringify(results));
JS);
fclose($pipes[0]);
$said = stream_get_contents($pipes[1]);
proc_close($node);
$results += json_decode($said, true) ?? ["the page's own script runs" => $said ?: 'nothing came of it'];

foreach ($results as $name => $ok) {
    echo $ok === true ? 'ok   ' : 'FAIL ', $name, $ok === true || $ok === false ? '' : ": $ok", "\n";
}
exit(in_array(false, array_map(fn ($ok) => $ok === true, $results), true) ? 1 : 0);
