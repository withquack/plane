<?php

namespace QuackHost\Livery;

use App\Enums\ServerState;
use App\Events\Server\BackupCompleted;
use App\Events\Server\Installed;
use App\Exceptions\Service\Backup\TooManyBackupsException;
use App\Facades\Activity;
use App\Models\Server;
use App\Models\User;
use App\Repositories\Daemon\DaemonServerRepository;
use App\Services\Backups\InitiateBackupService;
use App\Services\Servers\ReinstallServerService;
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
 * Pelican closes every screen but the console of a server that is being set up, or whose set-up failed. Settings stays
 * open in both (STATES), as it is where a set-up is followed, and tried once more.
 */
final class SetUpAgain
{
    public const BACKUP = 'Before setting up again';

    /** A server being set up, and one whose set-up failed. */
    public const STATES = [ServerState::Installing, ServerState::InstallFailed, ServerState::ReinstallFailed];

    /** How long its backup and its installer are waited for, in seconds; past it, what was asked is forgotten. */
    private const PATIENCE = 6 * 3600;

    /** How long what the last one came to is said. */
    private const SAID = 24 * 3600;

    public static function boot(): void
    {
        Event::listen(BackupCompleted::class, function (BackupCompleted $event) {
            $server = $event->backup->server;
            $asked = $server ? self::asked($server) : null;
            if (($asked['backup'] ?? null) !== $event->backup->uuid || $asked['installs']) {
                return;
            }

            $event->backup->is_successful
                ? self::reinstall($server, $asked)
                : self::end($server, 'The backup taken first failed, so nothing was changed. Try again.');
        });

        Event::listen(Installed::class, fn (Installed $event) => self::installed($event->server, $event->successful));
    }

    /** Begins it, and answers with nothing, or with why it can't begin. */
    public static function begin(Server $server, User $user): ?string
    {
        if (self::under($server)) {
            return "{$server->name} is being set up already.";
        }

        cache()->forget(self::key($server, 'ended'));
        $asked = [
            'user' => $user->id,
            'at' => now()->toIso8601String(),
            'start' => $server->retrieveStatus()->isStartingOrRunning(),
            // A set-up that failed before this one leaves the server in a state of its own.
            'state' => $server->status?->value,
            'backup' => null,
            'installs' => false,
        ];

        if (!$server->backup_limit) {
            self::reinstall($server, $asked);

            return null;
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

    /** @return ?array{user: int, at: string, start: bool, state: ?string, backup: ?string, installs: bool} what was asked, and isn't done */
    public static function asked(Server $server): ?array
    {
        return cache()->get(self::key($server));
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
     * What Settings says of it, in the reader's own time: what it is doing, or for a day what the last one came to.
     *
     * @return ?array{text: string, refused: bool}
     */
    public static function line(Server $server): ?array
    {
        $software = $server->egg->name;
        $clock = fn (string $at) => Carbon::parse($at)->setTimezone(user()->timezone ?? 'UTC')->format('H:i');

        if ($asked = self::asked($server)) {
            return ['text' => "Setting up $software again, from {$clock($asked['at'])}: " . ($asked['installs'] ? 'installing it.' : 'taking a backup.'), 'refused' => false];
        }

        if ($server->status === ServerState::Installing) {
            return ['text' => "{$server->name} is being set up.", 'refused' => false];
        }

        if ($ended = cache()->get(self::key($server, 'ended'))) {
            return $ended['fault'] !== null
                ? ['text' => $ended['fault'], 'refused' => true]
                : ['text' => "Set up $software again at {$clock($ended['at'])}." . ($ended['backup'] ? ' A backup from just before, “' . self::BACKUP . '”, is on Backups.' : ''), 'refused' => false];
        }

        return in_array($server->status, self::STATES, true)
            ? ['text' => "$software couldn't be put on. Set up again tries once more.", 'refused' => true]
            : null;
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

    /** @param array{user: int, at: string, start: bool, state: ?string, backup: ?string, installs: bool} $asked */
    private static function reinstall(Server $server, array $asked): void
    {
        // Something else took hold of the server while its backup was taken: a restore, a suspension, a modpack.
        $server->refresh();
        if ($server->status?->value !== $asked['state'] || $server->transfer || $server->node->isUnderMaintenance()) {
            self::end($server, 'The server was busy with something else once its backup was taken, so nothing was changed.');

            return;
        }

        // Before Wings is asked, which can say it is done before it has answered.
        cache()->put(self::key($server), ['installs' => true] + $asked, self::PATIENCE);
        try {
            app(ReinstallServerService::class)->handle($server);
        } catch (Throwable $exception) {
            report($exception);
            self::end($server, "The machine {$server->name} runs on didn't answer, so nothing was changed. Try again in a minute.");

            return;
        }

        $log = Activity::event('server:settings.reinstall')->subject($server);
        if ($user = User::find($asked['user'])) {
            $log->actor($user);
        }
        $log->log();
    }

    /**
     * Its installer is done, as Wings says: the server starts again, if it ran. One whose installer failed is taken out of
     * the state Pelican leaves it in, unless it was in it before, as no backup can be restored there.
     */
    private static function installed(Server $server, bool $successful): void
    {
        $asked = self::asked($server);
        if (!($asked['installs'] ?? false)) {
            return;
        }

        if (!$successful) {
            self::logInstaller($server);
            if ($asked['state'] === null) {
                Server::query()->whereKey($server->id)->whereIn('status', [ServerState::InstallFailed, ServerState::ReinstallFailed])->update(['status' => null]);
            }
            self::end($server, "{$server->egg->name} wasn't set up again: its installer failed." . match (true) {
                $asked['state'] !== null => '',
                $asked['backup'] === null => " {$server->name} is stopped.",
                default => " {$server->name} is stopped: restore “" . self::BACKUP . '” on Backups to have it as it was.',
            });

            return;
        }

        self::end($server, backup: $asked['backup'] !== null);
        if ($asked['start']) {
            try {
                app(DaemonServerRepository::class)->setServer($server)->power('start');
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    /** It is over: done, or why not. Kept before what was asked is forgotten, so a page that looks between finds one of them. */
    private static function end(Server $server, ?string $fault = null, bool $backup = false): void
    {
        cache()->put(self::key($server, 'ended'), ['at' => now()->toIso8601String(), 'fault' => $fault, 'backup' => $backup], self::SAID);
        cache()->forget(self::key($server));
    }

    private static function key(Server $server, string $what = 'asked'): string
    {
        return "livery.setup.{$server->uuid}.{$what}";
    }
}
