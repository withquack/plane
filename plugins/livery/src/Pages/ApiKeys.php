<?php

namespace QuackHost\Livery\Pages;

use App\Exceptions\DisplayException;
use App\Facades\Activity;
use App\Models\ApiKey;
use Closure;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use QuackHost\Livery\Bill;
use QuackHost\Livery\Email;
use QuackHost\Livery\Keys;
use QuackHost\Livery\Power;
use QuackHost\Livery\Whose;

/**
 * API keys, as the drawing has it (drawings/plane, api-keys.astro in design): what lets a program of the reader's own do here
 * what they do themselves (Keys). It is reached from the account menu, as a key is a person's, for all of their servers.
 *
 * Each says what it is for, since when it is there, when it was last used and where it works from, which is all there is to
 * tell one that can go from one that something runs on. It can't be changed: what is to be otherwise is made anew and the old
 * one deleted, so nothing goes on with a key that has become another. An address alone is added to one, where it was turned
 * away, or left out there. Neither is orange, as which of the two is right only its maker knows.
 *
 * The key itself is shown once, in the form's place, as it is made. It goes to the page by itself and is in nothing that the
 * page keeps or sends back, so it is gone with the page as well.
 */
class ApiKeys extends Page
{
    /** As long as a name can be, in letters. */
    public const NAME = 100;

    /** How long one that no answer came for is given again, in seconds. */
    private const AGAIN = 600;

    protected string $view = 'livery::api-keys';

    protected static ?string $slug = 'api-keys';

    protected static ?string $title = 'API keys';

    protected static bool $shouldRegisterNavigation = false;

    public string $name = '';

    /** Where it is to work from, as typed. */
    public string $from = '';

    /** What is wrong with either, until it is written in again. */
    public string $nameFault = '';

    public string $fromFault = '';

    /** Why none could be made. */
    #[Locked]
    public string $refused = '';

    /** The one whose deletion is asked about, in its row. */
    #[Locked]
    public ?int $asking = null;

    /** @var array{0: string, 1: ?int, 2?: true} what was done last, until something else is pressed, and in whose row: in the list's head, where that one is gone; and whether it was refused */
    #[Locked]
    public array $said = ['', null];

    /** What the next one is made by: the same as the last time where no answer came. */
    #[Locked]
    public string $draft = '';

    /** Where it is, for whoever isn't in a page of ours. */
    public static function address(): string
    {
        return rtrim((string) config('app.url'), '/') . '/api-keys';
    }

    public function mount(): void
    {
        $this->draft = Str::random(16);
    }

    public function makeKey(): void
    {
        $this->quiet();
        // One left open since before says why as it is drawn anew.
        if (Bill::closes()?->over) {
            return;
        }
        $name = trim(mb_substr(Email::name($this->name), 0, self::NAME));
        $this->nameFault = $name === '' ? 'Write what the key is for, such as Discord bot.' : '';
        ['from' => $from, 'fault' => $this->fromFault] = Keys::addresses($this->from, (string) request()->ip());
        if ($this->nameFault !== '' || $this->fromFault !== '') {
            return;
        }

        try {
            $key = Cache::lock('livery.keys.' . user()->id, 30)->block(10, fn () => $this->made($name, $from));
        } catch (DisplayException $exception) {
            $this->refused = $exception->getMessage();

            return;
        }
        $this->name = $this->from = '';
        $this->draft = Str::random(16);
        $this->dispatch('livery-key-made', id: $key->id, name: $name, key: $key->identifier . $key->token);
        $this->dispatch('livery-go-to', id: 'key-copy', scroll: true);
    }

    /**
     * The one asked for. Asked for again, as no answer came, it is the one made then, as it is to be now: nobody has seen it.
     *
     * @param  string[]  $from
     */
    private function made(string $name, array $from): ApiKey
    {
        $user = user();
        if ($key = $user->apiKeys()->find(Cache::get("livery.keys.made.$this->draft"))) {
            $key->update(['memo' => $name, 'allowed_ips' => $from]);

            return $key;
        }

        /** @var ApiKey $key */
        $key = $user->createToken($name, $from)->accessToken;
        Cache::put("livery.keys.made.$this->draft", $key->id, self::AGAIN);
        Activity::event('user:api-key.create')->actor($user)->subject($user, $key)->property('identifier', $key->identifier)->log();

        return $key;
    }

