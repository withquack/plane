<?php

namespace QuackHost\Livery;

use App\Extensions\Tasks\TaskService;
use App\Models\Schedule;
use App\Models\Server;
use App\Models\Task;
use Carbon\CarbonInterface;
use Closure;
use Cron\CronExpression;
use DateTimeZone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * A server's schedules as the drawing has them (drawings/plane, data/schedules.ts in design): a timetable, whose steps
 * have a time each, and how often it comes round. Pelican keeps a cron line and, for each step, the seconds after the
 * one before it; this reads the one as the other and back, and says in words when a schedule runs.
 *
 * Steps may be any time apart: the 900 seconds Pelican's own form and API allow is a rule of theirs, and what they save
 * to and the queue that waits take more. So a contest begun at 20:00 and ended at 22:00 is one schedule of Pelican's.
 *
 * In a timetable a step's "at" is in minutes: after midnight on one of days ("day", "week" and "month"), past the hour
 * on one of hours, and after it begins on the rest, which have no clock time to say. A fraction is seconds, from a wait
 * set elsewhere: kept, and not shown.
 */
final class Schedules
{
    /** The five fields of a cron line, as Pelican's schedules keep them. */
    private const FIELDS = ['cron_minute', 'cron_hour', 'cron_day_of_month', 'cron_month', 'cron_day_of_week'];

    public const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    private const DAY = 24 * 60;

    /** @var ?Closure(Server): array{at: ?CarbonInterface, keeps: int} */
    private static ?Closure $nightly = null;

    /**
     * A plugin that backs servers up by itself says when it next does, and for how many days it keeps those: the screen
     * says so under the list, so a restart can be put clear of it. Without one, nothing is said.
     *
     * @param Closure(Server): array{at: ?CarbonInterface, keeps: int} $tell
     */
    public static function nightlyFrom(Closure $tell): void
    {
        self::$nightly = $tell;
    }

    /** @return array{at: ?string, keeps: int}|null */
    public static function nightly(Server $server): ?array
    {
        $told = self::$nightly ? (self::$nightly)($server) : null;

        return $told ? ['at' => $told['at']?->copy()->setTimezone(self::clock())->format('H:i'), 'keeps' => $told['keeps']] : null;
    }

    /* Read and kept ----------------------------------------------------------------------------------------------- */

    /**
     * A schedule as a timetable. One whose steps the choices can't say, as one that goes on past its hour, is a "custom"
     * one: its cron line, and each step's minutes after it begins.
     *
     * @return array{every: string, n: int, days: int[], day: int, cron: string, steps: array<int, array{id: ?int, kind: string, at: int|float, text: string, leaves?: string, label?: string, about?: string}>}
     */
    public static function read(Schedule $schedule): array
    {
        $cron = array_map(fn (string $field) => trim((string) $schedule->{$field}), self::FIELDS);
        $tasks = $schedule->tasks->sortBy('sequence_id')->values();
        $seconds = 0;
        $steps = $tasks->map(function (Task $task) use (&$seconds) {
            $seconds += $task->time_offset;

            return self::step($task) + ['at' => self::minutes($seconds)];
        })->all();
        // One made elsewhere and never finished has nothing to do yet: it opens on a step to fill in.
        $steps = $steps ?: [['id' => null, 'kind' => 'command', 'text' => '', 'at' => 0]];

        $timetable = self::often($cron) + ['n' => 1, 'days' => [], 'day' => 1, 'cron' => implode(' ', $cron), 'steps' => $steps];
        $begins = match (self::timed($timetable['every'])) {
            'clock' => (int) $cron[1] * 60 + (int) $cron[0],
            'past' => (int) $cron[0],
            default => 0,
        };
        $said = $timetable;
        $said['steps'] = array_map(fn (array $step) => ['at' => self::timed($said['every']) === 'clock' ? self::wrapped($begins + $step['at']) : $begins + $step['at']] + $step, $steps);

        // Said another way, it must come to the same: each step as long after the one before it as it was.
        $custom = ['every' => 'custom'] + $timetable;
        $same = fn () => array_slice(self::waits($said), 1) === array_slice(self::waits($custom), 1);

        return $said['every'] !== 'custom' && self::fits($said) && $same() ? $said : $custom;
    }

