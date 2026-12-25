<x-layouts::auth :title="__('Sign in with a code')">
    <div class="flex flex-col gap-6">
        <x-auth-header :title="__('Sign in with a code')" :description="__('We email you a code to enter here. No password needed.')" />

        <livewire:account-step :code-only="true" />

        <div class="text-center text-sm">
            <flux:link :href="route('login')" wire:navigate>{{ __('Use my password instead') }}</flux:link>
        </div>
    </div>
</x-layouts::auth>
