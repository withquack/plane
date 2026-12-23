<?php

namespace QuackHost\Livery\Pages;

use App\Enums\ContainerStatus;
use App\Enums\ResourceLimit;
use App\Enums\SubuserPermission;
use App\Extensions\Tasks\TaskService;
use App\Facades\Activity;
use App\Filament\Server\Resources\Schedules\Pages\ListSchedules;
use App\Models\Schedule;
use App\Models\Server;
use App\Models\Task;
use App\Services\Schedules\ProcessScheduleService;
use Carbon\CarbonInterface;
use Filament\Facades\Filament;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Renderless;
use QuackHost\Livery\Eula;
use QuackHost\Livery\People;
use QuackHost\Livery\Schedules;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

/**
 * Schedules, as the drawing has it (drawings/plane, servers/[id]/schedules.astro in design): what the server does by
 * itself, and when. The list says each one's name, when it runs and when it next will; the chosen one stands beside it,
 * to change: how often it comes round, and its steps, each at a time of its own. Where Pelican has four pages for one
 * schedule, and a step waits so many seconds after the one before it, "06:00" here is when the server restarts.
 *
 * The page is drawn once, and its script (resources/js/schedules.js) keeps what is being changed; each method below
 * answers one press, with the list as it then is or why not, in words. A new schedule is kept nowhere until it is saved.
 * LiveryProvider puts this in Pelican's list's place, and leads its other three pages here.
 */
class ServerSchedules extends ListSchedules
{
    /** What a step may do, in the order the drawing has them. */
    public const KINDS = ['command' => 'Send a command', 'restart' => 'Restart', 'backup' => 'Take a backup', 'start' => 'Start', 'stop' => 'Stop'];

    /** How long a new schedule like one just made is that one, saved again, in minutes. */
    private const SAME = 2;

    protected string $view = 'livery::schedules';

    /** Pelican's list is not drawn, so its table is left without columns, and asks for nothing. */
    public function table(Table $table): Table
    {
        return $table->query(fn () => Schedule::query()->whereRaw('1 = 0'));
    }

    /* What is pressed ---------------------------------------------------------------------------------------------- */

    /**
     * The list as it is now: a time in it has passed, a run has ended, or the server was started.
     *
     * @return array{list: array<int, array<string, mixed>>, barred: string}
     */
    #[Renderless]
    public function look(): array
    {
        $this->allow(SubuserPermission::ScheduleRead);

        return ['list' => $this->listed(), 'barred' => $this->barred()];
    }

    /**
     * The next times a timetable not yet saved comes round, and its cron line.
     *
     * @param array<string, mixed> $draft
     * @return array{coming: string, cron: string}
     */
    #[Renderless]
    public function comes(?int $id, array $draft): array
    {
        $this->allow(SubuserPermission::ScheduleRead);
        $timetable = $this->timetable($draft);
        $cron = Schedules::cron($timetable);
        $zone = $id === null ? Schedules::clock() : ($this->schedule($id)->timezone ?: 'UTC');

        return ['coming' => self::coming($cron, $zone), 'cron' => implode(' ', $cron)];
    }

    /**
     * One at a time, so a new one saved again, as no answer came to the first press, is there once.
     *
     * @param array<string, mixed> $draft
     * @return array{id?: int, at?: string, stopped?: bool, list?: array<int, array<string, mixed>>, faults?: array<string, string>, refused?: string}
     */
    #[Renderless]
    public function save(?int $id, array $draft): array
    {
        $this->allow($id === null ? SubuserPermission::ScheduleCreate : SubuserPermission::ScheduleUpdate);

        return Cache::lock("livery.schedules.{$this->server()->id}", 30)->block(10, fn () => $this->keep($id, $draft));
    }

