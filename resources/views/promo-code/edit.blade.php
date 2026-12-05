<x-championship-page-layout :$championship>
    <x-slot name="title">
        {{ __('Edit promo code :code', ['code' => $promoCode->code]) }} - {{ $championship->title }}
    </x-slot>
    <x-slot name="actions">
        <x-button-link href="{{ route('championships.promo-codes.show', [$championship, $promoCode]) }}">
            {{ __('Back to promo code') }}
        </x-button-link>
    </x-slot>

    <x-validation-errors class="mb-4" />

    <form method="POST" action="{{ route('championships.promo-codes.update', [$championship, $promoCode]) }}">
        @csrf
        @method('PUT')

        <div class="md:grid md:grid-cols-3 md:gap-6">
            <x-section-title>
                <x-slot name="title">{{ __('Promo code') }} <span class="font-mono">{{ $promoCode->code }}</span></x-slot>
                <x-slot name="description">
                    {{ $promoCode->benefit() }} &middot; {{ $promoCode->status->label() }}
                </x-slot>
            </x-section-title>

            <div class="mt-5 md:mt-0 md:col-span-2">
                <div class="px-4 py-5 space-y-4">
                    <div>
                        <x-label for="notes" value="{{ __('Notes (optional)') }}" />
                        <p class="text-sm text-zinc-600">{{ __('Why the code is issued, e.g. a prize for last season\'s results. Only organizers see them.') }}</p>
                        <x-textarea id="notes" name="notes" class="mt-1 block w-full" rows="4" maxlength="1000">{{ old('notes', $promoCode->notes) }}</x-textarea>
                        <x-input-error for="notes" class="mt-2" />
                    </div>

                    <x-button type="submit">{{ __('Save') }}</x-button>
                </div>
            </div>
        </div>
    </form>
</x-championship-page-layout>
