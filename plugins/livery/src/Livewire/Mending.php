<?php

namespace QuackHost\Livery\Livewire;

use App\Models\Server;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use QuackHost\Livery\Fix;
use QuackHost\Livery\People;

/**
 * What puts a server that is down right, in the place at its log's foot where commands went (server-console.blade.php), as
 * the drawing has it: what it goes by, then the one press, in orange, and another where that is as good, quiet. Why the
 * server went down is said in the log, once the log is there (console.js).
 *
 * What isn't known yet is looked for once the page is there, and it says so meanwhile. The press does what it says: when
 * that has become something else since it was drawn, as others see this screen too, it is drawn anew instead. It may take
 * some calls, one after another, and the log says each thing as it is done, by whom. Then the server starts, by the head's
 * own Start.
 */
class Mending extends Component
{
    /** How often it looks, two seconds apart, before it says no more than that the server is down: its machine takes up to a minute to tell some of it. */
    private const LOOKS = 45;

    #[Locked]
    public Server $server;

    /** What stands here when nothing is known. */
    #[Locked]
    public string $else = '';

    /** It has never run, and whoever reads accepts Minecraft's EULA by its first start (Eula). */
    #[Locked]
    public bool $accepts = false;

    /** The press as it was last drawn, and the other beside it. */
    #[Locked]
    public string $shown = '';

    #[Locked]
    public string $beside = '';

    #[Locked]
    public int $looks = 0;

    /** Its press is being carried out, over more than one call, and whether that is the other of the two. */
    #[Locked]
    public bool $going = false;

    #[Locked]
    public bool $other = false;

    /** It is put right, and the server is on its way up. */
    #[Locked]
    public bool $over = false;

    /** Why the press could not be done, in words. */
    #[Locked]
    public string $fault = '';

    public function look(): void
    {
        $this->looks++;
        Fix::look($this->server);
        if (!Fix::of($this->server)?->looking) {
            $this->dispatch('livery-mends');
        }
    }

    /** @param bool $other whether it is the other press, beside the first */
    public function go(bool $other = false): void
    {
        if (!$this->going) {
            Fix::look($this->server, again: true);
            $fix = Fix::of($this->server);
            [$act, $leads, $shown] = $other ? [$fix?->or[0] ?? null, $fix?->or[1] ?? null, $this->beside] : [$fix?->act, $fix?->href, $this->shown];
            if ($act === null || $leads !== null || $act !== $shown) {
                return;
            }
            $this->other = $other;
        }

        $did = Fix::do($this->server, $this->other);
        foreach ($did['said'] as $said) {
            $this->dispatch('livery-says', words: People::name(user()) . " $said");
        }
        $this->fault = $did['refusal'] ?? '';
        $this->going = !$did['done'] && $did['refusal'] === null;
        $this->over = $did['done'];
        if ($this->going) {
            $this->js('$wire.go()');
        } elseif ($this->fault !== '') {
            // What was done before it is no part of the press any more.
            Fix::look($this->server, again: true);
        }
        match ($did['then']) {
            'start' => $this->dispatch('livery-start'),
            'set-up' => $this->dispatch('livery-set-up'),
            default => null,
        };
    }

    public function render(): View
    {
        $fix = $this->over ? null : Fix::of($this->server);
        // One that goes on says what was pressed, though less of it is left, and has no other beside it.
        $act = match (true) {
            !$this->going => $fix?->act,
            $this->other => $this->beside,
            default => $this->shown,
        };
        if (!$this->going) {
            [$this->shown, $this->beside] = [(string) $act, (string) ($fix?->or[0] ?? '')];
        }

        return view('livery::mending', ['fix' => $fix, 'act' => $act, 'or' => $this->going ? '' : $this->beside, 'looking' => $fix?->looking && !$this->going && $this->looks < self::LOOKS]);
    }
}
