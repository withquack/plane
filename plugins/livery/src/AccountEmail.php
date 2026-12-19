<?php

namespace QuackHost\Livery;

use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * A user's email, kept the same as the account's they log in with, at an account provider that speaks OpenID Connect,
 * as QuackPlane logs in through QuackHost's log-in. Pelican reads the provider's email once, at the first log-in, and
 * finds the user by the account's ID from then on, so an address changed there never came here, and the panel's emails
 * went on to the old one. The provider posts a signed account token to /livery/account/{provider} the moment an address
 * changes, signed and checked as its logout tokens are (SingleLogout); and each log-in through it brings the address up
 * to date as well, for a token that never arrived.
 *
 * An address is taken only when the provider says it is confirmed, and never from another user of the panel's: the two
 * would be one at the next first log-in, which Pelican links by email.
 */
final class AccountEmail
{
    private const EVENT = 'https://quack.host/events/account-changed';

    public static function boot(): void
    {
        Event::listen(Login::class, [self::class, 'atLogIn']);
        // The provider's own call, not a browser's: no session, no cookies, and so no CSRF token to ask for.
        Route::post('livery/account/{provider}', [self::class, 'changed'])->where('provider', '[\w-]+')->name('livery.account');
    }

    /** As anyone logs in from the provider's callback: the email is read from the ID token Pelican has just checked. */
    public static function atLogIn(Login $event): void
    {
        $route = request()->route();
        if ($route?->getName() !== 'auth.oauth.callback' || !$event->user instanceof User) {
            return;
        }
        $claims = SingleLogout::read((string) $route->parameter('driver'));
        if (self::confirmed($claims)) {
            self::take($event->user, $claims['email']);
        }
    }

    /**
     * The provider's word that an account's email has changed. 200 once done, even when nobody here logs in with the
     * account or another user has the address, as asking again would change neither; 400 for a token that isn't the
     * provider's or isn't for this panel; 404 for a provider the panel doesn't have.
     */
    public static function changed(Request $request, string $provider): Response
    {
        $config = config("services.$provider");
        if (!is_array($config) || empty($config['base_url']) || empty($config['client_id'])) {
            abort(404);
        }
        $headers = ['Cache-Control' => 'no-store'];
        try {
            $claims = self::claims((string) $request->input('account_token'), rtrim($config['base_url'], '/'), (string) $config['client_id']);
        } catch (Throwable $e) {
            Log::notice("livery: an account token from $provider was refused: " . $e->getMessage());

            return response()->json(['error' => 'invalid_request'], 400, $headers);
        }

        $user = User::whereJsonContains("oauth->$provider", $claims['sub'])->first();
        if ($user) {
            self::take($user, $claims['email']);
        }

        return response('', 200, $headers);
    }

    /** The address given to the user, when it is another than theirs, whatever its case, and nobody else's here. */
    private static function take(User $user, string $email): void
    {
        $email = Str::lower($email);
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
     * An account token's claims, once it checks out: signed with the provider's key, typed as an account token (so
     * neither an ID token nor a logout token can stand in for one), from the provider, for this panel, not expired,
     * with its event, an account, and the confirmed address it has now.
     */
    private static function claims(string $jwt, string $issuer, string $clientId): array
    {
        [$header, $claims] = SingleLogout::signed($jwt, $issuer);

        $leeway = 60;
        $checks = [
            'type' => ($header['typ'] ?? null) === 'account+jwt',
            'issuer' => ($claims['iss'] ?? null) === $issuer,
            'audience' => in_array($clientId, (array) ($claims['aud'] ?? []), true),
            'expiry' => is_numeric($claims['exp'] ?? null) && $claims['exp'] + $leeway > time(),
            'issued' => is_numeric($claims['iat'] ?? null) && $claims['iat'] - $leeway < time(),
            'event' => is_array($claims['events'][self::EVENT] ?? null),
            'subject' => is_string($claims['sub'] ?? null) && $claims['sub'] !== '',
            'email' => self::confirmed($claims),
        ];
        if ($failed = array_keys(array_filter($checks, fn ($ok) => !$ok))) {
            throw new RuntimeException('it failed: ' . implode(', ', $failed));
        }

        return $claims;
    }
}