    /**
     * Whether each step is at a time its schedule has: on the clock, past the hour, or before it comes round again.
     *
     * @param array<string, mixed> $timetable
     */
    public static function fits(array $timetable): bool
    {
        $most = match (self::timed($timetable['every'])) {
            'clock' => self::DAY,
            'past' => 60,
            default => $timetable['every'] === 'minutes' ? $timetable['n'] : self::DAY,
        };

        return collect($timetable['steps'])->every(fn (array $step) => $step['at'] >= 0 && $step['at'] < $most);
    }

    /**
     * The cron line a timetable is kept as: it begins at its first step.
     *
     * @param array<string, mixed> $timetable
     * @return string[]
     */
    public static function cron(array $timetable): array
    {
        $first = (int) floor(self::inOrder($timetable)[0]['at'] ?? 0);
        $minute = (string) ($first % 60);
        $hour = (string) intdiv($first, 60);
        $each = fn (int $n) => $n === 1 ? '*' : "*/$n";

        return match ($timetable['every']) {
            'minutes' => [$each($timetable['n']), '*', '*', '*', '*'],
            'hours' => [$minute, $each($timetable['n']), '*', '*', '*'],
            'day' => [$minute, $hour, '*', '*', '*'],
            // Cron's week begins on a Sunday, 0; a week is read here from Monday.
            'week' => [$minute, $hour, '*', '*', count($timetable['days']) === 7 ? '*' : collect($timetable['days'])->map(fn (int $day) => ($day + 1) % 7)->sort()->implode(',')],
            'month' => [$minute, $hour, (string) $timetable['day'], '*', '*'],
            default => preg_split('/\s+/', trim($timetable['cron'])),
        };
    }

    /**
     * How long each step waits after the one before it, in seconds, in the order they come; the first after it begins.
     *
     * @param array<string, mixed> $timetable
     * @return int[]
     */
    public static function waits(array $timetable): array
    {
        $steps = self::inOrder($timetable);
        $reached = self::timed($timetable['every']) === 'after' ? 0 : (int) floor($steps[0]['at'] ?? 0) * 60;
        $waits = [];
        foreach ($steps as $step) {
            $at = (int) round(self::since($timetable, $step) * 60);
            $waits[] = $at - $reached;
            $reached = $at;
        }

        return $waits;
    }

    /**
     * Its steps in the order they come; two at one time stay in the order they were added.
     *
     * @param array<string, mixed> $timetable
     * @return array<int, array<string, mixed>>
     */
    public static function inOrder(array $timetable): array
    {
        return collect($timetable['steps'])->sortBy(fn (array $step) => self::since($timetable, $step))->values()->all();
    }

    /** What a step's time is: the clock's, the minutes past the hour, or those since it began. */
    public static function timed(string $every): string
    {
        return match ($every) {
            'hours' => 'past',
            'minutes', 'custom' => 'after',
            default => 'clock',
        };
    }

    /** A step's time as its field shows it. */
    public static function time(string $every, int|float $at): string
    {
        return self::timed($every) === 'clock' ? sprintf('%02d:%02d', intdiv((int) $at, 60), (int) $at % 60) : (string) (int) $at;
    }

    /**
     * When a step comes, with its day: one before 05:00 belongs to the evening before it where the schedule has one,
     * from 17:00, so a warning at 23:55 comes before its restart at 00:00.
     */
    private static function since(array $timetable, array $step): int|float
    {
        $late = self::timed($timetable['every']) === 'clock' && $step['at'] < 5 * 60
            && collect($timetable['steps'])->contains(fn (array $other) => $other['at'] >= 17 * 60);

        return $step['at'] + ($late ? self::DAY : 0);
    }

    /**
     * How often a cron line comes round, in the screen's choices; one that none of them writes is "custom".
     *
     * @param string[] $cron
     * @return array{every: string, n?: int, days?: int[], day?: int}
     */
    private static function often(array $cron): array
    {
        [$minute, $hour, $dayOfMonth, $month, $dayOfWeek] = $cron;
        $m = self::number($minute, 0, 59);
        $h = self::number($hour, 0, 23);
        $rest = $dayOfMonth === '*' && $month === '*' && $dayOfWeek === '*';

        return match (true) {
            $rest && $hour === '*' && ($n = self::each($minute, 59)) !== null => ['every' => 'minutes', 'n' => $n],
            $rest && $m !== null && ($n = self::each($hour, 23)) !== null => ['every' => 'hours', 'n' => $n],
            $m === null || $h === null || $month !== '*' => ['every' => 'custom'],
            $rest => ['every' => 'day'],
            $dayOfMonth === '*' && ($days = self::days($dayOfWeek)) !== null => count($days) === 7 ? ['every' => 'day'] : ['every' => 'week', 'days' => $days],
            $dayOfWeek === '*' && ($day = self::number($dayOfMonth, 1, 31)) !== null => ['every' => 'month', 'day' => $day],
            default => ['every' => 'custom'],
        };
    }

