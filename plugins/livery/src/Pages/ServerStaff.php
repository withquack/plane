<?php

namespace QuackHost\Livery\Pages;

use App\Enums\ResourceLimit;
use App\Enums\SubuserPermission;
use App\Filament\Server\Resources\Activities\ActivityResource;
use App\Filament\Server\Resources\Subusers\Pages\ListSubusers;
use App\Models\ActivityLog;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use App\Services\Subusers\SubuserDeletionService;
use App\Services\Subusers\SubuserUpdateService;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use QuackHost\Livery\Acts;
use QuackHost\Livery\Invite;
use QuackHost\Livery\People;
use QuackHost\Livery\Portal;
use QuackHost\Livery\Power;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Staff, as the drawing has it (drawings/plane, servers/[id]/staff.astro in design): who else looks after the server,
 * and what each may do. One row a person, one column a permission, five of them, where Pelican has 43 in tabs in a
 * window; a change holds as soon as it is made. Someone may have some of what a column covers, given before it was one,
 * or over the API: its box then says so, and pressing it gives the rest. What no column covers is left as it is.
 *
 * Someone invited is sent an email, and is on the staff once they take it up (Invite). They have a row among the others from
 * the moment it is sent, by the address it went to, with what they may do once they have joined ticked there, to change
 * before they have. As they join the row is theirs, where it is, so whoever waits for a friend sees it happen, and nothing on
 * the page moves for it (look). An invite that nobody took up in its days keeps its row too. Either can be sent again from
 * there, or by the form, and what is sent twice leads to the same place. The list tells nobody who has an account here.
 *
 * Under it, Activity: who did what to the server and when, newest first, here with the people it is about. What QuackPlane
 * does by itself, such as the nightly backup, is not in it. What the others do while the page is open is counted in its head,
 * with Show, and moves no row until that is pressed (components/came.blade.php). LiveryProvider puts this in Pelican's Users
 * page's place.
 */
class ServerStaff extends ListSubusers
{
    /** How many rows of Activity are shown, and brought by Show older. */
    private const ROWS = 10;

    protected string $view = 'livery::staff';

    public string $email = '';

    /** @var string[] the permissions ticked for someone new */
    public array $grant = ['power', 'players'];

    #[Locked]
    public int $shown = self::ROWS;

    /** The newest row there was as Activity was arranged: as the screen opened, by Show, or as its reader did something here. */
    #[Locked]
    public ?int $upTo = null;

    /** How many lines have come by themselves since: they wait in its head, as each would move every row under it. */
    #[Locked]
    public int $news = 0;

    /**
     * The rows as they stand, each by whose it is (row), and what it was last drawn as: "on", "invited" or "ended". A row has
     * its place for as long as the page is open, also as whoever was invited joins.
     *
     * @var array<string, string>
     */
    #[Locked]
    public array $rows = [];

    /** Whom to remove, asked in their row. */
    #[Locked]
    public ?string $removing = null;

    /** What was last done to the people, in their head until something else is pressed there. */
    #[Locked]
    public string $saved = '';

    /** @var array{}|array{row: string, said: string, refused: bool} whose invite was sent again from its row, and what came of that, there as long */
    #[Locked]
    public array $again = [];

    /** What is wrong with the address, until it is written in again. */
    public string $fault = '';

    /** @var array{0: string, 1: bool} the answer to Send invite: its words, and whether it is a refusal */
    #[Locked]
    public array $answer = ['', false];

    /** Whether the page is arranged anew, as its reader has done something here, so that whoever is new has a row too. */
    private bool $anew = false;

    /**
     * What a person may be let do, each with the permissions of Pelican's it stands for, and in a word or two, for a
     * line that lists what someone may. Reading the console and its figures comes with being staff at all.
     *
     * @return array<string, array{name: string, short: string, of: string[]}>
     */
    public static function permissions(): array
    {
        $all = fn (string $group) => array_values(array_filter(
            array_map(fn (SubuserPermission $permission) => $permission->value, SubuserPermission::cases()),
            fn (string $permission) => str_starts_with($permission, "$group."),
        ));

        return array_filter([
            'console' => ['name' => 'Send commands', 'short' => 'commands', 'of' => [SubuserPermission::ControlConsole->value]],
            'power' => ['name' => 'Start, restart and stop', 'short' => 'start and stop', 'of' => [SubuserPermission::ControlStart->value, SubuserPermission::ControlRestart->value, SubuserPermission::ControlStop->value]],
            'files' => ['name' => 'Manage files', 'short' => 'files', 'of' => $all('file')],
            'backups' => ['name' => 'Take and restore backups', 'short' => 'backups', 'of' => $all('backup')],
            // The Players screen's own, where the plugin that has it is installed.
            'players' => Subuser::doesPermissionExist('players.manage') ? ['name' => 'Manage players', 'short' => 'players', 'of' => ['players.manage']] : null,
        ]);
    }

