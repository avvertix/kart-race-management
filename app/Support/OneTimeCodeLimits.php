<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * How often one-time codes can be sent and tried. The limits count the email address typed, registered or not, so
 * reaching one doesn't reveal whether the address has an account.
 */
class OneTimeCodeLimits
{
    private const SENT_PER_ADDRESS = 5;

    private const SENT_PER_IP = 30;

    private const SENDING_WINDOW_IN_SECONDS = 900;

    /**
     * Count a code about to be sent to the address.
     *
     * @throws ValidationException when too many were sent to it, or from the same IP address
     */
    public static function countSending(string $email): void
    {
        self::count('email', 'one-time-code:send-ip:'.request()->ip(), self::SENT_PER_IP, self::SENDING_WINDOW_IN_SECONDS);
        self::count('email', 'one-time-code:send:'.self::addressKey($email), self::SENT_PER_ADDRESS, self::SENDING_WINDOW_IN_SECONDS);
    }

    /**
     * Count an attempt to enter the code sent to the address.
     *
     * @throws ValidationException when too many were made
     */
    public static function countAttempt(string $email): void
    {
        self::count(
            'code',
            'one-time-code:attempt:'.self::addressKey($email),
            (int) config('one-time-passwords.rate_limit_attempts.max_attempts_per_user'),
            (int) config('one-time-passwords.rate_limit_attempts.time_window_in_seconds'),
        );
    }

    /**
     * @throws ValidationException
     */
    private static function count(string $field, string $key, int $max, int $seconds): void
    {
        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw ValidationException::withMessages([
                $field => __('Too many attempts. Try again in :minutes minutes.', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)]),
            ]);
        }

        RateLimiter::hit($key, $seconds);
    }

    private static function addressKey(string $email): string
    {
        return hash('sha256', mb_strtolower($email));
    }
}
