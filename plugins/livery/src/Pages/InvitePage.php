<?php

namespace QuackHost\Livery\Pages;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Pages\Page;
use Filament\Panel;
use Illuminate\Http\Exceptions\HttpResponseException;
use Livewire\Attributes\Locked;
use QuackHost\Livery\Invite;
use QuackHost\Livery\People;
use QuackHost\Livery\ProviderAccount;
use QuackHost\Livery\Whose;

/**
 * An invite's own address, the one its email leads to, as the drawing has it (drawings/plane, invites/[token].astro in
 * design). Whoever isn't logged in is sent to do that first, with the address invited, and comes back here. Then the one
 * who was invited is on the staff at once, as logging in with that address was the yes, and their list of servers says so
 * (ServerList). Somebody logged in with another account is told whose the invite is.
 *
 * An invite that is over says so to anyone, before any login, so nobody signs up only to be told.
 */
class InvitePage extends Page
{
    /** The server someone has just been put on the staff of, for the list to say once. */
    public const JOINED = 'livery.joined';

    protected string $view = 'livery::invite';

    protected static ?string $slug = 'invites/{token}';

    protected static ?string $title = 'Invite';

    protected static bool $shouldRegisterNavigation = false;

    protected static string|array $withoutRouteMiddleware = [Authenticate::class];

    /** Whom it was sent to, and whom somebody else is logged in as. Empty for one that is over. */
    #[Locked]
    public string $for = '';

    #[Locked]
    public string $me = '';

    /** What somebody logged in with another account is called, where the invite may as well be theirs. */
    #[Locked]
    public string $instead = '';

    #[Locked]
    public string $from = '';

    #[Locked]
    public string $ask = '';

    #[Locked]
    public string $server = '';

    /** Where an invite is opened: its token is said nowhere else. */
    public static function address(string $token): string
    {
        return rtrim((string) config('app.url'), '/') . "/invites/$token";
    }

    /** It asks nothing of whoever isn't logged in, so it can't ask for a second factor. */
    public static function isMultiFactorAuthenticationRequired(Panel $panel): bool
    {
        return false;
    }

    public function mount(string $token): void
    {
        $invite = Invite::at($token) ?? abort(404);
        $user = Filament::auth()->user();
        if ($invite->good() || $invite->taken()) {
            if (!$user instanceof User) {
                throw new HttpResponseException(ProviderAccount::logInAs($invite->email));
            }
            if ($invite->isFor($user) && ($invite->taken() || $invite->take($user))) {
                session()->flash(self::JOINED, $invite->server_id);

                throw new HttpResponseException(redirect(Whose::both() ? Whose::yours() : '/'));
            }
        }

        ['from' => $this->from, 'ask' => $this->ask] = $invite->people();
        $this->server = $invite->server->name;
        if ($user instanceof User && !$invite->isFor($user) && $invite->good()) {
            $this->for = $invite->email;
            $this->me = $user->email;
            $this->instead = Invite::isOn($invite->server, $user->id) ? '' : People::name($user);
        }
    }
}
