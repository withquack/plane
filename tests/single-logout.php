<?php
// Runs SingleLogout against a faked account provider (its own Ed25519 key, discovery and key set) in the local panel,
// and checks what it does: a log-in through the provider, and a log-in from the remember cookie after it, are noted
// beside the provider's session; the provider's logout token for that session ends both, their devices and the remember cookies;
// every other token is refused or ends nothing. From .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/single-logout.php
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
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use QuackHost\Livery\SingleLogout;

$provider = 'livery-test';
$issuer = 'https://gate.test/api/auth';
config(["services.$provider" => ['client_id' => 'quackplane', 'base_url' => $issuer]]);
$b64 = fn ($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
$pair = sodium_crypto_sign_keypair();
$jwt = function (array $claims, string $typ = 'logout+jwt', ?string $secret = null) use ($b64, $pair) {
    $signing = $b64(json_encode(['alg' => 'EdDSA', 'kid' => 'k1', 'typ' => $typ])) . '.' . $b64(json_encode($claims));

    return $signing . '.' . $b64(sodium_crypto_sign_detached($signing, $secret ?? sodium_crypto_sign_secretkey($pair)));
};
Http::fake([
    "$issuer/.well-known/openid-configuration" => Http::response(['issuer' => $issuer, 'jwks_uri' => "$issuer/jwks"]),
    "$issuer/jwks" => Http::response(['keys' => [['kty' => 'OKP', 'crv' => 'Ed25519', 'kid' => 'k1', 'x' => $b64(sodium_crypto_sign_publickey($pair))]]]),
]);
Cache::flush();

$sub = 'test-sub-' . bin2hex(random_bytes(4));
$sid = 'test-sid-' . bin2hex(random_bytes(4));
$logout = fn ($extra = []) => array_merge(['iss' => $issuer, 'aud' => 'quackplane', 'sub' => $sub, 'sid' => $sid, 'iat' => time(), 'exp' => time() + 120,
    'jti' => bin2hex(random_bytes(8)), 'events' => ['http://schemas.openid.net/event/backchannel-logout' => new stdClass]], $extra);

// Socialite's provider for the test, holding the user Pelican's callback would just have read from the ID token.
Socialite::extend($provider, fn () => new class(request(), 'quackplane', 'secret', '/') extends AbstractProvider
{
    protected function getAuthUrl($state) { return ''; }

    protected function getTokenUrl() { return ''; }

    protected function getUserByToken($token) { return []; }

    protected function mapUserToObject(array $user) { return (new Laravel\Socialite\Two\User)->setRaw($user)->map(['id' => $user['sub']]); }

    public function user() { throw new RuntimeException('the code would be traded a second time'); }
});
$read = Socialite::driver($provider);
(function ($user) {
    $this->user = $user;
})->call($read, (new Laravel\Socialite\Two\User)->setRaw(['sub' => $sub, 'sid' => $sid]));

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
$key = 'livery.logout.' . $provider . '.' . hash('sha256', $sid);
$results = [];
$user = app(UserCreationService::class)->handle(['username' => 'singlelogout' . bin2hex(random_bytes(3)), 'email' => 'single-logout-' . bin2hex(random_bytes(3)) . '@example.com', 'oauth' => [$provider => $sub]]);
$user->forceFill(['remember_token' => 'before'])->save();
$handler = $app['session']->driver()->getHandler();

try {
    // Logged in by the provider's callback: the session is noted beside the provider's, and kept in the cookie.
    $first = $visit("/auth/oauth/callback/$provider");
    event(new Login('web', $user, true));
    $cookie = Cookie::queued('livery_login');
    $results["a log-in through the provider notes the panel's session beside the provider's"] = Cache::get($key) === [$first];
    $results['and keeps the provider and its session in a cookie, as long as the remember cookie'] = $cookie
        && json_decode($cookie->getValue(), true) === ['provider' => $provider, 'sid' => $sid] && $cookie->getExpiresTime() > time() + 86400 * 300;
    Cookie::unqueue('livery_login');

    // A day later the panel's session has run out, and the remember cookie logs the browser in again.
    $second = $visit('/', ['livery_login' => $cookie->getValue()]);
    event(new Login('web', $user, true));
    $results['a log-in from the remember cookie is noted beside it too'] = Cache::get($key) === [$first, $second];
    $visit('/');
    event(new Login('web', $user, true));
    $results['a log-in with no cookie notes nothing'] = Cache::get($key) === [$first, $second];

    foreach ([$first, $second] as $id) {
        $handler->write($id, serialize(['login_web_test' => $user->id]));
    }
    $alive = fn () => $handler->read($first) !== '' && $handler->read($second) !== '';
    // Pelican lists a device for each of the three log-ins.
    $devices = fn (array $ids) => $user->sessions()->whereIn('session_id', $ids)->count();
    $listed = $devices([$first, $second]) === 2 && $user->sessions()->count() === 3;
    $post = function (string $token, ?string $to = null) use ($kernel, $app, $provider) {
        $request = Request::create($to ?? "/livery/logout/$provider", 'POST', ['logout_token' => $token], [], [], ['HTTP_ACCEPT' => 'application/json']);
        $app->instance('request', $request);

        return $kernel->handle($request);
    };
    $refused = fn (string $token) => $post($token)->getStatusCode() === 400 && $alive() && $user->fresh()->remember_token === 'before';

    $results['a provider the panel does not have is not found'] = $post($jwt($logout()), '/livery/logout/nobody')->getStatusCode() === 404;
    $results['an ID token is not taken for a logout token'] = $refused($jwt($logout(), 'JWT'));
    $results['a logout token for another client, from another issuer, or expired, is refused'] = $refused($jwt($logout(['aud' => 'client-portal'])))
        && $refused($jwt($logout(['iss' => 'https://evil.test/api/auth']))) && $refused($jwt($logout(['exp' => time() - 3600])));
    $results['a logout token with a nonce, or without the logout event or a session, is refused'] = $refused($jwt($logout(['nonce' => 'n'])))
        && $refused($jwt($logout(['events' => ['other' => new stdClass]]))) && $refused($jwt(array_diff_key($logout(), ['sid' => 0])));
    $results['a logout token signed by another key is refused'] = $refused($jwt($logout(), 'logout+jwt', sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair())))
        && $refused('not-a-token');

    $answer = $post($jwt($logout()));
    $results['the logout token for the session is answered 200, no-store, with no cookie'] = $answer->getStatusCode() === 200
        && str_contains((string) $answer->headers->get('Cache-Control'), 'no-store') && count($answer->headers->getCookies()) === 0;
    $results['it ends both panel sessions noted beside it'] = $handler->read($first) === '' && $handler->read($second) === '' && !Cache::has($key);
    $results['and their devices, so a request under way brings neither back, and no other'] = $listed && $devices([$first, $second]) === 0 && $user->sessions()->count() === 1;
    $results['and the remember cookies, as logging out here does'] = $user->fresh()->remember_token !== 'before';
    $results['the same token again is answered 200 and does nothing more'] = $post($jwt($logout()))->getStatusCode() === 200;
} finally {
    $user->delete();
    Cache::flush();
}
foreach ($results as $name => $ok) {
    echo ($ok === true ? 'ok    ' : 'FAIL  ') . $name . (is_bool($ok) ? '' : ': ' . json_encode($ok, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . PHP_EOL;
}
exit(array_filter($results, fn (mixed $ok) => $ok !== true) === [] ? 0 : 1);
