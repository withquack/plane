<?php

namespace QuackHost\Livery;

use App\Http\Middleware\Activity\AccountSubject;
use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use QuackHost\Livery\Pages\ApiKeys;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * The API's requests about an account, in the place of Pelican's own middleware there. A key reaches its maker's servers and
 * not their account, so nobody who comes by one makes another way in that outlasts it, or reads where its maker logs in from.
 * It may read whose it is, as many programs ask that first to see whether it works. And nobody adds an SSH key, as no page
 * here would show that there is one (Pages\Profile).
 */
final class KeyAccount extends AccountSubject
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()->currentAccessToken() instanceof ApiKey && !self::lets($request->route())) {
            throw new AccessDeniedHttpException('An API key reaches your servers, not your account. Your keys: ' . ApiKeys::address());
        }
        abort_if($request->isMethod('POST') && $request->is('api/client/account/ssh-keys'), 404);

        return parent::handle($request, $next);
    }

    /** Whether a key may ask for this. */
    public static function lets(Route $route): bool
    {
        return $route->named('api:client.account');
    }
}
