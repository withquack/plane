<?php

namespace QuackHost\Livery;

use App\Models\ApiKey;
use App\Models\User;
use Dedoc\Scramble\Scramble;
use Illuminate\Routing\Route;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use QuackHost\Livery\Pages\ApiKeys;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * API keys, beyond what Pelican has of them: how a program of someone's own, such as a Discord bot, does in QuackPlane what
 * they do here (Pages\ApiKeys). The rules are the drawing's (drawings/plane, data/keys.ts in design).
 *
 * Whoever has a key is let in as its maker, and is asked for no password. So
 *  - its maker is told by email as it is made, wherever it is;
 *  - it reaches their servers and not their account, so nobody makes another way in by it (KeyAccount);
 *  - it can be bound to the addresses it is used from. From anywhere else it is turned away (KeyAddress), and that is kept
 *    until its maker has answered whether it was theirs, which only they know;
 *  - all of someone's go at once when their account is taken back from somebody else, or deleted (ProviderAccount). What used
 *    them stops then, so which they were, when they went and why is kept until they have one again.
 *
 * An IPv6 address is one of the many a home or a server has, and changes by the day. So what is let in there, or left out, is
 * the /64 it is in, which stays.
 */
final class Keys
{
    /** The most addresses a key can be bound to, as Pelican has it over the API. */
    public const ADDRESSES = 50;

    /** Why all of someone's keys went, as the account provider says it: taken back from somebody else, deleted, or, by hand, as somebody may have been in it. */
    public const WHY = ['taken-back', 'deleted', 'doubt'];

    /** How many emails someone gets of new keys in an hour. By then they know. */
    private const EMAILS = 30;

    /** A home's or an office's own addresses, which nothing outside it is ever seen at. */
    private const INSIDE = [
        '10.0.0.0/8', '127.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '169.254.0.0/16', '100.64.0.0/10',
        '::1/128', 'fc00::/7', 'fe80::/10',
    ];

    public static function boot(): void
    {
        Event::listen('eloquent.created: ' . ApiKey::class, [self::class, 'made']);

        // What a key may not ask for isn't among what the panel's own page on its API lists, either.
        app()->booted(function () {
            $docs = Scramble::getGeneratorConfig('client');
            $listed = $docs->routes();
            $docs->routes(fn (Route $route) => $listed($route) && (!str_starts_with($route->uri(), 'api/client/account') || KeyAccount::lets($route)));
        });
    }

    /** One is made: its maker is told, and those that went before it are spoken of no more. */
    public static function made(ApiKey $key): void
    {
        if ($key->key_type !== ApiKey::TYPE_ACCOUNT || !$key->user) {
            return;
        }
        DB::table('livery_gone_keys')->where('user_id', $key->user_id)->delete();
        RateLimiter::attempt("livery.keys.email.$key->user_id", self::EMAILS, fn () => Email::to($key->user, 'An API key was made for your QuackHost account', [
            'An API key, “' . self::name($key) . '”, was made on ' . Email::moment($key->user, $key->created_at) . '. Whatever has it can do all that you can in QuackPlane, with no password.',
            'If it was not you, delete it, and change your password: ' . ApiKeys::address(),
        ]), 3600);
    }

    /** What its maker calls it. */
    public static function name(ApiKey $key): string
    {
        return Email::name((string) $key->memo) ?: 'No name';
    }

    /* Turned away ------------------------------------------------------------------------------------------------------ */

    /** One was used from somewhere it doesn't work from: kept for its maker to answer, unless they have left that place out. */
    public static function turnAway(ApiKey $key, string $address): void
    {
        // A program asks again and again: once a minute is often enough to know when it last did.
        if (!Cache::add("livery.turned.$key->id." . self::place($address), true, 60)) {
            return;
        }
        $kept = DB::table('livery_turned_keys')->where('api_key_id', $key->id);
        if (in_array(self::place($address), json_decode($kept->value('left_out') ?? '[]', true), true)) {
            return;
        }
        DB::table('livery_turned_keys')->insertOrIgnore(['api_key_id' => $key->id, 'left_out' => '[]']);
        $kept->update(['address' => $address, 'at' => now()]);
    }

    /**
     * Those of these keys that were turned away and wait for an answer: from which address, and when.
     *
     * @param  Collection<int, ApiKey>  $keys
     * @return array<int, array{address: string, at: Carbon}> by the key's id
     */
    public static function turned(Collection $keys): array
    {
        return DB::table('livery_turned_keys')->whereIn('api_key_id', $keys->modelKeys())->whereNotNull('address')->get()
            ->mapWithKeys(fn (object $one) => [$one->api_key_id => ['address' => $one->address, 'at' => Carbon::parse($one->at)]])->all();
    }

    /** It works from there too from now on. False when it has as many addresses as it can. */
    public static function letIn(ApiKey $key, string $place): bool
    {
        if (count($key->allowed_ips) >= self::ADDRESSES) {
            return false;
        }
        $key->update(['allowed_ips' => array_values(array_unique([...$key->allowed_ips, $place]))]);
        self::answered($key, $place);

        return true;
    }

