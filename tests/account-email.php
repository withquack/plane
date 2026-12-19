<?php
// Runs AccountEmail against a faked account provider (its own Ed25519 key, discovery and key set) in the local panel, and
// checks what it does: the provider's account token gives the user its account's new address, as a log-in through the
// provider does, and every other token is refused or changes nothing. From .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/account-email.php
// It leaves no user behind.
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Models\User;
use App\Services\Users\UserCreationService;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;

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
    $refused = fn (string $jwt) => $post($jwt)->getStatusCode() === 400 && $now() === $old;

    $results['a provider the panel does not have is not found'] = $post($jwt($token()), '/livery/account/nobody')->getStatusCode() === 404;
    $results['neither an ID token nor a logout token is taken for an account token'] = $refused($jwt($token(), 'JWT')) && $refused($jwt($token(), 'logout+jwt'));
    $results['an account token for another client, from another issuer, or expired, is refused'] = $refused($jwt($token(['aud' => 'client-portal'])))
        && $refused($jwt($token(['iss' => 'https://evil.test/api/auth']))) && $refused($jwt($token(['exp' => time() - 3600])));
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
    $logIn($callback, ['email' => "later-$mark@example.com", 'email_verified' => true]);
    $results['a log-in through the provider brings the address up to date'] = $now() === "later-$mark@example.com";
} finally {
    $user->delete();
    $other->delete();
    Cache::flush();
}
foreach ($results as $name => $ok) {
    echo ($ok ? 'ok    ' : 'FAIL  ') . $name . PHP_EOL;
}
exit(in_array(false, $results, true) ? 1 : 0);
