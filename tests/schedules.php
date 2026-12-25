<?php
// Runs Schedules (Pages/ServerSchedules) in the local panel against a made-up Wings, and checks design's drawing of it: a
// schedule of Pelican's is read as a timetable and kept as the same one again, whatever set it; steps may be any time
// apart; each press does what it says, and is refused to whoever may not; what the screen has no words for is left as it
// is; a run comes at its time or not at all; and it says who has to start a server first that no schedule can. From
// .local/panel, after ./local.sh:
//   ../php/php.exe ../../tests/schedules.php
// It leaves no user, node, egg, server or schedule behind.
define('LARAVEL_START', microtime(true)); // as public/index.php does; Pelican's footer reads it
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->instance('request', Illuminate\Http\Request::create('/'));
$kernel->bootstrap();

use App\Enums\SubuserPermission as May;
use App\Facades\Activity;
use App\Filament\Server\Resources\Schedules\Pages\ListSchedules;
use App\Jobs\Schedule\RunTaskJob;
use App\Models\ActivityLog;
use App\Models\Allocation;
use App\Models\Egg;
use App\Models\Node;
use App\Models\Schedule;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\Task;
use App\Models\User;
use App\Services\Schedules\ProcessScheduleService;
use Filament\Facades\Filament;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use QuackHost\Livery\Pages\ServerSchedules;
use QuackHost\Livery\Power;
use QuackHost\Livery\ScheduleRuns;
use QuackHost\Livery\Schedules;

// Many are made here in a moment, more than Pelican lets one server have made in one.
config(['cache.default' => 'array', 'app.debug' => false, 'http.rate_limit.default' => 1000]);
Illuminate\Support\Facades\Cache::setDefaultDriver('array');
$hot = tempnam(sys_get_temp_dir(), 'schedules-hot-');
file_put_contents($hot, 'http://127.0.0.1:5173');
Illuminate\Support\Facades\Vite::useHotFile($hot);
register_shutdown_function(fn () => @unlink($hot));
Queue::fake([RunTaskJob::class]);

// Wings, as it answers the few things asked of it here; what it was sent is kept.
$wings = ['state' => 'running', 'down' => false, 'sent' => []];
Http::fake(function ($request) use (&$wings) {
    if ($wings['down']) {
        throw new ConnectionException('no answer');
    }
    $path = parse_url($request->url(), PHP_URL_PATH);
    if ($request->method() !== 'GET') {
        $wings['sent'][] = basename($path) . ' ' . ($request['action'] ?? implode('', $request['commands'] ?? []));

        return Http::response('', 202);
    }
    $one = ['state' => $wings['state'], 'utilization' => ['uptime' => 60000, 'memory_bytes' => 1, 'disk_bytes' => 1]];

    return Http::response($path === '/api/servers' ? Server::query()->pluck('uuid')->map(fn ($uuid) => ['configuration' => ['uuid' => $uuid]] + $one)->all() : $one);
});

$suffix = Str::lower(Str::random(6));
$results = $made = [];
$keep = function ($model) use (&$made) {
    $made[] = $model;

    return $model;
};
$person = fn (string $name) => $keep(User::factory()->create(['username' => "$name$suffix", 'email' => "$name-$suffix@example.com", 'timezone' => 'Europe/Oslo']));

// Who is asking, on which server: each is a request of its own.
$on = function (User $user, Server $server) use ($app) {
    Illuminate\Support\Facades\Context::flush();
    $app['auth']->forgetGuards();
    $app['auth']->guard()->setUser($user->fresh());
    Filament::setCurrentPanel(Filament::getPanel('server'));
    Filament::setTenant($server->fresh(), isQuiet: true);
    Filament::bootCurrentPanel();
};
// What a press answers, or the number of its refusal.
$press = function (string $method, mixed ...$with) {
    try {
        $component = Livewire::test(ServerSchedules::class);
        $component->call($method, ...$with);
        $status = (fn () => $this->lastState->getResponse()->getStatusCode())->call($component);

        return $status >= 400 ? $status : ($component->effects['returns'][0] ?? null);
    } catch (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
        return $exception->getStatusCode();
    } catch (Illuminate\Database\Eloquent\ModelNotFoundException) {
        return 404;
    }
};
$step = fn (int|float $at, string $kind, string $text = '', ?int $id = null) => ['id' => $id, 'at' => $at, 'kind' => $kind, 'text' => $text];
$draft = fn (array $steps, array $with = []) => $with + ['name' => 'Morning restart', 'on' => true, 'every' => 'day', 'onlyRunning' => true, 'steps' => $steps];

