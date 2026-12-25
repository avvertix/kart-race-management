<?php

declare(strict_types=1);

namespace App\Actions\OneTimeCodes;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Validation\ValidationException;

/**
 * Confirm with a one-time code that the signed-in User receives the email of their address. For a User without a
 * password it also stands for typing it, where the platform asks to confirm it.
 */
class ConfirmWithCode
{
    public function __construct(private readonly ConsumeCode $consumeCode) {}

    /**
     * @throws ValidationException
     */
    public function __invoke(User $user, string $code): void
    {
        ($this->consumeCode)($user->email, $code, $user);

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        if (! $user->hasPassword()) {
            session()->passwordConfirmed();
        }
    }
}
