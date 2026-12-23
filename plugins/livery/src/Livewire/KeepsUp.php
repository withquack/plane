<?php

namespace QuackHost\Livery\Livewire;

use App\Enums\ContainerStatus;
use App\Models\Server;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use QuackHost\Livery\People;
use QuackHost\Livery\Ticks;

/**
 * That a server which runs can't keep up, at its log's foot (server-console.blade.php), as the drawing has it: how fast its
 * game still goes, what takes the most of its ticks, and the one press that does something about that. It comes and goes by
 * itself, as the server's machine says so to the page (console.js), which has this look anew.
 *
 * The press does what it says and restarts the server, by the head's own Restart: when it has become something else since it
 * was drawn, as others see this screen too, it is drawn anew instead.
 */
class KeepsUp extends Component
{
    #[Locked]
    public Server $server;

    /** Whether the server runs, as its machine last said here. What held it back is over once it goes down. */
    #[Locked]
    public bool $runs = false;

    /** The press as it was last drawn. */
    #[Locked]
    public string $shown = '';

    /** Why the press could not be done, in words. */
    #[Locked]
    public string $fault = '';

    public function mount(): void
    {
        $this->runs = $this->server->retrieveStatus() === ContainerStatus::Running;
    }

    /** @param bool $address whether the page's address has run out, so it is to have another, if its reader still may */
    #[On('livery-ticks')]
    public function look(bool $address = false): void
    {
        $this->fault = '';
        Ticks::look($this->server);
        if ($address) {
            $this->dispatch('livery-follow', address: Ticks::follow($this->server)['address'] ?? null);
        }
    }

    /** The console's connection says each change as it happens; without a state, that something else of the server has changed. */
    #[On('console-status')]
    public function told(?string $state = null): void
    {
        $runs = ($state === null ? $this->server->retrieveStatus() : ContainerStatus::tryFrom($state)) === ContainerStatus::Running;
        if ($runs !== $this->runs) {
            $this->runs = $runs;
            $this->look();
        }
    }

    /** Whatever was pressed in the head, it doesn't go on as it did. */
    #[On('livery-power')]
    public function pressed(): void
    {
        $this->runs = false;
    }

    public function press(): void
    {
        $this->look();
        $slow = $this->runs ? Ticks::of($this->server) : null;
        if ($slow?->act === null || $slow->href !== null || $slow->act !== $this->shown) {
            return;
        }

        $did = Ticks::do($this->server);
        foreach ($did['said'] as $said) {
            $this->dispatch('livery-says', words: People::name(user()) . " $said");
        }
        $this->fault = $did['refusal'] ?? '';
        if ($this->fault === '') {
            $this->pressed();
            $this->dispatch('livery-restart');
        }
    }

    public function render(): View
    {
        $slow = $this->runs ? Ticks::of($this->server) : null;
        $this->shown = (string) $slow?->act;

        return view('livery::keeps-up', ['slow' => $slow]);
    }
}
