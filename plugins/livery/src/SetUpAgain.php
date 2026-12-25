<?php

namespace QuackHost\Livery;

use App\Enums\ServerState;
use App\Events\Server\BackupCompleted;
use App\Events\Server\Installed;
use App\Exceptions\Service\Backup\TooManyBackupsException;
use App\Facades\Activity;
use App\Models\Backup;
use App\Models\Server;
use App\Models\User;
use App\Repositories\Daemon\DaemonServerRepository;
use App\Services\Backups\InitiateBackupService;
use App\Services\Servers\ReinstallServerService;
use Closure;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

/**
 * Setting a server's software up again (Pelican's reinstall), as the drawing's Settings has it: a backup first, every
 * time, as it is the answer to the fear the change brings; then the server is stopped and its game's installer runs;
 * then it starts again, if it ran. Each step begins as Wings says the one before it is done, so it goes on without the
 * page, which says how far it has got and what it came to (line()). A backup that fails stops it there, with nothing
 * changed. A server that may keep no backups is set up without one, which the page says before it is asked.
 *
 * An installer that fails is run once more by itself (InstallerAgain), a new server's first one too: it is what it
 * downloads that fails most, and a moment later that may well be there. Failed twice, a new server's set-up has stopped
 * (NewServer): nothing in it is its owner's yet, so setting it up again takes no backup, and needs no asking.
 *
 * Pelican closes every screen but the console of a server that is being set up, or whose set-up failed. Settings stays
 * open in both (STATES), as it is where a set-up is followed, and tried once more.
 */
final class SetUpAgain
{
    public const BACKUP = 'Before setting up again';

    /** A server being set up, and one whose set-up failed. */
    public const STATES = [ServerState::Installing, ServerState::InstallFailed, ServerState::ReinstallFailed];

    /** One whose set-up failed. */
    public const FAILED = [ServerState::InstallFailed, ServerState::ReinstallFailed];

    /** How long its backup and its installer are waited for, in seconds; past it, what was asked is forgotten. */
    private const PATIENCE = 6 * 3600;

    /** How long what the last one came to is said, if nothing else is asked of it: as long as the panel keeps activity. */
    private const SAID = 90 * 24 * 3600;

    /** Why a server's software couldn't be put on, as its log ends (NewServer::failed). */
    private const WHY = 'its installer failed twice';

    /** @var list<Closure(Server, User): (string|false|null)> */
    private static array $carries = [];

    /** @var list<Closure(Server): (array{0: string, 1: string}|null)> */
    private static array $follows = [];

    /**
     * Plugins with a way of their own to set up the servers of their game are asked first (Settings has their part, softwareFrom).
     *
     * @param Closure(Server, User): (string|false|null) $carry why it can't begin, nothing once it has, or false for a server that isn't its own
     */
    public static function carriedOutBy(Closure $carry): void
    {
        self::$carries[] = $carry;
    }

    /**
     * And those that hold a server as if it were set up, for something another screen than Settings asks for, say which that is.
     *
     * @param Closure(Server): (array{0: string, 1: string}|null) $screen its name and its address, or null for all else
     */
    public static function followedFrom(Closure $screen): void
    {
        self::$follows[] = $screen;
    }

    /** @return array{0: string, 1: string}|null the screen that says how far what the server is held for has got, by its name and its address, where that isn't Settings */
    public static function followed(Server $server): ?array
    {
        foreach (self::$follows as $screen) {
            if (($where = $screen($server)) !== null) {
                return $where;
            }
        }

        return null;
    }

    public static function boot(): void
    {
        Event::listen(BackupCompleted::class, function (BackupCompleted $event) {
            $server = $event->backup->server;
            $asked = $server ? self::asked($server) : null;
            if (($asked['backup'] ?? null) !== $event->backup->uuid || $asked['installs']) {
                return;
            }

            $why = $event->backup->is_successful ? self::reinstall($server, $asked) : 'The backup taken first failed, so nothing was changed. Try again.';
            if ($why !== null) {
                self::end($server, $asked, $why);
            }
        });
    }

