<?php
// Runs Pelican's server panel's own profile, /server/profile, in the local panel, and checks what ServerProfile does with
// it: the app's profile, with what was asked of it, not a 500, and the app's profile itself still there. From
// .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/server-profile.php
// It leaves no user behind.
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Models\User;
use App\Services\Users\UserCreationService;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

// The pages are drawn as while Vite serves their styles, so it need not run.
$hot = tempnam(sys_get_temp_dir(), 'server-profile-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Illuminate\Support\Facades\Vite::useHotFile($hot);
register_shutdown_function(fn () => @unlink($hot));

$logged = [];
Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
    $logged[] = [$event->level, $event->message];
});
$errors = fn () => array_filter($logged, fn ($line) => in_array($line[0], ['error', 'critical', 'alert', 'emergency'], true));

$user = app(UserCreationService::class)->handle(['username' => 'serverprofile' . Str::random(4), 'email' => 'server-profile-' . Str::random(6) . '@example.com', 'password' => Str::random(32)]);

// One request from that user's browser, handled as a fresh one would be.
$get = function (string $path) use ($app, $kernel, $user) {
    $app['auth']->forgetGuards();
    $app['session']->forgetDrivers();
    $app->forgetInstance('session.store');
    $app['auth']->guard()->setUser($user);
    $request = Request::create($path, 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html']);
    $app->instance('request', $request);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return $response;
};
$to = fn ($response) => $response->getStatusCode() === 302 ? (string) parse_url((string) $response->headers->get('Location'), PHP_URL_PATH) . '?' . (string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY) : 'none';

$results = [];
try {
    $results['the server panel\'s profile goes to the app\'s, not a 500'] = $to($get('/server/profile')) === '/profile?';
    $results['with the tab it was asked for'] = urldecode($to($get('/server/profile?tab=api-keys::data::tab'))) === '/profile?tab=api-keys::data::tab';
    $results['and the app\'s profile is still there'] = $get('/profile')->getStatusCode() === 200;
    $results['nothing logged an error'] = !$errors();
} finally {
    $app['auth']->forgetGuards();
    $user->delete();
}
foreach ($results as $name => $ok) {
    echo ($ok === true ? 'ok    ' : 'FAIL  ') . $name . (is_bool($ok) ? '' : ': ' . json_encode($ok, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . PHP_EOL;
}
exit(array_filter($results, fn (mixed $ok) => $ok !== true) === [] ? 0 : 1);
