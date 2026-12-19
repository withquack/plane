<?php

namespace QuackHost\Livery;

use App\Models\User;
use App\Models\UserSession;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Logging out everywhere at once, with an account provider that speaks OpenID Connect, as QuackPlane logs in through
 * QuackHost's log-in with Pelican's generic OpenID Connect plugin. Logging out here already leads to the provider's own
 * log out (config/livery.php); this is the other way round. A log-in through the provider notes its session there (the
 * ID token's sid) beside the panel's session, and keeps it in a cookie, so a log-in from the remember cookie, once the
 * panel's session has run out, is noted beside it too. When the provider's session ends, however it ends, the provider
 * posts a signed logout token to /livery/logout/{provider} (OpenID Connect Back-Channel Logout), and every panel session
 * noted beside that one ends, with the remember cookies that would log the browser straight back in, and its place among
 * the devices the account lists, as Pelican's own log out ends them.
 */
final class SingleLogout
{
    /** Which provider, and which of its sessions, this browser logged in with. Kept as long as the remember cookie. */
    private const COOKIE = 'livery_login';

    private const COOKIE_MINUTES = 576000;

    /** How long the panel sessions noted beside a provider's session are kept, from the last log-in beside it. */
    private const DAYS = 30;

    /** The most panel sessions kept beside one of the provider's: a browser makes one each time it comes back. */
    private const MOST = 20;

    private const EVENT = 'http://schemas.openid.net/event/backchannel-logout';

    public static function boot(): void
    {
        Event::listen(Login::class, [self::class, 'remember']);
        Event::listen(Logout::class, fn () => Cookie::queue(Cookie::forget(self::COOKIE)));
        // The provider's own call, not a browser's: no session, no cookies, and so no CSRF token to ask for.
        Route::post('livery/logout/{provider}', [self::class, 'backchannel'])->where('provider', '[\w-]+')->name('livery.logout');
    }

    /**
     * As anyone logs in: from the provider's callback, the session there is read from the ID token Pelican has just
     * checked, and kept in the cookie; from the remember cookie, it is read from the cookie. The panel's session, made
     * for the log-in a moment ago, is noted beside it.
     */
    public static function remember(Login $event): void
    {
        $request = request();
        if (!$request->hasSession()) {
            return;
        }
        $route = $request->route();
        if ($route?->getName() === 'auth.oauth.callback') {
            $noted = ['provider' => (string) $route->parameter('driver'), 'sid' => self::sidFrom((string) $route->parameter('driver'))];
            if (!is_string($noted['sid'])) {
                return;
            }
            Cookie::queue(self::COOKIE, json_encode($noted), self::COOKIE_MINUTES);
        } else {
            $noted = json_decode((string) $request->cookie(self::COOKIE), true);
            if (!is_string($noted['provider'] ?? null) || !is_string($noted['sid'] ?? null)) {
                return;
            }
        }

        $key = self::key($noted['provider'], $noted['sid']);
        $sessions = array_values(array_unique([...Cache::get($key, []), $request->session()->getId()]));
        Cache::put($key, array_slice($sessions, -self::MOST), now()->addDays(self::DAYS));
    }

    /**
     * The provider's word that a session there has ended: a logout token, signed with the key that signs its ID
     * tokens. 200 once every panel session beside it has ended, even when there were none; 400 for a token that isn't
     * the provider's or isn't for this panel; 404 for a provider the panel doesn't have.
     */
    public static function backchannel(Request $request, string $provider): Response
    {
        $config = config("services.$provider");
        if (!is_array($config) || empty($config['base_url']) || empty($config['client_id'])) {
            abort(404);
        }
        $headers = ['Cache-Control' => 'no-store'];
        try {
            $claims = self::claims((string) $request->input('logout_token'), rtrim($config['base_url'], '/'), (string) $config['client_id']);
        } catch (Throwable $e) {
            Log::notice("livery: a logout token from $provider was refused: " . $e->getMessage());

            return response()->json(['error' => 'invalid_request'], 400, $headers);
        }

        $sessions = app('session')->driver()->getHandler();
        $noted = Cache::pull(self::key($provider, $claims['sid']), []);
        foreach ($noted as $id) {
            $sessions->destroy($id);
        }
        // Pelican turns away a session whose device is gone, so a request under way just now, such as a page's own every few
        // seconds, can't bring the browser back by writing its session as it ends.
        UserSession::whereIn('session_id', $noted)->delete();
        $user = User::whereJsonContains("oauth->$provider", $claims['sub'])->first();
        if ($user) {
            Auth::guard()->getProvider()->updateRememberToken($user, Str::random(60));
        }

        return response('', 200, $headers);
    }

    /** The session at the provider that the ID token Pelican's callback has just read names. */
    private static function sidFrom(string $provider): ?string
    {
        $sid = self::read($provider)['sid'] ?? null;

        return is_string($sid) && $sid !== '' ? $sid : null;
    }

    /**
     * The claims of the ID token Pelican's callback has just read, or none. Socialite keeps the user it read on the
     * provider, which is read here as it is: asking for it again would trade the code a second time.
     */
    public static function read(string $provider): array
    {
        try {
            $user = (function () {
                return $this->user ?? null;
            })->call(Socialite::driver($provider));

            return $user?->getRaw() ?? [];
        } catch (Throwable) {
            return [];
        }
    }

    private static function key(string $provider, string $sid): string
    {
        return 'livery.logout.' . $provider . '.' . hash('sha256', $sid);
    }

    /**
     * A logout token's claims, once it checks out as OpenID Connect Back-Channel Logout asks: signed with the
     * provider's key, typed as a logout token (so an ID token can't stand in for one), from the provider, for this
     * panel, not expired, with the logout event, a session and an account, and no nonce.
     */
    private static function claims(string $jwt, string $issuer, string $clientId): array
    {
        [$header, $claims] = self::signed($jwt, $issuer);

        $leeway = 60;
        $checks = [
            'type' => ($header['typ'] ?? null) === 'logout+jwt',
            'issuer' => ($claims['iss'] ?? null) === $issuer,
            'audience' => in_array($clientId, (array) ($claims['aud'] ?? []), true),
            'expiry' => is_numeric($claims['exp'] ?? null) && $claims['exp'] + $leeway > time(),
            'issued' => is_numeric($claims['iat'] ?? null) && $claims['iat'] - $leeway < time(),
            'event' => is_array($claims['events'][self::EVENT] ?? null),
            'session' => is_string($claims['sid'] ?? null) && $claims['sid'] !== '',
            'subject' => is_string($claims['sub'] ?? null) && $claims['sub'] !== '',
            'no nonce' => !array_key_exists('nonce', $claims),
        ];
        if ($failed = array_keys(array_filter($checks, fn ($ok) => !$ok))) {
            throw new RuntimeException('it failed: ' . implode(', ', $failed));
        }

        return $claims;
    }

    /** The header and claims of a token from the provider, once its signature matches the provider's key. What they say is the caller's to check. */
    public static function signed(string $jwt, string $issuer): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            throw new RuntimeException('not a JWT');
        }
        [$head, $body, $signature] = $parts;
        $header = json_decode(self::unbase64url($head), true);
        $claims = json_decode(self::unbase64url($body), true);
        if (!is_array($header) || !is_array($claims) || ($header['alg'] ?? null) !== 'EdDSA') {
            throw new RuntimeException('not EdDSA');
        }
        if (!sodium_crypto_sign_verify_detached(self::unbase64url($signature), "$head.$body", self::key25519($issuer, $header['kid'] ?? null))) {
            throw new RuntimeException('the signature does not match');
        }

        return [$header, $claims];
    }

    /** The provider's Ed25519 key by its kid, from the key set its discovery document names, fetched again for a new kid. */
    private static function key25519(string $issuer, ?string $kid): string
    {
        $jwksUri = Cache::remember('livery.logout.discovery.' . md5($issuer), 3600, function () use ($issuer) {
            $discovery = Http::acceptJson()->timeout(10)->get("$issuer/.well-known/openid-configuration")->throw()->json();
            if (($discovery['issuer'] ?? null) !== $issuer || !is_string($discovery['jwks_uri'] ?? null)) {
                throw new RuntimeException('the discovery document names another issuer, or no keys');
            }

            return $discovery['jwks_uri'];
        });
        $find = fn (array $set) => collect($set['keys'] ?? [])->first(fn ($key) => ($key['kty'] ?? null) === 'OKP' && ($key['crv'] ?? null) === 'Ed25519' && ($kid === null || ($key['kid'] ?? null) === $kid));
        $cached = 'livery.logout.jwks.' . md5($jwksUri);
        $jwk = $find(Cache::get($cached, []));
        if (!$jwk) {
            $set = Http::acceptJson()->timeout(10)->get($jwksUri)->throw()->json();
            Cache::put($cached, $set, 3600);
            $jwk = $find($set);
        }
        $key = $jwk ? self::unbase64url($jwk['x'] ?? '') : '';
        if (strlen($key) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new RuntimeException('no Ed25519 key for kid ' . ($kid ?? 'none'));
        }

        return $key;
    }

    private static function unbase64url(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'), true);
    }
}
