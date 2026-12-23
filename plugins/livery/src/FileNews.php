<?php

namespace QuackHost\Livery;

use App\Exceptions\Http\Server\FileSizeTooLargeException;
use App\Exceptions\Repository\FileNotEditableException;
use App\Models\ActivityLog;
use App\Models\Server;
use App\Models\User;
use App\Repositories\Daemon\DaemonFileRepository;
use DateTimeInterface;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What has come of a file since a page had it, for whoever has it open there: whether it is another by now, has another name
 * or is gone, and who did that and when, as far as Activity knows. What that means for what they have typed in it is the
 * page's (resources/js/news.js).
 *
 * The page keeps a mark of the file as it last had it, which only this reads: how far Activity went then, when that was, and
 * the size and the sum of what was in it.
 *
 * Activity knows at once of what is done on QuackPlane, and of uploads once all that go up together are there. Of what is
 * done over SFTP the server's machine tells within a minute, and of each upload too, and then it has the time that it was
 * told, not that it was done; and of a rename no names. Of what the server writes in its files itself nobody tells. So
 * somebody is named only where what they did is the last that was done to the file, by the times its machine has of it.
 */
final class FileNews
{
    /** What Activity has where a file is written, deleted, or given another name. */
    private const WRITES = ['server:file.write', self::CAME, self::TOLD, 'server:sftp.write', 'server:sftp.create'];
    private const DELETES = ['server:file.delete', 'server:sftp.delete'];
    private const RENAMES = ['server:file.rename'];

    /** An upload, as the page tells of those that went up together, and as its machine tells of each. */
    private const CAME = 'server:files.uploaded';
    private const TOLD = 'server:file.uploaded';

    /** What is told of only later, and how many seconds later at most, while its machine is answering. */
    private const LATE = [self::CAME, self::TOLD, 'server:sftp.write', 'server:sftp.create', 'server:sftp.delete'];
    private const LATER = 60;

    /** How many seconds a file is left alone before what is in it is taken for all of it, as over SFTP it comes a piece at a time. */
    private const RESTS = 2;

    /** How many seconds after a file was written that may be in Activity, for the two to be one. */
    private const NEAR = 10;

    /** For how many seconds after it was last seen a file that is gone went "at 20:41", where nobody is known to have deleted it. */
    private const JUST_NOW = 90;

    /** The file's way by now, as far as Activity knows, and what each row made of it. */
    private string $now;
    private ?ActivityLog $deleted = null;
    /** @var ActivityLog[] */
    private array $written = [];
    /** @var array<int, array{row: ActivityLog, from: string, to: string}> */
    private array $renamed = [];

    /** @param Carbon $at when the page had it */
    private function __construct(
        private readonly Server $server,
        private readonly string $path,
        private readonly int $known,
        private readonly Carbon $at,
        private readonly int $size,
        private readonly string $sum,
        private readonly int $limit,
    ) {
        $this->now = $path;
    }

    /** What a page keeps of a file with this in it, or of one that isn't there (null). Where that was read, how far Activity went before it was, and when. */
    public static function mark(?string $text, ?int $known = null, ?DateTimeInterface $at = null): string
    {
        return implode('.', [$known ?? self::known(), ($at ?? now())->getTimestamp(), strlen((string) $text), $text === null ? '-' : md5($text)]);
    }

    /** How far Activity goes. */
    public static function known(): int
    {
        return (int) ActivityLog::query()->max('id');
    }