    public function mount(): void
    {
        parent::mount();
        $this->arrange();
    }

    /** One thing that someone may do, or may once they have joined. */
    public function toggle(string $row, string $permission, bool $on): void
    {
        $mate = $this->mates()[$row] ?? null;
        $this->allow($mate instanceof Invite ? SubuserPermission::UserCreate : SubuserPermission::UserUpdate);
        $of = self::permissions()[$permission]['of'] ?? abort(422);
        $this->hush();
        if ($mate === null) {
            $this->isGone($row);

            return;
        }

        $may = [...array_diff($mate->permissions ?? [], $of), ...($on ? $of : [])];
        if ($mate instanceof Invite) {
            abort_unless($this->hasAll($of), 403);
            $mate->let($may);
        } else {
            $this->notSelf($mate);
            app(SubuserUpdateService::class)->handle($mate, $this->server(), [...$may, SubuserPermission::WebsocketConnect->value]);
        }
        $this->arrange();
        $this->saved = 'Saved at ' . $this->now();
    }

    /** Something else is pressed in the list: what the last press there came to is said no more, and nothing is asked. */
    public function hush(): void
    {
        $this->reset('removing', 'saved', 'again');
    }

    /** Whether to remove someone, asked in their row. */
    public function askRemove(string $row): void
    {
        $this->allow(SubuserPermission::UserDelete);
        $this->hush();
        if ($member = $this->onStaff($row)) {
            $this->notSelf($member);
            $this->removing = $row;
        }
    }

    public function remove(): void
    {
        $this->allow(SubuserPermission::UserDelete);
        $row = $this->removing;
        $this->hush();
        if ($row !== null && $member = $this->onStaff($row)) {
            app(SubuserDeletionService::class)->handle($member, $this->server());
            $this->goes($row, 'Removed ' . People::name($member->user));
        }
    }

    /** An invite that waits is canceled, and one that ran out taken off the list. As either can be sent again, neither is asked about first. */
    public function cancel(string $row): void
    {
        $this->allow(SubuserPermission::UserCreate);
        $this->hush();
        if ($invite = $this->invited($row)) {
            $good = $invite->good();
            $invite->cancel();
            // Whose it was the head doesn't say, as an address can be long: Activity does.
            $this->goes($row, $good ? 'Invite canceled' : 'Invite removed');
        }
    }

    /** An invite sent again from its row, with what is ticked there. That is said where it was pressed, and has the focus that had. */
    public function sendAgain(string $row): void
    {
        $this->allow(SubuserPermission::UserCreate);
        $this->hush();
        if ($invite = $this->invited($row)) {
            $sent = $this->send($invite->email);
            $refused = is_string($sent);
            $this->again = ['row' => $row, 'said' => $refused ? $sent : "Sent at {$this->now()}", 'refused' => $refused];
            $this->arrange();
            $refused || $this->dispatch('livery-goes-on', next: "[data-again='$row']", title: 'staff-title');
        }
    }

    /** From the form. One to an address that has an invite is that sent again, with what is ticked now, and nobody is sent off to cancel it first. */
    public function invite(): void
    {
        $this->allow(SubuserPermission::UserCreate);
        $this->answer = ['', false];
        $email = Str::lower(trim($this->email));
        $this->fault = match (true) {
            $email === '' => 'Write the email address to send the invite to.',
            !filter_var($email, FILTER_VALIDATE_EMAIL) => '“' . trim($this->email) . '” is not an email address: one looks like wren@example.com.',
            default => '',
        };
        if ($this->fault !== '') {
            return;
        }

        $this->hush();
        $sent = $this->send($email, $this->grant);
        if (is_string($sent)) {
            $this->answer = [$sent, true];

            return;
        }
        $this->answer = ['Invite sent ' . ($sent->wasRecentlyCreated ? '' : 'again ') . "to $email at {$this->now()}.", false];
        $this->email = '';
        $this->arrange();
    }

