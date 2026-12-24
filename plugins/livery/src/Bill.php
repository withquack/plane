<?php

namespace QuackHost\Livery;

use App\Models\Server;
use App\Models\User;
use Closure;
use Illuminate\Support\Collection;

/**
 * What a server's bill sets for it, as the drawing has it (drawings/plane, data/days.ts in design): a renewal that is unpaid,
 * for which it is suspended a week on, and a last day, as its owner canceled it, hasn't agreed to a higher price, or QuackHost
 * closes. All of it is settled in the Client Portal, which every one of these leads to. QuackPlane says what becomes of the
 * server, and by when, as whoever opens QuackPlane every day and the Client Portal once a year would otherwise find it shut one
 * morning. What it is once that has come, suspended or ended, is Standing's.
 *
 * Its owner is told all of it. Its staff are told what becomes of the server and never why, as the bill is its owner's alone. So
 * its log, which all of them read and which is pasted where someone asks for help, never says why either.
 *
 * Whoever bills for it knows: a plugin tells it (Bill::from). Without one, nothing is said.
 */
final class Bill
{
    /** @var ?Closure(Server, ?User): ?self */
    private static ?Closure $tell = null;

    /** @var ?Closure(): ?LastDay */
    private static ?Closure $closes = null;

    /**
     * What there is to say to the reader, each in the words the screens have for it.
     *
     * @param  array<int, array{0: string, 1: string}>  $tags  beside its state, each with its color: ["Unpaid", "red"]
     * @param  ?array{0: string, 1: string}  $does  what its owner can do about it, for the line under its name, and where
     * @param  ?array{rank: int, tone: string, title: string, text: string, act: string, href: string}  $notice  over the list of servers, where the first by its rank alone is said
     * @param  string[]  $log  QuackPlane's lines in its log as its console opens: that it is back
     */
    public function __construct(
        public readonly array $tags = [],
        public readonly ?array $does = null,
        public readonly ?array $notice = null,
        public readonly ?LastDay $last = null,
        public readonly array $log = [],
    ) {}

    /**
     * @param Closure(Server, ?User): ?self $tell what is known of a server, for a reader, or for whoever isn't its owner
     * @param ?Closure(): ?LastDay $closes the day QuackHost closes on, once that is said
     */
    public static function from(Closure $tell, ?Closure $closes = null): void
    {
        [self::$tell, self::$closes] = [$tell, $closes];
    }

    public static function of(Server $server, ?User $reader): self
    {
        return (self::$tell ? (self::$tell)($server, $reader) : null) ?? new self();
    }

    /** The day QuackHost closes on, for whoever has no server that would say it. */
    public static function closes(): ?LastDay
    {
        return self::$closes ? (self::$closes)() : null;
    }

    /**
     * Over the list of servers, the one thing in their bills its reader has to do something about: the first by how pressing it
     * is, as each server says it for itself too.
     *
     * @param  Collection<int, self>  $bills  by their server's id
     * @return ?array{rank: int, tone: string, title: string, text: string, act: string, href: string}
     */
    public static function first(Collection $bills): ?array
    {
        return $bills->map(fn (self $bill) => $bill->notice)->filter()->sortBy('rank')->first();
    }
}
