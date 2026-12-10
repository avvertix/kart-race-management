<x-championship-settings-layout :$championship>
    <x-slot name="title">
        {{ __('Race registration') }} - {{ $championship->title }}
    </x-slot>

    <x-validation-errors class="mb-4" />

    <div class="md:grid md:grid-cols-3 md:gap-6">
        <x-section-title>
            <x-slot name="title">{{ __('Registration form') }}</x-slot>
            <x-slot name="description">
                {{ __('Choose the registration form to use for this championship. Leave blank to use the application default.') }}
            </x-slot>
        </x-section-title>

        <div class="mt-5 md:mt-0 md:col-span-2 px-4 py-5">
            <form method="POST" action="{{ route('championships.registration-form.update', $championship) }}">
                @csrf
                @method('PUT')

                <div class="mt-4">
                    <x-label for="registration_form" value="{{ __('Registration form') }}" />
                    <flux:select name="registration_form" id="registration_form" class="block mt-1 w-full">
                        <option value="" @selected(old('registration_form', $championship->registration_form) === null)>{{ __('Use default') }}</option>
                        @foreach (\App\Models\RegistrationForm::cases() as $form)
                            <option value="{{ $form->value }}" @selected(old('registration_form', $championship->registration_form?->value) === $form->value)>{{ ucfirst($form->value) }}</option>
                        @endforeach
                    </flux:select>
                    <x-input-error for="registration_form" class="mt-2" />
                </div>

                <div class="flex items-center justify-end mt-4">
                    <x-button class="ml-4" type="submit">
                        {{ __('Save') }}
                    </x-button>
                </div>
            </form>
        </div>
    </div>

    <x-section-border />

    <div class="md:grid md:grid-cols-3 md:gap-6">
        <x-section-title>
            <x-slot name="title">{{ __('BIB') }}</x-slot>
            <x-slot name="description">
                {{ __('Configure how BIB (race number) assignment is enforced across the championship.') }}
            </x-slot>
        </x-section-title>

        <div class="mt-5 md:mt-0 md:col-span-2 px-4 py-5">
            <form method="POST" action="{{ route('championships.bib-settings.update', $championship) }}">
                @csrf
                @method('PUT')

                <div class="mt-4">
                    <x-label for="allow_different_bibs" value="{{ __('Allow different BIBs for the same driver') }}" />
                    <p class="text-zinc-600 text-sm">{{ __('When enabled, a driver is allowed to register with a different BIB than the one already used elsewhere in the championship. When disabled, a driver must keep using the same BIB across all races of the championship.') }}</p>
                    <flux:select name="allow_different_bibs" id="allow_different_bibs" class="block mt-1 w-full">
                        <option value="false" @selected(old('allow_different_bibs', $championship->registration_settings->allow_different_bibs) == false)>{{ __('Disabled, all drivers must use the same BIB') }}</option>
                        <option value="true" @selected(old('allow_different_bibs', $championship->registration_settings->allow_different_bibs) == true)>{{ __('Enabled, different BIBs allowed') }}</option>
                    </flux:select>
                    <x-input-error for="allow_different_bibs" class="mt-2" />
                </div>

                <div class="mt-4">
                    <x-label for="shared_bib" value="{{ __('Shared BIB') }}" />
                    <p class="text-zinc-600 text-sm">{{ __('The BIB always assigned to the driver licences listed below, regardless of the BIB submitted at registration or used in previous races. These drivers may still not share a BIB with anyone else within the same race.') }}</p>
                    <x-input id="shared_bib" type="number" min="1" max="5000" class="block mt-1 w-full" name="shared_bib" :value="old('shared_bib', $championship->registration_settings->shared_bib)" />
                    <x-input-error for="shared_bib" class="mt-2" />
                </div>

                <div class="mt-4">
                    <x-label for="shared_bib_licences" value="{{ __('Shared BIB driver licences') }}" />
                    <p class="text-zinc-600 text-sm">{{ __('One driver licence number per line (or comma separated). Leave empty to disable this behaviour.') }}</p>
                    <textarea name="shared_bib_licences" id="shared_bib_licences" rows="4" class="block mt-1 w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-xs">{{ old('shared_bib_licences', implode("\n", $championship->registration_settings->shared_bib_licences)) }}</textarea>
                    <x-input-error for="shared_bib_licences" class="mt-2" />
                </div>

                <div class="flex items-center justify-end mt-4">
                    <x-button class="ml-4" type="submit">
                        {{ __('Save') }}
                    </x-button>
                </div>
            </form>
        </div>
    </div>

    <x-section-border />

    <livewire:wildcard-settings :championship="$championship" />
</x-championship-settings-layout>
