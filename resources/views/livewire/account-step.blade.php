<div class="space-y-4">
    @if ($step === 'choose')
        <p class="font-semibold text-zinc-900">{{ __('Do you already have an account?') }}</p>
        <div class="flex flex-wrap gap-2">
            <flux:button wire:click="haveAccount">{{ __('Yes, I have an account') }}</flux:button>
            <flux:button wire:click="newAccount">{{ __('No, or I\'m not sure') }}</flux:button>
        </div>
    @elseif ($step === 'existing')
        @unless ($codeOnly)
            <p class="font-semibold text-zinc-900">{{ __('Sign in to continue') }}</p>

            <x-passkey-verify />
        @endunless

        <form method="POST" @if ($codeOnly) wire:submit="sendCode" @else action="{{ route('login.store') }}" @endif class="space-y-4" wire:key="existing-account">
            @csrf
            @include('livewire.account-step.honeypot')

            <flux:input
                wire:model="email"
                wire:keydown.enter.prevent="sendCode"
                name="email"
                :label="__('Email address')"
                type="email"
                required
                autocomplete="email"
                placeholder="email@example.com"
            />

            <flux:checkbox wire:model="remember" name="remember" :label="__('Remember me')" />

            @if ($codeOnly)
                <flux:button type="submit" variant="primary" class="w-full">{{ __('Email me a code') }}</flux:button>
            @else
                <flux:button type="button" wire:click="sendCode" variant="primary" class="w-full">{{ __('Email me a code') }}</flux:button>

                <details class="group" @if ($errors->hasAny(['email', 'password'])) open @endif>
                    <summary class="flex min-h-11 cursor-pointer items-center text-sm font-medium text-orange-700 hover:text-orange-900">{{ __('Use my password instead') }}</summary>
                    <div class="space-y-4 pt-2">
                        <flux:input
                            name="password"
                            :label="__('Password')"
                            type="password"
                            autocomplete="current-password"
                            viewable
                        />
                        <div class="flex flex-wrap items-center gap-4">
                            <flux:button type="submit">{{ __('Log in') }}</flux:button>
                            <flux:link class="text-sm" :href="route('password.request')">{{ __('Forgot your password?') }}</flux:link>
                        </div>
                    </div>
                </details>
            @endif
        </form>

        @if (! $codeOnly && $this->canRegister())
            <p class="text-sm text-zinc-600">
                {{ __('Don\'t have an account?') }}
                <button type="button" wire:click="newAccount" class="cursor-pointer text-orange-700 underline hover:text-orange-900">{{ __('Create one') }}</button>
            </p>
        @endif
    @elseif ($step === 'new')
        <div class="space-y-1">
            <p class="font-semibold text-zinc-900">{{ __('Tell us who you are') }}</p>
            <p class="max-w-prose text-sm text-zinc-600">{{ __('We email you a code to continue. No password needed. If you already have an account, the code signs you in.') }}</p>
        </div>

        <form wire:submit="sendCode" class="space-y-4" wire:key="new-account">
            @include('livewire.account-step.honeypot')

            <flux:input wire:model="name" :label="__('Name')" type="text" required autocomplete="name" :placeholder="__('Full name')" />

            <flux:input wire:model="email" :label="__('Email address')" type="email" required autocomplete="email" placeholder="email@example.com" />

            <flux:field variant="inline">
                <flux:checkbox wire:model="privacy" id="account-step-privacy" required />
                <flux:label for="account-step-privacy">
                    {!! __('I agree to the :privacy_policy', [
                        'privacy_policy' => '<a target="_blank" href="'.route('policy.show').'" class="ml-1 underline">'.__('Privacy Policy').'</a>',
                    ]) !!}
                </flux:label>
                <flux:error name="privacy" />
            </flux:field>

            <flux:checkbox wire:model="remember" :label="__('Remember me')" />

            <flux:button type="submit" variant="primary" class="w-full">{{ __('Email me a code') }}</flux:button>
        </form>

        <p class="text-sm text-zinc-600">
            {{ __('Already have an account?') }}
            <button type="button" wire:click="haveAccount" class="cursor-pointer text-orange-700 underline hover:text-orange-900">{{ __('Sign in') }}</button>
        </p>
    @elseif ($step === 'confirm')
        <div class="space-y-1">
            <p class="font-semibold text-zinc-900">{{ __('Confirm it\'s you') }}</p>
            <p class="max-w-prose text-sm text-zinc-600">{{ __('We send a code to :email. Enter it here to continue.', ['email' => $email]) }}</p>
        </div>

        <flux:error name="email" />

        <div class="flex flex-wrap items-center gap-4">
            <flux:button wire:click="sendCode" variant="primary">{{ __('Email me a code') }}</flux:button>
            <flux:link class="text-sm" :href="route('profile.edit')">{{ __('Change email') }}</flux:link>
        </div>
    @else
        <div class="space-y-1" role="status">
            <p class="font-semibold text-zinc-900">{{ __('Check your email') }}</p>
            <p class="max-w-prose text-sm text-zinc-600">{{ __('Enter the :length-digit code sent to :email. It lasts :minutes minutes.', ['length' => config('one-time-passwords.password_length'), 'email' => $email, 'minutes' => config('one-time-passwords.default_expires_in_minutes')]) }}</p>
        </div>

        <form wire:submit="verifyCode" class="space-y-4" wire:key="code">
            <flux:input
                wire:model="code"
                :label="__('Code')"
                type="text"
                inputmode="numeric"
                autocomplete="one-time-code"
                required
                autofocus
                x-init="$nextTick(() => ($el.matches('input') ? $el : $el.querySelector('input'))?.focus())"
            />

            <flux:button type="submit" variant="primary" class="w-full">{{ __('Continue') }}</flux:button>
        </form>

        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm" x-data="{ sent: false }" x-on:one-time-code-sent.window="sent = true; setTimeout(() => sent = false, 4000)">
            <button type="button" wire:click="sendCode" wire:loading.attr="disabled" class="min-h-11 cursor-pointer text-orange-700 underline hover:text-orange-900">{{ __('Send again') }}</button>
            @if ($askedFrom === 'confirm')
                <a href="{{ route('profile.edit') }}" class="text-orange-700 underline hover:text-orange-900">{{ __('Change email') }}</a>
            @else
                <button type="button" wire:click="back" class="min-h-11 cursor-pointer text-orange-700 underline hover:text-orange-900">{{ __('Change email') }}</button>
            @endif
            <span x-show="sent" x-cloak role="status" class="text-zinc-600">{{ __('Code sent') }}</span>
        </div>

        <flux:error name="email" />

        @if ($askedFrom !== 'confirm')
            <p class="max-w-prose text-sm text-zinc-600">
                {{ __('No email? Check the spam folder and the address.') }}
                @if ($askedFrom === 'existing')
                    {{ __('We send codes only to drivers with an account; organizers and staff use their password.') }}
                @endif
            </p>
        @endif
    @endif
</div>
