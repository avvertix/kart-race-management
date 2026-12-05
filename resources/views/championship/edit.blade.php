<x-championship-page-layout :$championship>
    <x-slot name="title">
        {{ $championship->title }} - {{ __('Edit championship') }}
    </x-slot>
    <x-slot name="actions">
        <x-button-link href="{{ route('championships.show', $championship) }}">
            {{ __('Back to championship') }}
        </x-button-link>
    </x-slot>

    <div class="py-6">
        <div>

        <x-validation-errors class="mb-4" />

        <div class="md:grid md:grid-cols-3 md:gap-6">
            <x-section-title>
                <x-slot name="title">{{ __('Championship details') }}</x-slot>
                <x-slot name="description">
                    
                </x-slot>
            </x-section-title>

            <div class="mt-5 md:mt-0 md:col-span-2">

                <form method="POST" action="{{ route('championships.update', $championship) }}">
                    @method('PUT')
                    @csrf

                    @include('championship.partials.form')

                    <div class="flex items-center justify-end mt-4">
                        <x-button class="ml-4">
                            {{ __('Save') }}
                        </x-button>
                    </div>
                </form>
            </div>
        </div>

        <x-section-border />
               
        <div class="md:grid md:grid-cols-3 md:gap-6">
            <x-section-title>
                <x-slot name="title">{{ __('Banner') }}</x-slot>
                <x-slot name="description">
                    {{ __('The championship banner image') }}
                </x-slot>
            </x-section-title>

            <div class="mt-5 md:mt-0 md:col-span-2">

                <div>
                
                    @if ($championship->banner_path)
                        <img src="{{ route('championships.banner.index', $championship) }}" >

                        <form method="POST" action="{{ route('championships.banner.destroy', $championship) }}">
                            @method('DELETE')
                            @csrf

                            <div class="flex items-center justify-end mt-4">
                                <x-danger-button type="submit" class="ml-4">
                                    {{ __('Remove banner') }}
                                </x-danger-button>
                            </div>
                        </form>

                        <x-section-border />
                    @endif
                
                </div>

                <form method="POST" enctype="multipart/form-data" action="{{ route('championships.banner.store', $championship) }}">
                    @csrf

                    <div>
                        <x-label for="banner" value="{{ __('Banner image') }}" />
                        <p class="text-zinc-600 text-sm">{{ __('Image file (jpg, png). Maximum 1200x600 pixels or 10 MB.') }}</p>
                        <x-input-error for="banner" />
                        <x-input id="banner" class="block mt-1 w-full" type="file" name="banner" />
                    </div>

                    <div class="flex items-center justify-end mt-4">
                        <x-button class="ml-4">
                            {{ __('Save') }}
                        </x-button>
                    </div>
                </form>
            </div>
        </div>

        <x-section-border />

        <div class="md:grid md:grid-cols-3 md:gap-6">
            <x-section-title>
                <x-slot name="title">{{ __('Cost and payment') }}</x-slot>
                <x-slot name="description">
                    {{ __('The race registration cost and how to make payments.') }}
                </x-slot>
            </x-section-title>

            <div class="mt-5 md:mt-0 md:col-span-2">
                <form method="POST" action="{{ route('championships.payment.update', $championship) }}">
                    @csrf
                    @method('PUT')

                    <div class="mt-4">
                        <x-label for="registration_price" value="{{ __('Race participation price') }}" />
                        <p class="text-zinc-600 text-sm">{{ __('Insert the cost of each race registration. Use the decimal notation, e.g. for a cost of 80,00 € insert 8000.') }}</p>
                        <x-input id="registration_price" class="block mt-1 w-full" type="number" name="registration_price" :value="old('registration_price', optional($championship ?? null)->registration_price ?? config('races.price'))" />
                    </div>

                    <div class="mt-4">
                        <x-label for="bank" value="{{ __('Bank name') }}" />
                        <x-input id="bank" class="block mt-1 w-full" type="text" name="bank" :value="old('bank', optional($championship->payment ?? null)->bank_name ?? config('races.organizer.bank'))" />
                    </div>

                    <div class="mt-4">
                        <x-label for="bank_account" value="{{ __('Bank account') }}" />
                        <x-input id="bank_account" class="block mt-1 w-full" type="text" name="bank_account" :value="old('bank_account', optional($championship->payment ?? null)->bank_account ?? config('races.organizer.bank_account'))" />
                    </div>

                    <div class="mt-4">
                        <x-label for="bank_holder" value="{{ __('Bank account holder') }}" />
                        <x-input id="bank_holder" class="block mt-1 w-full" type="text" name="bank_holder" :value="old('bank_holder', optional($championship->payment ?? null)->bank_holder ?? config('races.organizer.bank_holder'))" />
                    </div>

                    <div class="flex items-center justify-end mt-4">
                        <x-button class="ml-4">
                            {{ __('Save') }}
                        </x-button>
                    </div>
                </form>
            </div>
        </div>
        
        <x-section-border />

        @feature(\App\Features\LicencesAndEnrollments::class)
            <div class="md:grid md:grid-cols-3 md:gap-6">
                <x-section-title>
                    <x-slot name="title">{{ __('Promo codes and enrollment discounts') }}</x-slot>
                    <x-slot name="description">
                        {{ __('Let promo codes and the race fee discounts of enrollment options reduce the race fees. A championship uses either these or bonuses: disable bonuses first. Each race can opt out.') }}
                    </x-slot>
                </x-section-title>

                <div class="mt-5 md:mt-0 md:col-span-2">
                    <form method="POST" action="{{ route('championships.entitlement-settings.update', $championship) }}" class="px-4 py-5 space-y-4">
                        @csrf
                        @method('PUT')

                        <label class="flex items-start gap-3">
                            <x-checkbox name="entitlements_enabled" value="1" :checked="old('entitlements_enabled', $championship->entitlements_enabled)" />
                            <span class="text-sm font-medium text-zinc-900">{{ __('Promo codes and enrollment discounts reduce race fees') }}</span>
                        </label>
                        <x-input-error for="entitlements_enabled" class="mt-2" />

                        <x-button type="submit">{{ __('Save') }}</x-button>
                    </form>
                </div>
            </div>

            <x-section-border />
        @endfeature

        <div class="md:grid md:grid-cols-3 md:gap-6">
            <x-section-title>
                <x-slot name="title">{{ __('Bonus') }}</x-slot>
                <x-slot name="description">
                    {{ __('The organizer might issue bonus or discounts for racers. Here you can configure the behavior of each bonus type.') }}
                </x-slot>
            </x-section-title>

            <div class="mt-5 md:mt-0 md:col-span-2">
                @feature(\App\Features\LicencesAndEnrollments::class)
                    <flux:callout variant="warning" icon="exclamation-triangle" class="mb-4" :heading="__('Bonuses are discouraged')" :text="__('Bonuses are the legacy way to discount race fees and are kept only for existing championships. Use promo codes instead: they are claimed for one licence, so they don\'t depend on how the licence number or fiscal code is typed.')" />
                @endfeature

                <form method="POST" action="{{ route('championships.bonus-settings.update', $championship) }}">
                    @csrf
                    @method('PUT')

                    <div class="mt-4">
                        <x-label for="bonus_mode" value="{{ __('Bonus mode') }}" />
                        <p class="text-zinc-600 text-sm">{{ __('Select how bonuses should be managed for this championship.') }}</p>
                        <flux:select name="bonus_mode" id="bonus_mode" class="block mt-1 w-full">
                            @foreach (\App\Models\BonusMode::cases() as $mode)
                                <option value="{{ $mode->value }}" @selected(old('bonus_mode', optional($championship ?? null)->bonuses->bonus_mode) === $mode)>
                                    {{ $mode->localizedName() }}
                                </option>
                            @endforeach
                        </flux:select>
                        <p class="text-zinc-600 text-sm mt-2">
                            @foreach (\App\Models\BonusMode::cases() as $mode)
                                <span x-show="$el.closest('form').querySelector('#bonus_mode').value == '{{ $mode->value }}'">
                                    {{ $mode->description() }}
                                </span>
                            @endforeach
                        </p>
                        <x-input-error for="bonus_mode" class="mt-2" />
                    </div>

                    <div class="mt-4" x-data="{ mode: '{{ old('bonus_mode', optional($championship ?? null)->bonuses->bonus_mode?->value ?? \App\Models\BonusMode::CREDIT->value) }}' }" x-init="$watch('mode', value => mode = value)">
                        <div x-show="mode == '{{ \App\Models\BonusMode::CREDIT->value }}'">
                            <x-label for="fixed_bonus_amount" value="{{ __('Bonus discount (in Euro)') }}" />
                            <p class="text-zinc-600 text-sm">{{ __('Insert the amount of discount, in Euro, that each bonus grants to the racer. This amount will be deduced from the registration fee. Use the decimal notation, e.g. for a cost of 80,00 € insert 8000.') }}</p>
                            <x-input id="fixed_bonus_amount" class="block mt-1 w-full" type="number" name="fixed_bonus_amount" :value="old('fixed_bonus_amount', optional($championship ?? null)->bonuses->fixed_bonus_amount ?? config('races.bonus_amount'))" />
                            <x-input-error for="fixed_bonus_amount" class="mt-2" />
                        </div>
                    </div>

                    <script>
                        document.getElementById('bonus_mode')?.addEventListener('change', function(e) {
                            const form = e.target.closest('form');
                            const modeElements = form.querySelectorAll('[x-data]');
                            modeElements.forEach(el => {
                                if (el.__x) {
                                    el.__x.$data.mode = e.target.value;
                                }
                            });
                        });
                    </script>

                    <div class="mt-4">
                        <x-label for="bonus_enabled_championship" value="{{ __('Bonus enabled') }}" />
                        <p class="text-zinc-600 text-sm">{{ __('Control bonus usage for races in this championship. Individual races can override this setting.') }}</p>
                        <flux:select name="bonus_enabled" id="bonus_enabled_championship" class="block mt-1 w-full">
                            <option value="" @selected(blank(old('bonus_enabled', $championship->bonus_enabled)))>{{ __('Use default (enabled)') }}</option>
                            <option value="true" @selected(old('bonus_enabled', $championship->bonus_enabled) === true)>{{ __('Enabled') }}</option>
                            <option value="false" @selected(old('bonus_enabled', $championship->bonus_enabled) === false)>{{ __('Disabled') }}</option>
                        </flux:select>
                        <x-input-error for="bonus_enabled" class="mt-2" />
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

        <x-section-border />

        <div class="md:grid md:grid-cols-3 md:gap-6">
            <x-section-title>
                <x-slot name="title">{{ __('Registration form') }}</x-slot>
                <x-slot name="description">
                    {{ __('Choose the registration form to use for this championship. Leave blank to use the application default.') }}
                </x-slot>
            </x-section-title>

            <div class="mt-5 md:mt-0 md:col-span-2">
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

            <div class="mt-5 md:mt-0 md:col-span-2">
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

        </div>
    </div>
</x-championship-page-layout>
