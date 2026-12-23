<?php
// Runs API keys in the local panel, from the page one is made on to the requests a program sends with it (Keys, KeyAddress,
// KeyAccount, Pages/ApiKeys): made once however often it is pressed for, with an email to its maker; let in only from where it
// is bound to, by IPv6 as well, and what its maker answers where it was turned away; that it reaches their servers and not
// their account, and what it does there is said to be done with one; and what is said of keys that went all at once, with the
// account. And that the panel's own page for the
// account leads on to them where that is the account provider's (Pages/Profile). From .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/api-keys.php
// It leaves no user or key behind.
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Extensions\OAuth\OAuthService;
use App\Extensions\OAuth\Schemas\OAuthSchema;
use App\Models\ActivityLog;
use App\Models\Allocation;
use App\Models\ApiKey;
use App\Models\Egg;
use App\Models\Node;
use App\Models\Role;
use App\Models\Server;
use App\Models\User;
use Dedoc\Scramble\Scramble;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Livewire\Livewire;
use QuackHost\Livery\Email;
use QuackHost\Livery\Keys;
use QuackHost\Livery\Pages\ApiKeys;
use QuackHost\Livery\Pages\ServerStaff;

$sessions = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'keys-sessions-' . bin2hex(random_bytes(4));
mkdir($sessions);
config(['cache.default' => 'array', 'app.debug' => false, 'session.driver' => 'file', 'session.files' => $sessions, 'livery.account_url' => null, 'livery.company' => null]);
Cache::setDefaultDriver('array');
$hot = tempnam(sys_get_temp_dir(), 'keys-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Vite::useHotFile($hot);
register_shutdown_function(function () use ($hot, $sessions) {
    @unlink($hot);
    array_map('unlink', glob("$sessions/*") ?: []);
    @rmdir($sessions);
});
Bus::fake([Email::class]);
Http::fake();
$logged = [];
Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
    if (in_array($event->level, ['error', 'critical', 'alert', 'emergency'], true)) {
        $logged[] = $event->message;
    }
});

$home = rtrim((string) config('app.url'), '/');
$there = "$home/api-keys";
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
// A program's request with a key, from an address; and a browser's, by somebody logged in.
$api = fn (string $key, string $path = '', string $method = 'GET', string $from = '198.51.100.24', array $with = []) => $ask(Request::create("$home/api/client$path", $method, $with, [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => "Bearer $key", 'REMOTE_ADDR' => $from]));
$browse = fn (User $who, string $path, string $method = 'GET', array $with = []) => $ask(Request::create("$home$path", $method, $with, [], [], ['HTTP_ACCEPT' => str_starts_with($path, '/api') ? 'application/json' : 'text/html', 'HTTP_REFERER' => $home, 'HTTP_SEC_FETCH_SITE' => 'same-origin']), $who);
$why = fn ($response) => json_decode((string) $response->getContent(), true)['errors'][0]['detail'] ?? null;
$to = fn ($response) => $response->getStatusCode() === 302 ? str_replace($home, '', (string) $response->headers->get('Location')) : $response->getStatusCode();
// The page, as somebody has it who is at 127.0.0.1.
$page = function (User $who) use ($app, $forget) {
    $forget();
    $app->instance('request', Request::create('/'));
    $app['request']->setLaravelSession($app['session']->driver());
    $app['auth']->guard()->setUser($who->fresh());
    Filament::setCurrentPanel(Filament::getPanel('app'));

    return Livewire::test(ApiKeys::class);
};
$make = fn ($page, string $name, string $from = '') => $page->set(['name' => $name, 'from' => $from])->call('makeKey');
$sent = fn ($page, string $event) => collect($page->effects['dispatches'] ?? [])->firstWhere('name', $event)['params'] ?? null;
// What a page says, as it is read, each time as T.
$says = fn ($page) => preg_replace('/\b\d\d:\d\d\b/', 'T', trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) preg_replace('~<(script|style)\b.*?</\1>~s', '', str_replace(["\u{00A0}", '&nbsp;'], ' ', is_string($page) ? $page : $page->html()))), ENT_QUOTES))));
$keys = fn (User $who) => $who->apiKeys()->orderBy('id')->pluck('memo')->all();
$mails = fn () => Bus::dispatched(Email::class)->count();
$blocked = fn (User $who) => ActivityLog::query()->where('event', 'auth:ip-blocked')->where('actor_id', $who->id)->count();

