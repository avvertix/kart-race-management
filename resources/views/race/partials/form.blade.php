<div class="md:grid md:grid-cols-3 md:gap-6">
    <x-section-title>
        <x-slot name="title">{{ __('Event period') }}</x-slot>
        <x-slot name="description">
            {{ __('When the race takes place.') }}
            {{ __('For single day event specify only the "start date".') }}
        </x-slot>
    </x-section-title>

    <div class="mt-5 md:mt-0 md:col-span-2">
        
            <div class="px-4 py-5">
                <div class="grid grid-cols-6 gap-6">
                    <div class="col-span-6 sm:col-span-4">
                        <x-label for="start" value="{{ __('Start date') }}*" />
                        <x-input id="start" type="date" name="start" class="mt-1 block w-full" required autofocus pattern="\d{4}-\d{2}-\d{2}"  :value="old('start', optional($race ?? null)->event_start_at?->toDateString())" />
                        <x-input-error for="start" class="mt-2" />
                    </div>
                    <div class="col-span-6 sm:col-span-4">
                        <x-label for="end" value="{{ __('End Date') }}" />
                        <x-input id="end" type="date" name="end" class="mt-1 block w-full" pattern="\d{4}-\d{2}-\d{2}" :value="old('end', optional($race ?? null)->event_end_at?->toDateString())" />
                        <x-input-error for="end" class="mt-2" />
                    </div>
                </div>
            </div>
    </div>
</div>

<x-section-border />

