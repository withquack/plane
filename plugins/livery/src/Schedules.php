<?php

namespace QuackHost\Livery;

use App\Enums\ScheduleStatus;
use App\Models\Schedule;
use App\Models\Task;
use Carbon\CarbonInterface;
use Cron\CronExpression;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use QuackHost\Livery\Pages\ServerFiles;
use Throwable;

/**
 * A server's schedules, said the way the drawing says one: "Runs: Every day at 04:00. Next: Tomorrow, 04:00." Pelican
 * keeps a schedule as the five fields of a cron line and asks for them as five boxes under nine orange presets; here
 * the reader chooses how often (every few minutes, hours, daily, weekly, monthly) and fills in only what that needs,
 * and the cron line is written from it. "Custom" still takes the five fields, for anything the choices do not cover.
 * Under the choice, what it comes to: when it runs in words, and the next times it will.
 */
final class Schedules
{
    /** The five fields of a cron line, as Pelican's schedules keep them. */
    public const FIELDS = ['cron_minute', 'cron_hour', 'cron_day_of_month', 'cron_month', 'cron_day_of_week'];

    /** A new schedule's: every day at 04:00, as the drawing's backups. */
    public const START = ['0', '4', '*', '*', '*'];

    public const HOW_OFTEN = [
        'minutes' => 'Every few minutes',
        'hours' => 'Every few hours',
        'daily' => 'Daily',
        'weekly' => 'Weekly',
        'monthly' => 'Monthly',
        'custom' => 'Custom',
    ];

    /** Cron's days of the week, Monday first, as a week is read here; Sunday is 0. */
    public const DAYS = ['1' => 'Monday', '2' => 'Tuesday', '3' => 'Wednesday', '4' => 'Thursday', '5' => 'Friday', '6' => 'Saturday', '0' => 'Sunday'];

    /**
     * What a cron line is, in the form's terms: how often, and each of the form's fields, those the line does not set
     * at their starting values. A line none of the choices write is "custom".
     *
     * @return array{mode: string, minutes: int, hours: int, past: int, time: string, days: list<string>, day: int}
     */
    public static function read(string $minute, string $hour, string $dayOfMonth, string $month, string $dayOfWeek): array
    {
        $state = ['mode' => 'custom', 'minutes' => 15, 'hours' => 6, 'past' => 0, 'time' => '04:00', 'days' => [], 'day' => 1];

        $m = self::number($minute, 0, 59);
        $h = self::number($hour, 0, 23);
        $time = $m !== null && $h !== null ? sprintf('%02d:%02d', $h, $m) : null;
        $rest = $dayOfMonth === '*' && $month === '*' && $dayOfWeek === '*';

        if ($rest && $hour === '*' && ($every = self::every($minute, 59)) !== null) {
            return ['mode' => 'minutes', 'minutes' => $every] + $state;
        }

        if ($rest && $m !== null && ($every = self::every($hour, 23)) !== null) {
            return ['mode' => 'hours', 'hours' => $every, 'past' => $m] + $state;
        }

        if ($time === null || $month !== '*') {
            return $state;
        }

        if ($rest) {
            return ['mode' => 'daily', 'time' => $time] + $state;
        }

        if ($dayOfMonth === '*' && ($days = self::days($dayOfWeek)) !== null) {
            return count($days) === 7
                ? ['mode' => 'daily', 'time' => $time] + $state
                : ['mode' => 'weekly', 'time' => $time, 'days' => $days] + $state;
        }

        if ($dayOfWeek === '*' && ($day = self::number($dayOfMonth, 1, 31)) !== null) {
            return ['mode' => 'monthly', 'time' => $time, 'day' => $day] + $state;
        }

        return $state;
    }

    /**
     * The cron line the form's fields come to, or null while one of the fields the choice needs is not yet whole.
     *
     * @param array<string, mixed> $state
     * @return list<string>|null
     */
    public static function write(array $state): ?array
    {
        $mode = $state['mode'] ?? null;
        [$h, $m] = array_map(fn (?int $part) => $part === null ? null : (string) $part, self::time((string) ($state['time'] ?? '')) ?? [null, null]);

        return match ($mode) {
            'minutes' => ($n = self::number((string) ($state['minutes'] ?? ''), 1, 59)) === null ? null : [$n === 1 ? '*' : "*/{$n}", '*', '*', '*', '*'],
            'hours' => ($n = self::number((string) ($state['hours'] ?? ''), 1, 23)) === null || ($past = self::number((string) ($state['past'] ?? ''), 0, 59)) === null
                ? null
                : [(string) $past, $n === 1 ? '*' : "*/{$n}", '*', '*', '*'],
            'daily' => $h === null ? null : [$m, $h, '*', '*', '*'],
            'weekly' => $h === null || ($days = self::week((array) ($state['days'] ?? []))) === []
                ? null
                : [$m, $h, '*', '*', self::dayList($days)],
            'monthly' => $h === null || ($day = self::number((string) ($state['day'] ?? ''), 1, 31)) === null ? null : [$m, $h, (string) $day, '*', '*'],
            default => null,
        };
    }

