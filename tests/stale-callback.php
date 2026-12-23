<?php
// Runs Pelican's own OAuth callback in the local panel with a faked account provider, and checks what StaleCallback
// does when the callback comes a second time for one log-in: the browser that logged in goes on to the panel, one that
// is not logged in is sent to log in again and stays on the login page, the log gets a notice and not an error, and any
// other failure in the callback is still a 500. From .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/stale-callback.php
// It leaves no user behind.
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Extensions\OAuth\OAuthService;
use App\Extensions\OAuth\Schemas\OAuthSchema;
use App\Services\Users\UserCreationService;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;

// The pages are drawn as while Vite serves their styles, so it need not run.
$hot = tempnam(sys_get_temp_dir(), 'stale-callback-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Illuminate\Support\Facades\Vite::useHotFile($hot);
register_shutdown_function(fn () => @unlink($hot));

$provider = 'livery-test';
$sub = 'test-sub-' . bin2hex(random_bytes(4));

// The provider, as Pelican knows it, the only way in, as login is on tarmac.
$schema = new class($provider) extends OAuthSchema
{
    public function __construct(private string $id) {}

    public function getId(): string { return $this->id; }

    public function isEnabled(): bool { return true; }
};
$others = app(OAuthService::class)->getEnabled();
app(OAuthService::class)->register($schema);
config(['auth.disable_password_login' => true]);

// The generic OpenID Connect provider's own exception for a state it turns away, which is not Socialite's kind. The
// provider is in tarmac's image, not in this panel, so the class is made here as it is there.
if (!class_exists('SocialiteProviders\OIDC\InvalidStateException')) {
    eval('namespace SocialiteProviders\OIDC; class InvalidStateException extends \InvalidArgumentException {}');
}

// And as Socialite knows it: Socialite's own state check, then a code traded for the account without going anywhere.
// The code "boom" fails as a provider that is down would, and "oidc" is turned away as tarmac's provider turns away a
// state.
Socialite::extend($provider, fn () => new class(app('request'), 'quackplane', 'secret', '/') extends AbstractProvider
{
    public function user()
    {
        if ($this->request->input('code') === 'oidc') {
            throw new SocialiteProviders\OIDC\InvalidStateException('Callback: invalid state.', 401);
        }

        return parent::user();
    }

    protected function getAuthUrl($state) { return $this->buildAuthUrlFromBase('https://gate.test/authorize', $state); }

    protected function getTokenUrl() { return 'https://gate.test/token'; }

    public function getAccessTokenResponse($code)
    {
        if ($code === 'boom') {
            throw new RuntimeException('the provider is down');
        }

        return ['access_token' => 'token-' . $code];
    }

    protected function getUserByToken($token) { return ['sub' => $GLOBALS['sub']]; }

    protected function mapUserToObject(array $user) { return (new Laravel\Socialite\Two\User)->setRaw($user)->map(['id' => $user['sub']]); }
});

$logged = [];
Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
    $logged[] = [$event->level, $event->message];
});

// What one request leaves behind in the process, which a request of its own would not have: who is logged in, the
// session the guard reads it from, and the cookies queued for the answer, such as the remember cookie.
$forget = function () use ($app) {
    $app['auth']->forgetGuards();
    $app['session']->forgetDrivers();
    $app->forgetInstance('session.store');
    foreach ($app['cookie']->getQueuedCookies() as $cookie) {
        $app['cookie']->unqueue($cookie->getName(), $cookie->getPath());
    }
    Socialite::forgetDrivers();
};

