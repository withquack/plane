<?php
// Runs the support PIN of someone whose account provider keeps it (ProviderPins, SupportPin) against a faked provider in
// the local panel: what it is asked, with whose secret, what the account menu and support's page say of each answer, and
// that a provider that doesn't answer is said so; and that someone with no such provider keeps the panel's own. From
// .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/provider-pins.php
// It leaves no user behind.
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->instance('request', Illuminate\Http\Request::create('/'));
$app->make(Illuminate\Contracts\Http\Kernel::class)->bootstrap();

use App\Services\Users\UserCreationService;
use Filament\Facades\Filament;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use QuackHost\Livery\Livewire\ShowsSupportPin;
use QuackHost\Livery\SupportPin;

config(['livery.support_pin_url' => 'https://gate.test/api/support-pin']);
config(['services.livery-test' => ['client_id' => 'quackplane', 'client_secret' => 'a secret', 'base_url' => 'https://gate.test/api/auth']]);
config(['services.other-test' => ['client_id' => 'x', 'client_secret' => 'y', 'base_url' => 'https://elsewhere.test']]);
$mark = bin2hex(random_bytes(3));
$asked = [];
$answer = fn () => Http::response([], 500);
Http::fake(function ($request) use (&$asked, &$answer) {
    $asked[] = [$request->url(), $request->header('Authorization')[0] ?? null, $request->data()];

    return $answer();
});
$make = fn (string $name, array $oauth) => app(UserCreationService::class)->handle(['username' => "$name$mark", 'email' => "$name-$mark@example.com", 'oauth' => $oauth]);
$user = $make('pins', ['livery-test' => "sub-$mark"]);
$own = $make('own', ['other-test' => "sub-$mark"]);
$results = [];

try {
    $made = now()->subHours(2)->toIso8601ZuluString('millisecond');
    $menu = new class
    {
        use ShowsSupportPin;
    };
    Filament::setCurrentPanel('app');
    Filament::auth()->login($user);

    $answer = fn () => Http::response(['pin' => '048213', 'made' => $made, 'ends' => now()->addHours(22)->toIso8601ZuluString()]);
    $menu->showSupportPin();
    $results["the menu shows the provider's PIN, and when it ends"] = $menu->supportPin === '048213' && $menu->supportPinEnds !== '' && $menu->supportPinSilent === '';
    $results["it is asked for with the panel's client and secret, and the account's ID"] = $asked === [['https://gate.test/api/support-pin', 'Basic ' . base64_encode('quackplane:a secret'), ['sub' => "sub-$mark", 'act' => 'show']]];
    $results['and nothing of it is kept here'] = DB::table('livery_support_pins')->where('user_id', $user->id)->count() === 0;
    $menu->showSupportPin();
    $results['pressed again, it is hidden'] = $menu->supportPin === null && count($asked) === 1;

    foreach (['a fault' => fn () => Http::response('', 503), 'no answer' => fn () => throw new ConnectionException('down')] as $what => $answer) {
        $menu->showSupportPin();
        $results["$what there is said in the menu, with no PIN"] = $menu->supportPin === null && $menu->supportPinSilent === 'No answer from gate.test yet. Try again.';
    }

    $says = function (array $said) use (&$answer, $user) {
        $answer = fn () => Http::response($said);

        return SupportPin::check($user, '048 213');
    };
    $results['support hears that it is the PIN in use'] = str_starts_with($says(['result' => 'match']), 'It is the PIN in use, so the account is theirs.');
    $results['and the provider who checked, and the digits alone'] = end($asked)[2] === ['sub' => "sub-$mark", 'act' => 'check', 'pin' => '048213', 'by' => "pins$mark"];
    $results['or an old one'] = str_starts_with($says(['result' => 'old', 'ended' => $made]), 'It is an old PIN of theirs, which ended ');
    $results['or neither, and how many tries are left'] = $says(['result' => 'miss', 'left' => 1]) === 'It is not one of their PINs. 1 more wrong try will end the PIN in use.'
        && str_contains($says(['result' => 'miss', 'left' => 0]), 'the third wrong try') && str_contains($says(['result' => 'none']), 'none in use');
    $before = count($asked);
    $results['digits that cannot be a PIN are not asked about'] = SupportPin::check($user, '12') === 'A support PIN is six digits.' && count($asked) === $before;
    $answer = fn () => Http::response('', 503);
    $results['a check that gets no answer says that it was not checked'] = SupportPin::check($user, '048213') === 'Not checked: no answer from gate.test yet. Try again.';

    $answer = fn () => Http::response([
        ['pin' => null, 'made' => $made, 'ends' => $made, 'ended' => null, 'endedBy' => null, 'checkedBy' => null, 'misses' => 1],
        ['pin' => '111222', 'made' => $made, 'ends' => $made, 'ended' => $made, 'endedBy' => 'check', 'checkedBy' => 'goose', 'misses' => 0],
    ]);
    $page = view('livery::support-pins', ['pins' => SupportPin::history($user)])->render();
    $results["support's page lists them, the one in use without its digits"] = str_contains($page, '••• •••') && str_contains($page, '1 wrong try so far') && str_contains($page, '111 222') && str_contains($page, 'Checked by goose');

    $before = count($asked);
    $pin = SupportPin::current($own);
    $results["someone whose provider keeps none has the panel's own"] = preg_match('/^\d{6}$/', $pin->pin) === 1 && SupportPin::current($own)->pin === $pin->pin
        && str_starts_with(SupportPin::check($own, $pin->pin), 'It is the PIN in use') && count($asked) === $before;
    config(['livery.support_pin_url' => null]);
    $results['as has everyone on a panel told of no such provider'] = preg_match('/^\d{6}$/', SupportPin::current($user)->pin) === 1 && count($asked) === $before;
} finally {
    Filament::auth()->logout();
    $user->delete();
    $own->delete();
}
foreach ($results as $name => $ok) {
    echo ($ok === true ? 'ok    ' : 'FAIL  ') . $name . (is_bool($ok) ? '' : ': ' . json_encode($ok, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . PHP_EOL;
}
exit(array_filter($results, fn (mixed $ok) => $ok !== true) === [] ? 0 : 1);
