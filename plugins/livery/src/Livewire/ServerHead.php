<?php

namespace QuackHost\Livery\Livewire;

use App\Enums\ContainerStatus;
use App\Enums\ServerState;
use App\Enums\SubuserPermission;
use App\Filament\Server\Pages\Console;
use App\Models\Server;
use App\Repositories\Daemon\DaemonServerRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use QuackHost\Livery\Game;
use QuackHost\Livery\People;
use QuackHost\Livery\Power;
use QuackHost\Livery\SetUpAgain;

/**
 * The head of a server's screens, as the drawing's (drawings/plane, components/server-head.astro in design): what it
 * is, how it is and the buttons that start and stop it. They belong to the server, not to one screen, so they stand at
 * the same place on every one of them.
 *
 * The button to press is the one in orange: a stopped server's is Start, and a running one has none, as neither Restart
 * nor Stop is the thing to do. While it stops, Stop becomes Force stop, which asks first, in a band under the head, as
 * it stands where Stop stood and ends the server without saving. Staff who may not start and stop it see no buttons.
 *
 * A press goes to Wings from here, on whichever screen it was made, and the state beside the name follows it: asked for
 * every two seconds while the server starts or stops, or told by the console's own connection where that is open.
 *
 * It also sees a server taken up by something longer: set up again (SetUpAgain) or restored. Pelican then refuses every
 * screen but the console, the open one's next request too, so whoever is on another is brought there, where it goes on.
 */
class ServerHead extends Component
{
    /** How long a press is waited for before its state is believed again, in seconds: Wings acts on it a moment later. */
    private const WAIT = 6;

    #[Locked]
    public Server $server;

    /** Force stop was pressed once, and waits to be answered. */
    #[Locked]
    public bool $forcing = false;

    /** Why the last press could not be done, in words. */
    #[Locked]
    public string $fault = '';

    /** The state a press leads to, shown until Wings has it or it is past its time. */
    #[Locked]
    public ?string $expects = null;

    #[Locked]
    public int $until = 0;

    #[Locked]
    public bool $onConsole = false;

    /** Set up again was pressed, and waits for the backup taken first. */
    #[Locked]
    public bool $awaiting = false;

    public function mount(): void
    {
        $this->onConsole = request()->routeIs('filament.server.pages.console');
        $this->awaiting = SetUpAgain::asked($this->server) !== null;
    }

    /** Settings began it, so it is watched from now. */
    #[On('livery-set-up')]
    public function begun(): void
    {
        $this->awaiting = true;
    }

    /** The console's connection says each change as it happens. */
    #[On('console-status')]
    public function told(?string $state = null): void
    {
        if ($state && ($status = ContainerStatus::tryFrom($state))) {
            cache()->put("servers.{$this->server->uuid}.status", $status, now()->addSeconds(15));
            cache()->forget("servers.{$this->server->uuid}.resources");
        }

        $this->expects = null;
        $this->server->refresh();
    }

    /** Settings renamed it. */
    #[On('refresh-topbar')]
    public function renamed(): void
    {
        $this->server->refresh();
    }

    /** Asked again while something goes on: the state as Wings has it now. */
    public function look(): void
    {
        $this->server->refresh();
        $this->server->forgetStatus();

        if (!$this->onConsole && $this->server->isInConflictState()) {
            $this->redirect(Console::getUrl(tenant: $this->server));
        } elseif ($this->awaiting && SetUpAgain::asked($this->server) === null) {
            // Its backup failed, so nothing was changed, or it is done already: Settings says which.
            $this->awaiting = false;
            $this->dispatch('livery-set-up-over');
        }
    }

    public function start(): void
    {
        $this->power('start', SubuserPermission::ControlStart, ContainerStatus::Starting);
    }

    public function restart(): void
    {
        $this->power('restart', SubuserPermission::ControlRestart, ContainerStatus::Stopping);
    }

    public function stop(): void
    {
        $this->power('stop', SubuserPermission::ControlStop, ContainerStatus::Stopping);
    }

    public function askForce(): void
    {
        $this->forcing = true;
    }

    public function keepWaiting(): void
    {
        $this->forcing = false;
    }

    public function forceStop(): void
    {
        abort_unless($this->forcing, 409);
        $this->power('kill', SubuserPermission::ControlStop, ContainerStatus::Offline);
    }

    private function power(string $signal, SubuserPermission $permission, ContainerStatus $leadsTo): void
    {
        abort_unless(user()?->can($permission, $this->server), 403);

        $this->fault = '';
        $this->forcing = false;
        $this->server->refresh();

        if ($this->server->isInConflictState()) {
            return;
        }

        try {
            app(DaemonServerRepository::class)->setServer($this->server)->power($signal);
        } catch (ConnectionException|RequestException $exception) {
            report($exception);
            $this->fault = "The machine {$this->server->name} runs on didn't answer, so nothing changed. Try again in a minute.";

            return;
        }

        $this->server->forgetStatus();
        $this->expects = $leadsTo->value;
        $this->until = time() + self::WAIT;
        $this->dispatch('livery-power');
    }

    public function render(): View
    {
        $status = $this->server->retrieveStatus();

        // Until Wings has begun what was pressed, it still answers with the state before it.
        if ($this->expects !== null) {
            $expected = ContainerStatus::from($this->expects);
            $begun = match ($expected) {
                ContainerStatus::Starting => !$status->isStartable(),
                ContainerStatus::Stopping => $status !== ContainerStatus::Running,
                default => $status->isOffline(),
            };
            if ($begun || time() > $this->until) {
                $this->expects = null;
            } else {
                $status = $expected;
            }
        }

        $busy = $this->expects !== null || $status->isStartingOrStopping();
        $free = !$this->server->isInConflictState() && $status !== ContainerStatus::Missing;
        $this->forcing = $this->forcing && $free && $status === ContainerStatus::Stopping;
        [$word, $color] = Power::of($this->server, $status);
        $may = fn (SubuserPermission $permission) => (bool) user()?->can($permission, $this->server);

        return view('livery::server-head', [
            'word' => $word,
            'color' => $color,
            'game' => Game::name($this->server),
            'address' => Game::address($this->server),
            'port' => Game::port($this->server),
            'since' => $busy ? null : Power::since($this->server, $status),
            'owner' => $this->server->owner_id === user()?->id ? null : ($this->server->user ? People::name($this->server->user) : null),
            'look' => match (true) {
                $busy => '2s',
                $this->awaiting, in_array($this->server->status, [ServerState::Installing, ServerState::RestoringBackup], true) => '5s',
                default => null,
            },
            'buttons' => array_filter([
                'start' => $may(SubuserPermission::ControlStart) ? ['Start', $free && !$busy && $status->isStartable()] : null,
                'restart' => $may(SubuserPermission::ControlRestart) ? ['Restart', $free && !$busy && $status === ContainerStatus::Running] : null,
                'stop' => $may(SubuserPermission::ControlStop) ? ['Stop', $free && in_array($status, [ContainerStatus::Running, ContainerStatus::Starting], true)] : null,
            ]),
            'stopping' => $free && $status === ContainerStatus::Stopping && $may(SubuserPermission::ControlStop),
        ]);
    }
}
