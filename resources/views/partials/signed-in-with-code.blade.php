@if (session('signed-in-with-code') && auth()->user()?->hasVerifiedEmail())
    <p class="max-w-prose rounded-md border border-lime-300 bg-lime-50 px-4 py-3 text-sm text-lime-900" role="status">
        {{ __('You are signed in.') }}
        @unless (auth()->user()->hasPassword())
            {{ __('Next time, ask for a new code: your account has no password.') }}
            <a href="{{ route('security.edit') }}" class="underline">{{ \Laravel\Fortify\Features::canManagePasskeys() ? __('Set a password or a passkey') : __('Set a password') }}</a>
        @endunless
    </p>
@endif