    /**
     * The invite sent to an address, or sent again, or why it wasn't. One at a time, so an address asked for twice at once, as
     * after no answer came, has one invite.
     *
     * @param  ?string[]  $grant  the boxes ticked for it, or none for one that is as its row has it
     */
    private function send(string $email, ?array $grant = null): Invite|string
    {
        $server = $this->server();

        return Cache::lock("livery.invite.$server->id", 30)->block(10, function () use ($server, $email, $grant) {
            if ($refused = $this->refused($email) ?? $this->tooMany()) {
                return $refused;
            }

            // What its reader can't give isn't among the boxes, so of an invite that is there it stays as it is.
            $invite = Invite::listed($server)->firstWhere('email', $email);
            $may = $invite->permissions ?? [];
            foreach ($grant === null ? [] : $this->mayGive() as $id => ['of' => $of]) {
                $may = [...array_diff($may, $of), ...(in_array($id, $grant, true) ? $of : [])];
            }
            if (!$invite) {
                return Invite::send($server, user(), $email, $may);
            }
            $invite->again(user(), $may);

            return $invite;
        });
    }

    /** Why nobody is sent an invite at an address, if so. */
    private function refused(string $email): ?string
    {
        $server = $this->server();
        $there = Invite::userOf($email);
        if ($there?->id === $server->owner_id) {
            return $there->is(user()) ? "$email is your own address." : "$email is the owner's own address.";
        }
        if ($there && Invite::isOn($server, $there->id)) {
            return People::name($there) . " is on the staff already, as $email.";
        }

        return null;
    }

    /** Each that is sent counts, the same one again too: how long to wait, where they are many. */
    private function tooMany(): ?string
    {
        try {
            ResourceLimit::SubuserCreate->hit($this->server());
        } catch (TooManyRequestsHttpException $exception) {
            $at = now(user()->timezone ?? 'UTC')->addSeconds((int) ($exception->getHeaders()['Retry-After'] ?? 60))->addMinute()->format('H:i');

            return "That is many invites in a short while. Try again at $at.";
        }

        return null;
    }

    /**
     * Which of a list has the focus once one has gone from it: the next, or the last of those left.
     *
     * @template TId of int|string
     *
     * @param  TId  $id
     * @param  array<int, TId>  $ids
     * @return ?TId
     */
    public static function after(int|string $id, array $ids): int|string|null
    {
        $at = (int) array_search($id, $ids, true);

        return $ids[$at + 1] ?? $ids[$at - 1] ?? null;
    }

    /** Whoever has this row, on the staff. Where nobody is any more, that is said, and the row goes. */
    private function onStaff(string $row): ?Subuser
    {
        $mate = $this->mates()[$row] ?? null;
        $mate instanceof Subuser || $this->isGone($row);

        return $mate instanceof Subuser ? $mate : null;
    }

    /** The invite that has this row. Where it is over, that is said: whoever took it up has the row, and one that somebody else canceled goes from it. */
    private function invited(string $row): ?Invite
    {
        $mate = $this->mates()[$row] ?? null;
        if ($mate instanceof Subuser) {
            // Of their row, the last button has the focus then (focus.js).
            $this->arrange();
            $this->saved = People::name($mate->user) . ' has joined already.';
        } elseif ($mate === null) {
            $this->isGone($row);
        }

        return $mate instanceof Invite ? $mate : null;
    }

    /** Off the list: its head says so, and the focus goes to the same button of whoever has the row's place now, or of the last. */
    private function goes(string $row, string $said): void
    {
        $this->say("$said at {$this->now()}", $row);
    }

    /** Off it already, by somebody else or on another screen of its reader's. */
    private function isGone(string $row): void
    {
        $this->say(match ($this->rows[$row] ?? '') {
            'invited' => 'That invite was canceled already.',
            'ended' => 'That invite was removed already.',
            default => 'They were removed already.',
        }, $row);
    }

    private function say(string $said, string $gone): void
    {
        $this->arrange();
        $this->saved = $said;
        $mayRemove = $this->may(SubuserPermission::UserDelete);
        $self = self::row(user()->email);
        $next = self::after($gone, array_keys(array_filter($this->rows, fn (string $is, string $row) => $row === $gone || $is !== 'on' || ($mayRemove && $row !== $self), ARRAY_FILTER_USE_BOTH)));
        $this->dispatch('livery-goes-on', next: "[data-mate='$next']", title: 'staff-title');
    }

    /**
     * Asked for every so often: how many have come to Activity since, none where a press asked for with this has just arranged
     * it, and whether somebody who was invited has joined, whose row is theirs then. All else stays as it is.
     */
    #[Renderless]
    public function look(): void
    {
        $this->news = $this->upTo === null || !$this->may(SubuserPermission::ActivityRead) ? 0 : Acts::since($this->acts(), $this->upTo);
        $this->hasJoined() && $this->forceRender();
    }