    /**
     * @param array<string, mixed> $draft
     * @return array{id?: int, at?: string, stopped?: bool, list?: array<int, array<string, mixed>>, faults?: array<string, string>, refused?: string}
     */
    private function keep(?int $id, array $draft): array
    {
        $server = $this->server();
        $schedule = $id === null ? new Schedule(['server_id' => $server->id, 'timezone' => Schedules::clock()]) : $this->schedule($id);
        $timetable = $this->timetable($draft);
        $name = trim((string) ($draft['name'] ?? ''));
        abort_if($name === '' || mb_strlen($name) > 255, 422);

        $cron = Schedules::cron($timetable);
        if (Schedules::next($cron, $schedule->timezone ?: 'UTC', 1) === []) {
            return ['faults' => ['cron' => 'No time fits these five fields. Write them such as 0 6 * * *']];
        }

        $tasks = $this->tasks($schedule, $timetable);
        $starts = Schedules::inOrder($timetable)[0]['kind'] === 'start';
        $does = fn (Schedule $one) => $one->tasks->sortBy('sequence_id')->map(fn (Task $task) => $task->only(['action', 'payload', 'time_offset', 'continue_on_failure']))->values()->all();

        if ($id === null) {
            $same = fn (Schedule $one) => $does($one) === $tasks && [$one->cron_minute, $one->cron_hour, $one->cron_day_of_month, $one->cron_month, $one->cron_day_of_week] === $cron;
            if ($made = $server->schedules()->with('tasks')->where('name', $name)->where('created_at', '>', now()->subMinutes(self::SAME))->get()->first($same)) {
                return ['id' => $made->id, 'at' => $this->now(), 'stopped' => false, 'list' => $this->listed()];
            }
            try {
                ResourceLimit::ScheduleCreate->hit($server);
            } catch (TooManyRequestsHttpException $exception) {
                return ['refused' => 'That is many new schedules in a short while. Try again in ' . ($exception->getHeaders()['Retry-After'] ?? 60) . ' seconds.'];
            }
        }

        // Steps left as they are are not written again, so a new name lets a run that is under way go on.
        $changed = ($schedule->exists ? $does($schedule) : []) !== $tasks;
        $stopped = $changed && Schedules::underWay($schedule) !== null;

        DB::transaction(function () use ($schedule, $name, $cron, $draft, $starts, $changed, $tasks) {
            $schedule->fill([
                'name' => $name,
                'cron_minute' => $cron[0],
                'cron_hour' => $cron[1],
                'cron_day_of_month' => $cron[2],
                'cron_month' => $cron[3],
                'cron_day_of_week' => $cron[4],
                'is_active' => (bool) ($draft['on'] ?? false),
                // One that begins with Start is for a server that isn't running.
                'only_when_online' => ($draft['onlyRunning'] ?? false) && !$starts,
            ] + ($changed ? ['is_processing' => false] : []));
            $schedule->next_run_at = $schedule->getNextRunDate();
            $schedule->saveOrFail();

            if ($changed) {
                $schedule->tasks()->delete();
                foreach ($tasks as $at => $task) {
                    $schedule->tasks()->create($task + ['sequence_id' => $at + 1]);
                }
            }
        });
        Activity::event($id === null ? 'server:schedule.create' : 'server:schedule.update')->subject($schedule)->property('name', $name)->log();

        return ['id' => $schedule->id, 'at' => $this->now(), 'stopped' => $stopped, 'list' => $this->listed()];
    }

    /** @return array{at: ?string, list: array<int, array<string, mixed>>} when it was deleted, or nothing for one that was already, as where no answer came to that */
    #[Renderless]
    public function remove(int $id): array
    {
        $this->allow(SubuserPermission::ScheduleDelete);
        if ($schedule = $this->server()->schedules()->find($id)) {
            $schedule->delete();
            Activity::event('server:schedule.delete')->property('name', $schedule->name)->log();
        }

        return ['at' => $schedule ? $this->now() : null, 'list' => $this->listed()];
    }

    /**
     * Plays the steps now, as far apart as they are, so a schedule can be tried before it is trusted at 06:00. What
     * comes later is said, as a restart five minutes after a press is easily forgotten.
     *
     * @return array{said?: string, refused?: string, list: array<int, array<string, mixed>>}
     */
    #[Renderless]
    public function runNow(int $id): array
    {
        $this->allow(SubuserPermission::ScheduleUpdate);
        $schedule = $this->schedule($id);
        $refuse = fn (string $why) => ['refused' => $why, 'list' => $this->listed()];

        if ($step = Schedules::underWay($schedule)) {
            return $refuse('It is running already. ' . self::last($schedule, $step));
        }
        if ($schedule->tasks->isEmpty()) {
            return $refuse('It has no steps yet. Write one, and save it.');
        }

        $silent = "The machine {$this->server()->name} runs on didn't answer, so nothing was run. Try again in a minute.";
        $began = now();
        try {
            $ran = app(ProcessScheduleService::class)->handle($schedule, true);
        } catch (Throwable $exception) {
            report($exception);

            return $refuse($this->down() ? $silent : "Its first step couldn't be done, so the rest weren't begun. The console may say why.");
        }
        if (!$ran) {
            return $refuse($this->down() ? $silent : 'It runs only while the server is running. Start the server first, or untick that above and save.');
        }
        Activity::event('server:schedule.execute')->subject($schedule)->property('name', $schedule->name)->log();

        $at = $began->copy()->setTimezone(Schedules::clock())->format('H:i');
        // The first step is played at once, whenever it comes; what is left is said by the next of them.
        $step = Schedules::underWay($schedule->refresh()->load('tasks'));
        $far = array_sum(array_slice(Schedules::waits(Schedules::read($schedule)), 1)) >= 60;

        return [
            'said' => $step && $far ? "Began at $at. " . self::last($schedule, $step) : "Ran at $at. The console shows each step.",
            'list' => $this->listed(),
        ];
    }

