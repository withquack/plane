<?php

namespace QuackHost\Livery;

use App\Exceptions\Repository\FileExistsException;
use App\Facades\Activity;
use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;

/**
 * Minecraft's EULA, without which a server for Java Edition refuses to run: it writes eula.txt, to be changed by hand, and
 * stops. Pelican leaves it to refuse, which its machine takes for a crash, twice, and asks for it in a window, if the
 * console is open. Here the first Start accepts it, and says so where Start is pressed: at the console's foot, and in the
 * server's head on every other screen. A start by nobody, as a schedule's, accepts nothing, which Schedules says under the
 * step that starts it. The server then stops, and hasn't crashed, and it is asked for the same way.
 */
final class Eula
{
    /** The address Minecraft itself gives for it, in eula.txt. */
    public const URL = 'https://aka.ms/MinecraftEULA';

    private const FILE = 'eula.txt';

    /** @var ?Closure(Server): ?DateTimeInterface */
    private static ?Closure $stops = null;

    /**
     * When a server that is down had stopped for it, as its log says, told by a plugin that reads that.
     *
     * @param Closure(Server): ?DateTimeInterface $tell
     */
    public static function stopsFrom(Closure $tell): void
    {
        self::$stops = $tell;
    }

    /** When a server that is down had stopped, as nobody had accepted it. */
    public static function stopped(Server $server): ?Carbon
    {
        $at = self::$stops && !$server->isInConflictState() ? (self::$stops)($server) : null;

        return $at ? Carbon::instance($at) : null;
    }

    /** Whether Start accepts it, so that the page has to say so. An egg says itself that its server asks for it. */
    public static function asks(Server $server): bool
    {
        return in_array('eula', $server->egg->features ?? [], true) && (NewServer::waits($server)
            || ((self::stopped($server) !== null || Power::crashed($server, $server->retrieveStatus()) !== null) && self::accepted($server) === false));
    }

    /**
     * Accepts it, in the words Minecraft writes eula.txt with, unless the file has it already, as one uploaded may.
     *
     * @return bool whether it was accepted now
     *
     * @throws ConnectionException where its machine doesn't answer
     */
    public static function accept(Server $server): bool
    {
        if (self::read($server, throw: true)) {
            return false;
        }

        try {
            app(DaemonFileRepository::class)->setServer($server)->putContent(self::FILE, '#By changing the setting below to TRUE you are indicating your agreement to our EULA (' . self::URL . ").\neula=true\n");
        } catch (RequestException|FileExistsException $exception) {
            // As on a full disk, or where a folder has its name: the server then says itself what it lacks.
            report($exception);

            return false;
        }
        app('livery.eula')[$server->id] = true;
        Activity::event('server:eula.accept')->subject($server)->log();

        return true;
    }

    /** Whether the server's own file says it is accepted, as someone may have written there by hand: asked once a request, and null where its machine doesn't say. */
    public static function accepted(Server $server): ?bool
    {
        $known = app('livery.eula');
        if (!$known->offsetExists($server->id)) {
            $known[$server->id] = self::read($server);
        }

        return $known[$server->id];
    }

    private static function read(Server $server, bool $throw = false): ?bool
    {
        try {
            $says = app(DaemonFileRepository::class)->setServer($server)->getContent(self::FILE, 64 * 1024);
        } catch (FileNotFoundException) {
            return false;
        } catch (ConnectionException $exception) {
            throw_if($throw, $exception);

            return null;
        } catch (\Exception) {
            return null;
        }

        return preg_match('/^\s*eula\s*[=:]\s*true\s*$/mi', $says) === 1;
    }
}
