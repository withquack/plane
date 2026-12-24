<?php

namespace QuackHost\Livery;

use App\Enums\ContainerStatus;
use App\Facades\Activity;
use App\Models\ActivityLog;
use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use App\Repositories\Daemon\DaemonServerRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;

/**
 * A login a game's maker asks of whoever runs a server, before anyone can join it: Hytale's, so far (config/livery.php).
 * Its first start writes a link, to open and log in at with an account that owns the game, and waits. The server keeps
 * the login, and each start renews it for 30 days, so later ones don't ask.
 *
 * What is known of it is read from the server's log, as written by the script its image starts with
 * (ghcr.io/pelican-eggs/games:hytale), which asks before it starts the game. Nothing after that is read: a mod can write a
 * link of its own then, and whoever logged in with that would give their account to someone else. The address is made
 * here for the same reason, of the maker's own page and the code alone.
 *
 * A link works ten minutes. The script asks with one or two (links), then gives up: it ends, which its machine takes for a
 * crash and starts it again, to ask again; or, where it has the game from before, starts that without a login, which nobody
 * can join. So a wait is ended just before (WaitForLogin), and the server is Stopped, with the reason (Power::since).
 *
 * An account that doesn't own the game is taken too, and the download then fails, on every start with it. So its console
 * offers another, for which the server forgets the one it has.
 */
final class Login
{
    /** What a server's last stop is in its activity when it was for this. */
    public const MISSED = 'server:power.no-login';

    private const FORGOTTEN = 'server:login.forget';

    /** The most lines of a log its machine gives (Standing::lastLog). With as many, how the start began may be missing. */
    private const LINES = 100;

    /** For how long after one was forgotten it is another that is asked for, in days. */
    private const ANOTHER = 7;

    /** Whether the account may be why there was no download: any other line of it is of the machine, the way to Hytale or Hytale itself. */
    private const REFUSES = '/^\[api\] (Remote: |Attempt \d\/3 failed: (\'url\'|Expecting value)|Download failed \(HTTP 4\d\d\))/';

    /**
     * @param string $to what is logged in to: "Hytale"
     * @param string $link where, with the code there is now
     * @param Carbon $until when the script gives up, about
     * @param bool $new whether the game itself is still to come, as on a server that never ran
     * @param bool $another whether it is asked for in place of one that was forgotten
     */
    private function __construct(
        public readonly string $to,
        public readonly string $link,
        public readonly int $days,
        public readonly Carbon $began,
        public readonly Carbon $until,
        public readonly bool $new,
        public readonly bool $another,
    ) {}

    public static function boot(): void
    {
        app()->scoped('livery.logins', fn () => new \ArrayObject());

        // Each start of such a server is watched from when its machine says that it has begun, whoever began it. Pelican
        // keeps what the machine says (ServerContainersController), and sends no event of it.
        Event::listen(RequestHandled::class, function (RequestHandled $handled): void {
            $request = $handled->request;
            if ($request->is('api/remote/servers/*/container/status') && $handled->response->isSuccessful()
                && $request->json('data.new_state') === ContainerStatus::Starting->value
                && ($server = $request->route('server')) instanceof Server && self::asks($server)) {
                rescue(fn () => WaitForLogin::from($server));
            }
        });
    }

    /** Whether the server's game asks for one at all. */
    public static function asks(Server $server): bool
    {
        return self::game($server) !== null;
    }

    /** The one the start under way waits for. */
    public static function of(Server $server, ?ContainerStatus $status = null): ?self
    {
        $game = self::game($server);
        if (!$game || $server->isInConflictState() || ($status ?? $server->retrieveStatus()) !== ContainerStatus::Starting) {
            return null;
        }

        $log = self::read($server);
        $links = $log && $log['code'] !== '' && !$log['given'] && !$log['past'] ? self::links($server, $log['new']) : 0;
        if ($links === 0 || !$began = self::began($server, $log['code'])) {
            return null;
        }

        return new self(
            $game['name'],
            $game['login']['page'] . $log['code'],
            $game['login']['days'],
            Carbon::createFromTimestamp($began),
            Carbon::createFromTimestamp($began + max($links, $log['links']) * $log['seconds']),
            $log['new'],
            self::acts($server, self::FORGOTTEN)->where('timestamp', '>', now()->subDays(self::ANOTHER))->exists(),
        );
    }

