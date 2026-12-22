<?php

namespace QuackHost\Livery;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * The panel's cookies, named so that a browser takes them from this address alone. A cookie can be set for a whole domain
 * by any name under it, whatever the port, and the machines customers' servers run on are often named under the panel's: a
 * page one of them serves could put its maker's own log-in in the browser of whoever opens it, who would then be in that
 * account, and have what they do next in it. No other address can set a name that starts with __Host-, so each cookie
 * goes out with it, and only what comes back with it is read.
 *
 * Laravel and Pelican have some of the names written into their code, as the remember cookie's, which logs in for over a
 * year, so they are changed here, around everything else, and the panel goes on knowing each by its own. LEFT are as they
 * were: the pages' own scripts read or write them, and they say nothing of who is logged in.
 *
 * LiveryProvider puts it there where the panel is at an https address, as a browser takes the name no other way.
 */
final class HostCookies
{
    private const PREFIX = '__Host-';

    /** The token that says a form is from here, the reader's time zone (keys.blade.php) and the list they chose. */
    private const LEFT = ['XSRF-TOKEN', 'lv_tz', Whose::COOKIE];

    public function handle(Request $request, Closure $next): Response
    {
        $ours = [];
        foreach ($request->cookies->all() as $name => $value) {
            if (str_starts_with($name, self::PREFIX)) {
                $ours[substr($name, strlen(self::PREFIX))] = $value;
            } elseif (in_array($name, self::LEFT, true)) {
                $ours[$name] ??= $value;
            }
        }
        $request->cookies->replace($ours);

        $response = $next($request);

        foreach ($response->headers->getCookies() as $cookie) {
            if (in_array($cookie->getName(), self::LEFT, true)) {
                continue;
            }
            $response->headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
            // The name asks for these three: for the whole site, for no other, and over https.
            $response->headers->setCookie(new Cookie(self::PREFIX . $cookie->getName(), $cookie->getValue(), $cookie->getExpiresTime(), '/', null, true,
                $cookie->isHttpOnly(), $cookie->isRaw(), $cookie->getSameSite(), $cookie->isPartitioned()));
        }

        return $response;
    }
}