    /** Or it is turned away there from now on as well, and nothing is asked about it any more. */
    public static function leaveOut(ApiKey $key, string $place): void
    {
        $kept = DB::table('livery_turned_keys')->where('api_key_id', $key->id);
        $left = json_decode($kept->value('left_out') ?? '[]', true);
        $kept->update(['left_out' => json_encode(array_slice(array_values(array_unique([...$left, $place])), -self::ADDRESSES))]);
        self::answered($key, $place);
    }

    /** What was asked of this place is answered. It may have been turned away somewhere else since, which stays to be. */
    private static function answered(ApiKey $key, string $place): void
    {
        $kept = DB::table('livery_turned_keys')->where('api_key_id', $key->id);
        $address = $kept->value('address');
        if ($address !== null && self::place($address) === $place) {
            $kept->update(['address' => null, 'at' => null]);
        }
    }

    /* All gone at once -------------------------------------------------------------------------------------------------- */

    /** All of someone's are about to go: which they are is kept, with why. Told of again, as with none left, it stays as it was. */
    public static function goes(User $user, string $why): void
    {
        $names = $user->apiKeys()->orderByDesc('id')->get()->map(fn (ApiKey $key) => self::name($key));
        if ($names->isNotEmpty()) {
            DB::table('livery_gone_keys')->updateOrInsert(
                ['user_id' => $user->id],
                ['names' => $names->toJson(), 'why' => in_array($why, self::WHY, true) ? $why : 'doubt', 'at' => now()],
            );
        }
    }

    /** What is said of those that went, to whoever had them, until they have one again. */
    public static function gone(User $user): string
    {
        $gone = DB::table('livery_gone_keys')->where('user_id', $user->id)->first();
        if (!$gone) {
            return '';
        }
        $names = json_decode($gone->names, true);
        $why = [
            'taken-back' => ', as you took your account back, and whoever had been in it could have made one.',
            'deleted' => ", with your account, and didn't come back when you kept it.",
            'doubt' => ', as somebody else may have been in your account, and could have made one.',
        ][$gone->why];
        $when = Power::when(Carbon::parse($gone->at), 'today at ', $user);

        return count($names) === 1
            ? "Your key was deleted $when$why It was $names[0]. What used it has stopped until you make it again, and put it where the old one was."
            : "Your keys were deleted $when$why They were " . Arr::join($names, ', ', ' and ') . '. What used them has stopped until you make each again, and put it where the old one was.';
    }

    /* Addresses --------------------------------------------------------------------------------------------------------- */

    /** Where an address is: itself, or of IPv6 the /64 it is in. */
    public static function place(string $address): string
    {
        return self::six($address) ? inet_ntop(substr(inet_pton($address), 0, 8) . str_repeat("\0", 8)) . '/64' : $address;
    }

    /**
     * The addresses typed, each once, one a line or with a comma or a space between them, or what is wrong with the first that
     * isn't one. $here is the reader's own.
     *
     * @return array{from: string[], fault: string}
     */
    public static function addresses(string $typed, string $here): array
    {
        $typed = preg_split('/[\s,;]+/u', (string) preg_replace('/\s*[-–]\s*/u', '-', $typed), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $from = array_values(array_unique(array_map(fn (string $one) => self::six($one) ? inet_ntop(inet_pton($one)) : $one, $typed)));
        $odd = Arr::first($from, fn (string $one) => !self::isAddress($one));
        $inside = Arr::first($from, fn (string $one) => IpUtils::checkIp(str_replace('*', '0', preg_split('#[/-]#', $one)[0]), self::INSIDE));

        return ['from' => $from, 'fault' => match (true) {
            $odd !== null => '“' . Str::limit($odd, 60) . '” is not an IP address: one looks like 198.51.100.24, and a range of them like 198.51.100.0/24.',
            $inside !== null => "$inside is an address inside your own network, which QuackPlane never sees. It sees you at $here.",
            count($from) > self::ADDRESSES => self::ADDRESSES . ' addresses are the most a key has. A range, such as 198.51.100.0/24, counts as one.',
            default => '',
        }];
    }

    /** Whether it is an address, or a range of them: 198.51.100.0/24, 198.51.100.1-198.51.100.9 or 198.51.100.*. */
    public static function isAddress(string $text): bool
    {
        if (self::four($text) || self::six($text)) {
            return true;
        }
        if (preg_match('#^([^/]+)/(\d{1,3})$#', $text, $wide)) {
            return (self::four($wide[1]) && $wide[2] <= 32) || (self::six($wide[1]) && $wide[2] <= 128);
        }
        if (preg_match('/^([^-]+)-([^-]+)$/', $text, $ends)) {
            return self::four($ends[1]) && self::four($ends[2]) && ip2long($ends[1]) <= ip2long($ends[2]);
        }

        return str_ends_with($text, '.*') && self::four(substr($text, 0, -1) . '0');
    }

    private static function four(string $text): bool
    {
        return filter_var($text, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
    }

    private static function six(string $text): bool
    {
        return filter_var($text, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
    }
}
