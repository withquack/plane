<?php

namespace QuackHost\Livery;

use App\Events\Server\BackupCompleted;
use App\Events\Server\Installed;
use App\Exceptions\Service\Backup\TooManyBackupsException;
use App\Facades\Activity;
use App\Models\Server;
use App\Models\User;
use App\Repositories\Daemon\DaemonServerRepository;
use App\Services\Backups\InitiateBackupService;
use App\Services\Servers\ReinstallServerService;
use Illuminate\Support\Facades\Event;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

/**
 * Setting a server's software up again (Pelican's reinstall), as the drawing's Settings has it: a backup first, every
 * time, as it is the answer to the fear the change brings; then the server is stopped and its game's installer runs;
 * then it starts again, if it ran. Each step begins as Wings says the one before it is done, so it goes on without the
 * page. A backup that fails stops it there, with nothing changed. A server that may keep no backups is set up without
 * one, which the page says before it is asked.
 */
final class SetUpAgain
{
    public const BACKUP = 'Before setting up again';

    /** How long a backup is waited for, in seconds; past it, what was asked is forgotten. */
    private const PATIENCE = 6 * 3600;

    public static function boot(): void
    {
        Event::listen(BackupCompleted::class, function (BackupCompleted $event) {
            $server = $event->backup->server;
            $asked = $server ? self::asked($server) : null;
            if (($asked['backup'] ?? null) !== $event->backup->uuid) {
                return;
            }

            $event->backup->is_successful
                ? self::reinstall($server, $asked)
                : self::stopped($server, 'The backup taken first failed, so nothing was changed. Try again.');
        });

        Event::listen(Installed::class, function (Installed $event) {
            if (!cache()->pull(self::key($event->server, 'start')) || !$event->successful) {
                return;
            }

            try {
                app(DaemonServerRepository::class)->setServer($event->server)->power('start');
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }

    /** Begins it, and answers with nothing, or with why it can't begin. */
    public static function begin(Server $server, User $user): ?string
    {
        cache()->forget(self::key($server, 'fault'));
        $asked = ['user' => $user->id, 'start' => $server->retrieveStatus()->isStartingOrRunning(), 'backup' => null];

        if (!$server->backup_limit) {
            return self::reinstall($server, $asked) ? null : self::fault($server);
        }

        try {
            $backup = app(InitiateBackupService::class)->handle($server, self::BACKUP);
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

    /** @return ?array{user: int, start: bool, backup: ?string} what was asked and waits for its backup */
    public static function asked(Server $server): ?array
    {
        return cache()->get(self::key($server));
    }

    /** Why the last one stopped. */
    public static function fault(Server $server): ?string
    {
        return cache()->get(self::key($server, 'fault'));
    }

    /** @param array{user: int, start: bool, backup: ?string} $asked */
    private static function reinstall(Server $server, array $asked): bool
    {
        // Something else took hold of the server while its backup was taken: a restore, a suspension, a modpack.
        if ($server->refresh()->isInConflictState()) {
            return self::stopped($server, 'The server was busy with something else once its backup was taken, so nothing was changed.');
        }

        try {
            app(ReinstallServerService::class)->handle($server);
        } catch (Throwable $exception) {
            report($exception);

            return self::stopped($server, "The machine {$server->name} runs on didn't answer, so nothing was changed. Try again in a minute.");
        }

        // Only now that the server is marked as being set up, so a page that looks meanwhile finds one or the other.
        cache()->forget(self::key($server));
        if ($asked['start']) {
            cache()->put(self::key($server, 'start'), true, self::PATIENCE);
        }
        $log = Activity::event('server:settings.reinstall')->subject($server);
        if ($user = User::find($asked['user'])) {
            $log->actor($user);
        }
        $log->log();

        return true;
    }

    private static function stopped(Server $server, string $why): bool
    {
        cache()->forget(self::key($server));
        cache()->put(self::key($server, 'fault'), $why, 24 * 3600);

        return false;
    }

    private static function key(Server $server, string $what = 'asked'): string
    {
        return "livery.setup.{$server->uuid}.{$what}";
    }
}