<div class="md:grid md:grid-cols-3 md:gap-6">
    <x-section-title>
        <x-slot name="title">{{ __('Details') }}</x-slot>
        <x-slot name="description">{{ __('The race details, like title and description.') }}</x-slot>
    </x-section-title>

    <div class="mt-5 md:mt-0 md:col-span-2">
        
            <div class="px-4 py-5">
                <div class="grid grid-cols-6 gap-6">
                    <div class="col-span-6 sm:col-span-4">
                        <x-label for="title" value="{{ __('Title') }}*" />
                        <x-input id="title" type="text" name="title" class="mt-1 block w-full" required autocomplete="title" :value="old('title', optional($race ?? null)->title)" />
                        <x-input-error for="title" class="mt-2" />
                    </div>
                    <div class="col-span-6 sm:col-span-4">
                        <x-label for="description" value="{{ __('Description') }}" />
                        <x-input id="description" type="text" name="description" class="mt-1 block w-full" autocomplete="description" :value="old('description', optional($race ?? null)->description)" />
                        <x-input-error for="description" class="mt-2" />
                    </div>
                    <div class="col-span-6 sm:col-span-4"
                         x-data="{ raceType: '{{ old('race_type', optional($race ?? null)->type?->value ?? '') }}' }"
                         @change.capture="$event.target.name === 'race_type' && (raceType = $event.target.value)">
                        <x-label for="race_type" value="{{ __('Race type') }}" />
                        <x-input-error for="race_type" class="mt-2" />
                        <x-options-selector :options="\App\Models\RaceType::class" id="race_type" name="race_type" class="mt-1" :value="old('race_type', optional($race ?? null)->type?->value ?? null)" />

                        <div x-show="raceType == '{{ \App\Models\RaceType::NATIONAL->value }}' || raceType == '{{ \App\Models\RaceType::INTERNATIONAL->value }}'"
                             x-cloak
                             class="mt-4">
                            <x-label value="{{ __('Zone regions') }}" />
                            <p class="text-zinc-600 text-sm mb-2">{{ __('Select the Italian regions that belong to this race zone. Participants residing outside these regions will be flagged as out of zone.') }}</p>
                            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-2">
                                @php $selectedRegions = old('zone_regions', optional($race ?? null)->zone_regions?->toArray() ?? []); @endphp
                                @foreach (\App\Enums\ItalianRegion::cases() as $region)
                                    <label class="flex items-center gap-2 cursor-pointer rounded-sm border border-zinc-200 px-3 py-2 hover:bg-zinc-50 has-checked:border-orange-400 has-checked:bg-orange-50">
                                        <input type="checkbox"
                                               name="zone_regions[]"
                                               value="{{ $region->value }}"
                                               @checked(in_array($region->value, $selectedRegions))
                                               class="rounded-sm border-zinc-300 text-orange-600 focus:ring-orange-300">
                                        <span class="text-sm text-zinc-700">{{ $region->label() }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <x-input-error for="zone_regions" class="mt-2" />
                            <x-input-error for="zone_regions.*" class="mt-1" />
                        </div>
                    </div>
                    <div class="col-span-6 sm:col-span-4">
                        <x-label for="participants_total_limit" value="{{ __('Maximum number of participants (leave blank for no limit)') }}" />
                        <x-input id="participants_total_limit" type="text" name="participants_total_limit" class="mt-1 block w-full" autocomplete="participants_total_limit"  :value="old('participants_total_limit', optional($race ?? null)->getTotalParticipantLimit())" />
                        <x-input-error for="participants_total_limit" class="mt-2" />
                    </div>
                </div>
            </div>
    </div>
</div>

<x-section-border />

<div class="md:grid md:grid-cols-3 md:gap-6">
    <x-section-title>
        <x-slot name="title">{{ __('Registration') }}</x-slot>
        <x-slot name="description">{{ __('Tune the registration opening period.') }}</x-slot>
    </x-section-title>

    <div class="mt-5 md:mt-0 md:col-span-2">
        
            <div class="px-4 py-5">
                <div class="grid grid-cols-6 gap-6">
                    <div class="col-span-6 sm:col-span-4">
                        <x-label for="registration_opens_at" value="{{ __('Open the registration at') }}" />
                        <x-input id="registration_opens_at" type="datetime-local" name="registration_opens_at" class="mt-1 block w-full" :value="old('registration_opens_at', optional($race ?? null)->registration_opens_at?->setTimezone(config('races.timezone'))->toDateTimeString())" />
                        <x-input-error for="registration_opens_at" class="mt-2" />
                    </div>

                    <div class="col-span-6 sm:col-span-4">
                        <x-label for="registration_closes_at" value="{{ __('Close the registration at') }}" />
                        <x-input id="registration_closes_at" type="datetime-local" name="registration_closes_at" class="mt-1 block w-full" :value="old('registration_closes_at', optional($race ?? null)->registration_closes_at?->setTimezone(config('races.timezone'))->toDateTimeString())" />
                        <x-input-error for="registration_closes_at" class="mt-2" />
                    </div>

                    <div class="col-span-6 sm:col-span-4">
                        <x-label for="registration_form" value="{{ __('Registration form') }}" />
                        <p class="text-zinc-600 text-sm">{{ __('Select the registration form to use for this race. Leave blank to use the championship setting or the default.') }}</p>
                        <flux:select name="registration_form" id="registration_form" class="mt-1 block w-full">
                            <option value="" @selected(old('registration_form', optional($race ?? null)->registration_form) === null)>{{ __('Use championship / default') }}</option>
                            @foreach (\App\Models\RegistrationForm::cases() as $form)
                                <option value="{{ $form->value }}" @selected(old('registration_form', optional($race ?? null)->registration_form?->value) === $form->value)>{{ ucfirst($form->value) }}</option>
                            @endforeach
                        </flux:select>
                        <x-input-error for="registration_form" class="mt-2" />
                    </div>
                    <div class="col-span-6 sm:col-span-4">
                        <x-label for="registration_price" value="{{ __('Race fee') }}" />
                        <p class="text-zinc-600 text-sm">{{ __('Fee paid by everyone registering for this race, whatever their category: it replaces the category and championship fees. Leave empty to use them. Use the decimal notation, e.g. for a cost of 80,00 € insert 8000.') }}</p>
                        <x-input id="registration_price" type="number" name="registration_price" :value="old('registration_price', optional($race ?? null)->registration_price)" class="mt-1 block w-full" min="0" step="1" />
                        <x-input-error for="registration_price" class="mt-2" />
                    </div>
                    @if ($championship->isBonusEnabled())
                        <div class="col-span-6 sm:col-span-4">
                            <x-label for="bonus_enabled" value="{{ __('Bonus') }}" />
                            <p class="text-zinc-600 text-sm">{{ __('Whether bonuses reduce the race fee of this race.') }}</p>
                            <flux:select name="bonus_enabled" id="bonus_enabled" class="mt-1 block w-full">
                                <option value="" @selected(old('bonus_enabled', optional($race ?? null)->bonus_enabled) !== false && old('bonus_enabled') !== 'false')>{{ __('Apply, as in the championship') }}</option>
                                <option value="false" @selected(old('bonus_enabled', optional($race ?? null)->bonus_enabled) === false || old('bonus_enabled') === 'false')>{{ __('Don\'t apply to this race') }}</option>
                            </flux:select>
                            <x-input-error for="bonus_enabled" class="mt-2" />
                        </div>
                    @endif
                    @if ($championship->entitlements_enabled)
                        @feature(\App\Features\LicencesAndEnrollments::class)
                            <div class="col-span-6 sm:col-span-4">
                                <x-label for="entitlements_enabled" value="{{ __('Promo codes and enrollment discounts') }}" />
                                <p class="text-zinc-600 text-sm">{{ __('Whether promo codes and enrollment discounts reduce the race fee of this race.') }}</p>
                                <flux:select name="entitlements_enabled" id="entitlements_enabled" class="mt-1 block w-full">
                                    <option value="" @selected(old('entitlements_enabled', optional($race ?? null)->entitlements_enabled) !== false && old('entitlements_enabled') !== 'false')>{{ __('Apply, as in the championship') }}</option>
                                    <option value="false" @selected(old('entitlements_enabled', optional($race ?? null)->entitlements_enabled) === false || old('entitlements_enabled') === 'false')>{{ __('Don\'t apply to this race') }}</option>
                                </flux:select>
                                <x-input-error for="entitlements_enabled" class="mt-2" />
                            </div>
                        @endfeature
                    @endif
                </div>
            </div>
    </div>
</div>

<x-section-border />

<div class="md:grid md:grid-cols-3 md:gap-6">
    <x-section-title>
        <x-slot name="title">{{ __('Track') }}</x-slot>
        <x-slot name="description">{{ __('The race track where the race takes place.') }}</x-slot>
    </x-section-title>

    <div class="mt-5 md:mt-0 md:col-span-2">
        
            <div class="px-4 py-5">
                <div class="grid grid-cols-6 gap-6">
                    <div class="col-span-6 sm:col-span-4">
                        <x-label for="track" value="{{ __('Track') }}*" />
                        <x-input id="track" type="text" name="track" class="mt-1 block w-full" required autocomplete="track" :value="old('track', optional($race ?? null)->track)" />
                        <x-input-error for="track" class="mt-2" />
                    </div>
                </div>
            </div>
    </div>
</div>


<x-section-border />

<div class="md:grid md:grid-cols-3 md:gap-6">
    <x-section-title>
        <x-slot name="title">{{ __('Hide race') }}</x-slot>
        <x-slot name="description">{{ __('Allow to hide the race from public listing even if registrations are open.') }}</x-slot>
    </x-section-title>

    <div class="mt-5 md:mt-0 md:col-span-2">
        
        <div class="px-4 py-5">
            <div class="grid grid-cols-6 gap-6">
                <div class="col-span-6 sm:col-span-4">
                    <label for="hidden" class="flex items-center">
                        <x-checkbox id="hidden" name="hidden" value="true" :checked="(optional($race ?? null)->hide)"/>
                        <span class="ml-2">{{ __('Hide the race from public listing') }}</span>
                        <x-input-error for="hidden" class="mt-2" />
                    </label>
                </div>
            </div>
        </div>
    </div>
</div>