    /**
     * A task as a step. What the screen has no words for, as deleting files, set in Pelican's form or over the API, is
     * "kept": it stays as it is, with a name to know it by.
     *
     * @return array{id: int, kind: string, text: string, leaves?: string, label?: string, about?: string}
     */
    private static function step(Task $task): array
    {
        $lines = implode(', ', preg_split('/\R/', (string) $task->payload, flags: PREG_SPLIT_NO_EMPTY) ?: []);

        return ['id' => $task->id, 'text' => $task->action === 'command' ? (string) $task->payload : ''] + match (true) {
            $task->action === 'command' => ['kind' => 'command'],
            $task->action === 'backup' => ['kind' => 'backup', 'leaves' => $lines],
            $task->action === 'power' && in_array($task->payload, ['start', 'restart', 'stop'], true) => ['kind' => $task->payload],
            $task->action === 'power' && $task->payload === 'kill' => ['kind' => 'kept', 'label' => 'Force stop', 'about' => ''],
            $task->action === 'delete_files' => ['kind' => 'kept', 'label' => 'Delete files', 'about' => $lines],
            default => ['kind' => 'kept', 'label' => app(TaskService::class)->get($task->action)?->getName() ?? $task->action, 'about' => $lines],
        };
    }

    /**
     * A step as Pelican's tasks have one: what it does, and with what.
     *
     * @param array{kind: string, text: string} $step
     * @return array{0: string, 1: string}
     */
    public static function task(array $step): array
    {
        return match ($step['kind']) {
            'command' => ['command', trim($step['text'])],
            'backup' => ['backup', ''],
            default => ['power', $step['kind']],
        };
    }

    /* Said -------------------------------------------------------------------------------------------------------- */

    /** When it runs, as a person says it: "Every day, 05:55 to 06:00". @param array<string, mixed> $timetable */
    public static function words(array $timetable): string
    {
        $steps = self::inOrder($timetable);
        $n = $timetable['n'];
        $first = (int) ($steps[0]['at'] ?? 0);
        $times = array_map(fn (array|false $step) => self::time('day', $step['at'] ?? 0), [reset($steps), end($steps)]);
        $span = $times[0] === $times[1] ? " at $times[0]" : ", $times[0] to $times[1]";

        return match ($timetable['every']) {
            'minutes' => $n === 1 ? 'Every minute' : "Every $n minutes",
            'hours' => ($n === 1 ? 'Every hour, ' : "Every $n hours, ") . ($first === 0 ? 'on the hour' : "at $first past"),
            'day' => "Every day$span",
            'week' => self::weekdays($timetable['days']) . $span,
            'month' => 'On the ' . self::ordinal($timetable['day']) . " of every month$span",
            default => "On the cron line {$timetable['cron']}",
        };
    }

    /**
     * The next times a cron line comes round, on the reader's clock; none where it never does, or isn't one.
     *
     * @param string[] $cron
     * @return CarbonInterface[]
     */
    public static function next(array $cron, string $zone, int $count = 3): array
    {
        try {
            $line = new CronExpression(implode(' ', $cron));

            return array_map(fn ($date) => Carbon::instance($date)->setTimezone(self::clock()), $line->getMultipleRunDates($count, now($zone), timeZone: $zone));
        } catch (Throwable) {
            return [];
        }
    }

    /** A moment, as the drawing writes one: "Today, 12:00", "Tomorrow, 04:00", "Saturday, 18:30", "January 1, 03:00". */
    public static function upcoming(mixed $at): string
    {
        if (blank($at)) {
            return '';
        }

        $at = Carbon::parse($at)->setTimezone(self::clock());
        $now = Carbon::now(self::clock());

        return match (true) {
            $at->isSameDay($now) => 'Today, ' . $at->format('H:i'),
            $at->isSameDay($now->copy()->addDay()) => 'Tomorrow, ' . $at->format('H:i'),
            $at->isSameDay($now->copy()->subDay()) => 'Yesterday, ' . $at->format('H:i'),
            $at->between($now->copy()->subDays(6)->startOfDay(), $now->copy()->addDays(6)->endOfDay()) => $at->format('l, H:i'),
            default => $at->format($at->year === $now->year ? 'F j, H:i' : 'F j, Y, H:i'),
        };
    }

