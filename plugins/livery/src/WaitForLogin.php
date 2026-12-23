<?php

namespace QuackHost\Livery;

use App\Enums\ContainerStatus;
use App\Facades\Activity;
use App\Models\Server;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Watches a start that may wait for a login (Login), and ends it once nobody has logged in: just before its script gives
 * up, so the server is stopped, with the reason, not crashed. It is ended there and then where nobody pressed anything for
 * it, as nobody is there to log in: its machine started it again, after one that asked in vain while the panel was away.
 */
final class WaitForLogin implements ShouldQueue
{
    use Queueable;

    /** How long after a start has begun its log is read, in seconds: it has asked by then, unless its machine is still getting what it runs in. */
    public const AFTER = 10;

    /** How long apart it is read until then, in seconds, and how often at most: a quarter of an hour. */
    private const APART = 15;

    private const LOOKS = 60;

    /** How long before its script gives up it is ended, in seconds: a queue may be a few late. */
    private const BEFORE = 8;

    public int $tries = 1;

    public int $timeout = 30;

    public bool $deleteWhenMissingModels = true;

    /** @param ?int $began which start it is, by when it began, once it is seen to wait */
    public function __construct(public Server $server, public ?int $began = null, public int $looks = 1) {}

    public static function from(Server $server): void
    {
        self::later(new self($server), self::AFTER);
    }

    public function handle(): void
    {
        $this->server->forgetStatus();
        $status = $this->server->retrieveStatus();
        $login = Login::of($this->server, $status);

        if ($login === null) {
            if ($this->began !== null) {
                $this->wentOn($status);
            } elseif ($status === ContainerStatus::Starting && $this->looks < self::LOOKS && Login::mayAsk($this->server)) {
                self::later(new self($this->server, looks: $this->looks + 1), self::APART);
            }

            return;
        }

        $began = $login->began->timestamp;
        if ($this->began !== null && abs($began - $this->began) > 30) {
            return; // another start since, which is watched by itself
        }

        $asked = $this->began !== null || $this->pressed();
        $left = $login->until->timestamp - self::BEFORE - now()->timestamp;
        if ($asked && $left > 0) {
            self::later(new self($this->server, $began), $left);

            return;
        }

        Login::end($this->server);
        $this->say($login->to, $login->new, $asked ? (int) round(($login->until->timestamp - $began) / 60) : 0);
    }

    /**
     * The start it saw waiting waits no more. Where the panel was away as its time was up, the script may have gone on
     * without a login, with the game it had: that server runs, and nobody can join it. A world is open by then, so it is
     * stopped as any other, once it has started.
     */
    private function wentOn(ContainerStatus $status): void
    {
        if ($status === ContainerStatus::Starting && $this->looks < self::LOOKS && !Login::given($this->server)) {
            self::later(new self($this->server, $this->began, $this->looks + 1), self::APART);

            return;
        }

        $uptime = $status === ContainerStatus::Running ? (int) ($this->server->retrieveResources()['uptime'] ?? 0) : 0;
        if ($uptime > 0 && abs(now()->subMillis($uptime)->timestamp - $this->began) <= 30 && Login::noneSince($this->server, $this->began) === true) {
            Login::end($this->server, 'stop');
            $this->say(Game::name($this->server), false, 0);
        }
    }

    /** Whether this is the first start to wait since someone, or a schedule, last pressed Start or Restart. */
    private function pressed(): bool
    {
        $press = Power::press($this->server)->id ?? 0;
        $key = "servers.{$this->server->uuid}.login.pressed";
        $counted = cache()->get($key);
        cache()->put($key, $press, now()->addDays(60));

        return $counted === null || (int) $counted !== $press;
    }

    private function say(string $to, bool $new, int $minutes): void
    {
        Activity::event(Login::MISSED)->anonymous()->subject($this->server)->property(['to' => $to, 'new' => $new, 'minutes' => $minutes])->log();
    }

    private static function later(self $job, int $seconds): void
    {
        // Without a queue that can wait, as on a computer it is tried on, it would be looked for all at once.
        if (config('queue.default') !== 'sync') {
            dispatch($job->delay($seconds));
        }
    }
}
