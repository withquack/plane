<?php

namespace QuackHost\Livery;

use App\Models\Schedule;
use App\Models\Task;
use App\Services\Schedules\ProcessScheduleService;

/**
 * A schedule's run as the Schedules screen says it goes, where Pelican's differs.
 *
 * What stands at 06:00 happens at 06:00: Pelican runs whatever is due, so one whose time passed while the panel was down
 * or asleep would restart the server whenever it woke, with people on it. One more than a few minutes late waits for its
 * next time instead.
 *
 * And Last is when it last ran: Pelican writes the time there too when it passes a run over, as for one that is only for
 * a running server. Where that one would have had it stop, a server that is to be started again by itself stays down (Power).
 */
final class ScheduleRuns extends ProcessScheduleService
{
    /** How late a run may begin, in minutes: a restart of the panel takes less. */
    private const GRACE = 10;

    public function handle(Schedule $schedule, bool $now = false): bool
    {
        if (!$now && $schedule->next_run_at?->lessThan(now()->subMinutes(self::GRACE))) {
            $schedule->forceFill(['next_run_at' => $schedule->getNextRunDate()])->saveOrFail();

            return false;
        }

        $last = $schedule->last_run_at;
        $ran = parent::handle($schedule, $now);
        if (!$ran) {
            Schedule::query()->whereKey($schedule->getKey())->update(['last_run_at' => $last]);
            $server = $schedule->server;
            // Its own word for that, sent as a command, has it stop as well.
            $ends = $schedule->tasks->sortBy('sequence_id')->last(fn (Task $task) => $task->action === 'power' || ($task->action === 'command' && $task->payload === $server->egg->inherit_config_stop));
            if ($ends !== null && ($ends->action === 'command' || in_array($ends->payload, ['stop', 'kill'], true))) {
                Power::stays($server);
            }
        }

        return $ran;
    }
}
