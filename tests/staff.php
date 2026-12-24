<?php
// Runs the list of Staff in the local panel (Pages/ServerStaff, Invite): whoever is invited has a row among the people from the
// moment the invite is sent. What they may do is changed there, it is sent again, canceled or taken off the list from there,
// and as they join while the page is open the row is theirs, where it is. And who may do what of it. The way through an invite
// itself is invites.php's. From .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/staff.php
// It leaves no user, node, egg, server or invite behind.
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Enums\ResourceLimit;
use App\Enums\SubuserPermission as May;
use App\Models\ActivityLog;
use App\Models\Allocation;
use App\Models\Egg;
use App\Models\Node;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Livewire\Livewire;
use QuackHost\Livery\Email;
use QuackHost\Livery\Invite;
use QuackHost\Livery\Pages\ServerStaff;
use QuackHost\Livery\People;

config(['cache.default' => 'array', 'app.debug' => false, 'session.driver' => 'array', 'livery.account_url' => null, 'livery.company' => null]);
Cache::setDefaultDriver('array');
$hot = tempnam(sys_get_temp_dir(), 'staff-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Vite::useHotFile($hot);
register_shutdown_function(fn () => @unlink($hot));
$logged = [];
Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
    if (in_array($event->level, ['error', 'critical', 'alert', 'emergency'], true)) {
        $logged[] = $event->message;
    }
});
Http::fake();
Notification::fake();
Bus::fake([Email::class]);

$suffix = Str::lower(Str::random(6));
$people = $results = $servers = [];
$person = function (string $name) use (&$people, $suffix) {
    $user = $people[] = User::factory()->create(['username' => strtolower($name) . $suffix, 'email' => strtolower($name) . "-$suffix@example.com", 'timezone' => 'UTC']);
    People::keep($user, $name);

    return $user;
};
// A Thursday, for the days that are said.
$now = Carbon::parse('2026-12-17 12:00:00', 'UTC');
Carbon::setTestNow($now);
$pond = null;

