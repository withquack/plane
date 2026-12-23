<?php
// Runs Pelican's own way out to an account provider in the local panel, and checks what UnknownProvider does with a
// name the panel doesn't have: the login page, as for a provider that is turned off, with nothing in the log, while a
// provider that is there and turned on still sends the browser on to it. From .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/unknown-provider.php
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Extensions\OAuth\OAuthService;
use App\Extensions\OAuth\Schemas\OAuthSchema;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;

$provider = 'livery-test';

// A provider that is there and turned on, as login is on tarmac, which Socialite sends the browser out to.
$schema = new class($provider) extends OAuthSchema
{
    public function __construct(private string $id) {}

    public function getId(): string { return $this->id; }

    public function isEnabled(): bool { return true; }
};
app(OAuthService::class)->register($schema);
Socialite::extend($provider, fn () => new class(app('request'), 'quackplane', 'secret', '/') extends AbstractProvider
{
    protected function getAuthUrl($state) { return $this->buildAuthUrlFromBase('https://gate.test/authorize', $state); }

    protected function getTokenUrl() { return 'https://gate.test/token'; }

    protected function getUserByToken($token) { return []; }

    protected function mapUserToObject(array $user) { return new Laravel\Socialite\Two\User; }
});

$logged = [];
Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
    $logged[] = [$event->level, $event->message];
});
$errors = function () use (&$logged) {
    return array_filter($logged, fn ($line) => in_array($line[0], ['error', 'critical', 'alert', 'emergency'], true));
};

// One request from a browser with no cookies, handled as a fresh one would be.
$get = function (string $path) use ($app, $kernel) {
    $app['auth']->forgetGuards();
    $app['session']->forgetDrivers();
    $app->forgetInstance('session.store');
    Socialite::forgetDrivers();
    $request = Request::create($path, 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html']);
    $app->instance('request', $request);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return $response;
};
$path = fn (string $url) => '/' . trim((string) parse_url($url, PHP_URL_PATH), '/');
$goesTo = fn ($response, string $to) => $response->getStatusCode() === 302 && $path((string) $response->headers->get('Location')) === $path($to);

$results = [];
$unknown = 'nope' . bin2hex(random_bytes(3));
$results['a name the panel has no provider for goes to the login page, not a 500'] = $goesTo($get("/auth/oauth/redirect/$unknown"), route('auth.login'))
    && $goesTo($get('/auth/oauth/redirect/a.b'), route('auth.login'));
$results['and leaves nothing in the log'] = !$errors();
$results['as a provider that is there but turned off does'] = !app(OAuthService::class)->get('github')?->isEnabled()
    && $goesTo($get('/auth/oauth/redirect/github'), route('auth.login'));
$results['and as the way back with that name does'] = $goesTo($get("/auth/oauth/callback/$unknown?code=x&state=y"), route('auth.login'));
$out = $get("/auth/oauth/redirect/$provider");
$results['a provider that is there and turned on still sends the browser out to it'] = $out->getStatusCode() === 302
    && str_starts_with((string) $out->headers->get('Location'), 'https://gate.test/authorize');
$results['nothing logged an error'] = !$errors();
foreach ($results as $name => $ok) {
    echo ($ok === true ? 'ok    ' : 'FAIL  ') . $name . (is_bool($ok) ? '' : ': ' . json_encode($ok, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . PHP_EOL;
}
exit(array_filter($results, fn (mixed $ok) => $ok !== true) === [] ? 0 : 1);
