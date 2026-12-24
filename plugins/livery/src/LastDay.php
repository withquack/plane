<?php

namespace QuackHost\Livery;

use Illuminate\Support\Carbon;

/**
 * The day a server ends on, once that is set, as whoever bills for it said (Bill): until then it does all it ever did. Its
 * files and backups are kept for some days after. Billing's emails say each day in UTC, as they name none of the reader's own,
 * so the screens do too.
 */
final class LastDay
{
    /**
     * @param  ?string  $why  "canceled" by its owner, over its "price", or as QuackHost is "closed"; nothing for a reader who isn't told
     * @param  ?string  $says  why QuackHost closes, or has, in a sentence
     * @param  bool  $over  whether that day has come for the servers here: QuackHost has closed
     */
    public function __construct(
        public readonly Carbon $on,
        public readonly Carbon $until,
        public readonly ?string $why = null,
        public readonly ?string $says = null,
        public readonly bool $over = false,
    ) {}

    /** "December 12". */
    public function day(): string
    {
        return self::said($this->on);
    }

    /** "December 19", the day what is left of it is deleted. */
    public function kept(): string
    {
        return self::said($this->until);
    }

    /** As QuackHost closes, which every server ends with. */
    public function closing(): bool
    {
        return $this->why === 'closed';
    }

    public static function said(Carbon $moment): string
    {
        return $moment->copy()->utc()->format('F j');
    }
}
