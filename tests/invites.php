<?php
// Runs an invite to a server's staff in the local panel, all the way as a browser goes it: sent from Staff, waiting there,
// the email, its address opened logged out, the log-in at a stand-in account provider, and the list of servers with what
// it lets someone do over it (Invite, Pages/InvitePage, Pages/ServerStaff, Pages/ServerList). And every way it can't be
// taken up: by another account, after 7 days, once canceled, once whoever sent it may invite nobody. What its row on Staff
// does is staff.php's. From .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/invites.php
// It leaves no user, egg, node, server or invite behind.
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Enums\SubuserPermission as May;
use App\Events\Server\SubUserAdded;
use App\Extensions\OAuth\OAuthService;
use App\Extensions\OAuth\Schemas\OAuthSchema;
use App\Models\ActivityLog;
use App\Models\Allocation;
use App\Models\Egg;
use App\Models\Node;
use App\Models\Role;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use App\Notifications\AccountCreated;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as OAuthUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Livewire\Livewire;
use QuackHost\Livery\Email;
use QuackHost\Livery\Invite;
use QuackHost\Livery\Pages\InvitePage;
use QuackHost\Livery\Pages\ServerStaff;
use QuackHost\Livery\People;
use QuackHost\Livery\ProviderAccount;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

$company = 'QuackHost AS, org. no. 912 345 678, Foretaksregisteret, Trondheim, Norway';
$sessions = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'invites-sessions-' . bin2hex(random_bytes(4));
mkdir($sessions);
config(['cache.default' => 'array', 'app.debug' => false, 'session.driver' => 'file', 'session.files' => $sessions, 'livery.company' => $company]);
Cache::setDefaultDriver('array');
$hot = tempnam(sys_get_temp_dir(), 'invites-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Vite::useHotFile($hot);
register_shutdown_function(function () use ($hot, $sessions) {
    @unlink($hot);
    array_map('unlink', glob("$sessions/*") ?: []);
    @rmdir($sessions);
});
Http::fake(fn () => Http::response(['state' => 'offline', 'utilization' => ['uptime' => 0]]));
Notification::fake();
Bus::fake([Email::class]);

$logged = [];
Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
    if (in_array($event->level, ['error', 'critical', 'alert', 'emergency'], true)) {
        $logged[] = $event->message;
    }
});
$added = [];
Event::listen(SubUserAdded::class, function (SubUserAdded $event) use (&$added) {
    $added[] = $event->subuser->user_id;
});

/* The account provider --------------------------------------------------------------------------------------------------- */

// As Pelican knows it, making whoever has no user here one, as login does on tarmac.
$provider = 'livery-invites';
$schema = new class($provider) extends OAuthSchema
{
    public static bool $on = true;

    public function __construct(private string $id) {}

    public function getId(): string { return $this->id; }

    public function isEnabled(): bool { return self::$on; }

    public function shouldCreateMissingUser(OAuthUser $user): bool { return true; }

    public function shouldLinkMissingUser(User $user, OAuthUser $oauthUser): bool { return true; }

    public function isEmailVerified(OAuthUser $oauthUser): bool { return true; }
};
app(OAuthService::class)->register($schema);
config(['auth.disable_password_login' => true]);
// And as Socialite does: the code it comes back with is the address of the account there.
Socialite::extend($provider, fn () => new class(app('request'), 'quackplane', 'secret', '/') extends AbstractProvider
{
    protected function getAuthUrl($state) { return $this->buildAuthUrlFromBase('https://gate.test/authorize', $state); }

    protected function getTokenUrl() { return 'https://gate.test/token'; }

    public function getAccessTokenResponse($code) { return ['access_token' => $code]; }

    protected function getUserByToken($token) { return ['email' => (string) hex2bin($token)]; }

    protected function mapUserToObject(array $user) { return (new Laravel\Socialite\Two\User)->setRaw($user)->map(['id' => md5($user['email']), 'email' => $user['email'], 'nickname' => Str::before($user['email'], '@')]); }
});

