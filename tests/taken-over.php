<?php
// Runs a server that changes owner in the local panel, asked for as billing asks for it, by Pelican's own application API:
// its new owner is on its staff no longer, the rest of its staff stay, whoever had it can open it no more, their invites are
// over, and Activity says who took it over from whom (TakenOver, Invite). And the way there: the line on Staff that leads to
// the Client Portal, for the owner alone, and every other link to the portal, at the address it is set to (Portal). From
// .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/taken-over.php
// It leaves no user, key, egg, node, server or invite behind.
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Enums\SubuserPermission as May;
use App\Facades\Activity;
use App\Jobs\RevokeSftpAccessJob;
use App\Models\ActivityLog;
use App\Models\Allocation;
use App\Models\ApiKey;
use App\Models\Egg;
use App\Models\Node;
use App\Models\Role;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use App\Services\Api\KeyCreationService;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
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
use Livewire\Livewire;
use QuackHost\Livery\Invite;
use QuackHost\Livery\Pages\ServerSettings;
use QuackHost\Livery\Pages\ServerStaff;
use QuackHost\Livery\Portal;

config(['cache.default' => 'array', 'app.debug' => false, 'session.driver' => 'array', 'livery.portal_url' => 'https://portal.example.com/', 'livery.portal_hands_over' => true]);
Cache::setDefaultDriver('array');
$hot = tempnam(sys_get_temp_dir(), 'taken-over-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Vite::useHotFile($hot);
register_shutdown_function(fn () => @unlink($hot));
Http::fake(fn () => Http::response(['state' => 'offline', 'utilization' => ['uptime' => 0]]));
Notification::fake();
Bus::fake([RevokeSftpAccessJob::class]);
$logged = [];
Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
    if (in_array($event->level, ['error', 'critical', 'alert', 'emergency'], true)) {
        $logged[] = $event->message;
    }
});

/* Who asks, and how ---------------------------------------------------------------------------------------------------- */

// What the panel puts on every page: each boot of it puts it there once more.
$parts = FilamentView::getFacadeRoot();
$first = (fn () => $this->renderHooks)->call($parts);
$fresh = function (?User $user) use ($app, $parts, $first) {
    Context::flush();
    $app['auth']->forgetGuards();
    $app['auth']->shouldUse('web'); // billing's call is let in by a key, which is then how the next one would be
    $app['session']->forgetDrivers();
    $app->forgetInstance('session.store');
    $app->forgetInstance('redirect'); // it has the session it was made with
    $app->forgetScopedInstances();
    Facade::clearResolvedInstance('filament');
    (fn () => $this->renderHooks = $first)->call($parts);
    if ($user) {
        $app['auth']->guard()->setUser($user->fresh());
    }
};
$send = function (?User $user, Request $request) use ($app, $kernel, $fresh) {
    $fresh($user);
    $app->instance('request', $request);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return $response;
};
$get = fn (?User $user, string $path) => $send($user, Request::create($path, 'GET', server: ['HTTP_ACCEPT' => 'text/html']));
// A page of a server's, as someone sees it.
$page = function (string $class, User $user, Server $server) use ($app, $fresh) {
    $fresh($user);
    $app->instance('request', Request::create('/'));
    $app['request']->setLaravelSession($app['session']->driver());
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant($server->fresh(), isQuiet: true);

    return Livewire::test($class)->html();
};
// What a page says, as it is read: a space is a space, whether or not a line may end there.
$says = fn (string $html) => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) preg_replace('~<(script|style)\b.*?</\1>~s', '', str_replace(["\u{00A0}", '&nbsp;'], ' ', $html))), ENT_QUOTES)));

$suffix = Str::lower(Str::random(6));
$results = $made = [];
$keep = function ($model) use (&$made) {
    $made[] = $model;

    return $model;
};
$person = function (string $name) use ($keep, $suffix) {
    $user = $keep(User::factory()->create(['username' => "$name$suffix", 'email' => "$name-$suffix@example.com", 'timezone' => 'Europe/Oslo']));
    DB::table('livery_names')->insert(['user_id' => $user->id, 'name' => ucfirst($name)]);

    return $user;
};

