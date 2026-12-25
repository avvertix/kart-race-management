<x-layouts::auth :title="__('Confirm password')">
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="auth()->user()->hasPassword() ? __('Confirm password') : __('Secure area')"
            :description="auth()->user()->hasPassword() ? __('This is a secure area of the application. Please confirm your password before continuing.') : __('Your account has no password, so we ask for a code sent to your email.')"
        />

        <x-auth-session-status class="text-center" :status="session('status')" />

        <x-passkey-verify
            options-route="passkey.confirm-options"
            submit-route="passkey.confirm"
            :label="__('Confirm with passkey')"
            :loading-label="__('Confirming...')"
            :separator="auth()->user()->hasPassword() ? __('Or confirm with password') : __('Or confirm with a code')"
        />

        @if (auth()->user()->hasPassword())
        <form method="POST" action="{{ route('password.confirm.store') }}" class="flex flex-col gap-6">
            @csrf

            <flux:input
                name="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="current-password"
                :placeholder="__('Password')"
                viewable
            />

            <flux:button variant="primary" type="submit" class="w-full" data-test="confirm-password-button">
                {{ __('Confirm') }}
            </flux:button>
        </form>
        @else
            <livewire:account-step />
        @endif
    </div>
</x-layouts::auth>
