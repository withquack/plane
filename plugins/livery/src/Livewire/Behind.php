<?php

namespace QuackHost\Livery\Livewire;

use App\Enums\ContainerStatus;
use App\Models\Server;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use QuackHost\Livery\Fix;
use QuackHost\Livery\Login;
use QuackHost\Livery\Newer;
use QuackHost\Livery\People;
use QuackHost\Livery\Players;

/**
 * That a newer version of the server's game is out, at its log's foot (server-console.blade.php), as the drawing has it:
 * whom that keeps out, what becomes of it by itself, and, to its owner, the two answers to it (Newer): to have it now, or to
 * stay on the version there is. What the first takes is said beside it, so neither asks anything more.
 *
 * It is the press to make, in orange, where nothing happens without it, and where the server is down, as that is when its
 * owner comes to start it, which this does too, so the head's Start gives it the orange (ServerHead). But not of one that the
 * server didn't come up on, as the same press would most likely come to the same. Where something else is in the way of a
 * start, what puts that right has it (Mending); and where that is this very press, nothing is said here.
 *
 * When a press has become something else since it was drawn, as others see this screen too, it is drawn anew instead. And
 * where a start puts a game's newest version on, whether it has is asked again until that is known.
 */
class Behind extends Component
{
    #[Locked]
    public Server $server;

    /** How the server is, as its machine last said here. */
    #[Locked]
    public ?string $state = null;

    /** Whether someone is on, or may be, whom an update sends off: said once that is asked, as the page is there. */
    #[Locked]
    public bool $someone = false;

    /** The presses as they were last drawn. */
    #[Locked]
    public string $shown = '';

    /** What was out as this was last drawn, or nothing. */
    #[Locked]
    public ?string $out = null;

    /** Why the last one could not be done, in words. */
    #[Locked]
    public string $fault = '';

    public function mount(): void
    {
        $this->state = $this->server->retrieveStatus()->value;
    }

    /** The console's connection says each change as it happens; without a state, that something else of the server has changed. */
    #[On('console-status')]
    public function told(?string $state = null): void
    {
        if ($state === null) {
            $this->server->refresh();
        }
        $this->state = $state ?? $this->server->retrieveStatus()->value;
    }

    /** What is in the way of its start was found, or put right, or which version that start put on. */
    #[On('livery-mends')]
    public function weigh(): void {}

    /** Who is on: asked once the page is there, and as the console sees someone come or go. */
    #[On('livery-players')]
    public function count(): void
    {
        $this->someone = $this->status() === ContainerStatus::Running && $this->newer()?->act !== null && Players::of($this->server)['playing'] !== 0;
    }

    /** @param string $what "update" or "stay" */
    public function press(string $what): void
    {
        $this->fault = '';
        $this->server->refresh();
        $newer = $this->newer();
        $may = ['update' => $newer?->act, 'stay' => $newer?->stay][$what] ?? null;
        if ($may === null || self::presses($newer) !== $this->shown) {
            return;
        }

        $did = Newer::do($this->server, $what);
        foreach ($did['said'] as $said) {
            $this->dispatch('livery-says', words: People::name(user()) . " $said");
        }
        $this->fault = $did['refusal'] ?? '';
        if ($did['then'] === 'set-up') {
            $this->dispatch('livery-set-up');
        }
    }

    private function newer(): ?Newer
    {
        $status = $this->status();
        $newer = Newer::of($this->server, $status, $this->someone && $status === ContainerStatus::Running);
        $mends = $newer?->act !== null && $status->isStartable() && Fix::of($this->server)?->act === $newer->act;

        return $newer?->stays || $mends ? null : $newer;
    }

    private function status(): ContainerStatus
    {
        return ContainerStatus::tryFrom((string) $this->state) ?? ContainerStatus::Missing;
    }

    private static function presses(Newer $newer): string
    {
        return "$newer->out|$newer->act|$newer->stay";
    }

    public function render(): View
    {
        $newer = $this->newer();
        $this->shown = $newer ? self::presses($newer) : '';
        if ($this->out !== null && $this->out !== (string) $newer?->out) {
            // It was answered, here or on another screen: the head and the menu say something else from now, too.
            $this->dispatch('livery-mends');
        }
        $this->out = (string) $newer?->out;
        $status = $this->status();
        $down = $status->isStartable();

        return view('livery::behind', [
            'newer' => $newer,
            'looks' => $status === ContainerStatus::Running && Newer::looks($this->server),
            'asks' => $newer?->act !== null && $status === ContainerStatus::Running,
            'busy' => $status->isStartingOrStopping(),
            'main' => $down ? (bool) $newer?->starts($status) && !Fix::stands($this->server) && !Login::refused($this->server) : (bool) $newer?->leads(),
        ]);
    }
}