/** Who reads the page from here on, in a request of their own: Pelican keeps what somebody may do for as long as one takes. */
$as = function (User $who, ?Server $server = null) use ($app, &$pond) {
    Context::flush();
    $app['auth']->forgetGuards();
    $app->forgetScopedInstances();
    $app['auth']->guard()->setUser($who->fresh());
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant(($server ?? $pond)->fresh(), isQuiet: true);
    Filament::bootCurrentPanel();
};
/** Staff as someone opens it. */
$staff = function (User $who, ?Server $server = null) use ($as) {
    $as($who, $server);

    return Livewire::test(ServerStaff::class);
};
/** As it is read: a space is a space, an address its name before the @ alone. */
$plain = fn (?string $text) => str_replace("-$suffix@example.com", '@', trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{A0}", ' ', (string) $text))));
$dom = fn ($page) => Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>' . $page->html(), LIBXML_NOERROR);
/** Each row but the owner's: "name, under it, may do; what ends it, and Send again where that is". */
$rows = fn ($page) => array_map(function (Dom\Element $row) use ($plain) {
    [$name, $under, $may] = iterator_to_array($row->querySelectorAll('.lv-person > span:not(.lv-initial, .lv-tag) > span'));
    $again = $under->querySelector('.lv-again');
    $again?->remove();
    $ends = $row->querySelector('.lv-staff-end > button');

    return $plain($name->textContent) . ', ' . $plain($under->textContent) . ', ' . $plain($may->textContent) . '; ' . $plain($ends?->getAttribute('aria-label') ?? 'stays')
        . ($again ? ($plain($again->textContent) === 'Send again Sending' || $plain($again->textContent) === 'Send againSending' ? ', Send again' : ', ' . $plain($again->querySelector('[role=status]')->firstChild->textContent)) : '');
}, array_slice(iterator_to_array($dom($page)->querySelectorAll('.lv-staff-row')), 1));
/** Whose row is where. */
$order = fn ($page) => array_map(fn (string $row) => Str::before($row, ','), $rows($page));
/** The boxes of a row: "x" ticked, "-" some of it, "." not, and each that can't be changed in brackets. */
$boxes = fn ($page, string $email) => implode('', array_map(
    fn (Dom\Element $box) => sprintf($box->hasAttribute('disabled') ? '(%s)' : '%s', $box->hasAttribute('x-init') ? '-' : ($box->hasAttribute('checked') ? 'x' : '.')),
    iterator_to_array($dom($page)->querySelectorAll('[wire\:key="mate-' . ServerStaff::row($email) . '"] input')),
));
$head = fn ($page) => $plain($dom($page)->querySelector('#staff-title + .lv-helper')->textContent);
/** The lines of Activity: who and what. */
$acts = fn ($page) => array_map(fn (Dom\Element $line) => $plain($line->textContent), iterator_to_array($dom($page)->querySelectorAll('.lv-act-row > span:nth-child(2)')));
/** What has the focus next, by its selector. */
$next = fn ($page) => collect($page->effects['dispatches'] ?? [])->firstWhere('name', 'livery-goes-on')['params']['next'] ?? null;
$button = fn (User $who) => "[data-mate='" . ServerStaff::row($who->email) . "']";
/** What a page asks for by itself. */
$looks = fn ($page) => $page->update(calls: [['method' => 'look', 'params' => [], 'metadata' => ['type' => 'poll'], 'path' => '']]);
$drew = fn ($page) => isset($page->effects['html']);
$is = fn (mixed $has, mixed $wants) => $has === $wants ?: $has;
$emails = fn () => Bus::dispatched(Email::class);
$linkOf = fn (Email $email) => preg_match('~^Accept the invite: \S+/invites/(\w+)$~m', $email->text, $found) ? $found[1] : null;
/** Somebody takes their invite up, elsewhere. */
$joins = function (User $who, User $reader) use (&$pond, $as) {
    $as($who);
    $took = Invite::waiting($pond)->firstWhere('email', $who->email)?->take($who);
    $as($reader);

    return $took;
};
$invited = function (User $who) use (&$pond) {
    return Invite::listed($pond)->firstWhere('email', $who->email);
};

try {
    [$gus, $mallory, $pip, $wren, $drake, $robin] = array_map($person, ['Gus', 'Mallory', 'Pip', 'Wren', 'Drake', 'Robin']);
    $node = Node::factory()->create(['fqdn' => "staff-$suffix.test", 'daemon_listen' => 8080, 'maintenance_mode' => false]);
    $egg = Egg::factory()->create(['name' => "Pond $suffix", 'tags' => [], 'features' => [], 'startup_commands' => ['Default' => 'run'], 'docker_images' => ['One' => 'one'], 'script_install' => '']);
    foreach (['The Pond' => 25565, 'Other Pond' => 25566] as $name => $port) {
        $place = Allocation::factory()->create(['node_id' => $node->id, 'ip' => '10.0.0.1', 'port' => $port, 'server_id' => null]);
        $servers[] = Server::factory()->create(['name' => $name, 'owner_id' => $gus->id, 'node_id' => $node->id, 'egg_id' => $egg->id, 'allocation_id' => $place->id, 'status' => null, 'installed_at' => now(), 'startup' => 'run', 'image' => 'one']);
    }
    [$pond, $other] = $servers;
    $all = ServerStaff::permissions();
    $of = fn (string ...$what) => array_merge(...array_map(fn (string $one) => $all[$one]['of'], $what));
    $adds = fn (User $who, array $permissions) => Subuser::withoutEvents(fn () => Subuser::query()->create(['server_id' => $pond->id, 'user_id' => $who->id, 'permissions' => [May::WebsocketConnect->value, ...$permissions]]));
    [$mallorys, $pips] = [$adds($mallory, $of('power', 'files')), $adds($pip, [May::ScheduleRead->value, ...$of('power')])];
    // The plugin that has the Players screen brings a fifth box, where it is installed.
    $five = count($all) === 5;
    $dots = fn (string $four, string $last = '.') => $four . ($five ? $last : '');

    /* Whoever is invited ----------------------------------------------------------------------------------------------------- */

    $page = $staff($gus, $other);
    $results['an owner alone is one person'] = $is([$rows($page), $head($page)], [[], '1 person']);
    $page = $staff($gus);
    $results['the staff stand under their owner, in the order they came, and the head counts them with the owner'] = $is([$rows($page), $head($page)], [['Mallory, mallory@, Start and stop, files; Remove Mallory', 'Pip, pip@, Start and stop; Remove Pip'], '3 people']);
    $page->set(['email' => strtoupper($wren->email), 'grant' => ['power']])->call('invite');
    $results['whoever is invited has a row after them, by the address alone, though it has an account here'] = $is($rows($page), $with = ['Mallory, mallory@, Start and stop, files; Remove Mallory', 'Pip, pip@, Start and stop; Remove Pip', 'wren@, Invited today, Start and stop; Cancel the invite to wren@, Send again'])
        && !str_contains($page->html(), 'Wren') ?: $rows($page);
    $results['and is counted beside the people'] = $is($head($page), '3 people, 1 invited');
    $results['the form says so, and is empty again'] = $is([$plain($page->get('answer')[0]), $page->get('email')], ['Invite sent to wren@ at 12:00.', '']);
    $results['Activity has who invited whom'] = $is($acts($page)[0], 'Gus invited wren@');
    $page->set(['email' => $drake->email, 'grant' => ['files']])->call('invite');
    $results['the next one invited comes after them'] = $is([$order($page), $head($page)], [['Mallory', 'Pip', 'wren@', 'drake@'], '3 people, 2 invited']);
    $results['a page opened anew has the same'] = $is($rows($staff($gus)), $rows($page));

    $day = function (int $days) use ($staff, $gus, $rows, $now) {
        Carbon::setTestNow($now->copy()->addDays($days));

        return Str::before(Str::after($rows($staff($gus))[2] ?? 'gone', ', '), ',');
    };
    $results['since when is said by the day alone'] = $is(array_map($day, [0, 1, 2, 6]), ['Invited today', 'Invited yesterday', 'Invited on Thursday', 'Invited on December 17']);
    $results['after 7 days it says since when it is over, and for how long it was good is no more its matter'] = $is(array_map($day, [7, 8, 10, 36]), ['Invite ended today', 'Invite ended yesterday', 'Invite ended on Thursday', 'Invite ended on December 24']);
    $page = $staff($gus);
    $results['one that is over is taken off the list by the button the people have, and is not counted'] = $is([$rows($page)[2], $head($page)], ['wren@, Invite ended on December 24, 2026, Start and stop; Remove wren@, Send again', '3 people']);
    $results['a month after that it isn\'t there'] = $is($day(38), 'gone');
    Carbon::setTestNow($now);

    /* What they may do --------------------------------------------------------------------------------------------------------- */

    $page = $staff($gus);
    $row = ServerStaff::row($wren->email);
    $results['what they may do is ticked in their row'] = $is([$boxes($page, $wren->email), $boxes($page, $drake->email)], [$dots('.x..'), $dots('..x.')]);
    $page->call('toggle', $row, 'files', true)->call('toggle', $row, 'power', false);
    $results['and changed there before they have joined'] = $is([$boxes($page, $wren->email), $rows($page)[2], $head($page)], [$dots('..x.'), 'wren@, Invited today, Files; Cancel the invite to wren@, Send again', 'Saved at 12:00'])
        && $invited($wren)->permissions === $of('files') ?: $rows($page);
    $lines = $acts($page);
    $results['Activity has that'] = $is(array_slice($lines, 0, 2), ['Gus changed what wren@ may do', 'Gus changed what wren@ may do']);
    $page->call('toggle', $row, 'files', true);
    $results['a box as it was is no change'] = $is($acts($page), $lines);
    $results['nor does it send anything'] = $is($emails()->count(), 2);

    /* Sent again ---------------------------------------------------------------------------------------------------------------- */

    $first = $linkOf($emails()->first());
    Carbon::setTestNow($now->copy()->addDays(9));
    $page = $staff($gus);
    $page->call('sendAgain', $row);
    $results['sent again from its row, it is good from now on, and that is said where it was pressed'] = $is([$rows($page)[2], $head($page)], ['wren@, Invited today, Files; Cancel the invite to wren@, Sent at 12:00', '3 people, 1 invited']);
    $results['which has the focus the button had'] = $is($next($page), "[data-again='$row']");
    $results['the email is the same again, and both links work'] = $emails()->count() === 3 && $emails()->last()->to === $wren->email && $linkOf($emails()->last()) === $first && Invite::at($first)?->good() === true
        && str_contains($emails()->last()->text, 'manage files') ?: $emails()->last()->text;
    $results['Activity has it'] = $is($acts($page)[0], 'Gus invited wren@ again');
    $page->call('toggle', ServerStaff::row($pip->email), 'files', true);
    $results['once something else is pressed there, it can be sent again'] = $is($rows($page)[2], 'wren@, Invited today, Files; Cancel the invite to wren@, Send again');
    $page->call('toggle', ServerStaff::row($pip->email), 'files', false);

    $count = $emails()->count();
    $page->set(['email' => " $wren->email ", 'grant' => ['power']])->call('invite');
    $results['the form sends one to an address that has an invite again, with what is ticked now'] = $is([$plain($page->get('answer')[0]), $order($page), $rows($page)[2]], ['Invite sent again to wren@ at 12:00.', ['Mallory', 'Pip', 'wren@', 'drake@'], 'wren@, Invited today, Start and stop; Cancel the invite to wren@, Send again'])
        && $emails()->count() === $count + 1 && Invite::listed($pond)->count() === 2 ?: $rows($page);
    $page->set(['email' => $gus->email, 'grant' => ['power']])->call('invite');
    $own = $page->get('answer');
    $page->set(['email' => $pip->email])->call('invite');
    $results['nobody is invited who is on it, nor whoever has the server'] = $is([$plain($own[0]), $plain($page->get('answer')[0]), $page->get('answer')[1]], ['gus@ is your own address.', 'Pip is on the staff already, as pip@.', true]) && $emails()->count() === $count + 1;

    $limit = ResourceLimit::SubuserCreate->limit()->maxAttempts;
    $counted = md5(ResourceLimit::SubuserCreate->throttleKey() . $pond->uuid);
    RateLimiter::increment($counted, 900, $limit);
    $was = $invited($wren)->sent_at;
    $page = $staff($gus);
    $page->call('sendAgain', $row);
    $results['where many were sent in a short while, it says until when beside the button, which has the focus still'] = $is($rows($page)[2], 'wren@, Invited today, Start and stop; Cancel the invite to wren@, That is many invites in a short while. Try again at 12:16.')
        && $next($page) === null && $emails()->count() === $count + 1 && $invited($wren)->sent_at->equalTo($was) ?: $rows($page)[2];
    RateLimiter::clear($counted);

    /* Off the list ---------------------------------------------------------------------------------------------------------------- */

    $page = $staff($gus);
    $page->call('cancel', $row);
    $results['canceled, its row is gone, the head says so, and the next one\'s button has the focus'] = $is([$order($page), $head($page), $next($page)], [['Mallory', 'Pip', 'drake@'], 'Invite canceled at 12:00', $button($drake)]);
    $results['Activity has it, and its link is over'] = $acts($page)[0] === 'Gus canceled the invite to wren@' && Invite::at($first)->good() === false ?: $acts($page)[0];
    $lines = $acts($page);
    $page->call('cancel', ServerStaff::row($drake->email));
    $results['one that ran out is removed from it, which Activity has no line of, and with none after it the last has the focus'] = $is([$order($page), $head($page), $next($page), $acts($page)], [['Mallory', 'Pip'], 'Invite removed at 12:00', $button($pip), $lines]);
    $page->call('sendAgain', $row);
    $results['what is pressed for of somebody without a row does nothing'] = $is([$head($page), $emails()->count()], ['They were removed already.', $count + 1]);
    $page->call('askRemove', ServerStaff::row($pip->email));
    $results['somebody is asked about first'] = $is([$order($page), $page->get('removing')], [['Mallory', 'Pip'], ServerStaff::row($pip->email)]) && str_contains($page->html(), 'Remove Pip? They lose access to The Pond at once.');
    $page->call('hush');
    $results['and stays where that is closed'] = $page->get('removing') === null && $order($page) === ['Mallory', 'Pip'] && !str_contains($page->html(), 'They lose access');
    $page->call('askRemove', ServerStaff::row($pip->email))->call('remove');
    $results['removed, they are off it'] = $is([$order($page), $head($page), $next($page)], [['Mallory'], 'Removed Pip at 12:00', $button($mallory)]) && $pond->subusers()->pluck('user_id')->all() === [$mallory->id];

    /* As they join -------------------------------------------------------------------------------------------------------------------- */

    $pips = $adds($pip, [May::ScheduleRead->value, ...$of('power')]);
    $page = $staff($gus);
    foreach ([$wren, $drake] as $who) {
        $page->set(['email' => $who->email, 'grant' => ['files']])->call('invite');
    }
    $looks($page);
    $results['while nobody has, nothing is drawn'] = !$drew($page);
    $results['Drake joins first'] = $joins($drake, $gus) === true;
    $looks($page);
    $results['the row is theirs where it is, and the rest stand as they did'] = $drew($page) && $is([$rows($page), $head($page)], [[
        'Mallory, mallory@, Start and stop, files; Remove Mallory', 'Pip, pip@, Start and stop; Remove Pip',
        'wren@, Invited today, Files; Cancel the invite to wren@, Send again', 'Drake, drake@, Files; Remove Drake',
    ], '4 people, 1 invited']);
    $results['Activity counts it, and has its rows as they were'] = $is([$page->get('news'), $acts($page)[0]], [1, 'Gus invited drake@']);
    $looks($page);
    $results['looked at again, nothing more is drawn'] = !$drew($page) && $page->get('news') === 1;
    $page->call('show');
    $results['the row keeps its place whatever is pressed then'] = $is([$order($page), $acts($page)[0]], [['Mallory', 'Pip', 'wren@', 'Drake'], 'Drake joined the staff']);
    $page->call('toggle', ServerStaff::row($drake->email), 'power', true);
    $results['and its boxes are theirs'] = $is([$boxes($page, $drake->email), $head($page)], [$dots('.xx.'), 'Saved at 12:00']) && array_diff($of('power', 'files'), $pond->subusers()->where('user_id', $drake->id)->sole()->permissions) === [];
    $results['opened anew, the staff stand first'] = $is($order($staff($gus)), ['Mallory', 'Pip', 'Drake', 'wren@']);

    $page = $staff($gus);
    $joins($wren, $gus);
    $page->call('cancel', $row);
    $results['canceled just as they had joined, the head says that, and they are on it'] = $is([$order($page), $head($page), $next($page)], [['Mallory', 'Pip', 'Drake', 'Wren'], 'Wren has joined already.', null]) && $pond->subusers()->count() === 4;

    /* What the others do meanwhile ----------------------------------------------------------------------------------------------------- */

    $takesOff = fn (User $who) => Subuser::withoutEvents(fn () => Subuser::query()->where('server_id', $pond->id)->where('user_id', $who->id)->first()->delete());
    $takesOff($wren);
    $takesOff($drake);
    $page = $staff($gus);
    $page->set(['email' => $wren->email, 'grant' => []])->call('invite');
    $takesOff($pip);
    $joins($wren, $gus);
    $looks($page);
    $results['where somebody else has gone from it too, a row that joins waits for a press, as that moves the rest'] = !$drew($page) && $is($order($page), ['Mallory', 'Pip', 'wren@']);
    $page->call('toggle', ServerStaff::row($pip->email), 'power', true);
    $results['which has both, and says that they were off it already'] = $is([$order($page), $head($page), $next($page)], [['Mallory', 'Wren'], 'They were removed already.', $button($wren)]);
    $as($gus);
    Invite::send($pond, $gus, $robin->email, []);
    $as($gus);
    $looks($page);
    $page->call('hush');
    $results['whoever is invited elsewhere has no row by itself'] = $is($order($page), ['Mallory', 'Wren']);
    $page->call('toggle', ServerStaff::row($wren->email), 'power', true);
    $results['and has it, last, once something is done here'] = $is($order($page), ['Mallory', 'Wren', 'robin@']);
    $invited($robin)->cancel();
    $as($gus);
    $page->call('sendAgain', ServerStaff::row($robin->email));
    $results['one canceled elsewhere says that it was'] = $is([$order($page), $head($page), $next($page)], [['Mallory', 'Wren'], 'That invite was canceled already.', $button($wren)]);
    $results['a row is somebody\'s, whichever way their address is written'] = ServerStaff::row('Wren@Example.com') === ServerStaff::row('wren@example.com') && preg_match('/^m[0-9a-f]{12}$/', $row) === 1;

    /* Who may do what ---------------------------------------------------------------------------------------------------------------------- */

    $takesOff($wren);
    $pips = $adds($pip, []);
    $may = function (May|array ...$what) use ($pips) {
        Subuser::withoutEvents(fn () => $pips->fresh()->update(['permissions' => [May::WebsocketConnect->value, May::UserRead->value, ...collect($what)->flatten()->map(fn (May|string $one) => $one instanceof May ? $one->value : $one)]]));
    };
    $as($gus);
    Invite::send($pond, $gus, $wren->email, [...$of('power', 'files'), May::ScheduleRead->value]);
    $may(May::UserUpdate, May::UserDelete, $of('power'));
    $page = $staff($pip);
    $results['who may invite nobody sees nobody who is invited, nor how many'] = $is([$order($page), $head($page)], [['Mallory', 'Pip'], '3 people']) && !str_contains($page->html(), $wren->email) && !str_contains($page->html(), 'invite-title');
    $refused = fn (string $method, mixed ...$with) => (bool) rescue(fn () => $staff($pip)->call($method, ...$with)->assertForbidden(), false, false);
    $results['nor sends one, sends one again or cancels one'] = $refused('invite') && $refused('sendAgain', $row) && $refused('cancel', $row) && $invited($wren)->ended_at === null;
    $page->call('toggle', $row, 'power', false);
    $results['nor changes one'] = $invited($wren)->permissions === [...$of('power', 'files'), May::ScheduleRead->value];

    $may(May::UserCreate, $of('power'));
    $page = $staff($pip);
    $results['who may invite, and no more, has the people as they are, and whoever is invited to change'] = $is($rows($page), ['Mallory, mallory@, Start and stop, files; stays', 'Pip, pip@, Start and stop; stays', 'wren@, Invited today, Start and stop, files; Cancel the invite to wren@, Send again']);
    $results['but for what they may not do themselves'] = $is([$boxes($page, $mallory->email), $boxes($page, $wren->email)], ['(.)(x)(x)(.)' . ($five ? '(.)' : ''), '(.)x(x)(.)' . ($five ? '(.)' : '')]) && $refused('toggle', $row, 'files', false) && $refused('toggle', ServerStaff::row($mallory->email), 'power', false) && $refused('askRemove', ServerStaff::row($mallory->email));
    $page->call('toggle', $row, 'power', false);
    $results['theirs to give, a box is theirs to take away'] = $is($invited($wren)->permissions, [...$of('files'), May::ScheduleRead->value]);
    $page->call('sendAgain', $row);
    $again = $invited($wren);
    $results['sent again by them, it is from whoever sent it first, and lets do as much'] = $again->sender_id === $gus->id && $again->permissions === [...$of('files'), May::ScheduleRead->value] && str_starts_with($emails()->last()->subject, 'Gus invited you') && $acts($staff($gus))[0] === 'Pip invited wren@ again';
    $as($pip);
    $page->set(['email' => $wren->email, 'grant' => ['power']])->call('invite');
    $results['from the form it is as they ticked it, and the rest as it was'] = $is($invited($wren)->permissions, [...$of('files'), May::ScheduleRead->value, ...$of('power')]);

    $page->set(['email' => $drake->email, 'grant' => ['power', 'files']])->call('invite');
    $results['one of theirs gives no more than they have'] = $is($invited($drake)->permissions, $of('power'));
    $may($of('power'));
    $page = $staff($gus);
    $results['once they may invite nobody it is over, on no day'] = $is([$rows($page)[3], $head($page)], ['drake@, Invite ended, Start and stop; Remove drake@, Send again', '3 people, 1 invited']);
    $page->call('sendAgain', ServerStaff::row($drake->email));
    $results['and good again once somebody who may sends it, from them'] = $is($rows($page)[3], 'drake@, Invited today, Start and stop; Cancel the invite to drake@, Sent at 12:00') && $invited($drake)->sender_id === $gus->id && str_starts_with($emails()->last()->subject, 'Gus invited you');

    $as($gus);
    Invite::send($other, $gus, $wren->email, []);
    $page = $staff($gus, $other);
    $results['with nobody but one invited, an owner is one person still'] = $is($head($page), '1 person, 1 invited');
    $page->call('cancel', $row);
    $results['one to another server is that server\'s own'] = $invited($wren)->ended_at === null && Invite::listed($other)->isEmpty();
    $results['with none left, the list\'s title has the focus'] = $is([$rows($page), $next($page), collect($page->effects['dispatches'])->firstWhere('name', 'livery-goes-on')['params']['title']], [[], "[data-mate='']", 'staff-title']);

    $results['nothing logged an error'] = $logged === [];
} catch (Throwable $e) {
    $results['the run stopped: ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine()] = false;
} finally {
    Carbon::setTestNow();
    $app['auth']->forgetGuards();
    foreach ($servers as $server) {
        ActivityLog::query()->whereHas('subjects', fn ($subjects) => $subjects->where('subject_type', $server->getMorphClass())->where('subject_id', $server->id))->toBase()->delete();
        Invite::query()->where('server_id', $server->id)->delete();
        Subuser::query()->where('server_id', $server->id)->toBase()->delete();
        Illuminate\Database\Eloquent\Model::withoutEvents(fn () => Server::query()->whereKey($server->id)->toBase()->delete());
    }
    Allocation::query()->where('node_id', $node->id ?? 0)->toBase()->delete();
    foreach ([$egg ?? null, $node ?? null] as $made) {
        $made?->newQuery()->whereKey($made->id)->toBase()->delete();
    }
    foreach ($people as $user) {
        ActivityLog::query()->where('actor_id', $user->id)->toBase()->delete();
        $user->delete();
    }
}

foreach ($results as $name => $ok) {
    echo ($ok === true ? 'ok    ' : 'FAIL  ') . $name . (is_bool($ok) ? '' : ': ' . json_encode($ok, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . PHP_EOL;
}
foreach (array_slice(array_unique($logged), 0, 5) as $line) {
    echo "      $line" . PHP_EOL;
}
echo count(array_filter($results, fn (mixed $ok) => $ok === true)) . ' of ' . count($results) . PHP_EOL;
exit(array_filter($results, fn (mixed $ok) => $ok !== true) === [] ? 0 : 1);