    /**
     * A time of day as people type one, "18:30", "1830", "18.30" or "18", as its hour and minute; null for anything that
     * is not one on the 24-hour clock.
     *
     * @return array{int, int}|null
     */
    public static function time(string $value): ?array
    {
        if (preg_match('/^\s*(\d{1,2})(?:\s*[:.h]?\s*(\d{2}))?\s*$/', $value, $match) !== 1) {
            return null;
        }

        $hour = (int) $match[1];
        $minute = (int) ($match[2] ?? 0);

        return $hour <= 23 && $minute <= 59 ? [$hour, $minute] : null;
    }

    /** When a cron line runs, in words: "Every day at 04:00", "Weekdays at 18:30". Null for a custom line. */
    public static function describe(string $minute, string $hour, string $dayOfMonth, string $month, string $dayOfWeek): ?string
    {
        $state = self::read($minute, $hour, $dayOfMonth, $month, $dayOfWeek);

        return match ($state['mode']) {
            'minutes' => $state['minutes'] === 1 ? 'Every minute' : "Every {$state['minutes']} minutes",
            'hours' => ($state['hours'] === 1 ? 'Every hour' : "Every {$state['hours']} hours")
                . ($state['past'] === 0 ? '' : ", {$state['past']} " . ($state['past'] === 1 ? 'minute' : 'minutes') . ' past'),
            'daily' => "Every day at {$state['time']}",
            'weekly' => self::weekdays($state['days']) . " at {$state['time']}",
            'monthly' => 'On the ' . self::ordinal($state['day']) . " of every month at {$state['time']}",
            default => null,
        };
    }

    /** A schedule's times in words, or its cron line where no words fit; with its clock where that is not the reader's. */
    public static function runs(Schedule $schedule): HtmlString
    {
        $fields = array_map(fn (string $field) => (string) $schedule->{$field}, self::FIELDS);
        $words = self::describe(...$fields);
        $clock = filled($schedule->timezone) && $schedule->timezone !== self::clock() ? ' (' . e($schedule->timezone) . ')' : '';

        return new HtmlString($words !== null
            ? e($words) . $clock
            : '<span class="lv-cron">' . e(implode(' ', $fields)) . '</span>' . $clock);
    }

    /**
     * The next few times a cron line comes round, on the reader's clock.
     *
     * @return list<CarbonInterface>
     */
    public static function next(array $fields, int $count = 3): array
    {
        try {
            $clock = self::clock();
            $dates = (new CronExpression(implode(' ', $fields)))->getMultipleRunDates($count, now($clock), timeZone: $clock);

            return array_map(fn ($date) => Carbon::instance($date)->setTimezone($clock), $dates);
        } catch (Throwable) {
            return [];
        }
    }

    /** A time to come, as the drawing writes one: "Today, 12:00", "Tomorrow, 04:00", "Friday, 18:30", "January 1, 03:00". */
    public static function upcoming(mixed $at, ?CarbonInterface $after = null): string
    {
        if (blank($at)) {
            return '';
        }

        $clock = self::clock();
        $at = Carbon::parse($at)->setTimezone($clock);
        $now = Carbon::now($clock);

        // A time on the same day as the one before it in a list is its time alone: "Today, 12:00, 18:00".
        if ($after !== null && $at->isSameDay($after)) {
            return $at->format('H:i');
        }

        return match (true) {
            $at->isSameDay($now) => 'Today, ' . $at->format('H:i'),
            $at->isSameDay($now->copy()->addDay()) => 'Tomorrow, ' . $at->format('H:i'),
            $at->isSameDay($now->copy()->subDay()) => 'Yesterday, ' . $at->format('H:i'),
            $at->between($now, $now->copy()->addDays(6)->endOfDay()) => $at->format('l, H:i'),
            default => $at->format($at->year === $now->year ? 'F j, H:i' : 'F j, Y, H:i'),
        };
    }

    /** The reader's clock, as the browser gives it (LiveryProvider). */
    public static function clock(): string
    {
        return user()?->timezone ?? config('app.timezone', 'UTC');
    }

