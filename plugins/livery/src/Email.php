<?php

namespace QuackHost\Livery;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Mail\Message;

/**
 * An email in the form every QuackHost site writes one (design's Voice, under Emails): plain text, so it reads the same
 * in every mail app and loads nothing from elsewhere; a subject that leads with the fact, so the notification alone says
 * it; and at its end the sign-off and, on the line under it, which company it is from (config/livery.php). It comes from the
 * panel's own address (MAIL_FROM_ADDRESS), and is tried again for some hours while the mail server doesn't take it. What
 * it says, and when it is sent, is for whatever sends it.
 */
final class Email implements ShouldQueue
{
    use Queueable;

    private const SIGN_OFF = 'Brought to you by ducks and geese from low and high places.';

    public int $tries = 6;

    public int $timeout = 60;

    public function __construct(public string $to, public string $subject, public string $text) {}

    /**
     * @param  User|string  $to  whoever it is to, or their address, where they may have no account yet
     * @param  array<int, string|null>  $paragraphs  what it says, one that is null left out
     */
    public static function to(User|string $to, string $subject, array $paragraphs): void
    {
        $signed = implode("\n", array_filter([self::SIGN_OFF, config('livery.company')]));
        self::dispatch($to instanceof User ? $to->email : $to, $subject, implode("\n\n", array_filter([...$paragraphs, $signed])) . "\n");
    }

    /** What someone called a thing, on one line, as in a subject. */
    public static function name(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    /** A time today as its reader's clock has it, and by UTC's name where that is all their account knows: "06:00", "06:00 UTC". */
    public static function time(User $user, CarbonInterface $at): string
    {
        $zone = $user->timezone ?: 'UTC';

        return $at->copy()->setTimezone($zone)->format('H:i') . ($zone === 'UTC' ? ' UTC' : '');
    }

    /** A day and its time as its reader's clock has them: "December 22 at 19:40". */
    public static function moment(User $user, CarbonInterface $at): string
    {
        return $at->copy()->setTimezone($user->timezone ?: 'UTC')->format('F j') . ' at ' . self::time($user, $at);
    }

    /** @return int[] how long until it is tried again, in seconds */
    public function backoff(): array
    {
        return [60, 5 * 60, 15 * 60, 3600, 3 * 3600];
    }

    public function handle(Mailer $mailer): void
    {
        $mailer->raw($this->text, fn (Message $message) => $message->to($this->to)->subject($this->subject));
    }
}