    /**
     * What has come of a file, by its way from the top, since a page kept this mark of it. Nothing, where that is no mark, and
     * a new `mark` alone where the file is as it was. Otherwise one of these too:
     *
     * - `busy`: something is writing to it right now, so what is in it can't be said yet.
     * - `held`: it is no text that the editor opens any more, but "big" or "other".
     * - `gone`: it isn't there any more.
     * - `text`: what is in it by now, with its `size` and when it was `modified`; and whether it was gone until then (`back`).
     * - `named`: what it was called and what it is called now, or a folder that it is in (`was`, `now`), and its way (`path`).
     *
     * The last may come with the one before it. Each of the three has who it was (`by`, `you`, `how`) and when (`at`).
     *
     * @return array<string, mixed>
     */
    public static function since(Server $server, string $path, string $mark, int $limit): array
    {
        if (!preg_match('/^(\d{1,18})\.(\d{1,11})\.(\d{1,18})\.([0-9a-f]{32}|-)$/', $mark, $kept)) {
            return [];
        }

        try {
            return (new self($server, $path, (int) $kept[1], Carbon::createFromTimestamp((int) $kept[2], now()->getTimezone()), (int) $kept[3], $kept[4], $limit))->look();
        } catch (FileSizeTooLargeException) {
            return ['held' => 'big'];
        }
    }

    /** @return array<string, mixed> */
    private function look(): array
    {
        [$known, $at] = [self::known(), now()];
        $text = $this->read($this->path);
        if ($this->isSame($text)) {
            return ['mark' => self::mark($text, $known, $at)];
        }

        $this->follow();
        // By its new name also where its old one is another's by now, as a server that starts without its settings writes them anew.
        $moved = $this->now === $this->path ? null : $this->read($this->now);
        $named = $moved !== null ? $this->renaming() : null;
        if ($named === null && $text === null && $twin = $this->twin()) {
            [$path, $moved, $when] = $twin;
            $named = self::names($this->now, $path) + ['path' => $path, 'at' => $when] + self::who([]);
        }

        $text = $moved ?? $text;
        if ($text === null) {
            return ['gone' => true, 'mark' => self::mark(null, $known, $at), 'at' => $this->deleted->timestamp ?? ($this->at->isAfter(now()->subSeconds(self::JUST_NOW)) ? now() : null)]
                + self::who([$this->deleted]);
        }
        $answer = ['mark' => self::mark($text, $known, $at)] + ($named ? ['named' => $named] : []);
        if ($this->isSame($text)) {
            return $answer;
        }

        $times = $this->times($named['path'] ?? $this->path);
        if ($times === []) {
            return ['busy' => true];
        }
        if (str_contains(convert_to_utf8($text), "\0")) {
            return ['held' => 'other'];
        }

        // Where none of what Activity has was done then, it was written after that, by somebody whom nobody tells of.
        $known = array_find($times, fn (Carbon $time) => array_any($this->written, fn (ActivityLog $row) => self::isWhen($row, $time)));
        // One that was last changed before the page had it was put there since, as from a backup.
        [$written, $put] = $times;

        return $answer + ['text' => $text, 'back' => $this->sum === '-', 'size' => strlen($text), 'modified' => $written, 'at' => $known ?? ($written >= $this->at ? $written : $put)]
            + self::who($known ? $this->written : []);
    }

    /** What is in a file, or null where it isn't there. */
    private function read(string $path): ?string
    {
        try {
            return (string) $this->wings()->getContent($path, $this->limit);
        } catch (FileNotFoundException|FileNotEditableException) {
            return null;
        }
    }

    private function isSame(?string $text): bool
    {
        return $this->sum === ($text === null ? '-' : md5($text));
    }

    /* What Activity has --------------------------------------------------------------------------------------------- */

