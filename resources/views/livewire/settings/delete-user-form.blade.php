<section class="mt-10 space-y-6">
    <div class="relative mb-5">
        <flux:heading>{{ __('Delete account') }}</flux:heading>
        <flux:subheading>{{ __('Delete your account and all of its resources') }}</flux:subheading>
    </div>

    <flux:modal.trigger name="confirm-user-deletion">
        <flux:button variant="danger" x-data="" x-on:click.prevent="$dispatch('open-modal', 'confirm-user-deletion')">
            {{ __('Delete account') }}
        </flux:button>
    </flux:modal.trigger>

    <flux:modal name="confirm-user-deletion" :show="$errors->isNotEmpty()" focusable class="max-w-lg">
        <form method="POST" wire:submit="deleteUser" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Are you sure you want to delete your account?') }}</flux:heading>

                <flux:subheading>
                    @if (auth()->user()->hasPassword())
                        {{ __('Once your account is deleted, all of its resources and data will be permanently deleted. Please enter your password to confirm you would like to permanently delete your account.') }}
                    @else
                        {{ __('Once your account is deleted, all of its resources and data will be permanently deleted. We may first ask you for a code sent to your email.') }}
                    @endif
                </flux:subheading>
            </div>

            @include('partials.account-records', ['records' => $records])

            @if ($records->underReview()->isEmpty() && $records->fingerprint() !== null)
                <flux:checkbox wire:model="acknowledged" :label="__('I understand that I can\'t recover the refund or the licence')" />
            @endif

            <flux:error name="account" />

            @if ($records->underReview()->isEmpty() && auth()->user()->hasPassword())
                <flux:input wire:model="password" :label="__('Password')" type="password" viewable />
            @endif

            <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>

                @if ($records->underReview()->isEmpty())
                    <flux:button variant="danger" type="submit">{{ __('Delete account') }}</flux:button>
                @endif
            </div>
        </form>
    </flux:modal>
</section>
