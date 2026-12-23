<?php

namespace QuackHost\Livery;

use App\Facades\Activity;
use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use IPTools\IP;
use IPTools\Range;
use QuackHost\Livery\Pages\ApiKeys;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * A key works only from the addresses it is bound to, if any, as Pelican has it (AuthenticateIPAccess, which this stands in
 * for). One used from anywhere else is turned away with where to put that right, and kept for its maker to answer (Keys).
 */
final class KeyAddress
{
    public function handle(Request $request, Closure $next): mixed
    {
        $key = $request->user()->currentAccessToken();
        $address = (string) $request->ip();
        if (!$key instanceof ApiKey || self::lets($key, $address)) {
            return $next($request);
        }

        // Sanctum has counted it as used by now, and its maker is to know when it last was.
        if (array_key_exists('last_used_at', $before = $key->getPrevious())) {
            $key->setRawAttributes(array_merge($key->getAttributes(), array_intersect_key($before, ['last_used_at' => 0, 'updated_at' => 0])));
            $key->saveQuietly();
        }
        // Into the log once an hour from one place, not with each of the requests a program goes on to make.
        if (Cache::add("livery.turned.logged.$key->id." . Keys::place($address), true, 3600)) {
            Activity::event('auth:ip-blocked')->actor($request->user())->subject($request->user(), $key)->property('identifier', $key->identifier)->log();
        }
        if ($key->key_type !== ApiKey::TYPE_ACCOUNT) {
            throw new AccessDeniedHttpException("This key doesn't work from $address.");
        }
        Keys::turnAway($key, $address);

        throw new AccessDeniedHttpException("This key doesn't work from $address. To let it in from there: " . ApiKeys::address());
    }

    private static function lets(ApiKey $key, string $address): bool
    {
        $here = new IP($address);
        // IPTools compares bytes alone, so 42.1.0.0/16 would have every IPv6 address in it that begins with 2a01.
        $has = fn (Range $range) => $range->getFirstIP()->getVersion() === $here->getVersion() && $range->contains($here);

        return !$key->allowed_ips || collect($key->allowed_ips)->contains(fn (string $one) => $has(Range::parse($one)));
    }
}