/* A browser -------------------------------------------------------------------------------------------------------------- */

// What one request leaves behind in the process, which a request of its own would not have.
$forget = function () use ($app) {
    Context::flush();
    $app['auth']->forgetGuards();
    $app['session']->forgetDrivers();
    $app->forgetInstance('session.store');
    $app->forgetInstance('redirect'); // it has the session it was made with
    $app->forgetScopedInstances();
    Facade::clearResolvedInstance('filament');
    foreach ($app['cookie']->getQueuedCookies() as $cookie) {
        $app['cookie']->unqueue($cookie->getName(), $cookie->getPath());
    }
    Socialite::forgetDrivers();
};
// Its cookies are kept from one answer to the next, and each request is handled as a fresh one would be.
$browser = function () use ($app, $kernel, $forget) {
    $jar = [];

    return function (string $address, ?array $post = null) use ($app, $kernel, $forget, &$jar) {
        $forget();
        $request = Request::create($address, $post === null ? 'GET' : 'POST', $post ?? [], $jar, [], ['HTTP_ACCEPT' => 'text/html']);
        $app->instance('request', $request);
        $response = $kernel->handle($request);
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->isCleared()) {
                unset($jar[$cookie->getName()]);
            } else {
                $jar[$cookie->getName()] = $cookie->getValue();
            }
        }
        $kernel->terminate($request, $response);

        return $response;
    };
};
$home = rtrim((string) config('app.url'), '/');
// Where an answer leads: the path, and what it asks for, or the whole address of another site; or the number of the answer.
$to = function ($response) use ($home) {
    $location = $response->headers->get('Location');

    return $location === null ? $response->getStatusCode() : (str_starts_with($location, $home) || str_starts_with($location, 'http://localhost') ? '/' . ltrim((string) preg_replace('~^https?://[^/?]+~', '', $location), '/') : $location);
};
// Every page of ours it is led on to, and the last of them.
$on = function (callable $visit, $response) use ($to, $home) {
    $way = [];
    while (is_string($next = $to($response)) && str_starts_with($next, '/')) {
        $way[] = $next;
        if (count($way) > 6) {
            break;
        }
        $response = $visit($home . $next);
    }

    return [$response, $way];
};
// Back from the provider, as the account with this address there.
$logIn = function (callable $visit, $response, string $email) use ($provider) {
    parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $sent);

    return $visit("/auth/oauth/callback/$provider?code=" . bin2hex($email) . '&state=' . ($sent['state'] ?? ''));
};
// What a page says, as it is read: a space is a space, whether or not a line may end there.
$says = fn ($response) => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) preg_replace('~<(script|style)\b.*?</\1>~s', '', str_replace(["\u{00A0}", '&nbsp;'], ' ', is_string($response) ? $response : $response->getContent()))), ENT_QUOTES)));

$suffix = Str::lower(Str::random(6));
$results = $made = [];
$keep = function ($model) use (&$made) {
    $made[] = $model;

    return $model;
};
$person = function (string $name) use ($keep, $suffix, $provider) {
    $user = $keep(User::factory()->create(['username' => "$name$suffix", 'email' => "$name-$suffix@example.com", 'timezone' => 'Europe/Oslo', 'oauth' => [$provider => md5("$name-$suffix@example.com")]]));
    DB::table('livery_names')->insert(['user_id' => $user->id, 'name' => ucfirst($name)]);

    return $user;
};