    /** Goes through what was done to the server's files since then, in the order it was told, wherever that takes this one. */
    private function follow(): void
    {
        $had = [];
        foreach ($this->rows() as $row) {
            $ways = self::ways($row);
            if ($row->id <= $this->known) {
                $had[$row->actor_id] = [...$had[$row->actor_id] ?? [], ...$ways];
            } elseif (in_array($row->event, self::RENAMES, true)) {
                foreach ($ways as [$from, $to]) {
                    if (self::holds($from, $this->now)) {
                        $this->renamed[] = compact('row', 'from', 'to');
                        $this->now = $to . substr($this->now, strlen($from));
                        $this->deleted = null;
                    } elseif ($to === $this->now) {
                        $this->written[] = $row;
                        $this->deleted = null;
                    }
                }
            } elseif (in_array($row->event, self::DELETES, true)) {
                if (array_any($ways, fn (string $way) => self::holds($way, $this->now))) {
                    $this->deleted = $row;
                }
            } elseif (in_array($this->now, $ways, true) && !($row->event === self::TOLD && in_array($this->now, $had[$row->actor_id] ?? [], true))) {
                $this->written[] = $row;
                $this->deleted = null;
            }
        }
    }

    /** What was done since the page had it, and the uploads just before that, which its machine may tell of only now. @return Collection<int, ActivityLog> */
    private function rows(): Collection
    {
        return ActivityLog::query()->without('subjects')->with('actor')
            ->when(config('activity.hide_admin_activity'), fn ($query) => $query->hideAdminActivity($this->server))
            ->where(fn ($query) => $query->where('activity_logs.id', '>', $this->known)
                ->orWhere(fn ($query) => $query->where('activity_logs.event', self::CAME)->where('activity_logs.timestamp', '>=', $this->at->copy()->subSeconds(self::LATER))))
            ->whereIn('activity_logs.event', [...self::WRITES, ...self::DELETES, ...self::RENAMES])
            ->whereHas('subjects', fn ($query) => $query->where('subject_id', $this->server->id)->where('subject_type', $this->server->getMorphClass()))
            ->latest('activity_logs.id')->limit(1000)->get()->reverse();
    }

    /** Whether what a row has can have been done then: right before its own time, or in the minute before that, where it was told only then. */
    private static function isWhen(ActivityLog $row, Carbon $time): bool
    {
        $after = $row->timestamp->getTimestamp() - $time->getTimestamp();

        // Two clocks are taken for one that are no further apart than a file is left alone for.
        return $after >= -self::RESTS - 1 && $after <= self::NEAR + (in_array($row->event, self::LATE, true) ? self::LATER : 0);
    }

    /**
     * What a row is about, from the top: files and folders, or for a rename what each was called and is called now.
     *
     * @return array<int, string|array{0: string, 1: string}>
     */
    private static function ways(ActivityLog $row): array
    {
        $has = $row->properties;
        $in = (string) $has->get('directory');

        return match ($row->event) {
            'server:file.rename' => array_map(fn (array $one) => [self::way($in, $one['from'] ?? ''), self::way($in, $one['to'] ?? '')], array_filter((array) $has->get('files'), is_array(...))),
            'server:file.write' => [self::way((string) $has->get('file'))],
            'server:file.uploaded' => [self::way($in, (string) $has->get('file'))],
            default => array_map(fn (mixed $one) => self::way($in, (string) $one), array_filter((array) $has->get('files'), is_scalar(...))),
        };
    }

    /** A way from the top, however it was written. */
    private static function way(string ...$parts): string
    {
        $steps = [];
        foreach (explode('/', implode('/', $parts)) as $step) {
            if ($step === '..') {
                array_pop($steps);
            } elseif ($step !== '' && $step !== '.') {
                $steps[] = $step;
            }
        }

        return '/' . implode('/', $steps);
    }

    private static function folderOf(string $path): string
    {
        return self::way($path, '..');
    }

    /** Whether this is the file, or a folder that it is in. */
    private static function holds(string $way, string $path): bool
    {
        return $way !== '/' && str_starts_with("$path/", "$way/");
    }

