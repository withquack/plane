<?php
// Runs a server's settings in the local panel and checks the way to change its size under Size (settings.blade.php): the
// Client Portal for a server it made, whose external_id is its order's number, and an email to us for one made by hand,
// which has no order. From .local/panel, after ./local.sh, with a server in it:
//   ../php/php.exe ../../tests/server-size.php [a file to write the second page to]
// It leaves the server as it was.
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Models\Server;
use Illuminate\Http\Request;

$server = Server::first() ?? exit("No server in the local panel: make one first.\n");
$was = $server->external_id;

// The settings page, as the server's owner opens it.
$page = function (?string $order) use ($app, $kernel, $server) {
    Server::whereKey($server->id)->update(['external_id' => $order]);
    $app['auth']->forgetGuards();
    $app['session']->forgetDrivers();
    $app->forgetInstance('session.store');
    $app['auth']->guard()->setUser($server->user()->first());
    $request = Request::create("/server/$server->uuid_short/settings", 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html']);
    $app->instance('request', $request);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return $response;
};
// The link in the size's panel, and the words in it.
$legend = fn (string $html) => preg_match('~id="size-title".*?<a[^>]*href="([^"]+)"[^>]*>([^<]+)<~s', $html, $m) ? [html_entity_decode($m[1]), trim($m[2])] : ['none', 'none'];

$results = [];
try {
    $ordered = $page('1207');
    $results['a server from an order opens'] = $ordered->getStatusCode() === 200;
    $results['and changes size in the Client Portal'] = $legend($ordered->getContent()) === [config('livery.portal_url') . '/services/1207/upgrade', 'Change size'];
    $byHand = $page(null);
    $results['a server made by hand opens'] = $byHand->getStatusCode() === 200;
    $results['and has its owner write to us, naming it'] = $legend($byHand->getContent()) === ['mailto:howdy@quack.host?subject=' . rawurlencode("Change the size of $server->name"), 'Write to us to change its size'];
    if (isset($argv[1])) {
        file_put_contents($argv[1], $byHand->getContent());
    }
} finally {
    Server::whereKey($server->id)->update(['external_id' => $was]);
}
foreach ($results as $name => $ok) {
    echo ($ok === true ? 'ok    ' : 'FAIL  ') . $name . (is_bool($ok) ? '' : ': ' . json_encode($ok, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . PHP_EOL;
}
exit(array_filter($results, fn (mixed $ok) => $ok !== true) === [] ? 0 : 1);
