<?php

namespace QuackHost\Livery;

use App\Enums\SubuserPermission;
use App\Events\Server\SubUserAdded;
use App\Facades\Activity;
use App\Listeners\Server\SubUserAddedListener;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use App\Services\Users\UserCreationService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use QuackHost\Livery\Pages\InvitePage;
use QuackHost\Livery\Pages\ServerStaff;

/**
 * An invite to a server's staff, as the drawing has it (drawings/plane, invites/[token].astro and data/emails.ts in design).
 * Pelican puts whoever is invited on the staff at once. Here nobody is on it before they say so: the email they are sent
 * leads to an address of the invite's own, and opening that, logged in with the address invited, is the yes (InvitePage).
 * Until then the invite has a row among the staff, where what it lets them do can be changed, and where it can be canceled, or
 * sent again to whom the email never came, or lay too long (ServerStaff). Every email of it has the same link.
 *
 * It is good for 7 days from when it was last sent, and only while whoever sent it may invite someone still: one taken off the
 * staff doesn't come back by an invite of theirs, nor does one whose server is somebody else's now. Once it is over it is kept
 * for a month, so its address can say that it is, and its row, where nobody canceled it.
 *
 * @property int $id
 * @property int $server_id
 * @property ?int $sender_id
 * @property string $email
 * @property string[] $permissions Pelican's, with none that whoever gave them hasn't
 * @property string $token the hash of what its link carries
 * @property Carbon $sent_at the last time
 * @property ?Carbon $ended_at when it was canceled, taken off the list or taken up
 * @property ?int $taken_by
 * @property Server $server
 * @property ?User $sender
 */
final class Invite extends Model
{
    public const DAYS = 7;

    /** How long one that is over is kept, in days. */
    private const KEPT = 30;

    public $timestamps = false;

