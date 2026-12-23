<?php

namespace QuackHost\Livery;

use App\Extensions\OAuth\OAuthService;
use App\Models\ApiKey;
use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use App\Services\Subusers\SubuserDeletionService;
use App\Services\Users\UserUpdateService;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The account a user logs in with, at an account provider that speaks OpenID Connect, as QuackPlane logs in through
 * QuackHost's log-in, and what the provider tells the panel of it. Pelican reads the provider's email once, at the first
 * log-in, and finds the user by the account's ID from then on, so what changed there never came here.
 *
 * The provider posts a signed account token to /livery/account/{provider}, signed and checked as its logout tokens are
 * (SingleLogout). The token names its event:
 *  - account-changed: the account has a new email or name, which the user takes. Each log-in through the provider brings
 *    both up to date as well, for a token that never arrived. When its owner took it back from somebody else, the token
 *    says so (taken_back, and why), and every other way in here goes (letGoOfKeys);
 *  - account-asked: what the account has here, before it is deleted, answered with the names of the servers it owns and
 *    of those it is staff on;
 *  - account-deleted: it is gone, so its user goes too, and its places as staff. One that owns a server stays, answered
 *    409: a server ends where it was ordered, never by this.
 *
 * An address is taken only when the provider says it is confirmed, and never from another user of the panel's: the two
 * would be one at the next first log-in, which Pelican links by email. Nor does that log-in take a user from the account
 * they have there already (keepTied). An admin's account is never deleted from outside.
 *
 * Where the panel takes no password (Pages\Login), a passkey is the provider's as well: the panel lets nobody make one of its
 * own, or in with one, as whoever had been in an account could come back by it, past the provider.
 */
final class ProviderAccount
{
    private const EVENTS = 'https://quack.host/events/';

    public static function boot(): void
    {
        Event::listen(Login::class, [self::class, 'atLogIn']);
        Event::listen('eloquent.updating: ' . User::class, [self::class, 'keepTied']);
        Event::listen(RouteMatched::class, fn (RouteMatched $event) => abort_if(!self::passkeys() && $event->route->named('passkey.*'), 404));
        // The provider's own call, not a browser's: no session, no cookies, and so no CSRF token to ask for.
        Route::post('livery/account/{provider}', [self::class, 'told'])->where('provider', '[\w-]+')->name('livery.account');
    }

    /** The provider everyone logs in through, when password login is off and it is the only one; otherwise none. */
    public static function onlyWayIn(): ?string
    {
        $enabled = app(OAuthService::class)->getEnabled();

        return config('auth.disable_password_login', false) && count($enabled) === 1 ? reset($enabled)->getId() : null;
    }

    /** Where the account is looked after, at the provider everyone logs in through, or null where that is the panel's own page. */
    public static function page(): ?string
    {
        return self::onlyWayIn() !== null ? config('livery.account_url') : null;
    }

    /** Whether the panel has passkeys of its own. */
    public static function passkeys(): bool
    {
        return !config('auth.disable_password_login', false);
    }

    /**
     * To log in with the account an address has, or to make it one, and back to the page asked for. The provider is told the
     * address (OpenID Connect's login_hint), and that there may be no account yet (prompt=create), unless one of the
     * panel's users is known to have it.
     */
    public static function logInAs(string $email): RedirectResponse
    {
        redirect()->setIntendedUrl(request()->url());
        $provider = self::onlyWayIn();
        if (!$provider) {
            return redirect(Filament::getPanel('app')->getLoginUrl());
        }
        $known = isset(User::query()->whereRaw('LOWER(email) = ?', [$email])->first()?->oauth[$provider]);

        return Socialite::driver($provider)->with(['login_hint' => $email] + ($known ? [] : ['prompt' => 'create']))->redirect();
    }

    /** As anyone logs in from the provider's callback: their email and name are read from the ID token Pelican has just checked. */
    public static function atLogIn(Login $event): void
    {
        $route = request()->route();
        if ($route?->getName() === 'auth.oauth.callback' && $event->user instanceof User) {
            self::take($event->user, SingleLogout::read((string) $route->parameter('driver')));
        }
    }

    /**
     * A first log-in, linked by email to a user who has another account at the provider, is turned away. A user can have
     * an address that is no longer their account's: a change the panel was never told of, or one to an address another
     * user has. Whoever has the address at the provider now is someone else, and Pelican would give them the user, with
     * every server they own, and leave the owner without.
     */
    public static function keepTied(User $user): void
    {
        $route = request()->route();
        if ($route?->getName() !== 'auth.oauth.callback' || request()->user()) {
            return;
        }
        $provider = (string) $route->parameter('driver');
        $theirs = $user->getOriginal('oauth')[$provider] ?? null;
        if (!$theirs || ($user->oauth[$provider] ?? null) === $theirs) {
            return;
        }
        Log::warning("livery: user {$user->id} stays with the account they have at $provider, as another there has their email now");
        Notification::make()->title('Not logged in')->body("Someone here already has {$user->email}, with another account. Write to howdy@quack.host, and we sort it out.")
            ->danger()->persistent()->send();

        throw new HttpResponseException(redirect()->route('auth.login'));
    }