    /**
     * Who that was, if it was one and the same each time: by their name, whether that is the reader, and how, where that was
     * over SFTP or with an API key.
     *
     * @param array<ActivityLog|null> $rows
     * @return array{by: string, you: bool, how: string}
     */
    private static function who(array $rows): array
    {
        $rows = collect($rows)->filter();
        $last = $rows->last();
        $one = $last?->actor;
        if (!$one instanceof User || $rows->unique(fn (ActivityLog $row) => "$row->actor_type $row->actor_id $row->api_key_id")->count() > 1) {
            return ['by' => '', 'you' => false, 'how' => ''];
        }

        return ['by' => People::name($one), 'you' => $one->is(user()), 'how' => match (true) {
            $last->api_key_id !== null => 'key',
            str_starts_with($last->event, 'server:sftp.') => 'sftp',
            default => '',
        }];
    }

    /** @return array<string, mixed> what it was called and is now, by the last who renamed it, or a folder it is in */
    private function renaming(): array
    {
        $last = end($this->renamed);
        $once = count($this->renamed) === 1;
        $folder = $once && $last['from'] !== $this->path;

        return self::names($once ? $last['from'] : $this->path, $once ? $last['to'] : $this->now, $folder ? '/' : '')
            + ['path' => $this->now, 'at' => $last['row']->timestamp] + self::who(array_column($this->renamed, 'row'));
    }

    /** Both by their names alone where they are in one folder. @return array{was: string, now: string} */
    private static function names(string $from, string $to, string $ends = ''): array
    {
        $said = self::folderOf($from) === self::folderOf($to) ? basename(...) : fn (string $way) => ltrim($way, '/');

        return ['was' => $said($from) . $ends, 'now' => $said($to) . $ends];
    }

    /* What its machine has ------------------------------------------------------------------------------------------- */

    /**
     * One that was given another name over SFTP, which is told without either: in the same folder, with the same in it, and
     * put there since. Its way, what is in it, and when that was.
     *
     * @return ?array{0: string, 1: string, 2: Carbon}
     */
    private function twin(): ?array
    {
        [$entries] = $this->folder(self::folderOf($this->now));
        $since = $this->at->copy()->subSeconds(self::RESTS);
        $alike = array_filter($entries, fn (array $entry) => $entry['file'] && (int) $entry['size'] === $this->size && Carbon::parse($entry['created']) >= $since);
        foreach (array_slice($alike, 0, 3) as $entry) {
            $path = self::way(self::folderOf($this->now), $entry['name']);
            $text = $this->read($path);
            if ($this->isSame($text)) {
                return [$path, $text, Carbon::parse($entry['created'])->min(now())];
            }
        }

        return null;
    }

    /**
     * When a file was last written, and when it was last put where it is, or anything else was done to it. An SFTP program may
     * have given it the time it has on their own computer, so the second can be the one that is right. None while it is still
     * being written to.
     *
     * @return Carbon[]
     */
    private function times(string $path): array
    {
        [$entries, $clock] = $this->folder(self::folderOf($path));
        $entry = array_find($entries, fn (array $entry) => $entry['name'] === basename($path));
        if (!$entry || Carbon::parse($entry['modified']) > $clock->copy()->subSeconds(self::RESTS)) {
            return [];
        }

        // Its machine's clock may be ahead of this one's, or behind it.
        $ahead = $clock->getTimestamp() - now()->getTimestamp();

        return array_map(fn (string $time) => Carbon::parse($time)->subSeconds(abs($ahead) > self::RESTS ? $ahead : 0)->min(now()), [$entry['modified'], $entry['created']]);
    }

    /** What is in a folder, if it is there, and what time it is on the machine. @return array{0: array<int, array<string, mixed>>, 1: Carbon} */
    private function folder(string $path): array
    {
        try {
            $answer = $this->wings()->getHttpClient()->get("/api/servers/{$this->server->uuid}/files/list-directory", ['directory' => $path]);
        } catch (RequestException $exception) {
            if (in_array($exception->response->status(), [400, 404], true)) {
                return [[], now()];
            }

            throw $exception;
        }

        return [$answer->json(), Carbon::parse($answer->header('Date') ?: null)];
    }

    private function wings(): DaemonFileRepository
    {
        return (new DaemonFileRepository())->setServer($this->server);
    }
}