    /** Begins it, and answers with nothing, or with why it can't begin. */
    public static function begin(Server $server, User $user): ?string
    {
        if (self::under($server)) {
            return "{$server->name} is being set up already.";
        }
        foreach (self::$carries as $carry) {
            if (($why = $carry($server, $user)) !== false) {
                return $why;
            }
        }

        cache()->forget(self::key($server, 'came'));
        $asked = [
            'user' => $user->id,
            'at' => now()->toIso8601String(),
            'start' => $server->retrieveStatus()->isStartingOrRunning(),
            // A set-up that failed before this one leaves the server in a state of its own.
            'state' => $server->status?->value,
            'backup' => null,
            'installs' => false,
            'more' => false,
        ];

        if (!$server->backup_limit || NewServer::stopped($server)) {
            if ($why = self::reinstall($server, $asked)) {
                cache()->forget(self::key($server));
            }

            return $why;
        }

        try {
            // The panel's own, as a schedule's is, not one that somebody took by hand.
            $backup = app(InitiateBackupService::class)->setIsScheduled(true)->handle($server, self::BACKUP);
        } catch (TooManyBackupsException) {
            return "{$server->name} keeps {$server->backup_limit} backups and has them all. Delete one on Backups, then try again.";
        } catch (TooManyRequestsHttpException $exception) {
            $minutes = max(1, (int) ceil((int) ($exception->getHeaders()['Retry-After'] ?? 60) / 60));

            return "Backups were taken just now. Try again in $minutes " . ($minutes === 1 ? 'minute.' : 'minutes.');
        } catch (Throwable $exception) {
            report($exception);

            return 'The backup taken first did not start, so nothing was changed. Try again in a minute.';
        }

        cache()->put(self::key($server), [...$asked, 'backup' => $backup->uuid], self::PATIENCE);

        return null;
    }

    /** @return ?array{user: int, at: string, start: bool, state: ?string, backup: ?string, installs: bool, more: bool} what was asked, and isn't done */
    public static function asked(Server $server): ?array
    {
        $asked = cache()->get(self::key($server));

        return $asked === null ? null : $asked + ['more' => false];
    }

    /** Whether the server is being set up, or is about to be, by this or by anything else. */
    public static function under(Server $server): bool
    {
        return $server->status === ServerState::Installing || self::asked($server) !== null;
    }

    /** Whether nothing holds the server but its set-up, under way or failed. */
    public static function alone(Server $server): bool
    {
        return in_array($server->status, self::STATES, true) && !$server->transfer && !$server->node->isUnderMaintenance();
    }

    /**
     * What Settings says of it, in the reader's own time: what it is doing, or, until something else is asked of it, what
     * the last one came to.
     *
     * @return ?array{text: string, refused: bool}
     */
    public static function line(Server $server): ?array
    {
        if ($asked = self::asked($server)) {
            return ['text' => self::doing($server, $asked) . ': ' . match (true) {
                !$asked['installs'] => 'taking a backup.',
                $asked['more'] => 'its installer failed, so it is run once more.',
                default => 'installing it.',
            }, 'refused' => false];
        }

        if ($server->status === ServerState::Installing) {
            return ['text' => Held::of($server)?->says ?? "{$server->name} is being set up.", 'refused' => false];
        }

        if ($ended = cache()->get(self::key($server, 'came'))) {
            if ($ended['fault'] !== null) {
                return ['text' => $ended['fault'], 'refused' => true];
            }
            $kept = $ended['backup'] !== null && Backup::query()->where('server_id', $server->id)->where('uuid', $ended['backup'])->exists();

            return ['text' => 'Set up ' . Game::software($server) . ($ended['new'] ? '' : ' again') . ' ' . Power::when(Carbon::parse($ended['at']), 'at ') . '.'
                . ($kept ? ' A backup from just before, “' . self::BACKUP . '”, is on Backups.' : ''), 'refused' => false];
        }

        return in_array($server->status, self::FAILED, true) ? ['text' => self::stopped($server), 'refused' => true] : null;
    }

