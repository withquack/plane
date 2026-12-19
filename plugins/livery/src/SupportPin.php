<?php

namespace QuackHost\Livery;

use App\Facades\Activity;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * An account's support PIN: six digits the person gives QuackHost's support, on Discord or in a ticket, to show
 * the account is theirs. It is made when they press Show in the account menu (Livewire/ShowsSupportPin), and it ends a day
 * after it was made, as soon as support has checked it, or after three wrong tries, so guessing gets nowhere; the next
 * Show makes a new one.
 *
 * Support types what they are told into the person's admin page (the Support PIN tab, tab()), which says whether it is
 * the PIN in use, an old one, or neither. The PIN in use is never shown there, so a screen shared on Discord cannot give
 * it away; the ones before it are listed in full, with how each ended. The ten newest of each account are kept, the
 * digits encrypted with the panel's key.
 *
 * Someone who logs in through an account provider that keeps the PINs has the provider's, the same one in every account
 * menu they have: it is asked for there (ProviderPins), read into these as it answers, and nothing of it is kept here.
 *
 * @property int $id
 * @property int $user_id
 * @property string $pin
 * @property int $misses
 * @property Carbon $created_at
 * @property ?Carbon $ended_at
 * @property ?string $ended_by 'check', 'day' or 'misses'
 * @property ?int $checked_by
 * @property ?User $checker
 * @property ?string $checked_name who checked it, as the account provider was told
 */
final class SupportPin extends Model
{
    private const HOURS = 24;

    private const TRIES = 3;

    private const KEPT = 10;

    public $timestamps = false;