try {
    $owner = $person('owner');
    $staff = $person('staff');
    $node = $keep(Node::factory()->create(['fqdn' => "wings-$suffix.test", 'scheme' => 'https', 'daemon_listen' => 8080, 'daemon_connect' => 8080, 'maintenance_mode' => false]));
    $egg = $keep(Egg::factory()->create(['name' => "Pond $suffix", 'tags' => [], 'features' => [], 'startup_commands' => ['Default' => 'run'], 'docker_images' => ['One' => 'one'], 'script_install' => '']));
    $serverOf = function (User $who, string $name, int $port) use ($node, $egg, $keep) {
        $main = Allocation::factory()->create(['node_id' => $node->id, 'ip' => '10.0.0.1', 'port' => $port, 'server_id' => null]);
        $server = $keep(Server::factory()->create(['name' => $name, 'owner_id' => $who->id, 'node_id' => $node->id, 'egg_id' => $egg->id, 'allocation_id' => $main->id, 'status' => null, 'installed_at' => now(), 'startup' => 'run', 'image' => 'one', 'backup_limit' => 3]));
        $main->update(['server_id' => $server->id]);

        return $server;
    };
    $server = $serverOf($owner, 'Goose Island', 25565);
    $other = $serverOf($person('stranger'), 'Elsewhere', 25570);
    $member = Subuser::create(['user_id' => $staff->id, 'server_id' => $server->id, 'permissions' => ['websocket.connect']]);
    $may = function (May ...$permissions) use ($member) {
        $member->update(['permissions' => ['websocket.connect', ...array_map(fn (May $one) => $one->value, $permissions)]]);
        cache()->flush();
    };
    // A schedule as Pelican keeps one: its cron line, and each task's action, payload and wait.
    $set = function (string $cron, array $tasks, array $with = [], ?Server $of = null) use ($server) {
        $fields = array_combine(['cron_minute', 'cron_hour', 'cron_day_of_month', 'cron_month', 'cron_day_of_week'], explode(' ', $cron));
        // Filament gives whatever is made while a server is open to that server.
        $schedule = Schedule::withoutEvents(fn () => Schedule::create($with + $fields + ['server_id' => ($of ?? $server)->id, 'name' => 'Set elsewhere', 'timezone' => 'Europe/Oslo', 'next_run_at' => now()->addDay()]));
        foreach ($tasks as $at => $task) {
            $schedule->tasks()->create(['sequence_id' => $at + 1, 'action' => $task[0], 'payload' => $task[1], 'time_offset' => $task[2], 'continue_on_failure' => $task[3] ?? false]);
        }

        return $schedule->fresh();
    };
    $on($owner, $server);

    /* Read and kept ----------------------------------------------------------------------------------------------------- */

    $said = fn (string $cron, int ...$waits) => Schedules::words(Schedules::read($set($cron, array_map(fn (int $wait) => ['command', 'say hi', $wait], $waits))));
    $words = [
        ['55 5 * * *', [0, 300], 'Every day, 05:55 to 06:00'],
        ['0 4 * * *', [0], 'Every day at 04:00'],
        ['0 20 * * 6', [0, 0, 7200], 'Every Saturday, 20:00 to 22:00'],
        ['55 23 * * 1-5', [0, 300], 'Monday to Friday, 23:55 to 00:00'],
        ['30 18 * * 0,5', [0], 'Every Friday and Sunday at 18:30'],
        ['0 3 1 * *', [0], 'On the 1st of every month at 03:00'],
        ['0 */6 * * *', [0], 'Every 6 hours, on the hour'],
        ['55 * * * *', [0, 240], 'Every hour, at 55 past'],
        ['*/15 * * * *', [0, 600], 'Every 15 minutes'],
        ['* * * * *', [0], 'Every minute'],
        // Past its hour, or past when it comes round again, there is no such time to show: the cron line, and minutes in.
        ['55 * * * *', [0, 600], 'On the cron line 55 * * * *'],
        ['*/5 * * * *', [0, 600], 'On the cron line */5 * * * *'],
        ['0 6 * 12 *', [0], 'On the cron line 0 6 * 12 *'],
        ['0 6 1 * 1', [0], 'On the cron line 0 6 1 * 1'],
        ['0 14 * * *', [0, 50400], 'On the cron line 0 14 * * *'],
    ];
    $wrong = array_filter($words, fn (array $one) => $said($one[0], ...$one[1]) !== $one[2]);
    $results['a schedule is said as a person says it' . ($wrong ? ': ' . json_encode(array_map(fn ($one) => [$one[0], $said($one[0], ...$one[1])], array_values($wrong))) : '')] = $wrong === [];

    $same = array_filter([...$words, ['0 6 * * *', [0, 30, 45], ''], ['10 22 * * 6', [0, 900, 900, 900, 900, 900, 900, 900, 900, 900], ''], ['0 6 31 * *', [0, 86000], ''], ['*/20 * * * *', [60, 1000], '']], function (array $one) use ($set) {
        $schedule = $set($one[0], array_map(fn (int $wait) => ['command', 'say hi', $wait], $one[1]));
        $timetable = Schedules::read($schedule);

        return implode(' ', Schedules::cron($timetable)) !== str_replace(['1-5', '0,5'], ['1,2,3,4,5', '0,5'], $one[0]) || Schedules::waits($timetable) !== $one[1];
    });
    $results['and kept as it was, its cron line and every wait to the second' . ($same ? ': ' . json_encode(array_column($same, 0)) : '')] = $same === [];

    /* Saved ------------------------------------------------------------------------------------------------------------- */

    $server->schedules()->delete();
    $weekly = $draft([$step(22 * 60, 'command', "say Time's up"), $step(20 * 60, 'command', '  say Begin  ')], ['name' => ' Build contest ', 'every' => 'week', 'days' => [5]]);
    $came = $press('save', null, $weekly);
    $contest = Schedule::find($came['id'] ?? 0);
    $tasks = fn (?Schedule $schedule) => $schedule?->fresh()->tasks->sortBy('sequence_id')->map(fn (Task $task) => [$task->action, $task->payload, $task->time_offset])->values()->all();
    $results['a new one is saved, its steps in their order and two hours apart'] = $contest?->name === 'Build contest' && $tasks($contest) === [['command', 'say Begin', 0], ['command', "say Time's up", 7200]]
        && [$contest->cron_minute, $contest->cron_hour, $contest->cron_day_of_week] === ['0', '20', '6'];
    $results['in the reader\'s time zone, with its next time'] = $contest->timezone === 'Europe/Oslo' && $contest->next_run_at->setTimezone('Europe/Oslo')->format('D H:i') === 'Sat 20:00' && $contest->next_run_at->isFuture();
    $results['and in the server\'s activity'] = ActivityLog::where('event', 'server:schedule.create')->latest('id')->first()?->properties['name'] === 'Build contest';
    $results['the list says it'] = $came['list'][0]['words'] === 'Every Saturday, 20:00 to 22:00' && str_contains($came['list'][0]['next'], '20:00') && $came['list'][0]['last'] === 'Never' && str_starts_with($came['at'], now('Europe/Oslo')->format('H:'));
    // Where no answer comes to a press, it may have been done all the same, and is pressed again.
    $again = $press('save', null, $weekly);
    $results['saved again, as where no answer came, it is there once'] = ($again['id'] ?? null) === $contest->id && count($again['list']) === 1;
    $also = $press('save', null, ['days' => [6]] + $weekly);
    Carbon::setTestNow(now()->addMinutes(3));
    $later = $press('save', null, $weekly);
    Carbon::setTestNow();
    $results['one on another day is another, and so is one like it made later'] = count(array_unique([$contest->id, $also['id'] ?? 0, $later['id'] ?? 0])) === 3 && count($later['list'] ?? []) === 3;
    Schedule::query()->whereKey([$also['id'], $later['id']])->get()->each->delete();

    $over = $press('save', null, $draft([$step(0, 'restart'), $step(23 * 60 + 55, 'command', 'say Soon')]));
    $results['a step after midnight comes after the evening before it'] = $tasks(Schedule::find($over['id'])) === [['command', 'say Soon', 0], ['power', 'restart', 300]] && Schedule::find($over['id'])->cron_hour === '23';
    $starts = Schedule::find($press('save', null, $draft([$step(480, 'start')]))['id']);
    $results['one that begins with Start is not only for a running server'] = $starts->only_when_online === false;
    $results['one that is off is kept off'] = Schedule::find($press('save', null, $draft([$step(480, 'stop')], ['on' => false]))['id'])->is_active === false;

    $count = $server->schedules()->count();
    $bad = [
        'no name' => $draft([$step(0, 'restart')], ['name' => ' ']), 'no steps' => $draft([]), 'no days' => $draft([$step(0, 'restart')], ['every' => 'week', 'days' => []]),
        'a ninth day' => $draft([$step(0, 'restart')], ['every' => 'week', 'days' => [8]]), 'no such choice' => $draft([$step(0, 'restart')], ['every' => 'year']),
        'a time past midnight' => $draft([$step(1440, 'restart')]), 'a minute past its hour' => $draft([$step(60, 'restart')], ['every' => 'hours', 'n' => 1]),
        'a step past its next run' => $draft([$step(15, 'restart')], ['every' => 'minutes', 'n' => 15]), 'an empty command' => $draft([$step(0, 'command', ' ')]),
        'a step there is not' => $draft([$step(0, 'delete_files', '/')]), 'a step from nowhere kept' => $draft([$step(0, 'kept')]),
        'eleven steps' => $draft(array_fill(0, 11, $step(0, 'restart'))),
    ];
    $let = array_keys(array_filter($bad, fn (array $one) => $press('save', null, $one) !== 422));
    $results['what the page would not send is refused: ' . implode(', ', array_keys($bad)) . ($let ? ' — not: ' . implode(', ', $let) : '')] = $let === [] && $server->schedules()->count() === $count;
    $never = $press('save', null, $draft([$step(0, 'restart')], ['every' => 'custom', 'cron' => '0 6 31 2 *']));
    $none = $press('save', null, $draft([$step(0, 'restart')], ['every' => 'custom', 'cron' => '99 6 * * *']));
    $results['a cron line no time fits is said by its field'] = isset($never['faults']['cron'], $none['faults']['cron']) && $server->schedules()->count() === $count;
    $results['one that does is kept as it is'] = ($custom = Schedule::find($press('save', null, $draft([$step(0, 'restart'), $step(45, 'backup')], ['every' => 'custom', 'cron' => '0 6 * 1-3 MON']))['id'] ?? 0)) && $custom->cron_month === '1-3' && $custom->cron_day_of_week === 'MON' && $tasks($custom)[1] === ['backup', '', 2700];

    $comes = $press('comes', null, ['every' => 'day', 'steps' => [['at' => 355], ['at' => 360]]]);
    $results['when a draft comes round is said before it is saved, with its cron line'] = substr_count($comes['coming'], '05:55') === 3 && $comes['cron'] === '55 5 * * *';

    /* Changed: what stands already --------------------------------------------------------------------------------------- */

    $old = $set('0 4 * * *', [['power', 'kill', 0], ['delete_files', "logs/old\n*.tmp", 30], ['backup', 'cache/', 60, true], ['command', 'say hi', 30]], ['only_when_online' => true]);
    $read = collect($press('look')['list'])->firstWhere('id', $old->id);
    $results['a step the screen has no words for has a name, and what it is about'] = array_column($read['steps'], 'kind') === ['kept', 'kept', 'backup', 'command'] && $read['steps'][0]['label'] === 'Force stop' && $read['steps'][1]['about'] === 'logs/old, *.tmp' && $read['steps'][2]['leaves'] === 'cache/';
    $asItWas = ['name' => 'Renamed', 'on' => true, 'every' => 'day', 'onlyRunning' => true, 'steps' => $read['steps']];
    $ids = $old->tasks->pluck('id')->sort()->values()->all();
    $press('save', $old->id, $asItWas);
    $results['a new name changes no step of it'] = $old->fresh()->name === 'Renamed' && $old->fresh()->tasks->pluck('id')->sort()->values()->all() === $ids;
    $press('save', $old->id, ['steps' => [...$read['steps'], $step(300, 'restart')]] + $asItWas);
    $results['a step more leaves the others as they were, what the screen doesn\'t show too'] = $tasks($old) === [['power', 'kill', 0], ['delete_files', "logs/old\n*.tmp", 30], ['backup', 'cache/', 60], ['command', 'say hi', 30], ['power', 'restart', 3480]]
        && $old->fresh()->tasks->firstWhere('action', 'backup')->continue_on_failure === true;

    $abroad = $set('0 6 * * *', [['power', 'restart', 0]], ['timezone' => 'America/New_York']);
    $twin = $set('0 6 * * *', [['power', 'restart', 0]], ['timezone' => 'Europe/Berlin']);
    $read = collect($press('look')['list'])->keyBy('id');
    $results['whose clock it is on is said, where it is not the reader\'s'] = $read[$abroad->id]['zone'] === "Its times are New York's, where it was made." && $read[$twin->id]['zone'] === null && str_contains($read[$abroad->id]['coming'], '12:00');
    $press('save', $abroad->id, ['name' => 'Still theirs', 'on' => true, 'every' => 'day', 'onlyRunning' => false, 'steps' => $read[$abroad->id]['steps']]);
    $results['and a new name leaves it there'] = $abroad->fresh()->timezone === 'America/New_York' && $abroad->fresh()->name === 'Still theirs' && in_array($abroad->fresh()->next_run_at->setTimezone('America/New_York')->format('H:i'), ['06:00'], true);

    /* Run now ------------------------------------------------------------------------------------------------------------ */

    $run = $set('55 5 * * *', [['command', 'say Soon', 0], ['power', 'restart', 300]], ['only_when_online' => true]);
    $wings['sent'] = [];
    $came = $press('runNow', $run->id);
    $at = fn (int $minutes = 0) => now('Europe/Oslo')->addMinutes($minutes)->format('H:i');
    $queued = Queue::pushed(RunTaskJob::class, fn (RunTaskJob $job) => $job->task->schedule_id === $run->id);
    $results['run now plays the first step at once, and says when the last comes'] = $wings['sent'] === ['commands say Soon'] && $came['said'] === "Began at {$at()}. The restart comes at {$at(5)}.";
    $results['the next one waits as long as it is after it'] = $queued->count() === 1 && $queued->first()->delay === 300;
    $now = collect($came['list'])->firstWhere('id', $run->id);
    $results['meanwhile it is said to run'] = $now['next'] === 'Running now' && $now['running'] === true && abs($now['due'] - now()->addMinutes(5)->getTimestampMs()) < 5000;
    $results['and is not run over itself'] = ($press('runNow', $run->id)['refused'] ?? '') === "It is running already. The restart comes at {$at(5)}." && count($wings['sent']) === 1;
    $steps = $now['steps'];
    $came = $press('save', $run->id, ['name' => 'Quieter', 'on' => true, 'every' => 'day', 'onlyRunning' => true, 'steps' => $steps]);
    $results['a new name lets the run go on'] = $came['stopped'] === false && $run->fresh()->is_processing;
    $steps[1]['at'] = 420;
    $came = $press('save', $run->id, ['name' => 'Quieter', 'on' => true, 'every' => 'day', 'onlyRunning' => true, 'steps' => $steps]);
    $results['other steps end it, and that is said'] = $came['stopped'] === true && !$run->fresh()->is_processing;

    $once = $set('0 5 * * *', [['command', 'say One', 0], ['command', 'say Two', 0]]);
    $results['one whose steps come together says so'] = $press('runNow', $once->id)['said'] === "Ran at {$at()}. The console shows each step.";
    $wings['state'] = 'offline';
    cache()->flush();
    $idle = $set('0 5 * * *', [['command', 'say One', 0]], ['only_when_online' => true, 'last_run_at' => '2026-01-02 03:04:05']);
    $results['one for a running server is not run on a stopped one'] = str_starts_with($press('runNow', $idle->id)['refused'], 'It runs only while the server is running.') && !$idle->fresh()->is_processing;
    $results['and is not said to have run'] = $idle->fresh()->last_run_at->toDateTimeString() === '2026-01-02 03:04:05';
    [$wings['state'], $wings['down']] = ['running', true];
    cache()->flush();
    $once->fresh()->forceFill(['is_processing' => false])->save();
    $came = $press('runNow', $once->id);
    $results['a machine that doesn\'t answer is said, and nothing says a time it won\'t keep'] = str_contains($came['refused'] ?? '', "didn't answer, so nothing was run") && collect($came['list'])->firstWhere('id', $contest->id)['next'] === 'Not now';
    $wings['down'] = false;
    cache()->flush();
    $node->refresh();
    $results['a schedule with no steps has nothing to run, and opens on one to write'] = ($bare = $set('0 5 * * *', [])) && str_starts_with($press('runNow', $bare->id)['refused'], 'It has no steps yet.') && collect($press('look')['list'])->firstWhere('id', $bare->id)['steps'] == [['id' => null, 'kind' => 'command', 'text' => '', 'at' => 300]];

    /* A run at its time, or not at all ------------------------------------------------------------------------------------ */

    $runs = app(ProcessScheduleService::class);
    $due = fn (int $minutes) => $set('0 6 * * *', [['power', 'restart', 0]], ['next_run_at' => now()->subMinutes($minutes), 'last_run_at' => '2026-01-02 03:04:05']);
    $results['Pelican runs a schedule through livery\'s'] = $runs instanceof ScheduleRuns;
    $late = $due(45);
    $results['one due three quarters of an hour ago, as the panel was down, waits for its next time'] = $runs->handle($late) === false && $late->fresh()->next_run_at->isFuture() && !$late->fresh()->is_processing && $late->fresh()->last_run_at->toDateTimeString() === '2026-01-02 03:04:05';
    $timely = $due(1);
    $results['one due a minute ago runs'] = $runs->handle($timely) === true && Queue::pushed(RunTaskJob::class, fn (RunTaskJob $job) => $job->task->schedule_id === $timely->id)->count() === 1;

    $lost = $due(0);
    $runs->handle($lost);
    $lost->tasks()->first()->forceFill(['is_queued' => true])->save();
    Schedules::letGo();
    $results['a run under way is left alone'] = $lost->fresh()->is_processing;
    Task::query()->where('schedule_id', $lost->id)->toBase()->update(['updated_at' => now()->subMinutes(20)]);
    $results['one that lost its next step no longer counts as running'] = Schedules::underWay($lost->fresh()) === null;
    Schedules::letGo();
    $results['and is let go, to run at its next time'] = !$lost->fresh()->is_processing && !$lost->tasks()->first()->is_queued;

    // What a run would have done that is passed over, as the server is down already, where something starts that again by itself.
    $egg->update(['config_stop' => 'stop']);
    $stays = [];
    Power::returnsFrom(fn () => null, function (Server $its) use (&$stays) {
        $stays[] = $its->name;
    });
    $passed = function (array $tasks, bool $onlyRunning = true) use ($set, $runs, &$stays) {
        [$stays, $one] = [[], $set('0 6 * * *', $tasks, ['only_when_online' => $onlyRunning])];

        return [$runs->handle($one), $stays];
    };
    $wings['state'] = 'offline';
    cache()->flush();
    $down = array_map(fn (array $tasks) => $passed($tasks), [
        'a stop' => [['power', 'stop', 0]],
        'a word first' => [['command', 'say Bye', 0], ['power', 'stop', 60]],
        'without saving' => [['power', 'kill', 0]],
        'its own command' => [['command', 'stop', 0]],
        'a backup after it' => [['power', 'restart', 0], ['power', 'stop', 60], ['backup', '', 60]],
    ]);
    $results['one that is passed over as the server is down has it stay down, where it would have stopped it'] = $down === array_fill_keys(array_keys($down), [false, ['Goose Island']]) ?: $down;
    $down = array_map(fn (array $tasks) => $passed($tasks), [
        'a restart' => [['power', 'restart', 0]],
        'a start after it' => [['power', 'stop', 0], ['backup', '', 60], ['power', 'start', 300]],
        'its own command, and a start' => [['command', 'stop', 0], ['power', 'start', 300]],
        'words' => [['command', 'say stop', 0]],
    ]);
    $results['but not where it would have it up in the end, or leaves that alone'] = $down === array_fill_keys(array_keys($down), [false, []]) ?: $down;
    $results['one that runs does its steps itself'] = ($said = $passed([['power', 'stop', 0]], false)) === [true, []] ?: $said;
    $wings['state'] = 'running';
    cache()->flush();
    $results['as it does on a server that is up'] = ($said = $passed([['power', 'stop', 0]])) === [true, []] ?: $said;

    /* Who may ------------------------------------------------------------------------------------------------------------ */

    $theirs = $set('0 5 * * *', [['power', 'restart', 0]], [], $other);
    $results['another server\'s is out of reach'] = $press('save', $theirs->id, $draft([$step(0, 'restart')])) === 404 && $press('remove', $theirs->id)['at'] === null && $theirs->fresh() !== null && $press('runNow', $theirs->id) === 404;
    $may(May::ScheduleRead);
    $on($staff, $server);
    $results['staff who may only read them change nothing'] = [$press('save', null, $draft([$step(0, 'restart')])), $press('save', $run->id, $draft([$step(0, 'restart')])), $press('remove', $run->id), $press('runNow', $run->id)] === [403, 403, 403, 403];
    $html = Livewire::test(ServerSchedules::class)->html();
    $results['and see no button that would'] = !str_contains($html, 'New schedule</button>') && !str_contains($html, 'Run now') && !str_contains($html, '>Delete</button>') && str_contains($html, 'Quieter');
    $may(May::ScheduleRead, May::ScheduleCreate, May::ScheduleUpdate);
    $on($staff, $server);
    $results['nobody has done for them what they may not do'] = $press('save', null, $draft([$step(0, 'restart')])) === 403 && $press('save', null, $draft([$step(0, 'command', 'op me')])) === 403;
    $read = collect($press('look')['list'])->firstWhere('id', $run->id);
    $results['though they may name one that does'] = isset($press('save', $run->id, ['name' => 'By staff', 'on' => true, 'every' => 'day', 'onlyRunning' => true, 'steps' => $read['steps']])['id']) && $run->fresh()->name === 'By staff';
    $on($owner, $server);
    $gone = $press('remove', $run->id);
    $results['deleted, it is gone, with its steps, and it says when'] = preg_match('~^\d\d:\d\d$~', $gone['at'] ?? '') === 1 && Schedule::find($run->id) === null && Task::where('schedule_id', $run->id)->doesntExist() && ActivityLog::where('event', 'server:schedule.delete')->latest('id')->first()?->properties['name'] === 'By staff';

    $twice = $press('remove', $run->id);
    $results['deleted again, as where no answer came, it was already'] = is_array($twice) && array_key_exists('at', $twice) && $twice['at'] === null && $twice['list'] === $gone['list']
        && ActivityLog::where('event', 'server:schedule.delete')->get()->filter(fn (ActivityLog $log) => $log->properties['name'] === 'By staff')->count() === 1;

    /* A server nobody has started ----------------------------------------------------------------------------------------- */

    $results['a server whose game asks for no EULA is started by any schedule'] = $press('look')['barred'] === '';
    $asks = $keep(Egg::factory()->create(['name' => "Paper $suffix", 'tags' => ['minecraft'], 'features' => ['eula'], 'startup_commands' => ['Default' => 'run'], 'docker_images' => ['One' => 'one'], 'script_install' => '']));
    Filament::setTenant(null, isQuiet: true); // what is made is otherwise the server's last open
    $still = $serverOf($owner, 'Still Pond', 25575);
    $still->update(['egg_id' => $asks->id]);
    Subuser::create(['user_id' => $staff->id, 'server_id' => $still->id, 'permissions' => ['websocket.connect', May::ScheduleRead->value]]);
    $barred = function (User $who) use ($on, $press, $still) {
        $on($who, $still);

        return $press('look')['barred'];
    };
    $results['one that asks for it says to start it by hand first, which accepts it'] = $barred($owner) === "Start the server yourself once first: that accepts the Minecraft EULA, which a schedule can't" ?: $barred($owner);
    $results['and staff who may not start it, who has to'] = $barred($staff) === "owner$suffix has to start the server once first: that accepts the Minecraft EULA, which a schedule can't" ?: $barred($staff);
    Activity::event('server:power.start')->subject($still)->actor($owner)->log();
    $results['and once it was started, nothing more'] = $barred($owner) === '' ?: $barred($owner);
    $on($owner, $server);

    /* The page ------------------------------------------------------------------------------------------------------------ */

    $get = function (User $user, string $path) use ($app, $kernel) {
        Illuminate\Support\Facades\Context::flush();
        $app['auth']->forgetGuards();
        $app['session']->forgetDrivers();
        $app->forgetInstance('session.store');
        $app->forgetScopedInstances();
        Illuminate\Support\Facades\Facade::clearResolvedInstance('filament');
        $app['auth']->guard()->setUser($user->fresh());
        $request = Request::create($path, 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html']);
        $app->instance('request', $request);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        return $response;
    };
    Schedules::nightlyFrom(fn () => ['at' => Carbon::parse('2026-12-20 03:00', 'UTC'), 'keeps' => 14]);
    $page = $get($owner, "/server/$server->uuid_short/schedules");
    $results['the page opens, with each schedule in it before its script runs'] = $page->getStatusCode() === 200 && str_contains($page->getContent(), 'Every Saturday, 20:00 to 22:00') && str_contains($page->getContent(), 'livery/resources/js/schedules.js');
    $results['and the nightly backup\'s time, on the reader\'s clock'] = str_contains(preg_replace('/\s+/', ' ', $page->getContent()), 'The nightly backup is set on <a href="backups" class="lv-link">Backups</a>, and runs at 04:00.');
    $gone = array_map(fn (string $path) => $get($owner, "/server/$server->uuid_short/schedules/$path")->headers->get('Location'), ['create', (string) $contest->id, "$contest->id/edit"]);
    $results['an address from before leads to it'] = count(array_filter($gone, fn (?string $to) => str_ends_with((string) $to, "/server/$server->uuid_short/schedules"))) === 3;
    $results['and it is Pelican\'s list that it stands in for'] = app(ListSchedules::class) instanceof ServerSchedules;
} finally {
    foreach (array_reverse($made) as $model) {
        if ($model instanceof Server) {
            $model->schedules()->delete();
            $model->subusers()->delete();
            Allocation::where('server_id', $model->id)->update(['server_id' => null]);
        }
        Illuminate\Database\Eloquent\Model::withoutEvents(fn () => $model->newQuery()->whereKey($model->getKey())->toBase()->delete());
    }
    if (isset($node)) {
        Allocation::where('node_id', $node->id)->delete();
    }
}

foreach ($results as $name => $ok) {
    echo ($ok === true ? 'ok    ' : 'FAIL  ') . $name . (is_bool($ok) ? '' : ': ' . json_encode($ok, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . PHP_EOL;
}
echo count(array_filter($results, fn (mixed $ok) => $ok === true)) . ' of ' . count($results) . PHP_EOL;
exit(array_filter($results, fn (mixed $ok) => $ok !== true) === [] ? 0 : 1);
