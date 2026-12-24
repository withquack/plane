<?php

namespace QuackHost\Livery;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * What was done to a server, newest first, as Staff lists it, with an upload in one line, however many files it was.
 *
 * Files tells of all that went up at once as the last of it is there (CAME). The server's machine tells of each file as well
 * (TOLD), every minute: of a folder of 3,000, as one has who moves in from another host, 3,000 lines, with all else that was
 * done to the server under them. So as many of those are left out as Files told of. What is over came some other way, as by
 * a program with a key, and nobody else tells of it: what one person has of those in a row is one line too.
 */
final class Acts
{
    private const CAME = 'server:files.uploaded';
    private const TOLD = 'server:file.uploaded';

    /** How long after Files has told of some their machine may still tell of them, in seconds, as where QuackPlane was put out anew meanwhile. */
    private const LATER = 600;

    /** How far apart two that it tells of are at most, in seconds, where both are of one upload, as each may be 100 MiB over a slow line. */
    private const APART = 3600;

    /** How many rows are looked through at first, and at most. */
    private const FIRST = 500;
    private const MOST = 32000;

    /**
     * So many lines of these rows, and one more where there are more: each by the newest row of it, and how many files it is
     * where only their machine tells of them.
     *
     * @param  Builder<ActivityLog>  $rows  newest first
     * @return list<array{id: int, files: int}>
     */
    public static function lines(Builder $rows, int $count): array
    {
        for ($take = self::FIRST; ; $take *= 4) {
            $some = self::some($rows, $take);
            $isAll = count($some) < $take || $take >= self::MOST;
            $lines = self::folded($some);
            if (!$isAll) {
                // What comes after these rows may be what Files told of them, or more of the same.
                $sure = strtotime(end($some)->timestamp) + self::LATER;
                foreach ($lines as $at => $line) {
                    if ($line['files'] > 0 && $line['since'] <= $sure) {
                        $lines = array_slice($lines, 0, $at);
                        break;
                    }
                }
            }
            if ($isAll || count($lines) > $count) {
                return array_map(fn (array $line) => ['id' => $line['id'], 'files' => $line['files']], array_slice($lines, 0, $count + 1));
            }
        }
    }

    /**
     * How many lines of them have come since one of these rows.
     *
     * @param  Builder<ActivityLog>  $rows  newest first
     */
    public static function since(Builder $rows, int $id): int
    {
        if ((clone $rows)->where('activity_logs.id', '>', $id)->doesntExist()) {
            return 0;
        }
        // What their machine tells of now may be what Files told of before it.
        $at = ActivityLog::query()->toBase()->where('id', $id)->value('timestamp');
        $some = self::some((clone $rows)->when($at, fn (Builder $rows) => $rows->where('activity_logs.timestamp', '>=', Carbon::parse($at)->subSeconds(self::LATER))), self::MOST);

        return count(array_filter(self::folded($some), fn (array $line) => $line['id'] > $id));
    }

    /**
     * What of the newest of them is needed to tell whose line each is in.
     *
     * @param  Builder<ActivityLog>  $rows
     * @return object[]
     */
    private static function some(Builder $rows, int $count): array
    {
        return (clone $rows)->toBase()->select(['activity_logs.id', 'activity_logs.event', 'activity_logs.actor_id', 'activity_logs.timestamp'])->limit($count)->get()->all();
    }

    /**
     * @param  object[]  $rows
     * @return list<array{id: int, files: int, since: int}>
     */
    private static function folded(array $rows): array
    {
        $files = self::files(array_column(array_filter($rows, fn (object $row) => $row->event === self::CAME), 'id'));
        // Of each person, going back: what their machine told of and Files hasn't yet, how many of those that Files told of it still has to, and when either last did.
        $waits = $left = $last = $out = [];
        foreach ($rows as $row) {
            $row->at = strtotime($row->timestamp);
            $who = $row->actor_id;
            if (($last[$who] ?? PHP_INT_MAX) - $row->at > self::APART) {
                $left[$who] = 0;
            }
            if ($row->event === self::TOLD && ($left[$who] ?? 0) > 0) {
                $left[$who]--;
                $last[$who] = $row->at;
                $out[$row->id] = true;
            } elseif ($row->event === self::TOLD) {
                $waits[$who][] = $row;
            } elseif ($row->event === self::CAME) {
                $left[$who] = ($left[$who] ?? 0) + ($files[$row->id] ?? 1);
                $last[$who] = $row->at;
                // Those nearest to it in time are its own.
                while ($left[$who] > 0 && ($waits[$who] ?? []) && end($waits[$who])->at - $row->at <= self::LATER) {
                    $out[array_pop($waits[$who])->id] = true;
                    $left[$who]--;
                }
            }
        }

        $lines = [];
        $of = null;
        foreach ($rows as $row) {
            if (isset($out[$row->id])) {
                continue;
            }
            if ($row->event === self::TOLD && $of === $row->actor_id && $lines) {
                $lines[array_key_last($lines)]['files']++;
                $lines[array_key_last($lines)]['since'] = $row->at;
            } else {
                $lines[] = ['id' => $row->id, 'files' => $row->event === self::TOLD ? 1 : 0, 'since' => $row->at];
            }
            $of = $row->event === self::TOLD ? $row->actor_id : null;
        }

        return $lines;
    }

    /**
     * How many files Files told of in each of these rows.
     *
     * @param  int[]  $ids
     * @return array<int, int>
     */
    private static function files(array $ids): array
    {
        return ActivityLog::query()->toBase()->whereIn('id', $ids)->pluck('properties', 'id')
            ->map(fn (?string $properties) => count((array) (json_decode((string) $properties, true)['files'] ?? [])))->all();
    }
}