    /** Whether the start under way may still ask: its log isn't there yet, or has come to neither a link nor the game. */
    public static function mayAsk(Server $server): bool
    {
        $log = self::read($server);

        return $log === null || ($log['code'] === '' && !$log['past']);
    }

    /** Whether someone has logged in to the start under way, as far as its log says. */
    public static function given(Server $server): bool
    {
        return self::read($server)['given'] ?? false;
    }

    /** What Start asks for, as its console says where it is pressed: on a server that never ran, and after a start that asked in vain. */
    public static function next(Server $server): ?string
    {
        if (!$game = self::game($server)) {
            return null;
        }

        $last = Power::last($server);
        $new = match (true) {
            NewServer::waits($server) => true,
            $last?->event === self::MISSED => (bool) ($last->properties['new'] ?? false),
            default => ($log = self::read($server)) && $log['code'] !== '' && !$log['given'] ? $log['new'] : null,
        };

        return $new === null ? null : ($new ? 'It has never run. Starting it the first time' : 'Starting it') . " asks for a {$game['name']} login, with an account that owns the game.";
    }

    /** Whether it is down for its login's account, which may not own the game: Start would try the same one again. */
    public static function refused(Server $server): bool
    {
        return self::asks($server) && !$server->isInConflictState() && $server->retrieveStatus()->isStartable() && (self::read($server)['refused'] ?? false);
    }

    /**
     * Why its last start never got to the game, for the log of a server that is down to say once: which time it was, and
     * the words.
     *
     * @return ?array{of: string, says: string}
     */
    public static function why(Server $server): ?array
    {
        if (!$game = self::game($server)) {
            return null;
        }

        $last = Power::last($server);
        if ($last?->event === self::MISSED) {
            $minutes = (int) ($last->properties['minutes'] ?? 0);

            return ['of' => (string) $last->id, 'says' => "Nobody logged in to {$game['name']}" . ($minutes ? " in $minutes minutes" : '')
                . ', so the server stopped ' . Power::exactly($last->timestamp) . '. Its next start asks again'];
        }

        if (!self::refused($server)) {
            return null;
        }

        return [
            'of' => 'refused-' . (Power::crashed($server, $server->retrieveStatus())?->timestamp ?? $last?->id),
            'says' => "{$game['name']} gave the server no download. The account it is logged in with may not own the game.",
        ];
    }

    /** Has the server forget its login, so that its next start asks for another. */
    public static function forget(Server $server): void
    {
        $game = self::game($server);
        app(DaemonFileRepository::class)->setServer($server)->deleteFiles('/', [$game['login']['keeps']]);
        Activity::event(self::FORGOTTEN)->subject($server)->property('to', $game['name'])->log();
    }

    /** Whether the login the server keeps has run out by now, so that its next start asks for one. Null where its machine doesn't say. */
    public static function over(Server $server): ?bool
    {
        $game = self::game($server);

        return $game === null ? false : self::noneSince($server, now()->subDays($game['login']['days'])->timestamp);
    }

    /** Whether the server kept no login since then, by its file for it, which nothing here reads. Null where its machine doesn't say. */
    public static function noneSince(Server $server, int $then): ?bool
    {
        $files = rescue(fn () => app(DaemonFileRepository::class)->setServer($server)->getDirectory('/'), report: false);
        $kept = is_array($files) ? collect($files)->firstWhere('name', self::game($server)['login']['keeps']) : null;

        return is_array($files) ? !$kept || Carbon::parse($kept['modified'])->timestamp < $then : null;
    }

    /** Ends a start that waits for one. It has nothing open to save, and the script doesn't hear a stop while it waits. */
    public static function end(Server $server, string $signal = 'kill'): void
    {
        app(DaemonServerRepository::class)->setServer($server)->getHttpClient()->post("/api/servers/$server->uuid/power", ['action' => $signal]);
        $server->forgetStatus();
    }