$suffix = Str::lower(Str::random(6));
$people = [];
$person = function (string $name) use (&$people, $suffix) {
    return $people[] = User::factory()->create(['username' => "$name$suffix", 'email' => "$name-$suffix@example.com", 'timezone' => 'Europe/Oslo']);
};
$results = [];
$monday = Carbon::parse('2026-12-21 18:40:00', 'UTC');
Carbon::setTestNow($monday);

try {
    [$gus, $mallory, $robin] = array_map($person, ['gus', 'mallory', 'robin']);
    $robin->syncRoles(Role::getRootAdmin());

    /* Addresses -------------------------------------------------------------------------------------------------------------- */

    $of = fn (string $typed) => Keys::addresses($typed, '192.0.2.17');
    $results['addresses are one a line, or with a comma or a space between them, each once'] = $of("198.51.100.24\n203.0.113.7, 198.51.100.24 2001:DB8:0::7; 2001:db8::7") === ['from' => ['198.51.100.24', '203.0.113.7', '2001:db8::7'], 'fault' => ''];
    $results['ranges in each way they are written are addresses too'] = $of('198.51.100.0/24 198.51.100.1 - 198.51.100.9 203.0.113.* 2001:db8::/32 198.51.100.7–198.51.100.7') === ['from' => ['198.51.100.0/24', '198.51.100.1-198.51.100.9', '203.0.113.*', '2001:db8::/32', '198.51.100.7-198.51.100.7'], 'fault' => ''];
    $wrong = array_filter(['12', '198.51.100', '198.51.100.256', '198.51.100.24/33', '198.51.100.24/', '2001:db8::/129', '198.51.100.9-198.51.100.1', '198.51.100.1-9', '2001:db8::1-2001:db8::9', '198.51.*.*', 'example.com', 'http://198.51.100.24', '198.51.100.24/24/24'],
        fn (string $one) => $of("203.0.113.7 $one")['fault'] !== "“{$one}” is not an IP address: one looks like 198.51.100.24, and a range of them like 198.51.100.0/24.");
    $results['what is none is said, by itself'] = array_values($wrong) ?: true;
    $wrong = array_filter(['10.0.0.5', '192.168.1.0/24', '172.16.4.1-172.16.4.9', '127.0.0.1', '169.254.1.*', '100.64.0.1', '::1', 'fe80::1', 'fd12:3456::7'], fn (string $one) => $of("203.0.113.7 $one")['fault'] !== "$one is an address inside your own network, which QuackPlane never sees. It sees you at 192.0.2.17.");
    $results['nor is one that nothing outside a home or an office is seen at'] = array_values($wrong) ?: true;
    $many = fn (int $n) => implode(' ', array_map(fn (int $i) => "198.51.100.$i", range(1, $n)));
    $results['fifty are the most'] = $of($many(50))['fault'] === '' && $of($many(51))['fault'] === '50 addresses are the most a key has. A range, such as 198.51.100.0/24, counts as one.';

    /* Made ------------------------------------------------------------------------------------------------------------------- */

    $one = $page($gus);
    $results['whoever has none is told what one is for'] = str_contains($says($one), 'Your keys 0 of 25 None yet. A key lets a Discord bot, a script or anything else you write do what you do here');
    $results['and how far one reaches: a customer their own servers, an admin everyone\'s'] = str_contains($says($one), 'on every server in your list, and so can whoever has it.');
    $make($one, '  ', '10.0.0.5');
    $results['without a name none is made, and what is wrong is said under both fields'] = $keys($gus) === [] && $one->get('nameFault') === 'Write what the key is for, such as Discord bot.' && str_contains($one->get('fromFault'), 'inside your own network');
    $make($one, 'Discord bot', 'nowhere');
    $results['nor with an address that is none, which alone is at fault then'] = $keys($gus) === [] && $one->get('nameFault') === '' && str_contains($one->get('fromFault'), 'nowhere') && $mails() === 0;
    $make($one, "  Discord\n bot ", "198.51.100.24\n2001:db8:1:2::7");
    $made = $sent($one, 'livery-key-made');
    $bot = $gus->apiKeys()->first();
    $results['made, the key goes to the page once'] = preg_match('/^pacc_\w{43}$/', $made['key'] ?? '') === 1 && $made['name'] === 'Discord bot' && $made['id'] === $bot->id && str_starts_with($made['key'], $bot->identifier);
    $results['and is in nothing that the page keeps'] = !str_contains(json_encode($one->snapshot), substr($made['key'], 16)) && !str_contains($one->html(), substr($made['key'], 16));
    $results['the form is empty again, and the list has it'] = $one->get('name') === '' && $one->get('from') === '' && str_contains($says($one), "Your keys 1 of 25 Discord bot $bot->identifier Made today at T, not used yet Works from 198.51.100.24 and 2001:db8:1:2::7 Delete");
    $email = Bus::dispatched(Email::class)->last();
    $results['its maker is told, by email, in the drawing\'s words'] = $mails() === 1 && $email->to === $gus->email && $email->subject === 'An API key was made for your QuackHost account' && $email->text === implode("\n\n", [
        'An API key, “Discord bot”, was made on December 21 at 19:40. Whatever has it can do all that you can in QuackPlane, with no password.',
        "If it was not you, delete it, and change your password: $there",
        'Brought to you by ducks and geese from low and high places.',
    ]) . "\n";
    $results['and it is in their account\'s own log'] = ActivityLog::query()->where('event', 'user:api-key.create')->where('actor_id', $gus->id)->sole()->properties['identifier'] === $bot->identifier;

    // The same press again, as where its answer never came: the browser has the page as it was before.
    $lost = $page($gus);
    $before = $lost->snapshot;
    $make($lost, 'Restart button');
    $first = $sent($lost, 'livery-key-made');
    $count = $mails();
    $lost->snapshot = $before;
    $make($lost, 'Restart button, red', '198.51.100.24');
    $second = $sent($lost, 'livery-key-made');
    $results['pressed for again with no answer, it is the one made then, as it is asked for now'] = $first['key'] === $second['key'] && $keys($gus) === ['Discord bot', 'Restart button, red'] && $gus->apiKeys()->find($second['id'])->allowed_ips === ['198.51.100.24'] && $mails() === $count;
    $make($lost, 'Another');
    $results['and the next is another'] = $sent($lost, 'livery-key-made')['key'] !== $first['key'] && count($keys($gus)) === 3;
    $gus->apiKeys()->whereKeyNot($bot->id)->get()->each->delete();

    /* Used ------------------------------------------------------------------------------------------------------------------- */

    $key = $made['key'];
    Carbon::setTestNow($monday->copy()->addMinutes(10));
    $results['it works from where it is bound to'] = $api($key)->getStatusCode() === 200 && $api($key, from: '2001:db8:1:2::7')->getStatusCode() === 200;
    $used = $bot->fresh()->last_used_at;
    $results['and the list says when it last did'] = $used?->eq($monday->copy()->addMinutes(10)) && str_contains($says($page($gus)), 'last used today at T');
    Carbon::setTestNow($monday->copy()->addMinutes(20));
    $away = $api($key, from: '203.0.113.77');
    $results['from elsewhere it is turned away, and told where that is put right'] = $away->getStatusCode() === 403 && $why($away) === "This key doesn't work from 203.0.113.77. To let it in from there: $there";
    $results['which is no use of it'] = $bot->fresh()->last_used_at->eq($used);
    for ($i = 0; $i < 5; $i++) {
        $api($key, from: '203.0.113.77');
    }
    $results['and is in the log once an hour, not with each try'] = $blocked($gus) === 1;
    $two = $page($gus);
    $results['its maker sees where it was used, when, and what that means'] = str_contains($says($two), "Used from 203.0.113.77 today at T, and turned away. If that is where yours runs now, let it in from there. If it isn't, somebody else has the key: delete it. Let it in from 203.0.113.77 Leave it out");
    // Somebody else is turned away in between: what was shown is what is let in.
    Carbon::setTestNow($monday->copy()->addMinutes(25));
    $api($key, from: '192.0.2.200');
    $two->call('letIn', $bot->id, '203.0.113.77');
    $results['let in, it works from there too, which its row says'] = $bot->fresh()->allowed_ips === ['198.51.100.24', '2001:db8:1:2::7', '203.0.113.77'] && $says($two->get('said')[0]) === 'Let in at T: it works from 203.0.113.77 too.' && $two->get('said')[1] === $bot->id && $api($key, from: '203.0.113.77')->getStatusCode() === 200;
    $results['but not from where it was turned away meanwhile, which is still asked about'] = $api($key, from: '192.0.2.200')->getStatusCode() === 403 && str_contains($says($page($gus)), 'Used from 192.0.2.200 today at T, and turned away.');
    $two->call('leaveOut', $bot->id, '192.0.2.200');
    $results['left out, it says so and asks no more'] = $two->get('said') === ['192.0.2.200 stays out.', $bot->id] && !str_contains($says($two), 'turned away');
    Carbon::setTestNow($monday->copy()->addMinutes(40));
    $results['though it is tried again'] = $api($key, from: '192.0.2.200')->getStatusCode() === 403 && !str_contains($says($page($gus)), 'turned away');
    Carbon::setTestNow($monday->copy()->addMinutes(50));
    $api($key, from: '127.0.0.1');
    $results['from where its reader is, it is most likely theirs'] = str_contains($says($page($gus)), 'You are there now too, so it is most likely yours, and has a new address: let it in from there.');
    Carbon::setTestNow($monday->copy()->addMinutes(52));
    $api($key, from: '2001:db8:7:7:aaaa::1');
    $three = $page($gus)->call('letIn', $bot->id, '2001:db8:7:7::/64');
    $results['an IPv6 address is let in with the /64 it is in, as it changes within that'] = str_contains($says($three->get('said')[0]), 'it works from 2001:db8:7:7::/64 too.') && $api($key, from: '2001:db8:7:7:bbbb::2')->getStatusCode() === 200 && $api($key, from: '2001:db8:7:8::1')->getStatusCode() === 403;
    $bot->fresh()->update(['allowed_ips' => array_map(fn (int $i) => "198.51.100.$i", range(1, 50))]);
    $three = $page($gus)->call('letIn', $bot->id, '203.0.113.9');
    $results['with fifty there is no room for another, and it says what to do'] = $three->get('said') === ['It has 50 addresses, which is the most. Make another with a range of them, such as 198.51.100.0/24, and delete this one.', $bot->id, true] && str_contains($three->html(), 'class="lv-key-more lv-wrong"') && count($bot->fresh()->allowed_ips) === 50;
    $status = fn (Closure $press) => rescue(fn () => (fn () => $this->lastState->getResponse()->getStatusCode())->call($press()), fn (Throwable $refused) => method_exists($refused, 'getStatusCode') ? $refused->getStatusCode() : $refused->getMessage(), false);
    $results['what is no address is let in nowhere'] = $status(fn () => $page($gus)->call('letIn', $bot->id, 'anywhere')) === 422;
    $opens = function (string $from) use ($bot, $api, $key) {
        $bot->fresh()->update(['allowed_ips' => [$from]]);

        return fn (string $address) => $api($key, from: $address)->getStatusCode() === 200;
    };
    $wrong = array_filter([
        ['198.51.100.0/24', '198.51.100.255', '198.51.101.0'], ['198.51.100.1-198.51.100.9', '198.51.100.9', '198.51.100.10'], ['203.0.113.*', '203.0.113.0', '203.0.114.0'],
        ['2001:db8::/32', '2001:db8:ffff::1', '2001:db9::1'], ['2001:db8::7', '2001:db8:0:0::7', '2001:db8::8'],
        ['42.1.0.0/16', '42.1.255.255', '2a01:4f8:1::1'], ['2000::/3', '3fff::1', '35.190.1.1'],
    ], fn (array $one) => !($in = $opens($one[0]))($one[1]) || $in($one[2]));
    $results['a range has what is in it and nothing else, nor an address of the other kind that begins alike'] = array_values($wrong) ?: true;
    $page($mallory)->call('letIn', $bot->id, '203.0.113.200');
    $results['nor is anyone else\'s key touched'] = !in_array('203.0.113.200', $bot->fresh()->allowed_ips, true);

    /* Its maker's account ------------------------------------------------------------------------------------------------------- */

    $free = $gus->createToken('Free', []);
    $key = $free->accessToken->identifier . $free->plainTextToken;
    $results['a key made any other way is told of as well'] = str_contains(Bus::dispatched(Email::class)->last()->text, 'An API key, “Free”, was made');
    $gus->tokens()->forceCreate(['user_id' => $gus->id, 'key_type' => ApiKey::TYPE_APPLICATION, 'identifier' => ApiKey::generateTokenIdentifier(ApiKey::TYPE_APPLICATION), 'token' => 'x', 'memo' => 'Of the admin side']);
    $results['one of the admin side is not, nor is it in the list'] = !str_contains(Bus::dispatched(Email::class)->last()->text, 'admin side') && !str_contains($says($page($gus)), 'admin side');
    $results['a key may read whose it is, as many programs ask that first'] = $api($key, '/account')->getStatusCode() === 200;
    $shut = collect($app['router']->getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with($route->uri(), 'api/client/account/'))
        ->map(fn ($route) => [Str::after((string) preg_replace('/\{.*?\}/', $bot->identifier, $route->uri()), 'api/client'), $route->methods()[0]])->values()->all();
    $wrong = array_filter($shut, fn (array $one) => ($answer = $api($key, $one[0], $one[1], with: ['description' => 'Another', 'allowed_ips' => []]))->getStatusCode() !== 403 || $why($answer) !== "An API key reaches your servers, not your account. Your keys: $there");
    $results['and nothing else of the account: neither its keys nor its log, and it makes no other way in'] = array_values($wrong) ?: count($shut) >= 8 && $keys($gus) === ['Discord bot', 'Free'];
    $results['nobody adds an SSH key, which no page would show'] = $browse($gus, '/api/client/account/ssh-keys', 'POST', ['name' => 'Mine', 'public_key' => 'ssh-ed25519 AAAA'])->getStatusCode() === 404;
    $docs = Scramble::getGeneratorConfig('client')->routes();
    $listed = collect($app['router']->getRoutes()->getRoutes())->filter($docs)->map(fn ($route) => $route->uri());
    $results['the panel\'s page on its API lists no more than that either'] = $listed->filter(fn (string $uri) => str_starts_with($uri, 'api/client/account'))->values()->all() === ['api/client/account'] && $listed->contains('api/client/servers/{server}/power');

    /* On their servers --------------------------------------------------------------------------------------------------------------- */

    $node = Node::factory()->create(['fqdn' => "keys-$suffix.test", 'daemon_listen' => 8080, 'maintenance_mode' => false]);
    $egg = Egg::factory()->create(['name' => "Pond $suffix", 'tags' => [], 'features' => [], 'startup_commands' => ['Default' => 'run'], 'docker_images' => ['One' => 'one'], 'script_install' => '']);
    $place = Allocation::factory()->create(['node_id' => $node->id, 'ip' => '10.0.0.1', 'port' => 25565, 'server_id' => null]);
    $pond = Server::factory()->create(['name' => 'The Pond', 'owner_id' => $gus->id, 'node_id' => $node->id, 'egg_id' => $egg->id, 'allocation_id' => $place->id, 'status' => null, 'installed_at' => now(), 'startup' => 'run', 'image' => 'one']);
    $results['it reaches a server of its maker\'s, and nobody else\'s does'] = $api($key, "/servers/$pond->uuid")->getStatusCode() === 200 && ($other = $mallory->createToken('Other', [])) && $api($other->accessToken->identifier . $other->plainTextToken, "/servers/$pond->uuid")->getStatusCode() === 404;
    $rename = $api($key, "/servers/$pond->uuid/settings/rename", 'POST', with: ['name' => 'Creative Flock']);
    $browse($gus, "/api/client/servers/$pond->uuid/settings/rename", 'POST', ['name' => 'The Pond']);
    $page($gus);
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant($pond->fresh(), isQuiet: true);
    $acts = $says(Livewire::test(ServerStaff::class));
    $results['what is done with it there is its maker\'s doing, with an API key, and what they do themselves is not'] = $rename->getStatusCode() === 204
        && str_contains($acts, "gus$suffix renamed the server from \"Creative Flock\" to \"The Pond\" Today, T") && str_contains($acts, "gus$suffix renamed the server from \"The Pond\" to \"Creative Flock\", with an API key Today, T");

    /* Deleted ------------------------------------------------------------------------------------------------------------------- */

    $list = $page($gus)->call('ask', $free->accessToken->id);
    $results['before one is deleted, it is asked about'] = str_contains($says($list), 'Delete the key “Free”? Whatever uses it stops working at once. Delete it Cancel');
    $list->call('remove');
    $results['deleted, the list\'s head says so, and the one in its place has the focus'] = $says($list->get('said')[0]) === 'Deleted “Free” at T' && $list->get('said')[1] === null && $sent($list, 'livery-goes-on') === ['next' => "[data-key='$bot->id']", 'title' => 'keys-title'] && $sent($list, 'livery-key-gone') === ['id' => $free->accessToken->id];
    $results['and it works no more'] = $api($key)->getStatusCode() === 401 && $keys($gus) === ['Discord bot'];
    $results['which is in their log'] = ActivityLog::query()->where('event', 'user:api-key.delete')->where('actor_id', $gus->id)->count() === 1;
    $list = $page($gus)->call('ask', $free->accessToken->id);
    $results['one that is gone by then is said to be'] = $list->get('said') === ['That key was deleted already.', null] && $list->get('asking') === null && ActivityLog::query()->where('event', 'user:api-key.delete')->where('actor_id', $gus->id)->count() === 1;
    $page($mallory)->set('name', 'x')->call('ask', $bot->id)->call('remove');
    $results['nobody deletes anyone else\'s'] = $keys($gus) === ['Discord bot'];

    /* As many as there can be ----------------------------------------------------------------------------------------------------- */

    config(['panel.api.key_limit' => 2]);
    $full = $page($gus);
    $make($full, 'Second');
    $results['at the most there can be, there is no form'] = str_contains($says($full), 'Your keys 2 of 2') && str_contains($says($full), '2 keys are the most an account has. Delete one to make another.') && !str_contains($full->html(), 'id="key-name"');
    $make($full, 'Third');
    $results['and none is made'] = $keys($gus) === ['Discord bot', 'Second'] && $sent($full, 'livery-key-made') === null;
    config(['panel.api.key_limit' => 25]);
    $count = $mails();
    for ($i = 0; $i < 40; $i++) {
        $robin->createToken("Many $i", [])->accessToken->delete();
    }
    $results['made over and over, they are told of at most 30 times an hour'] = $mails() - $count === 30;

    /* All gone at once --------------------------------------------------------------------------------------------------------------- */

    $went = function (string $why) use ($gus) {
        Keys::goes($gus, $why);
        $gus->apiKeys()->get()->each->delete();
    };
    Carbon::setTestNow($monday->copy()->addDay()->setTime(9, 26));
    $went('taken-back');
    Carbon::setTestNow($monday->copy()->addDays(2));
    $results['taken back, the list says which went, when and why'] = str_contains($says($page($gus)), 'Your keys were deleted yesterday at T, as you took your account back, and whoever had been in it could have made one. They were Second and Discord bot. What used them has stopped until you make each again, and put it where the old one was.');
    $went('deleted');
    $results['told of again, with none left, it stays as it was'] = str_contains($says($page($gus)), 'as you took your account back');
    $make($page($gus), 'Discord bot');
    $results['until there is one again, however that was made'] = Keys::gone($gus) === '' && DB::table('livery_gone_keys')->where('user_id', $gus->id)->doesntExist();
    $went('deleted');
    $results['one alone is spoken of as one, and a deleted account by that'] = $says(Keys::gone($gus)) === "Your key was deleted today at T, with your account, and didn't come back when you kept it. It was Discord bot. What used it has stopped until you make it again, and put it where the old one was.";
    $gus->createToken('Bell', []);
    $went('something else');
    $results['for any other reason, by what it was for'] = str_contains($says(Keys::gone($gus)), 'as somebody else may have been in your account, and could have made one. It was Bell.');

    /* Where it is ------------------------------------------------------------------------------------------------------------------------ */

    $menu = function (User $who) use ($browse, $home) {
        preg_match_all('~<a\b[^>]*href="([^"]+)"[^>]*>(?:(?!</a>).)*?<span class="lv-menu-name">([^<]+)</span>(?:<span class="lv-menu-does">([^<]+)</span>)?~s', preg_replace('~<!--.*?-->~s', '', $browse($who, '/api-keys')->getContent()), $found, PREG_SET_ORDER);

        return array_map(fn (array $one) => [html_entity_decode($one[2]), html_entity_decode($one[3] ?? ''), str_replace($home, '', $one[1])], $found);
    };
    $mine = $menu($gus);
    $results['the account menu leads to it, after the account'] = array_slice($mine, 1, 2) === [['Account', 'Your name, password and activity', '/profile'], ['API keys', 'For your own bots and scripts', '/api-keys']] ?: $mine;
    $opened = $browse($robin, '/api-keys');
    $results['and it opens, for an admin with what theirs reaches'] = $opened->getStatusCode() === 200 && (str_contains($says($opened->getContent()), "on every server here, everyone's") || $robin->accessibleServers()->doesntExist());
    $results['to nobody who isn\'t logged in'] = is_string($to($ask(Request::create($there, server: ['HTTP_ACCEPT' => 'text/html']))));
    $profile = $browse($gus, '/profile');
    $sections = fn ($response) => preg_match_all('/tab=([a-z0-9-]+)/', $response->getContent(), $found) ? array_values(array_unique($found[1])) : $response->getStatusCode();
    $results['the panel\'s own page for the account has no keys'] = in_array('activity', (array) $sections($profile), true) && !array_intersect(['api-keys', 'ssh-keys', 'oauth'], $sections($profile)) ?: $sections($profile);
    $results['and where it had them leads here'] = $to($browse($gus, '/profile?tab=api-keys::data::tab')) === '/api-keys';

    // Where everyone logs in at one account provider, which has a page of its own for the account.
    $schema = new class extends OAuthSchema
    {
        public static bool $on = true;

        public function getId(): string { return 'livery-keys'; }

        public function isEnabled(): bool { return self::$on; }
    };
    app(OAuthService::class)->register($schema);
    config(['auth.disable_password_login' => true, 'livery.account_url' => 'https://gate.test/']);
    $results['where the account is the provider\'s, the menu leads there'] = $menu($gus)[1] === ['Account', 'Email, password and passkeys', 'https://gate.test/'] ?: $menu($gus);
    $results['and the panel\'s own page for it leads here, whatever is asked of it'] = $to($browse($gus, '/profile')) === '/api-keys' && $to($browse($gus, '/profile?tab=oauth::data::tab')) === '/api-keys';
    config(['panel.auth.2fa_required' => 2]);
    $asks = $to($browse($gus, '/profile'));
    config(['panel.auth.2fa_required' => 0]);
    $results['but not where the panel itself asks for a second factor'] = $asks !== '/api-keys' ?: $asks;
    config(['livery.account_url' => null]);
    $profile = $browse($gus, '/profile');
    $results['without a page there, the panel has its own, which lets nobody be tied to another account'] = in_array('activity', (array) $sections($profile), true) && !in_array('oauth', $sections($profile), true) ?: $sections($profile);
    $schema::$on = false;
    config(['auth.disable_password_login' => false]);
    $results['nothing logged an error'] = $logged === [];
} catch (Throwable $e) {
    $results['the run stopped: ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine()] = false;
} finally {
    Carbon::setTestNow();
    $forget();
    if ($pond ?? null) {
        Illuminate\Database\Eloquent\Model::withoutEvents(fn () => Server::query()->whereKey($pond->id)->toBase()->delete());
    }
    Allocation::query()->where('node_id', $node->id ?? 0)->toBase()->delete();
    foreach ([$egg ?? null, $node ?? null] as $made) {
        $made?->newQuery()->whereKey($made->id)->toBase()->delete();
    }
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
