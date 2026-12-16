<?php

namespace QuackHost\Livery;

use Filament\Notifications\Notification;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The way back from the account provider, taken a second time. Pelican's callback reads the provider's answer before
 * it looks at who is logged in, and Socialite turns away an answer whose state this browser's session has already used,
 * or never gave, which Pelican leaves as a 500 page with nothing on it to go on with. It happens when one log-in sends
 * the browser back twice: on 2026-12-15 the log-in form at gate went in twice from an iPhone, a second and a half apart,
 * and the first logged the panel in while the second found its state used. Reloading the callback's address does the
 * same.
 *
 * Here, a browser that is logged in goes on to the panel, as the first time sent it. One that is not goes to the login
 * page, which says to log in again and stays, with its one button, rather than going straight back to the provider. The
 * log gets one line, not an error with its stack trace.
 */
final class StaleCallback
{
    /** Socialite's own, and that of the generic OpenID Connect provider QuackPlane logs in with, which is not its kind. */
    private const EXCEPTIONS = [InvalidStateException::class, 'SocialiteProviders\OIDC\InvalidStateException'];

    public static function boot(ExceptionHandler $handler): void
    {
        $handler->reportable(function (Throwable $e) {
            if (!self::applies($e, request())) {
                return null;
            }
            $who = request()->user() ? 'a logged-in browser' : 'a browser not logged in';
            Log::notice('livery: ' . request()->route('driver') . "'s callback came back to $who with a state already used or not its own");

            return false;
        });

        $handler->renderable(function (Throwable $e, Request $request): ?Response {
            if (!self::applies($e, $request)) {
                return null;
            }
            if ($request->user()) {
                return redirect('/');
            }
            Notification::make()->title('Log in again')->body('That log-in had been used already, or had run out.')->danger()->persistent()->send();

            return redirect()->route('auth.login');
        });
    }

    private static function applies(Throwable $e, Request $request): bool
    {
        return $request->routeIs('auth.oauth.callback') && in_array(true, array_map(fn ($class) => $e instanceof $class, self::EXCEPTIONS), true);
    }
}