    /** The reader's clock, as the browser gives it (LiveryProvider). */
    public static function clock(): string
    {
        return user()?->timezone ?? config('app.timezone', 'UTC');
    }

    /**
     * Whose a schedule's times are, where its clock is not the reader's, in summer or in winter: one made by someone
     * elsewhere goes on at the times they gave it, which its steps show.
     */
    public static function elsewhere(Schedule $schedule): ?string
    {
        $zone = $schedule->timezone ?: 'UTC';
        $apart = fn (string $day) => (new DateTimeZone($zone))->getOffset(new \DateTime($day)) !== (new DateTimeZone(self::clock()))->getOffset(new \DateTime($day));

        if ($zone === self::clock() || !($apart('2026-01-15') || $apart('2026-07-15'))) {
            return null;
        }

        return str_contains($zone, '/') ? 'Its times are ' . str_replace('_', ' ', substr($zone, strrpos($zone, '/') + 1)) . "'s, where it was made." : "Its times are in $zone.";
    }

    /* Under way --------------------------------------------------------------------------------------------------- */

    /**
     * The moment its next step comes, while its steps are under way; null when they are not. Pelican says a schedule is
     * under way from its first step to its last, and runs it no further meanwhile; one whose next step is long past has
     * lost it, as when the machine fell over between two steps, and would never run again.
     */
    public static function underWay(Schedule $schedule): ?CarbonInterface
    {
        if (!$schedule->is_processing) {
            return null;
        }

        /** @var ?Task $next */
        $next = $schedule->tasks->firstWhere('is_queued', true);
        $at = $next ? $next->updated_at->copy()->addSeconds($next->time_offset) : $schedule->updated_at->copy();

        return $at->lessThan(now()->subMinutes(10)) ? null : $at;
    }

    /** Lets go of the runs that lost their next step, so their schedules run again at their next time (LiveryProvider, every ten minutes). */
    public static function letGo(): void
    {
        Schedule::query()->where('is_processing', true)->with('tasks')->get()
            ->filter(fn (Schedule $schedule) => self::underWay($schedule) === null)
            ->each(function (Schedule $schedule) {
                $schedule->tasks()->update(['is_queued' => false]);
                $schedule->forceFill(['is_processing' => false])->saveQuietly();
            });
    }

    /* Small parts ------------------------------------------------------------------------------------------------- */

    /** Seconds as minutes, whole where they are. */
    private static function minutes(int $seconds): int|float
    {
        return $seconds % 60 === 0 ? intdiv($seconds, 60) : $seconds / 60;
    }

    private static function wrapped(int|float $at): int|float
    {
        return $at >= self::DAY ? $at - self::DAY : $at;
    }

    private static function number(string $value, int $min, int $max): ?int
    {
        return ctype_digit($value) && (int) $value >= $min && (int) $value <= $max ? (int) $value : null;
    }

    /** "*" is every 1, "*\/n" every n. */
    private static function each(string $value, int $max): ?int
    {
        return $value === '*' ? 1 : (preg_match('/^\*\/(\d+)$/', $value, $match) ? self::number($match[1], 1, $max) : null);
    }

    /**
     * A day-of-week field's days, 0 for Monday, from a list such as "1-5" or "5,6"; null for one in other terms.
     *
     * @return int[]|null
     */
    private static function days(string $value): ?array
    {
        $days = [];
        foreach (explode(',', $value) as $part) {
            if (!preg_match('/^([0-7])(?:-([0-7]))?$/', $part, $match) || ($match[2] ?? $match[1]) < $match[1]) {
                return null;
            }
            array_push($days, ...array_map(fn (int $day) => ($day + 6) % 7, range((int) $match[1], (int) ($match[2] ?? $match[1]))));
        }

        return Collection::make($days)->unique()->sort()->values()->all();
    }

    /** The days of a weekly one, as a person says them. @param int[] $days */
    private static function weekdays(array $days): string
    {
        sort($days);

        return match (true) {
            count($days) === 7 => 'Every day',
            $days === [0, 1, 2, 3, 4] => 'Monday to Friday',
            default => 'Every ' . Collection::make($days)->map(fn (int $day) => self::DAYS[$day])->join(', ', ' and '),
        };
    }

    private static function ordinal(int $day): string
    {
        return $day . (in_array($day % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$day % 10] ?? 'th'));
    }
}
