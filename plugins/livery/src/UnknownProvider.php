<?php

namespace QuackHost\Livery;

use App\Extensions\OAuth\OAuthService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;

/**
 * The way out to an account provider the panel doesn't have. Pelican's redirect asks the provider it looked up whether
 * it is turned on without first checking that it found one, so /auth/oauth/redirect/ with any other name was a 500 page,
 * as it was for someone on 2026-12-15. Pelican's callback already sends such a name to the login page, and both send a
 * provider that is there but turned off to it, so here the redirect does the same, before Pelican's code runs.
 */
final class UnknownProvider
{
    public static function boot(): void
    {
        Event::listen(RouteMatched::class, function (RouteMatched $event) {
            if ($event->route->getName() === 'auth.oauth.redirect'
                && !app(OAuthService::class)->get((string) $event->route->parameter('driver'))) {
                throw new HttpResponseException(redirect()->route('auth.login'));
            }
        });
    }
}
