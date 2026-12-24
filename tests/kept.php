<?php
// A number stays on the line of what it counts, and a month on its day's (Kept): what is joined and what is left alone, in
// PHP and by the page's own scripts (js/kept.js), on a page, and in what Livewire draws of one again. From .local/panel,
// after ./local.sh, with node on the PATH:
//   ../php/php.exe ../../tests/kept.php
// It changes nothing.
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use QuackHost\Livery\Kept;

$failed = false;
$check = function (string $what, mixed $ok) use (&$failed): void {
    $failed = $failed || $ok !== true;
    echo ($ok === true ? 'ok    ' : 'FAIL  ') . $what . ($ok === true || $ok === false ? '' : ': ' . json_encode($ok, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "\n";
};
// A space that does not break is ~ below.
$show = fn (string $words) => str_replace("\u{00A0}", '~', $words);

$words = [
    'Up to the 5.7 GiB the server has free' => 'Up to the 5.7~GiB the server has free',
    '33.1 of 36 GiB, 512 MiB, 12 kbps, 1.4 Mbps, 5.7 GHz' => '33.1 of 36~GiB, 512~MiB, 12~kbps, 1.4~Mbps, 5.7~GHz',
    '7 of 50 ms' => '7 of 50~ms',
    'Kept 14 days, about 25 minutes left, every 6 hours, in 1 week' => 'Kept 14~days, about 25~minutes left, every 6~hours, in 1~week',
    'Ends on January 19, and Saturday, December 5, 18:12' => 'Ends on January~19, and Saturday, December~5, 18:12',
    '03:12 UTC' => '03:12~UTC',
    'org. no. 932 018 425, in 2026 100 times' => 'org. no. 932~018~425, in 2026 100 times',
    // Words that only look like it.
    'May be 3 daylight sensors, December 2026, a 4 GBit card, 20 of 20, march 4' => 'May be 3 daylight sensors, December 2026, a 4 GBit card, 20 of 20, march 4',
];
$got = array_map(fn (string $in) => $show(Kept::text($in)), array_keys($words));
$check('a number keeps its unit, a month its day and a time its zone, and nothing else', $got === array_values($words) ?: $got);

$script = fn (string $name) => json_encode('file:///' . ltrim(str_replace('\\', '/', realpath("plugins/livery/resources/js/$name.js") ?: ''), '/'));
$file = tempnam(sys_get_temp_dir(), 'kept') . '.mjs';
file_put_contents($file, 'const drawn = {}; globalThis.window = { Alpine: { directive: (name, draw) => (drawn[name] = draw), mutateDom: (write) => write() } };'
    . 'await import(' . $script('silent') . ');'
    . 'const shown = (name, value) => { const el = {}; drawn[name](el, { expression: "" }, { effect: (run) => run(), evaluateLater: () => (say) => say(value) }); return el.textContent; };'
    . 'const alone = shown("says", { text: "4 GiB" });'
    . 'const { kept } = await import(' . $script('kept') . ');'
    . 'console.log(JSON.stringify({ kept: ' . json_encode(array_keys($words)) . '.map(kept), shown: ["4 GiB", 4, null].map((value) => shown("text", value)), says: [alone, shown("says", { text: "4 GiB" }), shown("says", {})] }));');
$said = json_decode((string) shell_exec('node ' . escapeshellarg($file)), true);
unlink($file);
$check('the scripts keep them the same way', array_map($show, $said['kept'] ?? []) === array_values($words) ?: $said);
$check('whatever x-text is given, words or not', isset($said['shown']) && [$show((string) $said['shown'][0]), $said['shown'][1], $said['shown'][2]] === ['4~GiB', 4, null] ?: $said);
$check('and x-says, but on the login page, which has no kept.js', array_map(fn (?string $one) => $show((string) $one), $said['says'] ?? []) === ['4 GiB', '4~GiB', ''] ?: $said);

foreach ([
    '<p>so a <b>4</b> GiB server has 36 GiB.</p>' => '<p>so a <b>4</b> GiB server has 36~GiB.</p>',
    '<head><title>4 GiB</title></head><header>4 GiB</header>' => '<head><title>4 GiB</title></head><header>4~GiB</header>',
    '<input value="4 GiB > 2 GiB"><a x-show="a > 4 && b" aria-label="8 GiB">8 GiB</a>' => '<input value="4 GiB > 2 GiB"><a x-show="a > 4 && b" aria-label="8 GiB">8~GiB</a>',
    '<pre>free 4 GiB</pre><code>4 GiB</code><textarea>4 GiB</textarea><p>4 GiB</p>' => '<pre>free 4 GiB</pre><code>4 GiB</code><textarea>4 GiB</textarea><p>4~GiB</p>',
    '<script>const s = "<p>4 GiB</p>"; if (a < 3) {}</script><!-- 4 GiB --><i>4 GiB</i>' => '<script>const s = "<p>4 GiB</p>"; if (a < 3) {}</script><!-- 4 GiB --><i>4~GiB</i>',
] as $in => $out) {
    $check($in, $show(Kept::html($in)) === $out ?: $show(Kept::html($in)));
}
$check('a page that is not UTF-8 loses nothing', Kept::html("<p>4 GiB \xff</p>") === "<p>4\u{00A0}GiB \xff</p>");
$long = '<div wire:snapshot="' . str_repeat('{&quot;a&quot;:1}', 60000) . '">4 GiB</div>';
$check('a tag a megabyte long is no trouble', str_ends_with($show(Kept::html($long)), '>4~GiB</div>'));

// Through the panel itself, as the browser's requests go.
Route::get('kept-page', fn () => response('<p>4 GiB</p>')->header('X-A', 'b'));
Route::get('kept-file', fn () => response('4 GiB', 200, ['Content-Type' => 'text/plain']));
Route::get('kept-json', fn () => ['components' => [['effects' => ['html' => '4 GiB']]]]);
Route::get('kept-download', fn () => response()->streamDownload(fn () => print '4 GiB', 'a.html', ['Content-Type' => 'text/html']));
$get = fn (string $path) => $kernel->handle(Request::create(rtrim(config('app.url'), '/') . "/$path"));
$page = $get('kept-page');
$check('a page on its way out, its headers kept', $show($page->getContent()) === '<p>4~GiB</p>' && $page->headers->get('X-A') === 'b' ?: [$page->getStatusCode(), $page->getContent()]);
$check('a file as it is', $get('kept-file')->getContent() === '4 GiB');
$check('other answers as they came', $get('kept-json')->getContent() === '{"components":[{"effects":{"html":"4 GiB"}}]}');
ob_start();
$get('kept-download')->sendContent();
$check('a download as it is', ob_get_clean() === '4 GiB');

// What Livewire sends back: a component drawn anew, or its pieces, and with those what is no page.
$effects = ['html' => '<p>January 19</p>', 'partials' => ['action-modals' => '<p>4 GiB</p>'], 'islandFragments' => ['<!--[if FRAGMENT:a 4 GiB]><![endif]--><p>5 days</p><!--[if ENDFRAGMENT:a]><![endif]-->'],
    'returns' => [['text' => 'memory: 4 GiB'], null], 'dispatches' => [['name' => 'livery-says', 'params' => ['words' => '4 GiB']]], 'xjs' => new stdClass, 'listeners' => []];
$sent = ['components' => [['snapshot' => '{"data":{"size":"4 GiB"}}', 'effects' => $effects], ['skip' => true, 'id' => 'a'], ['snapshot' => '{}', 'effects' => []]], 'assets' => []];
$request = Request::create('/livewire/update', 'POST');
$request->headers->set('X-Livewire', '1');
$back = $show(json_encode(json_decode((new Kept)->handle($request, fn () => new JsonResponse($sent))->getContent()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
$should = str_replace(['January 19', '<p>4 GiB', '<p>5 days'], ['January~19', '<p>4~GiB', '<p>5~days'], json_encode($sent, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
$check('what Livewire draws anew, and nothing else that it sends', $back === $should ?: [$back, $should]);
$check('an answer that is broken as it came', (new Kept)->handle($request, fn () => new Illuminate\Http\Response('{"broken', 200, ['Content-Type' => 'application/json']))->getContent() === '{"broken');

exit($failed ? 1 : 0);