    protected $table = 'livery_support_pins';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['pin' => 'encrypted', 'misses' => 'integer', 'created_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    /** The PIN the account has in use, made now if it has none. Throws when the provider that keeps it doesn't answer. */
    public static function current(User $user): self
    {
        if (ProviderPins::keeps($user)) {
            $said = ProviderPins::ask($user, 'show');

            return new self(['pin' => $said['pin'], 'created_at' => Carbon::parse($said['made'])]);
        }

        return DB::transaction(fn () => self::inUse($user) ?? self::issue($user));
    }

    /**
     * What support is told when they check the digits a person gave them. A match with the PIN in use ends it, and so
     * does a third wrong try; a match with an old PIN changes nothing. Each check is in the person's activity.
     */
    public static function check(User $user, string $typed): string
    {
        $typed = preg_replace('/\D/', '', $typed) ?? '';
        if (strlen($typed) !== 6) {
            return 'A support PIN is six digits.';
        }
        if (ProviderPins::keeps($user)) {
            return self::checkThere($user, $typed);
        }

        return DB::transaction(function () use ($user, $typed) {
            $inUse = self::inUse($user);
            $match = self::query()->where('user_id', $user->id)->orderByDesc('id')->get()
                ->first(fn (self $pin) => hash_equals($pin->pin, $typed));

            if ($match && $inUse && $match->is($inUse)) {
                $inUse->end('check', checker: user());
                Activity::event('user:support-pin.match')->subject($user)->log();

                return self::MATCH;
            }

            if ($match) {
                Activity::event('user:support-pin.old')->subject($user)->log();

                return self::old($match->ended_at);
            }

            Activity::event('user:support-pin.miss')->subject($user)->log();
            if (!$inUse) {
                return self::NONE;
            }

            $inUse->misses++;
            if ($inUse->misses >= self::TRIES) {
                $inUse->end('misses');

                return self::miss(0);
            }
            $inUse->save();

            return self::miss(self::TRIES - $inUse->misses);
        });
    }

    /** The same, of a PIN the account provider keeps: it counts the tries and ends the PIN, and here is what it said. */
    private static function checkThere(User $user, string $typed): string
    {
        try {
            $said = ProviderPins::ask($user, 'check', ['pin' => $typed, 'by' => user()?->username]);
        } catch (Throwable $e) {
            Log::warning('livery: a support PIN was not checked: ' . $e->getMessage());

            return 'Not checked: no answer from ' . ProviderPins::host() . ' yet. Try again.';
        }
        Activity::event('user:support-pin.' . match ($said['result']) {
            'match' => 'match',
            'old' => 'old',
            default => 'miss',
        })->subject($user)->log();

        return match ($said['result']) {
            'match' => self::MATCH,
            'old' => self::old(Carbon::parse($said['ended'])),
            'none' => self::NONE,
            default => self::miss((int) $said['left']),
        };
    }

    private const MATCH = 'It is the PIN in use, so the account is theirs. That PIN has now ended; their account menu will show a new one.';

    private const NONE = 'It is not one of their PINs, and they have none in use: their account menu makes one when they press Show.';

    private static function old(?Carbon $ended): string
    {
        return 'It is an old PIN of theirs, which ended ' . self::when($ended) . '. Ask for the one their account menu shows now.';
    }

    private static function miss(int $left): string
    {
        return 'It is not one of their PINs. ' . ($left ? "$left more wrong " . str('try')->plural($left) . ' will end the PIN in use.' : 'That was the third wrong try, so the PIN in use has ended.');
    }

    /**
     * The account's PINs, newest first, for its admin page. A PIN whose day is over is ended first, so the list says so.
     *
     * Throws when the provider that keeps them doesn't answer.
     *
     * @return Collection<int, self>
     */
    public static function history(User $user): Collection
    {
        if (ProviderPins::keeps($user)) {
            return new Collection(array_map(fn (array $one) => (new self)->forceFill([
                'pin' => (string) $one['pin'],
                'misses' => $one['misses'],
                'created_at' => Carbon::parse($one['made']),
                'ended_at' => $one['ended'] ? Carbon::parse($one['ended']) : null,
                'ended_by' => $one['endedBy'],
                'checked_name' => $one['checkedBy'],
            ]), ProviderPins::ask($user, 'list')));
        }

        DB::transaction(fn () => self::inUse($user));

        return self::query()->with('checker')->where('user_id', $user->id)->orderByDesc('id')->get();
    }

    /** The Support PIN tab on a person's admin page: a field to check the PIN they gave, and their recent PINs. */
    public static function tab(): Tab
    {
        return Tab::make('support-pin')
            ->label('Support PIN')
            ->visible(fn (?User $record, string $operation) => $record && $operation === 'edit')
            ->schema([
                TextInput::make('lv_support_pin')
                    ->label('Check a PIN')
                    ->placeholder('The six digits they gave you')
                    ->dehydrated(false)
                    ->autocomplete('off')
                    // Check at the field's end, its full height (livery.css).
                    ->extraAttributes(['class' => 'lv-field-button'])
                    // Enter checks the PIN, where it would otherwise save the person's account.
                    ->extraInputAttributes([
                        'inputmode' => 'numeric',
                        'x-on:keydown.enter.prevent.stop' => "\$el.closest('.fi-input-wrp')?.querySelector('.fi-input-wrp-actions button')?.click()",
                    ])
                    ->suffixAction(Action::make('lvCheckSupportPin')
                        ->label('Check')
                        ->button()
                        ->action(function (?string $state, Set $set, User $record, Action $action) {
                            $set('lv_support_pin_said', self::check($record, (string) $state));
                            $set('lv_support_pin', null);

                            // The check is written into the person's activity, so the Activity tab's list on this page
                            // is filled again to hold it: left as it was drawn, it names an entry the newest 50 no
                            // longer reach, and the page fails to draw.
                            foreach ($action->getSchemaComponent()?->getRootContainer()->getFlatComponents(withHidden: true) ?? [] as $component) {
                                if ($component instanceof Repeater && $component->getName() === 'activity') {
                                    $component->clearCachedExistingRecords();
                                    $component->fillFromRelationship();
                                }
                            }
                        }))
                    ->helperText(fn (Get $get) => $get('lv_support_pin_said')),
                TextEntry::make('lv_support_pins')
                    ->label('Recent PINs')
                    ->state(function (User $record) {
                        try {
                            return new HtmlString(view('livery::support-pins', ['pins' => self::history($record)])->render());
                        } catch (Throwable $e) {
                            Log::warning('livery: support PINs not listed: ' . $e->getMessage());

                            return 'No answer from ' . ProviderPins::host() . ' yet. Load the page again.';
                        }
                    }),
            ]);
    }

    /** A time in a sentence, as the lists write it, with "today" and "yesterday" in small letters. */
    public static function when(?Carbon $at): string
    {
        return str_replace(['Today', 'Yesterday'], ['today', 'yesterday'], Schedules::upcoming($at));
    }

    /** The account's PIN in use, if it has one whose day is not over; one whose day is over is ended first. */
    private static function inUse(User $user): ?self
    {
        $pin = self::query()->where('user_id', $user->id)->whereNull('ended_at')->lockForUpdate()->first();
        $until = $pin?->created_at->copy()->addHours(self::HOURS);
        if ($pin && $until->isPast()) {
            $pin->end('day', at: $until);

            return null;
        }

        return $pin;
    }

    /** A new PIN for the account, from the system's secure random numbers; the oldest beyond ten go. */
    private static function issue(User $user): self
    {
        $pin = self::query()->create([
            'user_id' => $user->id,
            'pin' => str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT),
            'misses' => 0,
            'created_at' => now(),
        ]);

        $kept = self::query()->where('user_id', $user->id)->orderByDesc('id')->limit(self::KEPT)->pluck('id');
        self::query()->where('user_id', $user->id)->whereNotIn('id', $kept)->delete();

        return $pin;
    }

    /** The PIN ended, for one of three reasons: support checked it ('check'), its day was over, or three wrong tries. */
    private function end(string $by, ?Carbon $at = null, ?User $checker = null): void
    {
        $this->forceFill(['ended_at' => $at ?? now(), 'ended_by' => $by, 'checked_by' => $checker?->id])->save();
    }

    /** When the PIN in use ends by itself. */
    public function until(): Carbon
    {
        return $this->created_at->copy()->addHours(self::HOURS);
    }
}
