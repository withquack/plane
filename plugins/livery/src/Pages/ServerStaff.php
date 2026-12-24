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
use Illuminate\Database\Eloquent\Model;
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
 * Someone invited is sent an email, and is on the staff once they take it up (Invite). Until then their invite waits here,
 * where it can be canceled. Under it, Activity: who did what to the server and when, newest first, here with the people it
 * is about. What QuackPlane does by itself, such as the nightly backup, is not in it. What the others do while the page is
 * open is counted in its head, with Show, and moves no row until that is pressed (components/came.blade.php). LiveryProvider
 * puts this in Pelican's Users page's place.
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

    #[Locked]
    public ?int $removing = null;

    /** What was last done to the people, in their head until something else is pressed there. */
    #[Locked]
    public string $saved = '';

    /** What is wrong with the address, until it is written in again. */
    public string $fault = '';

    /** @var array{0: string, 1: bool} the answer to Send invite: its words, and whether it is a refusal */
    #[Locked]
    public array $answer = ['', false];

    /** @var array{0: string, 1: bool} what came of Cancel invite, over those that wait: the same */
    #[Locked]
    public array $canceled = ['', false];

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

    public function toggle(int $id, string $permission, bool $on): void
    {
        $this->allow(SubuserPermission::UserUpdate);
        $of = self::permissions()[$permission]['of'] ?? abort(422);
        $member = $this->member($id);

        $kept = array_diff($member->permissions ?? [], $of);
        app(SubuserUpdateService::class)->handle($member, $this->server(), [...$kept, ...($on ? $of : []), SubuserPermission::WebsocketConnect->value]);
        $this->arrange();
        $this->saved = 'Saved at ' . $this->now();
    }

    /** Whether to remove someone, asked in their row; with nobody, it isn't asked any more, as once another's boxes are opened. */
    public function askRemove(?int $id): void
    {
        $this->saved = '';
        $this->removing = null;
        if ($id !== null) {
            $this->allow(SubuserPermission::UserDelete);
            $this->removing = $this->member($id)->id;
        }
    }

    public function remove(): void
    {
        $this->allow(SubuserPermission::UserDelete);
        if ($this->removing === null) {
            return;
        }

        $member = $this->member($this->removing);
        $next = self::after($member->id, $this->members()->where('user_id', '!=', user()?->id));
        app(SubuserDeletionService::class)->handle($member, $this->server());
        $this->arrange();
        $this->removing = null;
        $this->saved = 'Removed ' . People::name($member->user) . " at {$this->now()}";
        $this->dispatch('livery-goes-on', next: "[data-member='$next']", title: 'staff-title');
    }

    public function invite(): void
    {
        $this->allow(SubuserPermission::UserCreate);
        $server = $this->server();
        $this->answer = $this->canceled = ['', false];
        $email = Str::lower(trim($this->email));
        $this->fault = match (true) {
            $email === '' => 'Write the email address to send the invite to.',
            !filter_var($email, FILTER_VALIDATE_EMAIL) => '“' . trim($this->email) . '” is not an email address: one looks like wren@example.com.',
            default => '',
        };
        if ($this->fault !== '') {
            return;
        }

        // One at a time, so an address asked for twice at once, as after no answer came, has one invite.
        $refused = Cache::lock("livery.invite.$server->id", 30)->block(10, fn () => $this->send($email));
        $this->answer = [$refused ?? "Invite sent to $email at {$this->now()}.", $refused !== null];
        if ($refused === null) {
            $this->email = '';
            $this->arrange();
        }
    }

    /** The invite sent, or why it wasn't. */
    private function send(string $email): ?string
    {
        $server = $this->server();
        $there = Invite::userOf($email);
        if ($there?->id === $server->owner_id) {
            return "$email is the owner's own address.";
        }
        if ($there && Invite::isOn($server, $there->id)) {
            return People::name($there) . " is on the staff already, as $email.";
        }
        if ($waiting = Invite::waiting($server)->firstWhere('email', $email)) {
            return "$email has an invite already, sent " . Power::when($waiting->sent_at, 'today at ') . ', and good for ' . Invite::DAYS . ' days.';
        }

        try {
            ResourceLimit::SubuserCreate->hit($server);
        } catch (TooManyRequestsHttpException $exception) {
            $at = now(user()->timezone ?? 'UTC')->addSeconds((int) ($exception->getHeaders()['Retry-After'] ?? 60))->addMinute()->format('H:i');

            return "That is many invites in a short while. Try again at $at.";
        }

        Invite::send($server, user(), $email, array_merge(...array_column(array_intersect_key(self::permissions(), array_flip($this->grant)), 'of')));

        return null;
    }

    public function cancel(int $id): void
    {
        $this->allow(SubuserPermission::UserCreate);
        $this->answer = $this->canceled = ['', false];
        $server = $this->server();
        $waiting = Invite::waiting($server);
        if ($invite = $waiting->find($id)) {
            $next = self::after($id, $waiting);
            $invite->cancel();
            $this->arrange();
            $this->canceled = ["Canceled the invite to $invite->email at {$this->now()}.", false];
            $this->dispatch('livery-goes-on', next: "[data-invite='$next']", title: 'invites-title');
        } elseif ($invite = Invite::query()->where('server_id', $server->id)->find($id)) {
            // It was over before it could be, here or on another's screen: one who took it up has to be removed instead.
            $on = $invite->taken_by !== null && Invite::isOn($server, $invite->taken_by);
            $this->canceled = $on ? ["$invite->email has accepted it already, and is on the staff.", true] : ["The invite to $invite->email was over already.", false];
        }
    }

    /**
     * Which of a list has the focus once one has gone from it: the next, or the last of those left.
     *
     * @param  Collection<int, covariant Model>  $list
     */
    public static function after(int $id, Collection $list): ?int
    {
        $ids = $list->modelKeys();
        $at = (int) array_search($id, $ids, true);

        return $ids[$at + 1] ?? $ids[$at - 1] ?? null;
    }

    /** How many have come to Activity since: none, where a press asked for with this has just arranged it. All else stays as it is. */
    #[Renderless]
    public function look(): void
    {
        $this->allow(SubuserPermission::ActivityRead);
        $this->news = $this->upTo === null ? 0 : Acts::since($this->acts(), $this->upTo);
    }

    /** And those with it, from the top. */
    public function show(): void
    {
        $this->allow(SubuserPermission::ActivityRead);
        $this->arrange();
        $this->dispatch('livery-go-to', id: 'activity-title');
    }

    /** Activity as it is by now. What its reader does here is first there at once, and what the others did is with it. */
    private function arrange(): void
    {
        [$this->upTo, $this->news] = [null, 0];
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
        $can = fn (SubuserPermission $permission) => (bool) user()?->can($permission, $server);

        $lines = $can(SubuserPermission::ActivityRead) ? Acts::lines($this->arranged(), $this->shown) : null;
        // How many files each of those shown is, by its row.
        $files = $lines === null ? null : array_column(array_slice($lines, 0, $this->shown), 'files', 'id');
        $acts = $files === null ? null : $this->acts()->whereKey(array_keys($files))->get();

        $members = $this->members();
        // What everyone on the page is called, in one query.
        $names = People::names([$server->user, ...$members->pluck('user'), ...($acts?->pluck('actor')->filter(fn ($actor) => $actor instanceof User) ?? [])]);

        return [
            'server' => $server,
            'names' => $names,
            'permissions' => self::permissions(),
            // Nobody gives what they don't have: those a member of staff lacks are not theirs to tick.
            'mayGive' => array_filter(self::permissions(), fn (array $one) => collect($one['of'])->every(fn (string $permission) => user()?->can($permission, $server))),
            'members' => $members,
            // Theirs to pay for, so theirs alone to hand over.
            'handOver' => $server->owner_id === user()?->id ? Portal::handOver($server) : null,
            'mayChange' => $can(SubuserPermission::UserUpdate),
            'mayRemove' => $can(SubuserPermission::UserDelete),
            'mayInvite' => $can(SubuserPermission::UserCreate),
            'invites' => $can(SubuserPermission::UserCreate) ? Invite::waiting($server) : collect(),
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

    /** @return Collection<int, Subuser> everyone on the staff but the owner, in the order they came */
    private function members(): Collection
    {
        return $this->server()->subusers()->with('user')->get()->filter(fn (Subuser $one) => $one->user !== null)->values();
    }

    private function member(int $id): Subuser
    {
        $member = $this->server()->subusers()->with('user')->findOrFail($id);
        // Nobody changes what they may do themselves.
        abort_if($member->user_id === user()?->id, 403);

        return $member;
    }

    private function allow(SubuserPermission $permission): void
    {
        abort_unless(user()?->can($permission, $this->server()), 403);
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