    protected $table = 'livery_invites';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['permissions' => 'array', 'sent_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * Sent: the email goes out, and Activity has who invited whom. Of the permissions, its sender gives those they have.
     *
     * @param  string[]  $permissions
     */
    public static function send(Server $server, User $sender, string $email, array $permissions): self
    {
        // Where whoever is invited can't make an account on the way, Pelican makes it, and emails them a link to its password.
        if (!ProviderAccount::onlyWayIn() && self::userOf($email) === null) {
            app(UserCreationService::class)->handle(['email' => $email, 'root_admin' => false]);
        }

        $invite = DB::transaction(function () use ($server, $sender, $email, $permissions) {
            // Its link is made of its number, which it has once it is there.
            $invite = self::query()->create([
                'server_id' => $server->id,
                'sender_id' => $sender->id,
                'email' => $email,
                'permissions' => self::had($permissions, $sender, $server),
                'token' => Str::random(64),
                'sent_at' => now(),
            ])->setRelation('server', $server)->setRelation('sender', $sender);
            $invite->update(['token' => hash('sha256', $invite->carries())]);

            return $invite;
        });
        Activity::event('server:subuser.invite')->subject($server)->property(['email' => $email, 'permissions' => $invite->permissions])->log();
        $invite->mail();

        return $invite;
    }

    /**
     * Sent once more: good for its days from now, with what it lets them do from now on. It is from whoever sent it first still,
     * as that is whom they know. Where that one may invite nobody any more it is from who sends it now, and gives no more than
     * they have.
     *
     * @param  string[]  $permissions
     */
    public function again(User $by, array $permissions): void
    {
        if (!$this->allowed()) {
            $this->setRelation('sender', $by);
            $permissions = self::had($permissions, $by, $this->server);
        }
        $this->update([
            'sender_id' => $this->sender->id,
            'permissions' => array_values(array_unique($permissions)),
            'token' => hash('sha256', $this->carries()),
            'sent_at' => now(),
        ]);
        Activity::event('server:subuser.again')->subject($this->server)->property(['email' => $this->email, 'permissions' => $this->permissions])->log();
        $this->mail();
    }

    /** What it lets them do once they have joined, changed before they have. @param  string[]  $permissions */
    public function let(array $permissions): void
    {
        $permissions = array_values(array_unique($permissions));
        if (array_diff($permissions, $this->permissions) || array_diff($this->permissions, $permissions)) {
            $this->update(['permissions' => $permissions]);
            Activity::event('server:subuser.update')->subject($this->server)->property(['email' => $this->email, 'permissions' => $permissions])->log();
        }
    }

    /** Those of these permissions that someone has. @param  string[]  $permissions @return string[] */
    private static function had(array $permissions, User $who, Server $server): array
    {
        return array_values(array_unique(array_filter($permissions, fn (string $permission) => $who->can($permission, $server))));
    }

    /** The email, the same each time. */
    private function mail(): void
    {
        $from = People::name($this->sender);
        $name = Email::name($this->server->name);
        // An egg we know no game of, such as a container's, is named for what is in it, not for something people play.
        $game = config("livery.games.{$this->server->egg->uuid}.name");
        Email::to($this->email, "$from invited you to the staff of $name", [
            "$from invited you to the staff of $name, " . ($game ? "a $game server" : 'a server') . " at QuackHost. $from lets you " . self::lets($this->permissions) . '.',
            'Accept the invite: ' . InvitePage::address($this->carries()),
            "Log in with your QuackHost account for $this->email, or make one on the way, for free. The invite is good for " . self::DAYS . ' days.',
            "If you don't know $from, ignore this email: nothing happens unless you accept.",
        ]);
    }

    /** What its link carries, the same in every email of it. It is made with the panel's key, so what is kept of it is a hash alone. */
    private function carries(): string
    {
        return substr(hash_hmac('sha256', "livery.invite.$this->id.$this->email", (string) config('app.key')), 0, 32);
    }

    /**
     * Those of a server's that have a row among its staff, in the order they were first sent: whoever hasn't answered yet, and
     * those that nobody took up in time, for as long as those are kept.
     *
     * @return Collection<int, self>
     */
    public static function listed(Server $server): Collection
    {
        return self::query()->where('server_id', $server->id)->whereNull('ended_at')->where('sent_at', '>=', now()->subDays(self::DAYS + self::KEPT))
            ->with('sender')->orderBy('id')->get()->each(fn (self $invite) => $invite->setRelation('server', $server));
    }

    /** Those of them that can be taken up. @return Collection<int, self> */
    public static function waiting(Server $server): Collection
    {
        return self::listed($server)->filter->good()->values();
    }

    /** Those that wait for someone whose server it is now: over, and their links lead to the server. */
    public static function needless(Server $server, User $owner): void
    {
        self::query()->where('server_id', $server->id)->where('email', Str::lower($owner->email))->whereNull('ended_at')
            ->update(['ended_at' => now(), 'taken_by' => $owner->id]);
    }

    /** The one a token opens, for as long as it is kept. */
    public static function at(string $token): ?self
    {
        return self::query()->where('token', hash('sha256', $token))->with(['server', 'sender'])->first();
    }

    /** The invite that is over a month past its end goes, and with it the address it was sent to. */
    public static function forget(): void
    {
        self::query()->where('ended_at', '<', now()->subDays(self::KEPT))->orWhere('sent_at', '<', now()->subDays(self::DAYS + self::KEPT))->delete();
    }

    /** What these permissions let someone do, in a sentence, where reading comes with being on the staff at all: "read its console and figures and manage players". */
    public static function lets(array $permissions): string
    {
        $words = ['read its console and figures'];
        foreach (ServerStaff::permissions() as $one) {
            $has = ServerStaff::has($permissions, $one['of']);
            if ($has !== 'off') {
                $words[] = lcfirst($one['name']) . ($has === 'some' ? ' in part' : '');
            }
        }
        $last = array_pop($words);

        return $words ? implode(', ', $words) . " and $last" : $last;
    }

    /** Whether it can be taken up. A server that has ended has no staff any more. */
    public function good(): bool
    {
        return $this->ended_at === null && $this->ranOut() === null && $this->allowed() && !Standing::of($this->server)?->ended;
    }

    /** When its days were over, if they are. */
    public function ranOut(): ?Carbon
    {
        $until = $this->sent_at->copy()->addDays(self::DAYS);

        return $until->isFuture() ? null : $until;
    }

    /** Whether it was taken up by someone who is on the staff still, or whose server it is by now. */
    public function taken(): bool
    {
        return $this->taken_by !== null && self::isOn($this->server, $this->taken_by);
    }

    /** Whether it was sent to this person: to the address of their account, or the account that took it up. */
    public function isFor(User $user): bool
    {
        return $this->taken_by === null ? Str::lower($user->email) === $this->email : $this->taken_by === $user->id;
    }

    /** Who sent it, and whom to ask for another: its server's owner, where whoever sent it can send none now. @return array{from: string, ask: string} */
    public function people(): array
    {
        $from = $this->sender ?? $this->server->user;
        $ask = $this->allowed() ? $from : $this->server->user;
        $names = People::names([$from, $ask]);

        return ['from' => $names[$from->id], 'ask' => $names[$ask->id]];
    }

    /** Off the list. Whoever opens its link from then on is told that it has ended, as they are already of one that ran out, so of that Activity says nothing. */
    public function cancel(): void
    {
        $good = $this->good();
        $this->update(['ended_at' => now()]);
        if ($good) {
            Activity::event('server:subuser.cancel')->subject($this->server)->property('email', $this->email)->log();
        }
    }

    /**
     * Taken up: they are on the staff from now on. Someone who is on it already, or whose server it is by now, stays as they
     * are. False when it was over a moment before, as when it was canceled just then.
     */
    public function take(User $user): bool
    {
        return DB::transaction(function () use ($user) {
            $invite = self::query()->whereKey($this->id)->lockForUpdate()->first();
            if (!$invite?->good()) {
                return false;
            }
            $invite->update(['ended_at' => now(), 'taken_by' => $user->id]);
            if (self::isOn($invite->server, $user->id)) {
                return true;
            }

            $member = Subuser::query()->create(['user_id' => $user->id, 'server_id' => $invite->server_id, 'permissions' => [SubuserPermission::WebsocketConnect->value, ...$invite->permissions]]);
            Activity::event('server:subuser.join')->actor($user)->subject($invite->server, $user)->property('permissions', $member->permissions)->log();
            // For whatever else listens to it, such as a webhook. Pelican tells the person by email that they were added, as someone else does the adding there.
            app()->instance(SubUserAddedListener::class, new class
            {
                public function handle(): void {}
            });
            event(new SubUserAdded($member));
            app()->forgetInstance(SubUserAddedListener::class);

            return true;
        });
    }

    /** Whoever has an address here, whatever its case. */
    public static function userOf(string $email): ?User
    {
        return User::query()->whereRaw('LOWER(email) = ?', [Str::lower($email)])->first();
    }

    /** Whether whoever sent it may invite someone now. */
    private function allowed(): bool
    {
        return (bool) $this->sender?->can(SubuserPermission::UserCreate, $this->server);
    }

    /** Whether someone is on a server's staff, or has it. */
    public static function isOn(Server $server, int $user): bool
    {
        return $server->owner_id === $user || Subuser::query()->where('server_id', $server->id)->where('user_id', $user)->exists();
    }
}
