<?php

namespace QuackHost\Livery;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What a person is called where others see them, as in Staff: the name on the account they log in with, which its
 * provider tells the panel (ProviderAccount), kept beside Pelican's user, which has a username and no name. Someone whose
 * name the panel was never told goes by their username.
 */
final class People
{
    private const TABLE = 'livery_names';

    /** The longest name kept, as the column has it. */
    private const LONGEST = 255;

    /**
     * The names of these people, by their users' IDs, in one query for a page that shows many of them.
     *
     * @param  iterable<User|null>  $users
     * @return array<int, string>
     */
    public static function names(iterable $users): array
    {
        $users = collect($users)->filter()->keyBy('id');
        $kept = $users->isEmpty() ? [] : DB::table(self::TABLE)->whereIn('user_id', $users->keys())->pluck('name', 'user_id');

        return $users->map(fn (User $user) => $kept[$user->id] ?? $user->username)->all();
    }

    /** One person's name, where a page shows no more than one. */
    public static function name(User $user): string
    {
        return self::names([$user])[$user->id];
    }

    /** The name an account has now. An empty one is none: the username stands in for it again. */
    public static function keep(User $user, string $name): void
    {
        $name = mb_substr(trim($name), 0, self::LONGEST);
        if ($name === '') {
            DB::table(self::TABLE)->where('user_id', $user->id)->delete();

            return;
        }
        DB::table(self::TABLE)->updateOrInsert(['user_id' => $user->id], ['name' => $name]);
    }
}