    /** Where somebody else has gone from the list meanwhile, it waits with this for a press, as that moves the rest. */
    private function hasJoined(): bool
    {
        $invited = array_filter($this->rows, fn (string $is) => $is !== 'on');
        $mates = $invited ? $this->mates() : [];

        return array_diff_key($this->rows, $mates) === [] && array_any(array_intersect_key($mates, $invited), fn (Subuser|Invite $mate) => $mate instanceof Subuser);
    }

    /** And those with it, from the top. */
    public function show(): void
    {
        $this->allow(SubuserPermission::ActivityRead);
        $this->arrange();
        $this->dispatch('livery-go-to', id: 'activity-title');
    }

    /** The page as it is by now. What its reader does here is first in Activity at once, and what the others did is with it, there and in the list. */
    private function arrange(): void
    {
        [$this->upTo, $this->news, $this->anew] = [null, 0, true];
    }

    /** Ten more of Activity. Once there are no more to ask for, the first of them has the focus the button had. */
    public function older(): void
    {
        $this->allow(SubuserPermission::ActivityRead);
        $next = array_slice(Acts::lines($this->arranged(), $this->shown + self::ROWS), $this->shown);
        $this->shown += self::ROWS;
        if ($next && count($next) <= self::ROWS) {
            $this->dispatch('livery-go-to', id: "act-{$next[0]['id']}");
        }
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $server = $this->server();

        $lines = $this->may(SubuserPermission::ActivityRead) ? Acts::lines($this->arranged(), $this->shown) : null;
        // How many files each of those shown is, by its row.
        $files = $lines === null ? null : array_column(array_slice($lines, 0, $this->shown), 'files', 'id');
        $acts = $files === null ? null : $this->acts()->whereKey(array_keys($files))->get();

        $mates = $this->inPlace();
        $this->rows = array_map(fn (Subuser|Invite $mate) => match (true) {
            $mate instanceof Subuser => 'on',
            $mate->good() => 'invited',
            default => 'ended',
        }, $mates);
        // What everyone on the page is called, in one query.
        $names = People::names([
            $server->user,
            ...array_map(fn (Subuser|Invite $mate) => $mate instanceof Subuser ? $mate->user : null, array_values($mates)),
            ...($acts?->pluck('actor')->filter(fn ($actor) => $actor instanceof User) ?? []),
        ]);
        [$mayChange, $mayRemove, $mayInvite] = array_map($this->may(...), [SubuserPermission::UserUpdate, SubuserPermission::UserDelete, SubuserPermission::UserCreate]);
        ['on' => $on, 'invited' => $invited] = array_count_values($this->rows) + ['on' => 0, 'invited' => 0];

        return [
            'server' => $server,
            'names' => $names,
            'permissions' => self::permissions(),
            'mayGive' => $this->mayGive(),
            'people' => ($on ? ($on + 1) . ' people' : '1 person') . ($invited ? ", $invited invited" : ''),
            'mates' => array_map(fn (string $row, Subuser|Invite $mate) => [
                'row' => $row,
                'is' => $this->rows[$row],
                'may' => $mate->permissions ?? [],
                ...($mate instanceof Invite ? [
                    'name' => $mate->email,
                    'under' => $this->rows[$row] === 'invited' ? 'Invited ' . Power::day($mate->sent_at) : rtrim('Invite ended ' . (($over = $mate->ranOut()) ? Power::day($over) : '')),
                    'self' => false,
                    'changes' => true,
                    'ends' => true,
                ] : [
                    'name' => $names[$mate->user->id],
                    'under' => $mate->user->email,
                    'self' => $self = $mate->user->is(user()),
                    'changes' => $mayChange && !$self,
                    'ends' => $mayRemove && !$self,
                ]),
            ], array_keys($mates), array_values($mates)),
            // Theirs to pay for, so theirs alone to hand over.
            'handOver' => $server->owner_id === user()?->id ? Portal::handOver($server) : null,
            'mayInvite' => $mayInvite,
            'acts' => $acts?->map(fn (ActivityLog $act) => [
                'id' => $act->id,
                'by' => $act->actor instanceof User ? $names[$act->actor->id] : 'Someone deleted since',
                // By a program with a key of theirs, it is their doing all the same.
                'did' => ($files[$act->id] > 1 ? "uploaded {$files[$act->id]} files" : lcfirst(strip_tags($act->getLabel()))) . ($act->api_key_id ? ', with an API key' : ''),
                'when' => ServerFiles::when($act->timestamp, minute: true),
            ]),
            'more' => count($lines ?? []) > $this->shown,
        ];
    }