    /**
     * The provider's word of an account. 200 once done, even when nobody here logs in with it, as asking again would
     * change nothing; 400 for a token that isn't the provider's or isn't for this panel; 403 for an admin's account, to
     * be asked about or deleted; 404 for a provider the panel doesn't have; 409 for one to be deleted that owns a server.
     */
    public static function told(Request $request, string $provider): Response
    {
        $config = config("services.$provider");
        if (!is_array($config) || empty($config['base_url']) || empty($config['client_id'])) {
            abort(404);
        }
        $headers = ['Cache-Control' => 'no-store'];
        try {
            [$event, $claims] = self::read((string) $request->input('account_token'), rtrim($config['base_url'], '/'), (string) $config['client_id']);
        } catch (Throwable $e) {
            Log::notice("livery: an account token from $provider was refused: " . $e->getMessage());

            return response()->json(['error' => 'invalid_request'], 400, $headers);
        }

        $user = User::whereJsonContains("oauth->$provider", $claims['sub'])->first();
        if ($event === 'account-changed') {
            if ($user) {
                self::take($user, $claims);
                if (isset($claims['taken_back'])) {
                    self::letGoOfKeys($user, $provider, is_string($claims['why'] ?? null) ? $claims['why'] : '');
                }
            }

            return response('', 200, $headers);
        }
        if ($user?->isAdmin()) {
            return response('', 403, $headers);
        }
        if ($event === 'account-asked') {
            return response()->json([
                'owns' => $user?->servers()->orderBy('name')->pluck('name')->all() ?? [],
                'staffOn' => $user?->subServers()->orderBy('servers.name')->pluck('servers.name')->all() ?? [],
            ], 200, $headers);
        }

        return response('', !$user || self::letGo($user) ? 200 : 409, $headers);
    }

    /**
     * Somebody else had the account, and may have made themselves a way in here that doesn't go by it: so its SFTP
     * password, every API key, SSH key and passkey, and every other provider's account go, whenever each was made, as they
     * may have been in long before it showed. The password becomes one nobody knows, as a new user's is, and with it Pelican
     * ends what is open: SFTP, consoles and browsers. The provider tells its owner, and the page of the API keys which those
     * were, when they went and $why (Keys). Whoever is staff stays, for the owner to look through.
     */
    private static function letGoOfKeys(User $user, string $provider, string $why): void
    {
        Keys::goes($user, $why);
        $keys = ApiKey::query()->where('user_id', $user->id)->get()->concat($user->sshKeys()->get())->concat($user->passkeys()->get());
        $keys->each->delete();
        app(UserUpdateService::class)->handle($user, ['password' => Str::random(30), 'oauth' => array_intersect_key($user->oauth, [$provider => true])]);
        DB::table('livery_sftp')->where('user_id', $user->id)->delete();
        Log::notice("livery: user {$user->id} took their account back, so its SFTP password and {$keys->count()} keys are gone");
    }

    /** The user gone, with their places as staff, each ended as removing them in Staff ends it. Not one that owns a server. */
    private static function letGo(User $user): bool
    {
        if ($user->servers()->exists()) {
            return false;
        }
        foreach ($user->subusers()->with('server')->get() as $place) {
            /** @var Subuser $place */
            if ($place->server instanceof Server) {
                app(SubuserDeletionService::class)->handle($place, $place->server);
            }
        }
        $user->delete();

        return true;
    }

    /** The address and the name the account has now, as far as the claims give them. */
    private static function take(User $user, array $claims): void
    {
        if (self::confirmed($claims)) {
            self::takeEmail($user, Str::lower($claims['email']));
        }
        if (is_string($claims['name'] ?? null)) {
            People::keep($user, $claims['name']);
        }
    }

    /** The address given to the user, when it is another than theirs, whatever its case, and nobody else's here. */
    private static function takeEmail(User $user, string $email): void
    {
        if (Str::lower($user->email) === $email) {
            return;
        }
        if (User::whereRaw('LOWER(email) = ?', [$email])->whereKeyNot($user->getKey())->exists()) {
            Log::warning("livery: user {$user->id} keeps their old email, as another user has the new one");

            return;
        }
        $user->forceFill(['email' => $email])->save();
    }

    /** Whether the provider gives an address, and says it is confirmed. */
    private static function confirmed(array $claims): bool
    {
        return is_string($claims['email'] ?? null) && filter_var($claims['email'], FILTER_VALIDATE_EMAIL) !== false
            && ($claims['email_verified'] ?? false) === true;
    }

    /**
     * An account token's event and claims, once it checks out: signed with the provider's key, typed as an account token
     * (so neither an ID token nor a logout token can stand in for one), from the provider, for this panel, not expired,
     * with an account, one event the panel knows, and, of a change, the confirmed address it has now.
     *
     * @return array{string, array<string, mixed>}
     */
    private static function read(string $jwt, string $issuer, string $clientId): array
    {
        [$header, $claims] = SingleLogout::signed($jwt, $issuer);

        $events = array_keys(is_array($claims['events'] ?? null) ? $claims['events'] : []);
        $event = count($events) === 1 ? Str::after((string) $events[0], self::EVENTS) : '';
        $leeway = 60;
        $checks = [
            'type' => ($header['typ'] ?? null) === 'account+jwt',
            'issuer' => ($claims['iss'] ?? null) === $issuer,
            'audience' => in_array($clientId, (array) ($claims['aud'] ?? []), true),
            'expiry' => is_numeric($claims['exp'] ?? null) && $claims['exp'] + $leeway > time(),
            'issued' => is_numeric($claims['iat'] ?? null) && $claims['iat'] - $leeway < time(),
            'event' => in_array($event, ['account-changed', 'account-asked', 'account-deleted'], true),
            'subject' => is_string($claims['sub'] ?? null) && $claims['sub'] !== '',
            'email' => $event !== 'account-changed' || self::confirmed($claims),
        ];
        if ($failed = array_keys(array_filter($checks, fn ($ok) => !$ok))) {
            throw new RuntimeException('it failed: ' . implode(', ', $failed));
        }

        return [$event, $claims];
    }
}