// A browser: its cookies, kept from one answer to the next, and each request handled as a fresh one would be.
$browser = function () use ($app, $kernel, $forget) {
    $jar = [];

    return function (string $path) use ($app, $kernel, $forget, &$jar) {
        $forget();
        $request = Request::create($path, 'GET', [], $jar, [], ['HTTP_ACCEPT' => 'text/html']);
        $app->instance('request', $request);
        $response = $kernel->handle($request);
        foreach ($response->headers->getCookies() as $cookie) {
            $jar[$cookie->getName()] = $cookie->getValue();
        }
        $kernel->terminate($request, $response);

        return $response;
    };
};
$path = fn (string $url) => '/' . trim((string) parse_url($url, PHP_URL_PATH), '/');
$goesTo = fn ($response, string $to) => $response->getStatusCode() === 302 && $path((string) $response->headers->get('Location')) === $path($to);
$errors = function () use (&$logged) {
    return array_filter($logged, fn ($line) => in_array($line[0], ['error', 'critical', 'alert', 'emergency'], true));
};

$user = app(UserCreationService::class)->handle(['username' => 'stalecallback' . bin2hex(random_bytes(3)), 'email' => 'stale-callback-' . bin2hex(random_bytes(3)) . '@example.com', 'oauth' => [$provider => $sub]]);
$results = [];

try {
    // The iPhone's evening: off to the provider, back with a code, and back again a second later with another code
    // for the same state.
    $phone = $browser();
    $away = $phone("/auth/oauth/redirect/$provider");
    parse_str((string) parse_url((string) $away->headers->get('Location'), PHP_URL_QUERY), $sent);
    $state = $sent['state'] ?? '';
    $results['the panel sends the browser to the provider with a state'] = $away->getStatusCode() === 302 && $state !== '';
    $first = $phone("/auth/oauth/callback/$provider?code=one&state=$state");
    $results['the first way back logs in and goes to the panel'] = $goesTo($first, '/') && $phone('/')->getStatusCode() === 200;
    $logged = [];
    $second = $phone("/auth/oauth/callback/$provider?code=two&state=$state");
    $results['the second, its state used, goes on to the panel as well, not a 500'] = $goesTo($second, '/');
    $results['and the log has a notice for it, not an error'] = !$errors() && in_array('notice', array_column($logged, 0), true);
    $results['so does a reload of either'] = $goesTo($phone("/auth/oauth/callback/$provider?code=one&state=$state"), '/');
    $results["and so does the OpenID Connect provider's own kind of refusal"] = $goesTo($phone("/auth/oauth/callback/$provider?code=oidc&state=$state"), '/');

    // Another browser, not logged in, with a way back that was never its own.
    $other = $browser();
    $logged = [];
    $stale = $other("/auth/oauth/callback/$provider?code=three&state=$state");
    $results['a browser not logged in is sent to the login page instead'] = $goesTo($stale, route('auth.login')) && !$errors()
        && $goesTo($browser()("/auth/oauth/callback/$provider?code=oidc&state=$state"), route('auth.login'));
    $login = $other('/login');
    // Filament fetches the page's notifications once it has drawn, from the session's mailbox, which is read here.
    $notifications = json_encode(app(NotificationMailbox::class)->pull());
    $results['which stays, rather than going straight back to the provider, and says to log in again'] = $login->getStatusCode() === 200
        && str_contains($notifications, 'Log in again');

    // Anything else that goes wrong on the way back is not taken for a used state.
    $broken = $browser();
    $away = $broken("/auth/oauth/redirect/$provider");
    parse_str((string) parse_url((string) $away->headers->get('Location'), PHP_URL_QUERY), $sent);
    $logged = [];
    $results['a provider that fails is still a 500, and logged as an error'] = $broken("/auth/oauth/callback/$provider?code=boom&state={$sent['state']}")->getStatusCode() === 500
        && $errors();
} finally {
    $forget();
    $user->delete();
}
$results['nothing else was let in as the only way in'] = $others === [];
foreach ($results as $name => $ok) {
    echo ($ok === true ? 'ok    ' : 'FAIL  ') . $name . (is_bool($ok) ? '' : ': ' . json_encode($ok, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . PHP_EOL;
}
exit(array_filter($results, fn (mixed $ok) => $ok !== true) === [] ? 0 : 1);