    /** @return Builder<ActivityLog> what someone did to the server, newest first */
    private function acts(): Builder
    {
        return ActivityResource::getEloquentQuery()->whereNotNull('actor_id')->latest('timestamp')->latest('id');
    }

    /** @return Builder<ActivityLog> what of that was there as Activity was arranged */
    private function arranged(): Builder
    {
        $this->upTo ??= (int) $this->acts()->max('activity_logs.id');

        return $this->acts()->where('activity_logs.id', '<=', $this->upTo);
    }

    /**
     * Whether what someone may do has all of a permission, some of it or none: "on", "some" or "off".
     *
     * @param  string[]  $may
     * @param  string[]  $of
     */
    public static function has(array $may, array $of): string
    {
        $has = count(array_intersect($of, $may));

        return $has === 0 ? 'off' : ($has === count($of) ? 'on' : 'some');
    }

    /**
     * What someone may do, in a line: "Commands, start and stop, files in part", or by the names the columns have.
     *
     * @param  string[]  $may
     * @param  'short'|'name'  $as
     */
    public static function mays(array $may, string $as = 'short'): string
    {
        $words = [];
        foreach (self::permissions() as $one) {
            $has = self::has($may, $one['of']);
            if ($has !== 'off') {
                $words[] = $one[$as] . ($has === 'some' ? ' in part' : '');
            }
        }

        return $words ? ucfirst(implode(', ', $words)) : 'Reading the console only';
    }

    /** A person's color, of their own from the palette's 40 step, never orange, which means "press this". */
    public static function tint(string $name): string
    {
        $colors = ['#33b1ff', '#ff7eb6', '#42be65', '#be95ff', '#08bdba', '#78a9ff', '#ff8389'];

        return $colors[crc32(strtolower($name)) % count($colors)];
    }

    private function server(): Server
    {
        /** @var Server $server */
        $server = Filament::getTenant();

        return $server;
    }

    /** Which row is whose, made of their address, as nobody is on a staff twice: whoever joins has the one their invite had. */
    public static function row(string $email): string
    {
        return 'm' . substr(md5(Str::lower($email)), 0, 12);
    }

    /**
     * Everyone who has a row, by it: the staff but for its owner, in the order they came, and then, for whoever may invite
     * somebody, those who are invited to it.
     *
     * @return array<string, Subuser|Invite>
     */
    private function mates(): array
    {
        $staff = $this->server()->subusers()->with('user')->get()->filter(fn (Subuser $one) => $one->user !== null);
        /** @var Collection<int, Invite> $invites */
        $invites = $this->may(SubuserPermission::UserCreate) ? Invite::listed($this->server()) : new Collection;

        return $staff->keyBy(fn (Subuser $one) => self::row($one->user->email))->all() + $invites->keyBy(fn (Invite $one) => self::row($one->email))->all();
    }

    /**
     * The same as the page has them: each in the place they have, and whoever is new after them, once it is arranged anew.
     *
     * @return array<string, Subuser|Invite>
     */
    private function inPlace(): array
    {
        $mates = $this->mates();
        $there = array_replace(array_intersect_key($this->rows, $mates), array_intersect_key($mates, $this->rows));

        return $this->anew ? $there + $mates : $there;
    }

    /** What the reader may let somebody do: nobody gives what they don't have. @return array<string, array{name: string, short: string, of: string[]}> */
    private function mayGive(): array
    {
        return array_filter(self::permissions(), fn (array $one) => $this->hasAll($one['of']));
    }

    /** Whether the reader has all of these permissions. @param  string[]  $of */
    private function hasAll(array $of): bool
    {
        return array_all($of, fn (string $permission) => (bool) user()?->can($permission, $this->server()));
    }

    /** Nobody changes what they may do themselves. */
    private function notSelf(Subuser $member): void
    {
        abort_if($member->user_id === user()?->id, 403);
    }

    private function may(SubuserPermission $permission): bool
    {
        return (bool) user()?->can($permission, $this->server());
    }

    private function allow(SubuserPermission $permission): void
    {
        abort_unless($this->may($permission), 403);
    }

    private function now(): string
    {
        return now(user()->timezone ?? 'UTC')->format('H:i');
    }

    /** Filament knows a resource's pages by class: this one answers to the name of the page it stands in for. */
    protected static function resolveResourcePageName(): string
    {
        return ListSubusers::getResourcePageName();
    }
}