try {
    [$gus, $mallory, $pip, $robin] = array_map($person, ['gus', 'mallory', 'pip', 'robin']);
    $robin->syncRoles(Role::getRootAdmin());
    $node = $keep(Node::factory()->create(['fqdn' => "invites-$suffix.test", 'daemon_listen' => 8080, 'maintenance_mode' => false]));
    $egg = $keep(Egg::factory()->create(['name' => "Pond $suffix", 'tags' => [], 'features' => [], 'startup_commands' => ['Default' => 'run'], 'docker_images' => ['One' => 'one'], 'script_install' => '']));
    $port = 26600;
    $serverOf = function (User $who, string $name) use ($egg, $node, $keep, &$port) {
        $main = Allocation::factory()->create(['node_id' => $node->id, 'ip' => '10.0.0.1', 'port' => ++$port, 'server_id' => null]);
        $server = $keep(Server::factory()->create(['name' => $name, 'owner_id' => $who->id, 'node_id' => $node->id, 'egg_id' => $egg->id, 'allocation_id' => $main->id, 'status' => null, 'installed_at' => now(), 'startup' => 'run', 'image' => 'one']));
        $main->update(['server_id' => $server->id]);

        return $server;
    };
    $pond = $serverOf($gus, 'Reed Bed');
    $other = $serverOf($mallory, 'Other Pond');

    // Staff, as someone sees it who presses something there: the page, or the number of the refusal.
    $staff = function (User $who, Server $server, string $method = '', array $with = [], array $set = []) use ($app, $forget) {
        $forget();
        $app->instance('request', Request::create('/'));
        $app['request']->setLaravelSession($app['session']->driver());
        $app['auth']->guard()->setUser($who->fresh());
        Filament::setCurrentPanel(Filament::getPanel('server'));
        Filament::setTenant($server->fresh(), isQuiet: true);
        try {
            $page = Livewire::test(ServerStaff::class);
            $page = $set ? $page->set($set) : $page;
            $page = $method === '' ? $page : $page->call($method, ...$with);
            $status = (fn () => $this->lastState->getResponse()->getStatusCode())->call($page);

            return $status >= 400 ? $status : $page;
        } catch (HttpExceptionInterface $refused) {
            return $refused->getStatusCode();
        }
    };
    $invite = fn (User $who, Server $server, string $email, array $grant = ['power']) => $staff($who, $server, 'invite', set: ['email' => $email, 'grant' => $grant]);
    // The address in the email last sent, and the invite it is of.
    $address = fn () => preg_match('~^Accept the invite: (\S+)$~m', Bus::dispatched(Email::class)->last()->text, $found) ? $found[1] : null;
    $last = fn () => Invite::query()->latest('id')->first();
    $entryOf = fn (Server $server, User $user) => Subuser::query()->where('server_id', $server->id)->where('user_id', $user->id)->first();
    $waits = fn ($page, string $email) => str_contains($page->html(), "aria-label=\"Cancel the invite to $email\"");
    $row = fn (string $email) => ServerStaff::row($email);
    // Which of a list has the focus next, by its selector.
    $next = fn ($page) => collect($page->effects['dispatches'] ?? [])->firstWhere('name', 'livery-goes-on')['params']['next'] ?? null;
    $did = fn (Server $server) => ActivityLog::query()->whereHas('subjects', fn ($subjects) => $subjects->where('subject_type', $server->getMorphClass())->where('subject_id', $server->id))->latest('id')->first();

    /* Sent ----------------------------------------------------------------------------------------------------------------- */

    $wren = "wren-$suffix@example.com";
    $page = $invite($gus, $pond, "  Wren-$suffix@Example.com ", ['power', 'files']);
    $email = Bus::dispatched(Email::class)->last();
    $token = Str::afterLast((string) $address(), '/');
    $theirs = $last();
    $results['an invite sent says to whom and when'] = preg_match("~^Invite sent to $wren at \d\d:\d\d\.$~", $page->get('answer')[0]) === 1 && $page->get('answer')[1] === false && $page->get('email') === '';
    $results['whoever it is to is on no staff yet, and has no user here'] = $pond->subusers()->count() === 0 && Invite::userOf($wren) === null && Notification::sentNotifications() === [];
    $results['the email leads to an address of its own'] = $email->to === $wren && $address() === InvitePage::address($token) && strlen($token) === 32 && $last()->token === hash('sha256', $token);
    $results['and is in the drawing\'s words'] = $email->subject === 'Gus invited you to the staff of Reed Bed' && $email->text === implode("\n\n", [
        'Gus invited you to the staff of Reed Bed, a server at QuackHost. Gus lets you read its console and figures, start, restart and stop and manage files.',
        "Accept the invite: $home/invites/$token",
        "Log in with your QuackHost account for $wren, or make one on the way, for free. The invite is good for 7 days.",
        "If you don't know Gus, ignore this email: nothing happens unless you accept.",
        "Brought to you by ducks and geese from low and high places.\n$company",
    ]) . "\n";
    config(["livery.games.$egg->uuid" => ['name' => 'Minecraft: Java Edition'], 'livery.company' => null]);
    $invite($gus, $pond, "kit-$suffix@example.com", []);
    $email = Bus::dispatched(Email::class)->last()->text;
    $results['a game is named, one let do nothing is let read, and with no company there is no line of it'] = str_contains($email, 'Reed Bed, a Minecraft: Java Edition server at QuackHost. Gus lets you read its console and figures.') && str_ends_with($email, "from low and high places.\n") && !str_contains($email, 'org. no.');
    config(["livery.games.$egg->uuid" => null, 'livery.company' => $company]);
    $kit = $last();

    $page = $staff($gus, $pond);
    $html = $says($page->html());
    $results['it waits on Staff, with what it lets someone do and since when'] = preg_match('~1 person, 2 invited .* W ?' . preg_quote($wren) . ' Invited today Send again ?(Sending)? Start and stop, files .* K ?kit-\S+ Invited today Send again ?(Sending)? Reading the console only~', $html) === 1 ?: Str::limit($html, 900);
    $results['and Activity has who invited whom'] = str_contains($html, "Gus invited kit-$suffix@example.com") && str_contains($html, "Gus invited $wren");

    /* Not sent --------------------------------------------------------------------------------------------------------------- */

    $page = $invite($gus, $pond, strtoupper($wren), ['power', 'files']);
    $results['a second to the same address is that one again, and both emails lead to it'] = preg_match("~^Invite sent again to $wren at \d\d:\d\d\.$~", $page->get('answer')[0]) === 1 && $page->get('answer')[1] === false
        && Bus::dispatched(Email::class)->last()->to === $wren && $address() === InvitePage::address($token) && Invite::query()->where('email', $wren)->sole()->is($theirs);

    $sent = Bus::dispatched(Email::class)->count();
    $there = Invite::query()->count();
    $refusal = fn ($page) => $page->get('answer')[1] ? $page->get('answer')[0] : null;
    $wrongs = array_map(function (string $address) use ($invite, $gus, $pond) {
        $page = $invite($gus, $pond, $address);
        // A field at fault has the focus then (focus.js), as it says of itself that it is.
        $at = preg_match('~<input id="invite-email"[^>]* aria-invalid="true"~', $page->html()) === 1;

        return $page->get('answer') === ['', false] && $at ? $page->get('fault') : null;
    }, ['', 'wren example']);
    $results['an address that is none is said under its field, which is at fault'] = $wrongs === ['Write the email address to send the invite to.', '“wren example” is not an email address: one looks like wren@example.com.'];
    $member = Subuser::withoutEvents(fn () => Subuser::query()->create(['user_id' => $pip->id, 'server_id' => $pond->id, 'permissions' => [May::WebsocketConnect->value, May::UserRead->value, May::UserCreate->value, May::ControlStart->value, May::ControlStop->value, May::ControlRestart->value]]));
    $results['nor anyone on the staff, nor its owner'] = $refusal($invite($gus, $pond, $pip->email)) === "Pip is on the staff already, as $pip->email." && $refusal($invite($gus, $pond, $gus->email)) === "$gus->email is your own address." && $refusal($invite($pip, $pond, $gus->email)) === "$gus->email is the owner's own address.";
    $results['nothing went out for any of them'] = Invite::query()->count() === $there && Bus::dispatched(Email::class)->count() === $sent;

    $invite($pip, $pond, "ash-$suffix@example.com", ['power', 'files']);
    $ash = $last();
    $results['staff who may invite give no more than they have'] = $ash->email === "ash-$suffix@example.com" && $ash->permissions === [May::ControlStart->value, May::ControlRestart->value, May::ControlStop->value] && $ash->sender_id === $pip->id;
    $member->update(['permissions' => [May::WebsocketConnect->value, May::UserRead->value]]);
    $results['who may not neither sends one nor cancels one, nor sees whom they went to'] = $invite($pip, $pond, "elm-$suffix@example.com") === 403 && $staff($pip, $pond, 'cancel', [$row($kit->email)]) === 403 && !str_contains($staff($pip, $pond)->html(), $wren) && $kit->fresh()->ended_at === null;
    $results['and one of theirs is over once they may not'] = !$ash->fresh()->good() && !$waits($staff($gus, $pond), $ash->email);
    $member->update(['permissions' => [May::WebsocketConnect->value, May::UserRead->value, May::UserCreate->value]]);
    $ash->fresh()->cancel();

    RateLimiter::clear("subuser-create:$pond->uuid");
    Cache::flush();
    $answers = [];
    for ($i = 0; $i < 20 && ($answers === [] || end($answers) === null); $i++) {
        $answers[] = $refusal($invite($gus, $pond, "many$i-$suffix@example.com"));
    }
    $results['many in a short while are asked to wait, until when'] = count($answers) > 5 && preg_match('~^That is many invites in a short while\. Try again at \d\d:\d\d\.$~', (string) end($answers)) === 1;
    Invite::query()->where('server_id', $pond->id)->where('email', 'like', 'many%')->delete();
    Cache::flush();

    /* Canceled --------------------------------------------------------------------------------------------------------------- */

    $staff($mallory, $other, 'cancel', [$row($kit->email)]);
    $results['another server\'s staff cancel nothing here'] = $kit->fresh()->ended_at === null;
    $page = $staff($gus, $pond, 'cancel', [$row($kit->email)]);
    $results['canceled, it waits no more, and Activity says so'] = $kit->fresh()->ended_at !== null && !$waits($page, $kit->email) && str_contains($says($page->html()), "Gus canceled the invite to $kit->email");
    $results['the list\'s head says so, and who is next in it has the focus'] = preg_match('~^Invite canceled at \d\d:\d\d$~', $page->get('saved')) === 1 && $next($page) === "[data-mate='{$row($wren)}']" && str_contains($page->html(), "data-mate=\"{$row($wren)}\"") ?: [$page->get('saved'), $next($page)];
    $invite($gus, $pond, $kit->email, []);
    $results['and the same address can be invited again'] = $last()->id !== $kit->id && $last()->email === $kit->email;
    $again = $address();
    $staff($gus, $pond, 'cancel', [$row($kit->email)]);

    /* Opened ----------------------------------------------------------------------------------------------------------------- */

    $link = "$home/invites/$token";
    $new = $browser();
    $away = $to($first = $new($link));
    $results['logged out, it leads to the log-in with the address invited, and to making an account'] = is_string($away) && str_starts_with($away, 'https://gate.test/authorize?') && str_contains($away, 'login_hint=' . rawurlencode($wren)) && str_contains($away, 'prompt=create');
    [$list, $way] = $on($new, $logIn($new, $first, $wren));
    $user = Invite::userOf($wren);
    $user && $keep($user);
    $results['and after it back to the invite, and on to the list'] = $way === ['/', "/invites/$token", '/'] && $list->getStatusCode() === 200;
    $results['they are on the staff, with what they were invited to do'] = $user && $entryOf($pond, $user)?->permissions === [May::WebsocketConnect->value, ...$last()->newQuery()->where('token', hash('sha256', $token))->first()->permissions];
    $html = $says($list);
    $results['the list says so over it, whose server and what they may do'] = str_contains($html, "You're on the staff of Reed Bed Gus lets you read its console and figures, start, restart and stop and manage files.") && str_contains($list->getContent(), 'class="lv-notice" role="status"') && substr_count($html, 'Reed Bed') === 2;
    $results['once'] = !str_contains($says($new("$home/")), "You're on the staff of");
    $results['Pelican tells its own of it, and nobody by email or in the panel that somebody added them'] = $added === [$user?->id] && $user && array_keys(Notification::sentNotifications()[User::class][$user->getKey()] ?? []) === [AccountCreated::class];
    $results['and Activity has that they joined'] = $did($pond)?->event === 'server:subuser.join' && $did($pond)->actor_id === $user?->id && str_contains($says($staff($gus, $pond)->html()), 'joined the staff');
    $results['canceled now, it says that they are on the staff'] = $staff($gus, $pond, 'cancel', [$row($wren)])->get('saved') === People::name($user) . ' has joined already.' && $entryOf($pond, $user) !== null;
    $results['opened again, it leads to their list'] = $on($new, $new($link))[1] === ['/'] && $pond->subusers()->where('user_id', $user?->id)->count() === 1 && count($added) === 1;
    $visit = $browser();
    $logIn($visit, $visit("/auth/oauth/redirect/$provider"), $mallory->email);
    $results['whoever else opens it is told it is over'] = str_contains($says($visit($link)), "Gus's invite to Reed Bed has ended: an invite is good for 7 days, and can be canceled before then. Ask Gus to send a new one.");
    $entryOf($pond, $user)?->delete();
    $results['and so are they, once they are taken off the staff'] = str_contains($says($new($link)), 'has ended') && $pond->subusers()->where('user_id', $user?->id)->doesntExist();

    /* By another account ------------------------------------------------------------------------------------------------------ */

    $oak = "oak-$suffix@example.com";
    $invite($gus, $pond, $oak, ['power']);
    $link = $address();
    $visit = $browser();
    $logIn($visit, $visit("/auth/oauth/redirect/$provider"), $mallory->email);
    $page = $visit($link);
    $results['somebody else is told whose it is, and how to have it as they are'] = $page->getStatusCode() === 200 && str_contains($says($page), "This invite is for $oak, and you're logged in as $mallory->email. To take it up, log out, then open the invite again and log in with $oak. Rather take it up as Mallory? Ask Gus to invite $mallory->email. Log out") && !$entryOf($pond, $mallory);
    preg_match('~<form method="post" action="([^"]+)">\s*<input type="hidden" name="_token" value="([^"]+)"~', $page->getContent(), $form);
    $out = $visit($form[1] ?? '/', ['_token' => $form[2] ?? '']);
    $results['its button logs them out, and the invite then leads to the log-in'] = $out->isRedirection() && str_starts_with((string) $to($visit($link)), 'https://gate.test/authorize?');
    $mine = $browser();
    $logIn($mine, $mine("/auth/oauth/redirect/$provider"), $gus->email);
    $html = $says($mine($link));
    $results['its own staff are not offered it'] = str_contains($html, "you're logged in as $gus->email") && !str_contains($html, 'Rather take it up');

    /* Over ------------------------------------------------------------------------------------------------------------------- */

    $ended = "Gus's invite to Reed Bed has ended: an invite is good for 7 days, and can be canceled before then. Ask Gus to send a new one.";
    $stands = $browser()($again);
    $results['one that is over says so to anyone, before any log-in'] = $stands->getStatusCode() === 200 && str_contains($says($stands), $ended);
    $results['on a page with Log in where the account would be, and no menu'] = str_contains($stands->getContent(), 'Log in') && !str_contains($stands->getContent(), 'fi-user-menu') && !str_contains($says($stands), 'Admin');
    config(['panel.auth.2fa_required' => 2]);
    $results['also where everyone is asked for a second factor'] = str_contains($says($browser()($again)), $ended);
    config(['panel.auth.2fa_required' => 0]);
    $results['an address that is no invite\'s is no page'] = $browser()("$home/invites/" . Str::random(32))->getStatusCode() === 404;
    Carbon::setTestNow(now()->addDays(7)->subMinute());
    $before = $to($browser()($link));
    Carbon::setTestNow(now()->addMinutes(2));
    $results['it is good for 7 days'] = str_starts_with((string) $before, 'https://gate.test/') && str_contains($says($browser()($link)), $ended) && !$waits($staff($gus, $pond), $oak);
    Carbon::setTestNow();

    $invite($pip, $pond, "fir-$suffix@example.com", []);
    $fir = $address();
    $good = $last()->good();
    $page = $staff($gus, $pond, 'askRemove', [$row($pip->email)])->call('remove');
    $results['one removed from the staff is said in its head, and whoever is invited after them has the focus'] = preg_match('~^Removed Pip at \d\d:\d\d$~', $page->get('saved')) === 1 && $entryOf($pond, $pip) === null && $next($page) === "[data-mate='{$row($oak)}']";
    $results['one from staff since removed is over, and its owner is who to ask'] = $good && str_contains($says($browser()($fir)), "Pip's invite to Reed Bed has ended: an invite is good for 7 days, and can be canceled before then. Ask Gus to send a new one.");
    $pond->update(['owner_id' => $mallory->id]);
    $results['and one from whoever had the server before'] = str_contains($says($browser()($link)), "Gus's invite to Reed Bed has ended: an invite is good for 7 days, and can be canceled before then. Ask Mallory to send a new one.");
    $pond->update(['owner_id' => $gus->id]);
    $results['back with them, it is good again'] = str_starts_with((string) $to($browser()($link)), 'https://gate.test/');

    /* Taken up by one who has a user here -------------------------------------------------------------------------------------- */

    $invite($gus, $pond, $robin->email, []);
    $theirs = $address();
    $visit = $browser();
    $away = (string) $to($first = $visit($theirs));
    $results['whoever is known here is sent to log in, not to make an account'] = str_contains($away, 'login_hint=' . rawurlencode($robin->email)) && !str_contains($away, 'prompt=');
    [$list, $way] = $on($visit, $logIn($visit, $first, $robin->email));
    $results['one of us, who has everyone\'s list too, lands on their own'] = $way === ['/', '/invites/' . Str::afterLast($theirs, '/'), '/?list=yours'] && str_contains($says($list), "You're on the staff of Reed Bed Gus lets you read its console and figures.");
    $invite($gus, $pond, $pip->email, ['power']);
    $theirs = $last();
    $entry = Subuser::withoutEvents(fn () => Subuser::query()->create(['user_id' => $pip->id, 'server_id' => $pond->id, 'permissions' => [May::WebsocketConnect->value]]));
    $forget();
    $results['one put on the staff meanwhile stays as they are'] = $theirs->take($pip) && $entry->fresh()->permissions === [May::WebsocketConnect->value] && $theirs->fresh()->taken_by === $pip->id;
    $results['and it is taken up once'] = !$theirs->take($pip);

    /* Without the provider ------------------------------------------------------------------------------------------------------ */

    $schema::$on = false;
    config(['auth.disable_password_login' => false]);
    $yew = "yew-$suffix@example.com";
    $invite($gus, $pond, $yew, ['power']);
    $user = Invite::userOf($yew);
    $user && $keep($user);
    $sentTo = $user ? Notification::sent($user, AccountCreated::class)->count() : 0;
    $results['where nobody can make an account on the way, the panel makes theirs, and tells them'] = $user && $sentTo === 1 && !$entryOf($pond, $user) && $last()->good();
    $visit = $browser();
    $results['and the invite leads to its own log-in page'] = $to($visit($address())) === '/login' && $visit("$home/login")->getStatusCode() === 200;
    $schema::$on = true;
    config(['auth.disable_password_login' => true]);

    /* The page asked for before a log-in ------------------------------------------------------------------------------------------ */

    $visit = $browser();
    $console = "/server/$pond->uuid_short/staff";
    $asked = $visit($home . $console);
    $gate = $on($visit, $asked)[0];
    [$page, $way] = $on($visit, $logIn($visit, $visit("/auth/oauth/redirect/$provider"), $gus->email));
    $results['a screen asked for before a log-in is there after it, once'] = $way === ['/', $console] && $page->getStatusCode() === 200 && $on($visit, $visit("$home/"))[1] === [];

    /* Which company a page is from ------------------------------------------------------------------------------------------------- */

    $list = $visit("$home/");
    $results['the list and an invite say which company they are from, and a server\'s screen doesn\'t'] = str_ends_with($says(Str::before(Str::after($list->getContent(), '<footer class="lv-foot">'), '</footer>')), $company) && str_contains($stands->getContent(), 'class="lv-foot"') && !str_contains($page->getContent(), 'class="lv-foot"');
    $results['its number is on one line, with what it is, and its name leads to where it is'] = str_contains($list->getContent(), "org. no.\u{00A0}912\u{00A0}345\u{00A0}678") && str_contains($list->getContent(), '<a href="https://quack.host/terms-of-service/#1-who-we-are">QuackHost AS</a>');
    config(['livery.company' => null]);
    $results['without one, neither has the line'] = !str_contains($visit("$home/")->getContent(), 'lv-foot"');

    /* Forgotten -------------------------------------------------------------------------------------------------------------------- */

    $count = fn () => Invite::query()->where('server_id', $pond->id)->count();
    $all = $count();
    Invite::forget();
    $kept = $count();
    $one = $last()->id;
    Carbon::setTestNow(now()->addDays(31));
    Invite::forget();
    $left = Invite::query()->where('server_id', $pond->id)->pluck('ended_at', 'id');
    Carbon::setTestNow(now()->addDays(7));
    Invite::forget();
    $results['one that is over is kept a month, and then goes'] = $kept === $all && $all > 5 && $left->has($one) && $left->filter()->isEmpty() && $count() === 0;
    Carbon::setTestNow();
    $forget();
    $results['nothing logged an error'] = $logged === [];
} catch (Throwable $e) {
    $results['the run stopped: ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine()] = false;
} finally {
    Carbon::setTestNow();
    $forget();
    foreach (array_reverse($made) as $model) {
        if ($model instanceof Server) {
            Invite::query()->where('server_id', $model->id)->delete();
            Subuser::query()->where('server_id', $model->id)->toBase()->delete();
            Allocation::where('server_id', $model->id)->update(['server_id' => null]);
        }
        if ($model instanceof User) {
            DB::table('livery_names')->where('user_id', $model->id)->delete();
            $model->syncRoles([]);
        }
        Illuminate\Database\Eloquent\Model::withoutEvents(fn () => $model->newQuery()->whereKey($model->getKey())->toBase()->delete());
    }
    Allocation::where('node_id', $node->id ?? 0)->delete();
}

foreach ($results as $name => $ok) {
    echo ($ok === true ? 'ok    ' : 'FAIL  ') . $name . (is_bool($ok) ? '' : ': ' . json_encode($ok, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . PHP_EOL;
}
foreach (array_slice(array_unique($logged), 0, 5) as $line) {
    echo "      $line" . PHP_EOL;
}
echo count(array_filter($results, fn (mixed $ok) => $ok === true)) . ' of ' . count($results) . PHP_EOL;
exit(array_filter($results, fn (mixed $ok) => $ok !== true) === [] ? 0 : 1);
