<?php
// Asks the local panel for its pages as a browser does, as if it were at an https address, with cookies of its own and
// with ones that a page on a customer's server could have set for the whole domain, and checks what HostCookies does:
// every cookie that says who is logged in goes out under a name no other address can set, a log-in kept in one still is
// one, and by any other name it is nobody's. From .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/host-cookies.php
// It leaves no user behind.
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
$_ENV['APP_URL'] = $_SERVER['APP_URL'] = 'https://panel.example.com';
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('https://panel.example.com/'));
$kernel->bootstrap();

use App\Models\User;
use App\Services\Users\UserCreationService;
use App\Services\Users\UserSessionService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use QuackHost\Livery\HostCookies;

// The pages are drawn as while Vite serves their styles, so it need not run.
$hot = tempnam(sys_get_temp_dir(), 'host-cookies-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Illuminate\Support\Facades\Vite::useHotFile($hot);
register_shutdown_function(fn () => @unlink($hot));
$sessions = sys_get_temp_dir() . '/host-cookies-' . Str::random(8);
mkdir($sessions);
config(['session.driver' => 'file', 'session.files' => $sessions]);

$user = app(UserCreationService::class)->handle(['username' => 'cookies' . Str::random(4), 'email' => 'cookies-' . Str::random(6) . '@example.com', 'password' => Str::random(32)]);
$user->forceFill(['timezone' => 'UTC'])->save();

// A browser's request with these cookies: where it is led, or the answer's number, who it was taken for, and what it is
// told to keep. What a browser is told to keep, it sends as it is.
$ask = function (array $cookies, string $path = '/profile') use ($app, $kernel) {
    Illuminate\Support\Facades\Context::flush();
    $app['auth']->forgetGuards();
    $app['session']->forgetDrivers();
    $app->forgetInstance('session.store');
    $app->forgetScopedInstances();
    app('cookie')->flushQueuedCookies();
    Illuminate\Support\Facades\Facade::clearResolvedInstance('filament');
    Illuminate\Support\Facades\Facade::clearResolvedInstance(Filament\Support\View\ViewManager::class);
    $request = Request::create("https://panel.example.com$path", 'GET', [], $cookies, [], ['HTTP_ACCEPT' => 'text/html']);
    $app->instance('request', $request);
    $response = $kernel->handle($request);
    $who = $app['auth']->guard()->user()?->id;
    $kernel->terminate($request, $response);
    $where = $response->headers->get('Location');

    return [$where === null ? $response->getStatusCode() : parse_url($where, PHP_URL_PATH), $who, collect($response->headers->getCookies())->keyBy(fn ($cookie) => $cookie->getName())];
};
$kept = fn ($set) => $set->reject(fn ($cookie) => $cookie->getExpiresTime() > 0 && $cookie->getExpiresTime() < time())->map(fn ($cookie) => $cookie->getValue())->all();

$results = [];
try {
    $results['the panel names its cookies so where it is at an https address'] = $kernel->hasMiddleware(HostCookies::class);

    // Logged in as Pelican's log-in does, remembered too, inside a request of the browser's.
    Illuminate\Support\Facades\Route::get('/host-cookies-test', function () use ($user) {
        auth()->guard()->login($user, true);

        return 'in';
    })->middleware('web');
    [, , $set] = $ask([], '/host-cookies-test');
    $names = $set->keys()->all();
    $remember = collect($names)->first(fn (string $name) => str_contains($name, 'remember_web_'));
    $session = '__Host-' . config('session.cookie');
    $device = '__Host-' . UserSessionService::cookieName();
    $results['a log-in is kept in a session, a remember cookie and a device of the panel\'s own: ' . implode(', ', array_map(fn (string $name) => Str::limit($name, 24), $names))] = str_starts_with((string) $remember, '__Host-remember_web_') && in_array($session, $names, true) && in_array($device, $names, true);
    $results['each goes out as a browser asks of such a name: for the whole site, for no other, over https; all but the one scripts read'] = $set->isNotEmpty()
        && $set->every(fn ($cookie, string $name) => $name === 'XSRF-TOKEN' || (str_starts_with($name, '__Host-') && preg_match('/; path=\/; secure(; httponly)?(; samesite=lax)?$/i', (string) $cookie) === 1 && !str_contains(strtolower((string) $cookie), 'domain=')))
        && $set->has('XSRF-TOKEN');

    $jar = $kept($set);
    $results['the browser that keeps them is logged in'] = array_slice($ask($jar), 0, 2) === [200, $user->id];
    $only = [$remember => $jar[$remember], $device => $jar[$device]];
    $results['by the remember cookie alone too, once its session is over'] = array_slice($ask($only), 0, 2) === [200, $user->id];

    // The same, by the names a page on another machine of the domain could set.
    $bare = fn (array $cookies) => collect($cookies)->mapWithKeys(fn (string $value, string $name) => [Str::after($name, '__Host-') => $value])->all();
    [$where, $who] = $ask($bare($jar));
    $results['by the names another address can set, it is nobody\'s'] = $who === null && $where !== 200;
    [$where, $who] = $ask($bare($only));
    $results['nor is a remember cookie somebody planted'] = $who === null && $where !== 200;

    $other = app(UserCreationService::class)->handle(['username' => 'planter' . Str::random(4), 'email' => 'planter-' . Str::random(6) . '@example.com', 'password' => Str::random(32)]);
    Illuminate\Support\Facades\Route::get('/host-cookies-planter', function () use ($other) {
        auth()->guard()->login($other, true);

        return 'in';
    })->middleware('web');
    $planted = $bare($kept($ask([], '/host-cookies-planter')[2]));
    $results['planted beside the browser\'s own, they change nothing'] = array_slice($ask($planted + $jar), 0, 2) === [200, $user->id] && array_slice($ask($jar + $planted), 0, 2) === [200, $user->id];

    // What the pages' own scripts write is still read.
    $ask($jar + ['lv_tz' => 'Europe/Oslo']);
    $results['what the pages\' own scripts write is still read'] = $user->fresh()->timezone === 'Europe/Oslo';

    // Logging out takes them away by the names they went out under.
    Illuminate\Support\Facades\Route::get('/host-cookies-out', function () {
        auth()->guard()->logout();
        session()->invalidate();

        return 'out';
    })->middleware('web');
    $gone = $ask($jar, '/host-cookies-out')[2]->filter(fn ($cookie) => $cookie->getExpiresTime() > 0 && $cookie->getExpiresTime() < time())->keys()->all();
    $results['logging out takes them away by the names they have'] = in_array($remember, $gone, true) && !array_filter($gone, fn (string $name) => !str_starts_with($name, '__Host-'));
    $results['and what is left of them logs nobody in'] = $ask($jar)[1] === null;
} catch (Throwable $exception) {
    $results['ran to the end, not stopped by ' . get_class($exception) . ': ' . $exception->getMessage() . ' at ' . basename($exception->getFile()) . ':' . $exception->getLine()] = false;
} finally {
    $app['auth']->forgetGuards();
    $user->delete();
    ($other ?? null)?->delete();
    array_map('unlink', glob("$sessions/*") ?: []);
    rmdir($sessions);
}
foreach ($results as $name => $ok) {
    echo ($ok === true ? 'ok    ' : 'FAIL  ') . $name . (is_bool($ok) ? '' : ': ' . json_encode($ok, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . PHP_EOL;
}
exit(array_filter($results, fn (mixed $ok) => $ok !== true) === [] ? 0 : 1);