    /**
     * The same in its head's line, beside its state (Power::since). What a new server's came to is a line of its own there.
     *
     * @return ?array{0: ?DateTimeInterface, 1: string}
     */
    public static function told(Server $server): ?array
    {
        if ($asked = self::asked($server)) {
            return [null, self::doing($server, $asked)];
        }
        $ended = cache()->get(self::key($server, 'came'));
        if (!$ended || $ended['new'] || ($ended['fault'] !== null && !$ended['failed'])) {
            return null;
        }
        $at = Carbon::parse($ended['at']);

        return [$at, $ended['fault'] === null ? 'Set up ' . Game::software($server) . ' again ' . Power::when($at, 'at ') : 'Stopped ' . Power::when($at, 'at ') . ', as setting it up again failed'];
    }

    /**
     * "Setting up Valheim Dedicated Server again, from 01:29".
     *
     * @param array<string, mixed> $asked
     */
    private static function doing(Server $server, array $asked): string
    {
        return 'Setting up ' . Game::software($server) . (self::isNew($asked) ? '' : ' again') . ', from ' . Power::when(Carbon::parse($asked['at']));
    }

    /** What Settings says of a new server whose software couldn't be put on. */
    public static function stopped(Server $server): string
    {
        return NewServer::runs($server) . " couldn't be put on. Set up again tries once more.";
    }

    /** Why a new server's software couldn't be put on, as a clause: for as good as all, that its installer failed twice. */
    public static function why(Server $server): string
    {
        return cache()->get(self::key($server, 'unset'))['why'] ?? self::WHY;
    }

    /** And what that was, "Fabric 1.21.1", where it is known here. */
    public static function tried(Server $server): ?string
    {
        return cache()->get(self::key($server, 'unset'))['what'] ?? null;
    }

    /**
     * What couldn't be put on a new server, and why where that is something else, by a plugin that carries it out
     * (carriedOutBy), which may have tried what its owner chose since; or, with nothing, that it is set up after all.
     */
    public static function unset(Server $server, ?string $what, ?string $why = null): void
    {
        $what === null ? cache()->forget(self::key($server, 'unset')) : cache()->put(self::key($server, 'unset'), ['what' => $what, 'why' => $why], self::SAID);
    }