    /** Whether to delete one, asked in its row; with none, it isn't asked any more. */
    public function ask(?int $id): void
    {
        $this->quiet();
        if ($id !== null) {
            $this->asking = $this->keys()->find($id)?->id;
            $this->asking ?? $this->isGone($id);
        }
    }

    public function remove(): void
    {
        [$id, $keys] = [$this->asking, $this->keys()];
        $this->quiet();
        if ($id === null || !$key = $keys->find($id)) {
            $id === null || $this->isGone($id);

            return;
        }

        $next = ServerStaff::after($id, $keys->modelKeys());
        $key->delete();
        Activity::event('user:api-key.delete')->actor(user())->subject(user(), $key)->property('identifier', $key->identifier)->log();
        $this->isGone($id, 'Deleted “' . Keys::name($key) . "” at {$this->now()}", "[data-key='$next']");
    }

    /** One that was turned away works from there too from now on: from where its row said, though it was somewhere else since. */
    public function letIn(int $id, string $place): void
    {
        $this->settle($id, $place, fn (ApiKey $key) => Keys::letIn($key, $place)
            ? ["Let in at {$this->now()}: it works from $place too.", $id]
            : ['It has ' . Keys::ADDRESSES . ' addresses, which is the most. Make another with a range of them, such as 198.51.100.0/24, and delete this one.', $id, true]);
    }

    /** Or it is turned away there from now on as well, and nothing is asked about it any more. */
    public function leaveOut(int $id, string $place): void
    {
        $this->settle($id, $place, function (ApiKey $key) use ($id, $place) {
            Keys::leaveOut($key, $place);

            return ["$place stays out.", $id];
        });
    }

    /** @param  Closure(ApiKey): array{0: string, 1: int, 2?: true}  $answer  what is done, and said of it in its row */
    private function settle(int $id, string $place, Closure $answer): void
    {
        abort_unless(Keys::isAddress($place), 422);
        $this->quiet();
        if (!$key = $this->keys()->find($id)) {
            $this->isGone($id);

            return;
        }
        $this->said = $answer($key);
        $this->dispatch('livery-go-to', id: 'key-said');
    }

    /** What was said before goes with the next press. */
    private function quiet(): void
    {
        $this->reset('asking', 'said', 'refused');
    }

    /** It is no longer there, or wasn't, as after a press that no answer came to: said over the list, with the focus on what has its place. */
    private function isGone(int $id, string $said = 'That key was deleted already.', string $next = ''): void
    {
        $this->said = [$said, null];
        $this->dispatch('livery-key-gone', id: $id);
        $this->dispatch('livery-goes-on', next: $next, title: 'keys-title');
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $keys = $this->keys();
        $turned = Keys::turned($keys);
        $here = Keys::place((string) request()->ip());

        return [
            'keys' => $keys->map(function (ApiKey $key) use ($turned, $here) {
                $away = $turned[$key->id] ?? null;
                $place = $away ? Keys::place($away['address']) : '';

                return [
                    'id' => $key->id,
                    'name' => Keys::name($key),
                    'start' => $key->identifier,
                    'made' => 'Made ' . Power::when($key->created_at, 'today at ') . ',',
                    'used' => $key->last_used_at ? 'last used ' . Power::when($key->last_used_at, 'today at ') : 'not used yet',
                    'works' => 'Works from ' . (Arr::join($key->allowed_ips, ', ', ' and ') ?: 'anywhere'),
                    'place' => $place,
                    'turned' => $away ? "Used from {$away['address']} " . Power::when($away['at'], 'today at ') . ', and turned away.' : '',
                    'means' => $place === $here
                        ? 'You are there now too, so it is most likely yours, and has a new address: let it in from there.'
                        : "If that is where yours runs now, let it in from there. If it isn't, somebody else has the key: delete it.",
                ];
            }),
            'most' => (int) config('panel.api.key_limit'),
            'gone' => $keys->isEmpty() ? Keys::gone(user()) : '',
            'everyones' => Whose::reach()['all'],
            // The day QuackHost closed on, once it has: there is nothing left for a key to do then.
            'closed' => ($closes = Bill::closes())?->over ? $closes->day() : null,
        ];
    }

    /** @return Collection<int, ApiKey> the newest first */
    private function keys(): Collection
    {
        return user()->apiKeys()->orderByDesc('id')->get();
    }

    private function now(): string
    {
        return now(user()->timezone ?? 'UTC')->format('H:i');
    }
}