try {
    [$gus, $mallory, $pip, $wren, $robin] = array_map($person, ['gus', 'mallory', 'pip', 'wren', 'robin']);
    $robin->syncRoles(Role::getRootAdmin());
    $node = $keep(Node::factory()->create(['fqdn' => "taken-$suffix.test", 'daemon_listen' => 8080, 'maintenance_mode' => false]));
    $egg = $keep(Egg::factory()->create(['name' => "Pond $suffix", 'tags' => [], 'features' => [], 'startup_commands' => ['Default' => 'run'], 'docker_images' => ['One' => 'one'], 'script_install' => '']));
    $port = 26700;
    $serverOf = function (User $who, string $name, ?string $order) use ($egg, $node, $keep, &$port) {
        $main = Allocation::factory()->create(['node_id' => $node->id, 'ip' => '10.0.0.1', 'port' => ++$port, 'server_id' => null]);
        $server = $keep(Server::factory()->create(['name' => $name, 'description' => 'For friends', 'external_id' => $order, 'owner_id' => $who->id, 'node_id' => $node->id, 'egg_id' => $egg->id, 'allocation_id' => $main->id, 'status' => null, 'installed_at' => now(), 'startup' => 'run', 'image' => 'one']));
        $main->update(['server_id' => $server->id]);

        return $server;
    };
    $pond = $serverOf($gus, 'Reed Bed', "7$suffix");
    $gift = $serverOf($gus, 'Gift Pond', null);
    $may = fn (May ...$may) => array_map(fn (May $one) => $one->value, $may);
    $all = $may(...May::cases());
    Subuser::create(['user_id' => $mallory->id, 'server_id' => $pond->id, 'permissions' => $may(May::WebsocketConnect, May::ControlStart)]);
    $pips = Subuser::create(['user_id' => $pip->id, 'server_id' => $pond->id, 'permissions' => $all])->fresh();
    $inviteOf = fn (User $from, string $to) => Invite::query()->create(['server_id' => $pond->id, 'sender_id' => $from->id, 'email' => $to, 'permissions' => $may(May::ControlStart), 'token' => hash('sha256', "$to$suffix"), 'sent_at' => now()->subDay()]);
    $byGus = $inviteOf($gus, "dell-$suffix@example.com");
    $byPip = $inviteOf($pip, "teal-$suffix@example.com");
    $toMallory = $inviteOf($pip, $mallory->email);
    $waiting = fn () => Invite::waiting($pond->fresh())->pluck('email')->all();

    // The lines of Activity about a server, newest first: who did what.
    $acts = fn (Server $server) => ActivityLog::query()->whereHas('subjects', fn ($query) => $query->where('subject_id', $server->id)->where('subject_type', $server->getMorphClass()))
        ->whereNot('event', 'like', 'audit:%')->orderByDesc('id')->get()->map(fn (ActivityLog $act) => ucfirst(Str::before((string) $act->actor?->username, $suffix)) . ' ' . lcfirst(strip_tags($act->getLabel())))->all();

    /* The way there ----------------------------------------------------------------------------------------------------- */

    $line = 'You can hand the server over to anyone on its staff, in the Client Portal: it runs on as it is, and they pay for it from its next renewal.';
    $html = $page(ServerStaff::class, $gus, $pond);
    $results['Staff says to its owner that they can hand it over'] = str_contains($says($html), $line);
    $results['and leads to its own page for it in the Client Portal'] = str_contains($html, "href=\"https://portal.example.com/services/7$suffix/hand-over\"");
    $results['but not to its staff, whatever they may do'] = !str_contains($says($page(ServerStaff::class, $pip, $pond)), 'hand the server over');
    $results['nor to one of us'] = !str_contains($says($page(ServerStaff::class, $robin, $pond)), 'hand the server over');
    $results['nor of a server made by hand'] = !str_contains($says($page(ServerStaff::class, $gus, $gift)), 'hand the server over');
    config(['livery.portal_hands_over' => false]);
    $results['nor where the portal can\'t'] = !str_contains($says($page(ServerStaff::class, $gus, $pond)), 'hand the server over');
    config(['livery.portal_hands_over' => true]);

    preg_match('~<a href="([^"]*)" class="lv-btn lv-btn-second lv-btn-leaves">Change size~', $page(ServerSettings::class, $gus, $pond), $size);
    $results['Change size leads to its size there'] = ($size[1] ?? null) === "https://portal.example.com/services/7$suffix/upgrade" ?: ($size[1] ?? 'no link');
    $results['at a size that would do, where it is for something'] = Portal::size($pond, 8) === "https://portal.example.com/services/7$suffix/upgrade?size=8" && Portal::size($gift, 8) === 'https://portal.example.com';
    $list = $get($gus, '/?list=yours')->getContent();
    preg_match_all('~https:\\\\?/\\\\?/portal\.example\.com[^"\'\s<]*~', $list, $found);
    $results['the list, the account menu and the C key lead to its front'] = array_map(stripslashes(...), $found[0]) === array_fill(0, 3, 'https://portal.example.com') ?: $found[0];
    $results['and so does the log-in menu'] = str_contains($get(null, '/login')->getContent(), '<a href="https://portal.example.com">');
    $results['and no page has another address of it'] = !str_contains($list . $get(null, '/login')->getContent() . $page(ServerSettings::class, $gus, $pond), 'client.quack.host');

    /* Taken over, as billing asks for it --------------------------------------------------------------------------------- */

    $key = $keep(app(KeyCreationService::class)->setKeyType(ApiKey::TYPE_APPLICATION)->handle(['memo' => "taken over $suffix", 'user_id' => $robin->id, 'allowed_ips' => [], 'permissions' => [Server::RESOURCE_NAME => 3]]));
    $details = function (Server $server, User $user, array $but = []) use ($send, $key) {
        $body = $but + ['external_id' => $server->external_id, 'name' => $server->name, 'user' => $user->id, 'description' => $server->description];

        return $send(null, Request::create("/api/application/servers/$server->id/details", 'PATCH', server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => "Bearer $key->identifier$key->token"], content: json_encode($body)))->getStatusCode();
    };
    $results['three invites wait before'] = count($waiting()) === 3 ?: $waiting();
    $results['a new name alone changes nothing of whose it is'] = $details($pond, $gus, ['name' => 'Reed Bend']) === 200 && $pond->refresh()->name === 'Reed Bend' && $acts($pond) === [] && count($waiting()) === 3;

    $results['billing makes it Mallory\'s'] = $details($pond, $mallory) === 200 && $pond->refresh()->owner_id === $mallory->id;
    $results['with its order, name and description as they were'] = [$pond->external_id, $pond->name, $pond->description] === ["7$suffix", 'Reed Bend', 'For friends'];
    $results['Activity says who took it over from whom, and no more'] = $acts($pond) === ['Mallory took over the server from Gus'] ?: $acts($pond);
    $results['Mallory is on its staff no longer, and Gus isn\'t put on it'] = Subuser::query()->where('server_id', $pond->id)->pluck('user_id')->all() === [$pip->id];
    $results['the rest of its staff stay as they are'] = $pips->fresh()->getAttributes() === $pips->getAttributes();
    $sent = collect(Notification::sentNotifications())->flatten(1)->flatMap(fn (array $kinds) => array_keys($kinds))->all();
    $results['nobody is written to of it, as if they were removed'] = $sent === [] ?: $sent;
    $results['Pelican ends the console and SFTP of whoever had it'] = Bus::dispatched(RevokeSftpAccessJob::class)->map(fn (RevokeSftpAccessJob $job) => [$job->user, $job->target->id])->all() === [[$gus->uuid, $pond->id]];
    $results['an invite by staff who may invite still waits on'] = $waiting() === [$byPip->email] ?: $waiting();
    $results['one by whoever had it is over'] = !$byGus->fresh()->load('server', 'sender')->good();
    $results['one that waited for whoever has it now leads to the server'] = $toMallory->fresh()->ended_at !== null && $toMallory->fresh()->load('server')->taken();

    $html = $says($page(ServerStaff::class, $mallory, $pond));
    $results['on Staff its new owner stands first, then the rest'] = preg_match('/ 2 people, 1 invited .*? M Mallory ?mallory-\w+@example\.com ?Everything Owner .*? P Pip ?pip-\w+@example\.com/', $html) === 1 && !str_contains($html, 'gus-') ?: Str::limit($html, 400);
    $results['with the line under Activity'] = str_contains($html, 'M Mallory took over the server from Gus Today, ') ?: Str::after($html, 'Activity');
    $results['and the way to hand it over is theirs now'] = str_contains($html, $line);
    $short = $pond->uuid_short;
    $results['whoever had it can open none of it'] = array_map(fn (string $screen) => $get($gus, "/server/$short$screen")->getStatusCode(), ['/console', '/files', '/settings', '/staff']) === [404, 404, 404, 404];
    $results['nor see it in their list'] = !str_contains($get($gus, '/?list=yours')->getContent(), 'Reed Bend');
    $results['and whoever has it now has both'] = $get($mallory, "/server/$short/staff")->getStatusCode() === 200 && str_contains($get($mallory, '/?list=yours')->getContent(), 'Reed Bend');
    $results['asked for once more, nothing more is said'] = $details($pond, $mallory) === 200 && count($acts($pond)) === 1;

    /* By one of us, by hand ---------------------------------------------------------------------------------------------- */

    // Around another line that is under way, as Pelican's facade keeps one at a time.
    Activity::event('server:settings.rename')->subject($pond)->property(['old' => 'Reed Bend', 'new' => 'Reed Bed'])->actor($robin)->transaction(fn () => $pond->update(['name' => 'Reed Bed', 'owner_id' => $wren->id]));
    $results['someone who wasn\'t on its staff can have it too'] = $pond->fresh()->owner_id === $wren->id && Subuser::query()->where('server_id', $pond->id)->count() === 1;
    $results['and another line under way around it is written as well'] = count($acts($pond)) === 3 && in_array('Wren took over the server from Mallory', $acts($pond), true) && array_filter($acts($pond), fn (string $act) => str_starts_with($act, 'Robin ')) !== [] ?: $acts($pond);
    $results['given back, it says that'] = $details($pond->fresh(), $gus) === 200 && $acts($pond)[0] === 'Gus took over the server from Wren' ?: $acts($pond);
    $results['and nothing was logged as an error'] = $logged === [] ?: $logged;
} catch (Throwable $fault) {
    $results['and all of it ran'] = $fault::class . ' at line ' . $fault->getLine() . ': ' . $fault->getMessage();
} finally {
    $fresh(null);
    foreach ($made as $model) {
        if ($model instanceof Server) {
            Invite::query()->where('server_id', $model->id)->delete();
            Subuser::query()->where('server_id', $model->id)->delete();
        }
    }
    $people = array_map(fn (User $one) => $one->id, array_filter($made, fn ($one) => $one instanceof User));
    ActivityLog::query()->whereIn('actor_id', $people)->delete();
    DB::table('livery_names')->whereIn('user_id', $people)->delete();
    foreach ([Server::class, ApiKey::class, Egg::class, Node::class, User::class] as $kind) {
        foreach ($made as $model) {
            if ($model instanceof $kind) {
                $model instanceof Node ? Allocation::withoutGlobalScopes()->where('node_id', $model->id)->delete() : null;
                $model->delete();
            }
        }
    }
}
foreach ($results as $name => $ok) {
    echo ($ok === true ? 'ok    ' : 'FAIL  ') . $name . (is_bool($ok) ? '' : ': ' . json_encode($ok, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . PHP_EOL;
}
echo count(array_filter($results, fn (mixed $ok) => $ok === true)) . ' of ' . count($results) . PHP_EOL;
exit(array_filter($results, fn (mixed $ok) => $ok !== true) === [] ? 0 : 1);
