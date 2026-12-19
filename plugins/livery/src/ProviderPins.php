<?php

namespace QuackHost\Livery;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The support PINs of people who log in through an account provider that keeps them, as QuackHost's log-in does, so a
 * person has one PIN in every account menu they have (config/livery.php, support_pin_url). The panel asks the provider
 * for it with its own client's secret, as it asks for the log-in's tokens, and keeps none of its own for them.
 */
final class ProviderPins
{
    /** How long the provider has to answer, in seconds. Someone is looking at the menu. */
    private const PATIENCE = 8;

    /** The provider the person logs in through, when it is the one that keeps the PINs: its client here, and their account's ID. */
    private static function of(User $user): ?array
    {
        $host = parse_url((string) config('livery.support_pin_url'), PHP_URL_HOST);
        foreach ($host ? (array) $user->oauth : [] as $provider => $sub) {
            $config = config("services.$provider");
            if (is_array($config) && parse_url((string) ($config['base_url'] ?? ''), PHP_URL_HOST) === $host) {
                return [(string) $config['client_id'], (string) $config['client_secret'], (string) $sub];
            }
        }

        return null;
    }

    public static function keeps(User $user): bool
    {
        return self::of($user) !== null;
    }

    /** Where the PINs are kept, as a person reads it: "login.quack.host". */
    public static function host(): string
    {
        return (string) parse_url((string) config('livery.support_pin_url'), PHP_URL_HOST);
    }

    /**
     * What the provider answers: to "show", the PIN in use; to "check", what six digits are; to "list", the PINs there
     * were. Nothing is guessed at when it doesn't answer, so that is thrown, for the page to say.
     */
    public static function ask(User $user, string $act, array $with = []): array
    {
        [$id, $secret, $sub] = self::of($user) ?? throw new RuntimeException('the account is not at the provider that keeps the PINs');

        return Http::withBasicAuth($id, $secret)->acceptJson()->timeout(self::PATIENCE)
            ->post((string) config('livery.support_pin_url'), ['sub' => $sub, 'act' => $act, ...$with])->throw()->json();
    }
}
