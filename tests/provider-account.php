<?php
// Runs ProviderAccount against a faked account provider (its own Ed25519 key, discovery and key set) in the local panel,
// and checks what it does with the provider's account tokens: a changed account gives its user the new address and name, as
// a log-in through the provider does; one its owner took back from somebody else loses every way in that doesn't go by the
// account: its SFTP password, its keys, of which their page then says which they were and why, the panel's own passkeys and
// any other provider's account; a first log-in never takes a user from another account there; one asked about is answered
// with its servers; a deleted one goes, with its places as staff, unless it owns a server or is an admin's; and every other
// token is refused or changes nothing. And that a panel without password log-in has no passkeys of its own. From
// .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/provider-account.php
// It leaves no user, node, egg or server behind.
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Jobs\RevokeSftpAccessJob;
use App\Models\Allocation;
use App\Models\ApiKey;
use App\Models\Egg;
use App\Models\Node;
use App\Models\Role;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use App\Models\UserSSHKey;
use App\Services\Users\UserCreationService;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use QuackHost\Livery\Email;
use QuackHost\Livery\Keys;
use QuackHost\Livery\People;

$provider = 'livery-test';
$issuer = 'https://gate.test/api/auth';
config(["services.$provider" => ['client_id' => 'quackplane', 'base_url' => $issuer]]);
$b64 = fn ($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
$pair = sodium_crypto_sign_keypair();
$jwt = function (array $claims, string $typ = 'account+jwt', ?string $secret = null) use ($b64, $pair) {
    $signing = $b64(json_encode(['alg' => 'EdDSA', 'kid' => 'k1', 'typ' => $typ])) . '.' . $b64(json_encode($claims));

    return $signing . '.' . $b64(sodium_crypto_sign_detached($signing, $secret ?? sodium_crypto_sign_secretkey($pair)));
};
Http::fake([
    "$issuer/.well-known/openid-configuration" => Http::response(['issuer' => $issuer, 'jwks_uri' => "$issuer/jwks"]),
    "$issuer/jwks" => Http::response(['keys' => [['kty' => 'OKP', 'crv' => 'Ed25519', 'kid' => 'k1', 'x' => $b64(sodium_crypto_sign_publickey($pair))]]]),
]);
Cache::flush();

$sub = 'test-sub-' . bin2hex(random_bytes(4));
$mark = bin2hex(random_bytes(3));
$token = fn ($extra = []) => array_merge(['iss' => $issuer, 'aud' => 'quackplane', 'sub' => $sub, 'iat' => time(), 'exp' => time() + 120, 'jti' => bin2hex(random_bytes(8)),
    'events' => ['https://quack.host/events/account-changed' => new stdClass], 'email' => "new-$mark@example.com", 'email_verified' => true, 'name' => 'Gus'], $extra);

// Socialite's provider for the test, holding the user Pelican's callback would just have read from the ID token.
Socialite::extend($provider, fn () => new class(request(), 'quackplane', 'secret', '/') extends AbstractProvider
{
    protected function getAuthUrl($state) { return ''; }

    protected function getTokenUrl() { return ''; }

    protected function getUserByToken($token) { return []; }

    protected function mapUserToObject(array $user) { return (new Laravel\Socialite\Two\User)->setRaw($user)->map(['id' => $user['sub']]); }

    public function user() { throw new RuntimeException('the code would be traded a second time'); }
});
$read = fn (array $claims) => (function ($user) {
    $this->user = $user;
})->call(Socialite::driver($provider), (new Laravel\Socialite\Two\User)->setRaw(['sub' => $sub, ...$claims]));

// A browser's request at an address, with a session of its own and the cookies given, as the panel's middleware leaves it.
$visit = function (string $path, array $cookies = []) use ($app) {
    $request = Request::create($path, 'GET', [], $cookies);
    $request->setRouteResolver(fn () => $app['router']->getRoutes()->match($request));
    $session = $app['session']->driver();
    $session->setId(Str::random(40));
    $session->start();
    $request->setLaravelSession($session);
    $app->instance('request', $request);

    return $session->getId();
};
$make = fn (string $name, array $extra = []) => app(UserCreationService::class)->handle(['username' => "$name$mark", 'email' => "$name-$mark@example.com", ...$extra]);
$results = [];
$user = $make('accountemail', ['oauth' => [$provider => $sub]]);
$other = $make('other');
$now = fn () => $user->fresh()->email;

try {
    $post = function (string $token, ?string $to = null) use ($kernel, $app, $provider) {
        $request = Request::create($to ?? "/livery/account/$provider", 'POST', ['account_token' => $token], [], [], ['HTTP_ACCEPT' => 'application/json']);
        $app->instance('request', $request);

        return $kernel->handle($request);
    };
    $old = $now();
    $results['someone the panel was never told the name of goes by their username'] = People::name($user->fresh()) === "accountemail$mark";
    $refused = fn (string $jwt) => $post($jwt)->getStatusCode() === 400 && $now() === $old;

    $results['a provider the panel does not have is not found'] = $post($jwt($token()), '/livery/account/nobody')->getStatusCode() === 404;
    $results['neither an ID token nor a logout token is taken for an account token'] = $refused($jwt($token(), 'JWT')) && $refused($jwt($token(), 'logout+jwt'));
    $results['an account token for another client, from another issuer, or expired, is refused'] = $refused($jwt($token(['aud' => 'client-portal'])))
        && $refused($jwt($token(['iss' => 'https://evil.test/api/auth']))) && $refused($jwt($token(['exp' => time() - 3600])));
    $results['so is one with an event the panel does not know, or with two'] = $refused($jwt($token(['events' => ['https://quack.host/events/account-sold' => new stdClass]])))
        && $refused($jwt($token(['events' => ['https://quack.host/events/account-changed' => new stdClass, 'https://quack.host/events/account-deleted' => new stdClass]])));
    $results['one with an address not confirmed, or none, or without its event or account, is refused'] = $refused($jwt($token(['email_verified' => false])))
        && $refused($jwt(array_diff_key($token(), ['email_verified' => 0]))) && $refused($jwt($token(['email' => 'nobody'])))
        && $refused($jwt($token(['events' => new stdClass]))) && $refused($jwt(array_diff_key($token(), ['sub' => 0])));
    $results['one signed by another key is refused'] = $refused($jwt($token(), 'account+jwt', sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair())))
        && $refused('not-a-token');

    $users = User::count();
    $results['one for an account nobody here logs in with is answered 200, and makes no user'] = $post($jwt($token(['sub' => "other-$sub"])))->getStatusCode() === 200
        && $now() === $old && User::count() === $users;
    $results["another user's address is left theirs, whatever its case, with 200"] = $post($jwt($token(['email' => "OTHER-$mark@example.com"])))->getStatusCode() === 200
        && $now() === $old && $other->fresh()->email === "other-$mark@example.com";

    $answer = $post($jwt($token(['email' => "New-$mark@Example.com"])));
    $results['the right one is answered 200, no-store, with no cookie'] = $answer->getStatusCode() === 200
        && str_contains((string) $answer->headers->get('Cache-Control'), 'no-store') && count($answer->headers->getCookies()) === 0;
    $results['and gives the user the new address, in lowercase, with the account still theirs'] = $now() === "new-$mark@example.com"
        && $user->fresh()->oauth[$provider] === $sub && $user->fresh()->username === "accountemail$mark";
    $results['and the name on the account, kept beside their username'] = People::name($user->fresh()) === 'Gus' && People::names([$user, $other, null]) === [$user->id => 'Gus', $other->id => "other$mark"];

    // A token that never came: the next log-in through the provider brings the address all the same.
    $logIn = function (string $path, array $claims) use ($visit, $read, $user) {
        $read($claims);
        $visit($path);
        event(new Login('web', $user->fresh(), true));
    };
    $callback = "/auth/oauth/callback/$provider";
    $logIn($callback, ['email' => "later-$mark@example.com", 'email_verified' => false]);
    $results['a log-in with an address not confirmed changes nothing'] = $now() === "new-$mark@example.com";
    $logIn('/', ['email' => "later-$mark@example.com", 'email_verified' => true]);
    $results['nor does one that is not from the provider'] = $now() === "new-$mark@example.com";
    $logIn($callback, ['email' => "later-$mark@example.com", 'email_verified' => true, 'name' => 'Gus the Goose']);
    $results['a log-in through the provider brings the address and the name up to date'] = $now() === "later-$mark@example.com" && People::name($user) === 'Gus the Goose';

    // Pelican's first log-in, linked by email: to someone with no account at the provider yet, and to someone with one.
    $link = function (User $whose, string $to) use ($visit, $app, $callback, $provider) {
        $visit($callback);
        $app['auth']->forgetGuards();
        try {
            $whose->fresh()->update(['oauth' => [$provider => $to]]);
        } catch (Illuminate\Http\Exceptions\HttpResponseException $e) {
            return $e->getResponse()->headers->get('Location');
        }

        return null;
    };
    $results['a first log-in takes the user with its email'] = $link($other, "first-$sub") === null && $other->fresh()->oauth[$provider] === "first-$sub";
    $results['but not from another account at the provider: it goes back to the login page'] = $link($user, "thief-$sub") === route('auth.login')
        && $user->fresh()->oauth[$provider] === $sub;

    // Asked about, and then deleted. The user owns one server here and is staff on another's.
    $event = fn (string $name, array $extra = []) => array_diff_key($token(['events' => ["https://quack.host/events/account-$name" => new stdClass], ...$extra]), ['email' => 0, 'email_verified' => 0, 'name' => 0]);
    $ask = fn (array $extra = []) => json_decode((string) $post($jwt($event('asked', $extra)))->getContent(), true);
    $results['an account with no server here has none, as has one nobody here logs in with'] = $ask() === ['owns' => [], 'staffOn' => []] && $ask(['sub' => "other-$sub"]) === ['owns' => [], 'staffOn' => []];
    $node = Node::factory()->create(['name' => "account-$mark"]);
    $egg = Egg::query()->firstOrFail();
    $serve = function (User $owner, string $name) use ($node, $egg) {
        $allocation = Allocation::factory()->create(['node_id' => $node->id]);

        return Server::factory()->create(['owner_id' => $owner->id, 'node_id' => $node->id, 'allocation_id' => $allocation->id, 'egg_id' => $egg->id, 'name' => $name]);
    };
    $own = $serve($user, 'Creative Flock');
    $pond = $serve($other, 'The Pond');
    Subuser::factory()->create(['user_id' => $user->id, 'server_id' => $pond->id, 'permissions' => ['websocket.connect']]);
    $results['one with both is answered with their names'] = $ask() === ['owns' => ['Creative Flock'], 'staffOn' => ['The Pond']];
    $results['one that owns a server is not deleted, and keeps its place as staff'] = $post($jwt($event('deleted')))->getStatusCode() === 409 && $user->fresh() && Subuser::where('user_id', $user->id)->count() === 1;

    // Taken back from somebody else: every way in that doesn't go by the account goes, and nothing of anyone else's.
    Bus::fake([RevokeSftpAccessJob::class, Email::class]);
    $keysOf = fn (User $whose) => [ApiKey::where('user_id', $whose->id)->count(), $whose->sshKeys()->count(), $whose->passkeys()->count(), count($whose->fresh()->oauth ?? [])];
    foreach ([$user, $other] as $whose) {
        $whose->forceFill(['password' => Hash::make('honk honk honk')])->save();
        foreach ([ApiKey::TYPE_ACCOUNT, ApiKey::TYPE_APPLICATION] as $type) {
            ApiKey::factory()->create(['user_id' => $whose->id, 'key_type' => $type, 'memo' => $type === ApiKey::TYPE_ACCOUNT ? 'Discord bot' : 'Of the admin side']);
        }
        UserSSHKey::factory()->create(['user_id' => $whose->id]);
        $whose->passkeys()->forceCreate(['user_id' => $whose->id, 'name' => 'Phone', 'credential_id' => Str::random(40), 'credential' => []]);
        $whose->fresh()->update(['oauth' => [...($whose->fresh()->oauth ?? []), 'discord' => "discord-$whose->id"]]);
    }
    $opens = fn (User $whose) => Hash::check('honk honk honk', $whose->fresh()->password);
    DB::table('livery_sftp')->insert([['user_id' => $user->id, 'at' => now()], ['user_id' => $other->id, 'at' => now()]]);
    $post($jwt($token(['email' => "later-$mark@example.com"])));
    $results['a change that is only a change leaves the SFTP password, the keys and the rest'] = $opens($user) && $keysOf($user) === [2, 1, 1, 2];
    $back = $token(['email' => "back-$mark@example.com", 'taken_back' => time() - 3600]);
    $status = $post($jwt($back))->getStatusCode();
    $results['one taken back from somebody else has the new address, and no SFTP password, API key, SSH key or passkey any more'] = $status === 200 && $now() === "back-$mark@example.com"
        && !$opens($user) && array_slice($keysOf($user), 0, 3) === [0, 0, 0];
    $results['Settings says of its SFTP password that there is none, and of nobody else\'s'] = DB::table('livery_sftp')->whereIn('user_id', [$user->id, $other->id])->pluck('user_id')->all() === [$other->id];
    $results['nor is it logged in to with any other provider, only with this one'] = $user->fresh()->oauth === [$provider => $sub];
    Bus::assertDispatched(RevokeSftpAccessJob::class, fn ($job) => $job->user === $user->uuid);
    $results['what they own and are staff on stays, and nobody else loses a key'] = $own->fresh() && Subuser::where('user_id', $user->id)->count() === 1 && $opens($other) && $keysOf($other) === [2, 1, 1, 2];
    $results['told again, it is answered 200 again'] = $post($jwt($back))->getStatusCode() === 200 && $keysOf($user) === [0, 0, 0, 1];
    $results['the page of their API keys says which went, not those of the admin side'] = str_contains(Keys::gone($user), 'It was Discord bot. What used it has stopped');
    $why = function (mixed $why) use ($user, $post, $jwt, $token, $mark) {
        ApiKey::factory()->create(['user_id' => $user->id, 'key_type' => ApiKey::TYPE_ACCOUNT]);
        $status = $post($jwt($token(['email' => "back-$mark@example.com", 'taken_back' => time(), 'why' => $why])))->getStatusCode();

        return [$status, DB::table('livery_gone_keys')->where('user_id', $user->id)->value('why')];
    };
    $results['and why, as the provider says it, or that there was a doubt where it says nothing this panel knows'] = array_map($why, ['taken-back', 'deleted', 'doubt', 'moved', ['deleted'], null])
        === [[200, 'taken-back'], [200, 'deleted'], [200, 'doubt'], [200, 'doubt'], [200, 'doubt'], [200, 'doubt']];
    foreach ([ApiKey::where('user_id', $other->id), UserSSHKey::where('user_id', $other->id), $other->passkeys()] as $made) {
        $made->get()->each->delete();
    }
    $own->delete();

    $user->syncRoles(Role::getRootAdmin());
    $results["an admin's is neither answered nor deleted"] = $post($jwt($event('asked')))->getStatusCode() === 403 && $post($jwt($event('deleted')))->getStatusCode() === 403 && $user->fresh() !== null;
    $user->syncRoles([]);

    $results['nothing is deleted by a token for another client, or typed as another'] = $post($jwt($event('deleted', ['aud' => 'client-portal'])))->getStatusCode() === 400
        && $post($jwt($event('deleted'), 'logout+jwt'))->getStatusCode() === 400 && $user->fresh() !== null;
    $results['a deleted one goes, with its places as staff and its name'] = $post($jwt($event('deleted')))->getStatusCode() === 200 && $user->fresh() === null
        && Subuser::where('user_id', $user->id)->count() === 0 && DB::table('livery_names')->where('user_id', $user->id)->count() === 0
        && $pond->fresh() !== null && $other->fresh() !== null;
    $results['and the same again is answered 200 and does nothing more'] = $post($jwt($event('deleted')))->getStatusCode() === 200;

    // Logging in is the provider's where the panel takes no password, and so is every passkey.
    $ways = function (bool $password) use ($app, $kernel, $other) {
        config(['auth.disable_password_login' => !$password]);
        $said = [];
        foreach (['/passkeys/login/options' => null, '/user/passkeys/options' => $other] as $path => $who) {
            $app['auth']->forgetGuards();
            $app['session']->forgetDrivers();
            $app->forgetInstance('session.store');
            $who && $app['auth']->guard()->setUser($who);
            $request = Request::create($path, 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
            $app->instance('request', $request);
            $said[] = $kernel->handle($request)->getStatusCode();
        }
        $app['auth']->forgetGuards();

        return $said;
    };
    $results['a panel with password log-in has passkeys, to log in with and to make'] = $ways(true) === [200, 200];
    $results['one without has neither'] = $ways(false) === [404, 404];
} finally {
    Server::whereIn('owner_id', [$user->id, $other->id])->get()->each->delete();
    foreach (Node::where('name', "account-$mark")->get() as $node) {
        Allocation::where('node_id', $node->id)->delete();
        $node->delete();
    }
    $user->fresh()?->delete();
    $other->fresh()?->delete();
    Cache::flush();
}
foreach ($results as $name => $ok) {
    echo ($ok === true ? 'ok    ' : 'FAIL  ') . $name . (is_bool($ok) ? '' : ': ' . json_encode($ok, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . PHP_EOL;
}
exit(array_filter($results, fn (mixed $ok) => $ok !== true) === [] ? 0 : 1);
