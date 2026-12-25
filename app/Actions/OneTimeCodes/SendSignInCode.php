<?php

declare(strict_types=1);

namespace App\Actions\OneTimeCodes;

use App\Enums\Role;
use App\Models\User;
use App\Support\OneTimeCodeLimits;
use Illuminate\Support\Timebox;
use Laravel\Fortify\Features;

/**
 * Send a one-time code to sign in to the address. With a name, an address without an account gets a new driver account,
 * confirmed by the code. The caller is never told whether a code was sent: that would reveal who has an account.
 */
class SendSignInCode
{
    public function __invoke(string $email, ?string $name = null): void
    {
        OneTimeCodeLimits::countSending($email);

        (new Timebox)->call(function () use ($email, $name): void {
            if ($name !== null && Features::enabled(Features::registration())) {
                User::unguarded(fn (): User => User::query()->createOrFirst(['email' => $email], [
                    'name' => $name,
                    'role' => Role::Driver->value,
                    'locale' => app()->getLocale(),
                    'awaiting_code_since' => now(),
                ]));
            }

            User::whoSignsInWithCode($email)?->sendOneTimePassword();
        }, (int) config('auth.timebox_duration', 200000));
    }
}