    /** What an installer that failed wrote last, in the panel's own log: Wings shows it to no owner, only to admins. */
    public static function logInstaller(Server $server): void
    {
        try {
            $wrote = app(DaemonServerRepository::class)->setServer($server)->getInstallLogs();
            Log::warning("The installer of {$server->egg->name} failed on {$server->uuid}.", ['end' => mb_substr($wrote, -2000)]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Has its installer run, and answers with nothing, or with why it isn't.
     *
     * @param array{user: int, at: string, start: bool, state: ?string, backup: ?string, installs: bool, more: bool} $asked
     */
    private static function reinstall(Server $server, array $asked): ?string
    {
        // Something else took hold of the server while its backup was taken: a restore, a suspension, a modpack.
        $server->refresh();
        if ($server->status?->value !== $asked['state'] || $server->transfer || $server->node->isUnderMaintenance()) {
            return 'The server was busy with something else once its backup was taken, so nothing was changed.';
        }

        // Before Wings is asked, which can say it is done before it has answered.
        cache()->put(self::key($server), ['installs' => true] + $asked, self::PATIENCE);
        try {
            app(ReinstallServerService::class)->handle($server);
        } catch (Throwable $exception) {
            report($exception);

            return "The machine {$server->name} runs on didn't answer, so nothing was changed. Try again in a minute.";
        }

        $log = Activity::event('server:settings.reinstall')->subject($server);
        if ($user = User::find($asked['user'])) {
            $log->actor($user);
        }
        $log->log();

        return null;
    }

    /**
     * An installer is done, as Wings says: whether what came of it is said where it was asked for, or it is run once more,
     * so that nobody is to be told elsewhere (InstallNotice).
     */
    public static function heard(Installed $event): bool
    {
        $asked = self::asked($event->server);
        if ($asked['installs'] ?? false) {
            self::installed($event->server, $asked, $event->successful);

            return true;
        }

        return $event->initialInstall && !$event->successful && self::first($event->server);
    }

    /**
     * A new server's first one failed. It is run once more, and until then the server is still being set up, for the first
     * time; and Wings calls the second a reinstall, whose failure is said of servers with something of their owner's.
     */
    private static function first(Server $server): bool
    {
        if (!in_array($server->refresh()->status, self::FAILED, true)) {
            return false;
        }
        self::logInstaller($server);
        $more = cache()->add(self::key($server, 'more'), true, self::PATIENCE);
        $server->forceFill($more ? ['status' => ServerState::Installing, 'installed_at' => null] : ['status' => ServerState::InstallFailed])->save();
        if ($more) {
            InstallerAgain::dispatch($server)->delay(InstallerAgain::AFTER);
        }

        return $more;
    }

    /**
     * One that was asked for: the server starts again, if it ran. One whose installer failed twice is taken out of the state
     * Pelican leaves it in, unless it was in it before, as no backup can be restored there.
     *
     * @param array{user: int, at: string, start: bool, state: ?string, backup: ?string, installs: bool, more: bool} $asked
     */
    private static function installed(Server $server, array $asked, bool $successful): void
    {
        if (!$successful) {
            self::logInstaller($server);
            $failed = in_array($server->refresh()->status, self::FAILED, true);
            if ($failed && !$asked['more']) {
                cache()->put(self::key($server), ['more' => true] + $asked, self::PATIENCE);
                $server->forceFill(['status' => ServerState::Installing])->save();
                InstallerAgain::dispatch($server)->delay(InstallerAgain::AFTER);

                return;
            }
            if ($failed) {
                $server->forceFill(['status' => $asked['state'] === null ? null : ServerState::from($asked['state'])])->save();
            }
            self::end($server, $asked, self::isNew($asked) ? self::stopped($server) : Game::software($server) . " wasn't set up again: its installer failed twice." . match (true) {
                $asked['state'] !== null => '',
                $asked['backup'] === null => " {$server->name} is stopped.",
                default => " {$server->name} is stopped: restore “" . self::BACKUP . '” on Backups to have it as it was.',
            }, failed: true);

            return;
        }

        self::end($server, $asked);
        if ($asked['start']) {
            try {
                app(DaemonServerRepository::class)->setServer($server)->power('start');
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    /**
     * Whether what was asked is of a new server, whose software couldn't be put on until now.
     *
     * @param array<string, mixed> $asked
     */
    private static function isNew(array $asked): bool
    {
        return $asked['state'] === ServerState::InstallFailed->value;
    }

    /**
     * It is over: done, or why not. Kept before what was asked is forgotten, so a page that looks between finds one of them.
     *
     * @param array<string, mixed> $asked
     * @param bool $failed whether its installer ran and failed, which leaves the server stopped
     */
    private static function end(Server $server, array $asked, ?string $fault = null, bool $failed = false): void
    {
        cache()->put(self::key($server, 'came'), ['at' => now()->toIso8601String(), 'fault' => $fault, 'failed' => $failed, 'backup' => $asked['backup'], 'new' => self::isNew($asked)], self::SAID);
        cache()->forget(self::key($server));
    }

    private static function key(Server $server, string $what = 'asked'): string
    {
        return "livery.setup.{$server->uuid}.{$what}";
    }
}
