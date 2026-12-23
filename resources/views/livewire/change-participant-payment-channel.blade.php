<div class="inline-flex gap-2 items-center">
    <x-label for="paymentChannel" class="sr-only">{{ __('Payment Channel') }}</x-label>
    <flux:select size="sm" wire:model.live="paymentChannel" class="w-auto">
        <option value="">{{ __('Select a channel...') }}</option>
        @foreach(\App\Models\PaymentChannelType::cases() as $channel)
            <option value="{{ $channel->value }}">{{ $channel->localizedName() }}</option>
        @endforeach
    </flux:select>

    <x-input-error for="paymentChannel" />

    <div wire:dirty wire:target="paymentChannel">{{ __('Saving...') }}</div>

    @if ($participant->payment_confirmed_at)
        <span class="inline-flex items-center gap-1 text-sm text-green-700">
            <flux:icon.check variant="micro" />
            {{ __('Payment confirmed') }} <x-time :value="$participant->payment_confirmed_at" />
        </span>

        <x-secondary-button type="button" icon="x-mark" wire:click="cancelPaymentConfirmation" wire:confirm="{{ __('Remove the payment confirmation?') }}" size="sm" class="text-zinc-500! hover:text-red-700!">
            {{ __('Remove confirmation') }}
        </x-secondary-button>
    @else
        <x-secondary-button type="button" icon="check" wire:click="confirmPayment" size="sm" class="text-zinc-500! hover:text-zinc-800!">
            {{ __('Confirm payment') }}
        </x-secondary-button>
    @endif
</div>
