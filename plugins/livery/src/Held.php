<?php

namespace QuackHost\Livery;

use App\Enums\ServerState;
use App\Models\Server;
use Closure;
use Illuminate\Contracts\Support\Htmlable;

/**
 * What a plugin holds a server for that takes longer than setting it up does, and that may stop halfway: a move from another
 * host. Pelican knows no such state, so the server is one that is being set up to it, which nobody can start, and here it has
 * the plugin's own words: beside its name, in the list of servers, and where its console's commands went.
 *
 * The screens that say how far it has got stay open meanwhile, and so may those where what is on the server is read:
 * Files, whose files nobody changes then, and Backups. The addresses of the rest lead to the console, as they do while a
 * server is set up (Livewire\ServerHead).
 */
final class Held
{
    /** @var list<Closure(Server): ?self> */
    private static array $tell = [];

    /**
     * @param string $word its state, and the color of it: "Moving in", in blue
     * @param string $line under its name: "843 of 1,204 files from node3.example.net"
     * @param string|Htmlable $foot what its console says where commands went
     * @param string $says the same in a sentence, for a screen that can't be used until it is over
     * @param string[] $screens those that stay open beside the console and Settings, by the word in their address
     * @param ?array{0: string, 1: string} $lead what there is to do about it, for the head of every screen that doesn't say so itself: words, and where they lead
     * @param string[] $on the screens that do
     * @param bool $waits whether nothing goes on until somebody does something
     * @param ?string $picture its picture in the list of servers, by its name
     */
    public function __construct(
        public readonly string $word,
        public readonly string $color,
        public readonly string $line,
        public readonly string|Htmlable $foot,
        public readonly string $says,
        public readonly array $screens = [],
        public readonly ?array $lead = null,
        public readonly array $on = [],
        public readonly bool $waits = false,
        public readonly ?string $picture = null,
    ) {}

    /** @param Closure(Server): ?self $tell for whoever is logged in; asked of every server in a list that is being set up */
    public static function from(Closure $tell): void
    {
        self::$tell[] = $tell;
    }

    /** Nothing for one that is only being set up, or whose machine is under maintenance or hands it to another. */
    public static function of(mixed $server): ?self
    {
        if (!$server instanceof Server || $server->status !== ServerState::Installing || $server->node->isUnderMaintenance() || $server->transfer) {
            return null;
        }
        foreach (self::$tell as $tell) {
            if (($held = $tell($server)) !== null) {
                return $held;
            }
        }

        return null;
    }

    /** Whether a screen stays open meanwhile, by the word in its address. */
    public static function keeps(Server $server, string $screen): bool
    {
        return in_array($screen, self::of($server)?->screens ?? [], true);
    }
}