    /** A task in a few words: "Restart", "Send a command". */
    public static function task(Task $task): string
    {
        return match ($task->action) {
            'power' => match ($task->payload) {
                'start' => 'Start',
                'stop' => 'Stop',
                'restart' => 'Restart',
                'kill' => 'Kill',
                default => ucfirst((string) $task->payload),
            },
            'command' => 'Send a command',
            'backup' => 'Back up',
            'delete_files' => 'Delete files',
            default => $task->getSchema()?->getName() ?? $task->action,
        };
    }

    /** What a schedule does, its tasks in order: "Send a command, then restart". */
    public static function does(Schedule $schedule): string
    {
        $tasks = $schedule->tasks->sortBy('sequence_id')->values();

        if ($tasks->isEmpty()) {
            return 'Nothing yet';
        }

        $words = $tasks->take(3)->map(fn (Task $task, int $index) => $index === 0 ? self::task($task) : lcfirst(self::task($task)))->all();
        $more = $tasks->count() - 3;

        return $more > 0
            ? implode(', then ', $words) . ', then ' . $more . ' more'
            : implode(', then ', $words);
    }

    /** The list of a server's schedules: each by its name, what it does, and when it runs, ran and runs next. */
    public static function table(Table $table): Table
    {
        foreach ($table->getRecordActions() as $action) {
            // The row opens the schedule, so its own button for that goes; Delete is a word.
            if ($action instanceof ViewAction || $action instanceof EditAction) {
                $action->extraAttributes(['class' => 'lv-by-row'], merge: true);
            }

            if ($action instanceof DeleteAction) {
                $action->label('Delete')->hiddenLabel(false)->tooltip(null)->icon(null)->link()->color('gray')
                    ->modalHeading(fn (Schedule $schedule) => "Delete {$schedule->name}?")
                    ->modalDescription('Its tasks go with it.');
            }
        }

        return Words::head($table, 'Schedules')
            ->columns([
                TextColumn::make('name')
                    ->label('Name')
                    ->description(fn (Schedule $schedule) => self::does($schedule)),
                TextColumn::make('runs')
                    ->label('Runs')
                    ->state(fn (Schedule $schedule) => self::runs($schedule)),
                TextColumn::make('next_run_at')
                    ->label('Next')
                    ->state(fn (Schedule $schedule) => match ($schedule->status) {
                        ScheduleStatus::Inactive => 'Off',
                        ScheduleStatus::Processing => 'Running now',
                        default => self::upcoming($schedule->next_run_at) ?: 'Never',
                    })
                    ->color(fn (Schedule $schedule) => $schedule->status === ScheduleStatus::Inactive ? 'gray' : null),
                TextColumn::make('last_run_at')
                    ->label('Last')
                    ->formatStateUsing(fn ($state) => ServerFiles::when($state))
                    ->placeholder('Never'),
            ])
            ->defaultSort('name')
            ->emptyStateHeading('No schedules yet')
            ->emptyStateDescription('A schedule does things on its own at the times you set: a restart every night, a backup every six hours.');
    }

