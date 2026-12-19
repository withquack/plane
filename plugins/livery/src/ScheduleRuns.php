<?php

namespace QuackHost\Livery;

use App\Models\Schedule;
use App\Services\Schedules\ProcessScheduleService;

/**
 * A schedule's run as the Schedules screen says it goes, where Pelican's differs.
 *
 * What stands at 06:00 happens at 06:00: Pelican runs whatever is due, so one whose time passed while the panel was down
 * or asleep would restart the server whenever it woke, with people on it. One more than a few minutes late waits for its
 * next time instead.
 *
 * And Last is when it last ran: Pelican writes the time there too when it passes a run over, as for one that is only for
 * a running server.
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
        }

        return $ran;
    }
}
