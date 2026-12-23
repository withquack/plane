<?php
// Asks for a page in the local panel as browsers in several time zones do, and checks what the account keeps of it
// (LiveryProvider): the zone the browser says it is in (the lv_tz cookie, set by keys.blade.php), by the name it has
// today, so an email and the night's backup, made while nobody is there to ask, go by the reader's own clock. From
// .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/timezone.php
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// The pages are drawn as while Vite serves their styles, so it need not run.
$hot = tempnam(sys_get_temp_dir(), 'timezone-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Illuminate\Support\Facades\Vite::useHotFile($hot);
register_shutdown_function(fn () => @unlink($hot));

$user = app(UserCreationService::class)->handle(['username' => 'timezone' . Str::random(4), 'email' => 'timezone-' . Str::random(6) . '@example.com', 'password' => Str::random(32)]);

// One request from that user's browser, handled as a fresh one would be: what the account says after it, and how many
// times it was written.
$from = function (?string $zone) use ($app, $kernel, $user) {
    $app['auth']->forgetGuards();
    $app['session']->forgetDrivers();
    $app->forgetInstance('session.store');
    $request = Request::create('/profile', 'GET', [], $zone === null ? [] : ['lv_tz' => $zone], [], ['HTTP_ACCEPT' => 'text/html']);
    $app->instance('request', $request);
    DB::flushQueryLog();
    DB::enableQueryLog();
    $app['auth']->guard()->setUser(User::query()->find($user->id));
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    $writes = array_filter(DB::getQueryLog(), fn ($query) => preg_match('/^update .users. .*timezone/', $query['query']));

    return [$response->getStatusCode(), User::query()->whereKey($user->id)->value('timezone'), count($writes)];
};

$results = [];
try {
    $results['a browser that says nothing leaves the account as it is'] = $from(null) === [200, 'UTC', 0];
    $results['one in Oslo has it kept'] = $from('Europe/Oslo') === [200, 'Europe/Oslo', 1];
    $results['once, not with every page'] = $from('Europe/Oslo') === [200, 'Europe/Oslo', 0];
    $results['an old name, as Chrome has India\'s, is kept as today\'s'] = $from('Asia/Calcutta') === [200, 'Asia/Kolkata', 1];
    $results['once as well'] = $from('Asia/Calcutta') === [200, 'Asia/Kolkata', 0];
    $results['what is no time zone changes nothing'] = $from('Goose/Pond') === [200, 'Asia/Kolkata', 0];
    $results['UTC is UTC, by either name'] = $from('Etc/UTC') === [200, 'UTC', 1] && $from('UTC') === [200, 'UTC', 0];
} finally {
    $app['auth']->forgetGuards();
    $user->delete();
}
foreach ($results as $name => $ok) {
    echo ($ok === true ? 'ok    ' : 'FAIL  ') . $name . (is_bool($ok) ? '' : ': ' . json_encode($ok, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . PHP_EOL;
}
exit(array_filter($results, fn (mixed $ok) => $ok !== true) === [] ? 0 : 1);