    /**
     * A schedule's form: its name; how often it runs, and only the fields that choice needs; what that comes to; and
     * whether it runs at all, and when the server is off.
     */
    public static function form(Schema $schema): Schema
    {
        $hydrate = fn (string $key) => function ($component, ?Schedule $record) use ($key) {
            $fields = $record ? array_map(fn (string $field) => (string) $record->{$field}, self::FIELDS) : self::START;
            $component->state(self::read(...$fields)[$key]);
        };

        $mode = fn (string ...$modes) => fn (Get $get) => in_array($get('lv_mode'), $modes, true);

        // A field the choice reads: not kept on the schedule itself, and each change written into the cron fields.
        $builder = fn ($component, string $key, string ...$modes) => $component
            ->dehydrated(false)
            ->afterStateHydrated($hydrate($key))
            ->afterStateUpdated(fn (Get $get, Set $set) => self::apply($get, $set))
            ->visible($modes === [] ? true : $mode(...$modes));

        $time = fn () => $builder(TextInput::make('lv_time'), 'time', 'daily', 'weekly', 'monthly')
            ->label('At')
            ->placeholder('04:00')
            ->required()
            ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                if (self::time((string) $value) === null) {
                    $fail('A time on the 24-hour clock, as 04:00 or 18:30.');
                }
            })
            ->live(onBlur: true);

        $cron = array_map(fn (string $field, string $label, string $start) => TextInput::make($field)
            ->label($label)
            ->default($start)
            ->required()
            ->extraInputAttributes(['class' => 'lv-cron'])
            ->live(onBlur: true)
            ->visible($mode('custom'))
            ->dehydratedWhenHidden(), self::FIELDS, ['Minute', 'Hour', 'Day of month', 'Month', 'Day of week'], self::START);

        return $schema
            ->columns(1)
            ->components([
                TextInput::make('name')
                    ->label('Name')
                    ->placeholder('Nightly restart')
                    ->autocomplete(false)
                    ->maxLength(255)
                    ->required(),
                Section::make('When it runs')
                    ->schema([
                        // Labels a screen reader says, where the section's title says it for the eye.
                        $builder(ToggleButtons::make('lv_mode'), 'mode')
                            ->label('How often')
                            ->hiddenLabel()
                            ->options(self::HOW_OFTEN)
                            ->inline()
                            ->required()
                            ->live(),
                        Grid::make(['default' => 1, 'sm' => 2, 'lg' => 4])
                            ->schema([
                                $builder(TextInput::make('lv_minutes'), 'minutes', 'minutes')
                                    ->label('Every')
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(59)
                                    ->suffix('minutes')
                                    ->required()
                                    ->live(onBlur: true),
                                $builder(TextInput::make('lv_hours'), 'hours', 'hours')
                                    ->label('Every')
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(23)
                                    ->suffix('hours')
                                    ->required()
                                    ->live(onBlur: true),
                                $builder(TextInput::make('lv_past'), 'past', 'hours')
                                    ->label('At')
                                    ->integer()
                                    ->minValue(0)
                                    ->maxValue(59)
                                    ->suffix('minutes past')
                                    ->required()
                                    ->live(onBlur: true),
                                $builder(TextInput::make('lv_day'), 'day', 'monthly')
                                    ->label('On day')
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(31)
                                    ->helperText('Months without that day are skipped.')
                                    ->required()
                                    ->live(onBlur: true),
                                $time(),
                            ]),
                        $builder(ToggleButtons::make('lv_days'), 'days', 'weekly')
                            ->label('On')
                            ->options(self::DAYS)
                            ->multiple()
                            ->inline()
                            ->required()
                            ->live(),
                        Grid::make(['default' => 2, 'lg' => 5])
                            ->schema($cron),
                        TextEntry::make('lv_comes_to')
                            ->label('What it comes to')
                            ->hiddenLabel()
                            ->state(fn (Get $get, ?Schedule $record) => self::facts($get, $record)),
                    ]),
                Grid::make(['default' => 1, 'md' => 2])
                    ->schema([
                        Toggle::make('is_active')
                            ->label('On')
                            ->helperText('Off, it runs only when you press Run now.')
                            ->default(true)
                            ->live(),
                        Toggle::make('only_when_online')
                            ->label('Only while the server is running')
                            ->helperText('A time that comes while the server is off is skipped.')
                            ->default(true),
                    ]),
                // A new schedule's tasks, where its own page will list them, headed as that list is: Pelican adds
                // them only once the schedule is made, so the page says so, rather than leaving its last part unseen.
                Section::make(new HtmlString(view('livery::table-head', [
                    'title' => 'Tasks',
                    'count' => '0 of ' . (int) config('panel.client_features.schedules.per_schedule_task_limit', 10),
                ])->render()))
                    ->visibleOn('create')
                    ->extraAttributes(['class' => 'lv-tasks-to-come'])
                    ->schema([
                        TextEntry::make('lv_tasks_to_come')
                            ->label('Tasks')
                            ->hiddenLabel()
                            ->state('What the schedule does, one task after another: a command, a restart, a backup. You add them as soon as it is created.'),
                    ]),
            ]);
    }

    /** The cron fields, written from the choice and its fields; left as they are while one of those is not yet whole. */
    private static function apply(Get $get, Set $set): void
    {
        // A time typed as "1830" or "18" reads back as "18:30" and "18:00".
        if (($time = self::time((string) $get('lv_time'))) !== null && ($tidy = sprintf('%02d:%02d', ...$time)) !== $get('lv_time')) {
            $set('lv_time', $tidy);
        }

        foreach (self::written($get) ?? [] as $index => $value) {
            $set(self::FIELDS[$index], $value);
        }
    }

    /**
     * The cron line the form's choice comes to as it stands: the five fields themselves for Custom, or null while a
     * field the choice needs is not yet whole.
     *
     * @return list<string>|null
     */
    private static function written(Get $get): ?array
    {
        if ($get('lv_mode') === 'custom') {
            return array_map(fn (string $field) => (string) $get($field), self::FIELDS);
        }

        return self::write([
            'mode' => $get('lv_mode'),
            'minutes' => $get('lv_minutes'),
            'hours' => $get('lv_hours'),
            'past' => $get('lv_past'),
            'time' => $get('lv_time'),
            'days' => $get('lv_days'),
            'day' => $get('lv_day'),
        ]);
    }

    /** What the form comes to, as the drawing's facts: when it runs in words, the next times, and the last. */
    private static function facts(Get $get, ?Schedule $record): HtmlString
    {
        $fields = self::written($get);
        $next = $fields === null ? [] : self::next($fields);
        $facts = [];

        if ($fields === null) {
            $facts['Runs'] = $get('lv_mode') === 'weekly' && blank($get('lv_days'))
                ? 'Choose the days it runs on.'
                : 'When the fields above are filled in.';
        } elseif ($next === []) {
            $facts['Runs'] = 'These five fields do not make a time a cron line can run at.';
        } else {
            $facts['Runs'] = self::describe(...$fields) ?? new HtmlString('<span class="lv-cron">' . e(implode(' ', $fields)) . '</span>');

            if ($get('is_active') === false) {
                $facts['Next'] = 'Not while it is off';
            } else {
                $facts['Next'] = self::upcoming($next[0]);
                $then = [];
                foreach (array_slice($next, 1) as $index => $at) {
                    $then[] = self::upcoming($at, $next[$index]);
                }
                $facts['After that'] = implode(', then ', $then);
            }
        }

        if ($record !== null) {
            $facts['Last'] = $record->last_run_at ? ServerFiles::when($record->last_run_at) : 'Never';
        }

        // A schedule made on another clock runs on that clock until it is saved here.
        if (filled($record?->timezone) && $record->timezone !== self::clock()) {
            $facts['Clock'] = "Set on {$record->timezone} time; saving sets it on yours, " . self::clock() . '.';
        }

        return new HtmlString(view('livery::size-facts', ['facts' => $facts, 'class' => 'lv-facts-wide'])->render());
    }

    private static function number(string $value, int $min, int $max): ?int
    {
        return ctype_digit($value) && (int) $value >= $min && (int) $value <= $max ? (int) $value : null;
    }

    /** "*" is every 1, "*\/n" every n. */
    private static function every(string $value, int $max): ?int
    {
        if ($value === '*') {
            return 1;
        }

        return preg_match('/^\*\/(\d+)$/', $value, $match) ? self::number($match[1], 1, $max) : null;
    }

    /**
     * A day-of-week field's days, as cron's numbers (Sunday 0), from a list such as "1-5" or "5,6".
     *
     * @return list<string>|null
     */
    private static function days(string $value): ?array
    {
        $days = [];
        foreach (explode(',', $value) as $part) {
            if (preg_match('/^(\d)(?:-(\d))?$/', $part, $match) !== 1) {
                return null;
            }

            $from = (int) $match[1];
            $to = isset($match[2]) ? (int) $match[2] : $from;
            if ($from > 7 || $to > 7 || $to < $from) {
                return null;
            }

            foreach (range($from, $to) as $day) {
                $days[] = (string) ($day % 7);
            }
        }

        return self::week($days);
    }

    /**
     * Days, Monday first, each once, as strings (PHP keeps DAYS' keys as numbers).
     *
     * @param array<int|string> $days
     * @return list<string>
     */
    private static function week(array $days): array
    {
        $days = array_map('strval', $days);

        return array_values(array_filter(array_map('strval', array_keys(self::DAYS)), fn (string $day) => in_array($day, $days, true)));
    }

    /** @param list<string> $days */
    private static function dayList(array $days): string
    {
        $numbers = array_map('intval', $days);
        sort($numbers);

        // Monday to Friday reads as a range.
        return $numbers === [1, 2, 3, 4, 5] ? '1-5' : implode(',', $numbers);
    }

    /** @param list<string> $days Monday first */
    private static function weekdays(array $days): string
    {
        if ($days === ['1', '2', '3', '4', '5']) {
            return 'Weekdays';
        }

        if ($days === ['6', '0']) {
            return 'Weekends';
        }

        if (count($days) === 1) {
            return 'Every ' . self::DAYS[$days[0]];
        }

        $names = array_map(fn (string $day) => self::DAYS[$day] . 's', $days);
        $last = array_pop($names);

        return implode(', ', $names) . ' and ' . $last;
    }

    private static function ordinal(int $day): string
    {
        $suffix = in_array($day % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$day % 10] ?? 'th');

        return $day . $suffix;
    }
}
