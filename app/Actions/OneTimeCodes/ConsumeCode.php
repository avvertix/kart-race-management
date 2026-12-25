<?php

declare(strict_types=1);

namespace App\Actions\OneTimeCodes;

use App\Models\User;
use App\Support\OneTimeCodeLimits;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Spatie\OneTimePasswords\Enums\ConsumeOneTimePasswordResult;

/**
 * Use the one-time code sent to an address. An address without an account gets the same answer as a wrong code.
 */
class ConsumeCode
{
    /**
     * @throws ValidationException
     */
    public function __invoke(string $email, string $code, ?User $user): User
    {
        OneTimeCodeLimits::countAttempt($email);

        return (new Timebox)->call(function (Timebox $timebox) use ($code, $user): User {
            $result = $user?->consumeOneTimePassword($code) ?? ConsumeOneTimePasswordResult::NoOneTimePasswordsFound;

            if ($user === null || ! $result->isOk()) {
                throw ValidationException::withMessages([
                    'code' => $result === ConsumeOneTimePasswordResult::OneTimePasswordExpired
                        ? __('This code has expired. Ask for a new one.')
                        : __('The code is not correct. Check the latest email we sent, or ask for a new code.'),
                ]);
            }

            $timebox->returnEarly();

            return $user;
        }, (int) config('auth.timebox_duration', 200000));
    }
}