    /** When the last step of a run under way comes, its next one coming at a moment: "The restart comes at 06:00." */
    private static function last(Schedule $schedule, CarbonInterface $next): string
    {
        $tasks = $schedule->tasks->sortBy('sequence_id')->values();
        $at = $next->copy()->addSeconds($tasks->slice($tasks->search(fn (Task $task) => $task->is_queued) + 1)->sum('time_offset'));
        $steps = Schedules::inOrder(Schedules::read($schedule));
        $what = ['command' => 'Its last command', 'restart' => 'The restart', 'backup' => 'The backup', 'start' => 'The start', 'stop' => 'The stop'][end($steps)['kind']] ?? 'Its last step';

        return "$what comes at {$at->setTimezone(Schedules::clock())->format('H:i')}.";
    }

    /* What the page shows ------------------------------------------------------------------------------------------ */

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $server = $this->server();
        $may = fn (SubuserPermission $permission) => (bool) user()?->can($permission, $server);
        $nightly = Schedules::nightly($server);
        $service = app(TaskService::class);
        $on = new Schedule(['server_id' => $server->id]);

        return [
            'list' => $this->listed(),
            'nightly' => $nightly,
            'barred' => $this->barred(),
            'down' => $this->down(),
            'most' => $this->most(),
            // Only what the reader may do by hand may be done for them at 06:00; a server that keeps no backups takes none.
            'kinds' => array_filter(self::KINDS, function (string $kind) use ($service, $on) {
                [$action, $payload] = Schedules::task(['kind' => $kind, 'text' => '']);

                return (bool) $service->get($action)?->canCreate($on, user(), $payload);
            }, ARRAY_FILTER_USE_KEY),
            'may' => [
                'create' => $may(SubuserPermission::ScheduleCreate),
                'update' => $may(SubuserPermission::ScheduleUpdate),
                'remove' => $may(SubuserPermission::ScheduleDelete),
            ],
        ];
    }

    /**
     * What stands under the step that would start a server which nobody has started yet: it would stop at once, as whoever
     * first presses Start accepts Minecraft's EULA by that (Eula), and a schedule is nobody.
     */
    private function barred(): string
    {
        $server = $this->server();
        if (!Eula::asks($server)) {
            return '';
        }

        return (user()?->can(SubuserPermission::ControlStart, $server) ? 'Start the server yourself once first' : People::name($server->user) . ' has to start the server once first')
            . ": that accepts the Minecraft EULA, which a schedule can't";
    }

    /** Every schedule, as the list and the panel beside it say one. @return array<int, array<string, mixed>> */
    private function listed(): array
    {
        $down = $this->down();

        return $this->server()->schedules()->with('tasks')->orderBy('id')->get()->map(function (Schedule $schedule) use ($down) {
            $timetable = Schedules::read($schedule);
            $fields = explode(' ', $timetable['cron']);
            $next = $schedule->is_active ? Schedules::next($fields, $schedule->timezone ?: 'UTC', 1) : [];
            $step = Schedules::underWay($schedule);

            return $timetable + [
                'id' => $schedule->id,
                'name' => $schedule->name,
                'on' => $schedule->is_active,
                'running' => $step !== null,
                'onlyRunning' => $schedule->only_when_online,
                'words' => Schedules::words($timetable),
                'next' => match (true) {
                    $step !== null => 'Running now',
                    !$schedule->is_active => 'Off',
                    $down => 'Not now',
                    default => $next ? Schedules::upcoming($next[0]) : 'Never',
                },
                'coming' => self::coming($fields, $schedule->timezone ?: 'UTC'),
                'last' => Schedules::upcoming($schedule->last_run_at) ?: 'Never',
                'zone' => Schedules::elsewhere($schedule),
                // When what is said here is no longer so, in milliseconds, for the page to ask again then.
                'due' => ($step ?? $next[0] ?? null)?->getTimestampMs(),
            ];
        })->all();
    }

    /** @param string[] $cron */
    private static function coming(array $cron, string $zone): string
    {
        return implode('; ', array_map(Schedules::upcoming(...), Schedules::next($cron, $zone))) ?: 'Never';
    }

    /* What they are made of ---------------------------------------------------------------------------------------- */

    /**
     * A draft as the page's script sends it, with only what a timetable has and every part of it in its bounds. What a
     * person can get wrong, the script has said by its field already, so anything else is refused outright.
     *
     * @param array<string, mixed> $draft
     * @return array<string, mixed>
     */
    private function timetable(array $draft): array
    {
        $every = $draft['every'] ?? null;
        abort_unless(in_array($every, ['day', 'week', 'month', 'hours', 'minutes', 'custom'], true), 422);
        $whole = fn (mixed $value, int $low, int $high) => is_numeric($value) && (int) $value >= $low && (int) $value <= $high ? (int) $value : abort(422);
        $steps = array_values(array_filter((array) ($draft['steps'] ?? []), is_array(...)));
        abort_if($steps === [], 422);

        $timetable = [
            'every' => $every,
            'n' => match ($every) {
                'minutes' => $whole($draft['n'] ?? null, 1, 59),
                'hours' => $whole($draft['n'] ?? null, 1, 23),
                default => 1,
            },
            'days' => $every === 'week' ? array_values(array_unique(array_map(fn (mixed $day) => $whole($day, 0, 6), (array) ($draft['days'] ?? [])))) : [],
            'day' => $every === 'month' ? $whole($draft['day'] ?? null, 1, 31) : 1,
            'cron' => $every === 'custom' ? trim((string) ($draft['cron'] ?? '')) : '',
            'steps' => array_map(fn (array $step) => [
                'id' => is_numeric($step['id'] ?? null) ? (int) $step['id'] : null,
                'kind' => (string) ($step['kind'] ?? ''),
                'text' => (string) ($step['text'] ?? ''),
                'at' => is_numeric($step['at'] ?? null) ? $step['at'] + 0 : abort(422),
            ], $steps),
        ];
        abort_if($every === 'week' && $timetable['days'] === [], 422);
        abort_if($every === 'custom' && count(preg_split('/\s+/', $timetable['cron'])) !== 5, 422);
        abort_unless(Schedules::fits($timetable), 422);

        return $timetable;
    }

    /**
     * A timetable's steps as Pelican's tasks, in their order. One that was there already keeps what the screen doesn't
     * show: the files a backup leaves out, and whether the rest go on where it fails.
     *
     * @param array<string, mixed> $timetable
     * @return array<int, array{action: string, payload: string, time_offset: int, continue_on_failure: bool}>
     */
    private function tasks(Schedule $schedule, array $timetable): array
    {
        $had = $schedule->exists ? $schedule->tasks->keyBy('id') : collect();
        abort_if(count($timetable['steps']) > max($this->most(), $had->count()), 422);
        $service = app(TaskService::class);
        $waits = Schedules::waits($timetable);
        $tasks = [];

        foreach (Schedules::inOrder($timetable) as $at => $step) {
            /** @var ?Task $task */
            $task = $had->get($step['id']);
            if ($step['kind'] === 'kept') {
                abort_if($task === null, 422);
                [$action, $payload] = [$task->action, (string) $task->payload];
            } else {
                abort_unless(isset(self::KINDS[$step['kind']]), 422);
                [$action, $payload] = Schedules::task($step);
                abort_if($action === 'command' && $payload === '', 422);
                if ($action === 'backup' && $task?->action === 'backup') {
                    $payload = (string) $task->payload;
                }
            }

            // Nobody has done for them what they may not do themselves; what stands already is left to stand.
            if ($task?->action !== $action || (string) $task->payload !== $payload) {
                abort_unless($service->get($action)?->canCreate($schedule, user(), $payload), 403);
            }
            $tasks[] = ['action' => $action, 'payload' => $payload, 'time_offset' => $waits[$at], 'continue_on_failure' => (bool) $task?->continue_on_failure];
        }

        return $tasks;
    }

    /** The most steps a schedule may have. */
    private function most(): int
    {
        return (int) config('panel.client_features.schedules.per_schedule_task_limit', 10);
    }

    /** Whether the server's machine doesn't answer, so nothing on it runs. */
    private function down(): bool
    {
        return $this->server()->retrieveStatus() === ContainerStatus::Missing;
    }

    private function server(): Server
    {
        /** @var Server $server */
        $server = Filament::getTenant();

        return $server;
    }

    private function schedule(int $id): Schedule
    {
        /** @var Schedule $schedule */
        $schedule = $this->server()->schedules()->with('tasks')->findOrFail($id);

        return $schedule;
    }

    private function allow(SubuserPermission $permission): void
    {
        abort_unless(user()?->can($permission, $this->server()), 403);
    }

    private function now(): string
    {
        return now(Schedules::clock())->format('H:i');
    }

    /** Filament knows a resource's pages by class: this one answers to the name of the page it stands in for. */
    protected static function resolveResourcePageName(): string
    {
        return ListSchedules::getResourcePageName();
    }
}
