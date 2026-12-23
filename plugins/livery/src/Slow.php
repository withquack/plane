<?php

namespace QuackHost\Livery;

use Illuminate\Contracts\Support\Htmlable;

/** What is said of a server that can't keep up, for one reader (Ticker::of()). */
final class Slow
{
    /**
     * @param string $says that it can't, in the words of whoever plays there
     * @param string|Htmlable $why what takes the most of its ticks, and what comes of the press, or who may do it
     * @param ?string $act the press, where there is one and the reader may: what it does, and that it restarts the server
     * @param ?string $href where it leads, when it is done on another screen
     */
    public function __construct(
        public readonly string $says,
        public readonly string|Htmlable $why,
        public readonly ?string $act = null,
        public readonly ?string $href = null,
    ) {}
}
