<?php

namespace QuackHost\Livery\Livewire;

use App\Enums\ContainerStatus;
use App\Models\Server;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use QuackHost\Livery\Recovery;

/**
 * Why a server that runs again had crashed, and what helps, at its log's foot (server-console.blade.php), as the drawing
 * has it: quiet, as the server is up, and for as long as its head says "after a crash". The log has it too, where the crash
 * is in it (console.js). What isn't known yet is looked for, a while, and nothing is said until it is.
 */
class Recovered extends Component
{
    /** How often it looks, two seconds apart: its machine takes up to a minute to tell some of it. */
    private const LOOKS = 45;

    #[Locked]
    public Server $server;

    /** How the server is, as its machine last said here. */
    #[Locked]
    public ?string $state = null;

    #[Locked]
    public int $looks = 0;

    public function mount(): void
    {
        $this->state = $this->server->retrieveStatus()->value;
    }

    /** The console's connection says each change as it happens; without a state, that something else of the server has changed. */
    #[On('console-status')]
    public function told(?string $state = null): void
    {
        $state ??= $this->server->retrieveStatus()->value;
        if ($state !== $this->state) {
            $this->state = $state;
            $this->looks = 0;
        }
    }

    public function look(): void
    {
        $this->looks++;
        Recovery::look($this->server);
        // The head says it, and leads to it from the server's other screens.
        if (!$this->looking()) {
            $this->dispatch('livery-mends');
        }
    }

    private function looking(): bool
    {
        return $this->looks < self::LOOKS && Recovery::looks($this->server, ContainerStatus::tryFrom((string) $this->state));
    }

    public function render(): View
    {
        return view('livery::recovered', [
            'had' => Recovery::of($this->server, ContainerStatus::tryFrom((string) $this->state)),
            'runs' => $this->state === ContainerStatus::Running->value,
            'looking' => $this->looking(),
        ]);
    }
}
