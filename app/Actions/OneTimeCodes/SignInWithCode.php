<?php

declare(strict_types=1);

namespace App\Actions\OneTimeCodes;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;

/**
 * Sign in the User who enters the one-time code sent to their address, confirming the address.
 */
class SignInWithCode
{
    public function __construct(private readonly ConsumeCode $consumeCode) {}

    /**
     * @param  ?string  $name  the name given with the request for an account, kept when the code confirms it
     * @param  bool  $remember  whether to keep the User signed in on this device
     * @return bool whether the User is signed in: false when Fortify's two-factor challenge comes first
     *
     * @throws ValidationException
     */
    public function __invoke(string $email, string $code, ?string $name = null, bool $remember = false): bool
    {
        $user = ($this->consumeCode)($email, $code, User::whoSignsInWithCode($email));

        if (! $user->hasVerifiedEmail()) {
            $this->confirmAddress($user, $name);
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            session()->put(['login.id' => $user->getKey(), 'login.remember' => $remember]);

            TwoFactorAuthenticationChallenged::dispatch($user);

            return false;
        }

        Auth::login($user, $remember);

        session()->regenerate();

        if (! $user->hasPassword()) {
            session()->passwordConfirmed();
        }

        return true;
    }

    /**
     * Confirm the address, leaving the password and the other ways to sign in as they are. An account created by
     * asking for a code takes the name given by who confirms it.
     */
    private function confirmAddress(User $user, ?string $name): void
    {
        $user->forceFill([
            'name' => $user->awaiting_code_since === null ? $user->name : ($name ?? $user->name),
            'email_verified_at' => now(),
            'awaiting_code_since' => null,
        ])->save();

        event(new Verified($user));
    }
}