    /** @return ?array{name: string, login: array{page: string, keeps: string, days: int}} */
    private static function game(Server $server): ?array
    {
        $game = config("livery.games.{$server->egg->uuid}");

        return isset($game['login']) ? $game : null;
    }

    /**
     * What the log of the start under way, or of the last one, says of its login: whether the game was still to come, the
     * last link's code and how long that works, how many there have been, whether someone logged in, whether the script went
     * on past it, and whether Hytale then gave no download. Asked of its machine once a request.
     *
     * @return ?array{new: bool, code: string, seconds: int, links: int, given: bool, past: bool, refused: bool} null where it doesn't answer, or no longer has the log's beginning
     */
    private static function read(Server $server): ?array
    {
        $known = app('livery.logins');
        if (!$known->offsetExists($server->id)) {
            $lines = Standing::lastLog($server);
            $known[$server->id] = $lines === null || count($lines) >= self::LINES ? null : self::parse($lines, self::game($server)['login']['page']);
        }

        return $known[$server->id];
    }

    /** @param string[] $lines */
    private static function parse(array $lines, string $page): array
    {
        $said = ['new' => false, 'code' => '', 'seconds' => 600, 'links' => 0, 'given' => false, 'past' => false, 'refused' => false];
        $other = false;
        foreach ($lines as $line) {
            // Without its colors, and what a download's progress wrote over itself.
            $line = trim(preg_replace('/\e\[[0-9;]*m/', '', $line), "\r\n");
            if (str_starts_with($line, 'Current version : none')) {
                $said['new'] = true;
            } elseif (preg_match('/^  Please visit: ' . preg_quote($page, '/') . '([A-Za-z0-9-]{4,16})$/', $line, $found)) {
                $said = ['code' => $found[1], 'links' => $said['links'] + 1, 'given' => false] + $said;
            } elseif (preg_match('/^  Waiting for authorization \(expires in (\d{1,5})s\)/', $line, $found)) {
                $said['seconds'] = (int) $found[1];
            } elseif (str_starts_with($line, '[auth] ✓ Authenticated')) {
                $said['given'] = true;
            } elseif (str_starts_with($line, '[api] ')) {
                $other = $other || !preg_match(self::REFUSES, $line);
            } elseif (str_starts_with($line, '[update] Download failed for requested ')) {
                $said['refused'] = !$other;
            } elseif (str_starts_with($line, '[auth] Continuing without ') || str_starts_with($line, '[startup] Launching: ')) {
                $said['past'] = true;
                break;
            }
        }

        return $said;
    }

    /**
     * How many links the script asks with, one after another, before it gives up: one to look up the game's newest version,
     * where the server is to have that, and one to get the game, or to start it with. None is waited for on a server set to
     * start without a login, once it has the game.
     */
    private static function links(Server $server, bool $new): int
    {
        $set = $server->variables->mapWithKeys(fn ($variable) => [$variable->env_variable => $variable->server_value ?? $variable->default_value]);
        $logsIn = ($set['HYTALE_API_AUTH'] ?? '1') === '1';
        if (!$new && !$logsIn) {
            return 0;
        }

        return ($set['SERVER_VERSION'] ?? 'latest') === 'latest' && ($new || ($set['AUTO_UPDATE'] ?? '1') === '1') ? 2 : 1;
    }

    /** When the start with this code began, by how long its machine says it has run: asked once, so it doesn't move as it is read. */
    private static function began(Server $server, string $code): int
    {
        return (int) cache()->remember("servers.$server->uuid.login.$code", now()->addHour(), function () use ($server) {
            $details = app(DaemonServerRepository::class)->setServer($server)->getDetailsIfAnswered(2);

            return $details === null ? null : now()->subMillis((int) ($details['utilization']['uptime'] ?? 0))->timestamp;
        });
    }

    /** @return Builder<ActivityLog> */
    private static function acts(Server $server, string $event): Builder
    {
        return ActivityLog::query()->where('event', $event)
            ->whereHas('subjects', fn ($query) => $query->where('subject_id', $server->id)->where('subject_type', $server->getMorphClass()));
    }
}
