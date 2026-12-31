@use('App\Enums\LicenceRequestPaymentStatus')
@use('App\Enums\LicenceRequestSection')

@php
    $openChangeRequests = $licenceRequest->changeRequests->whereNull('resolved_at');
    $inputClass = 'mt-1 block w-full rounded-md border-zinc-300 text-base shadow-xs focus:border-orange-300 focus:ring-3 focus:ring-orange-200/50 sm:text-sm';

    $leads = [
        'licence' => __('The licence you need this year, and last year\'s if there was one.'),
        'holder' => __('The person the licence is for, as on their identity card.'),
        'parents' => __('The holder is underage: at least one parent or guardian is required.'),
        'documents' => __('Photos or PDFs, in any order: each one reaches the organizer as you upload it.'),
        'forms' => __('Download each form, sign it and upload it. The provider\'s own forms are to be filled in by hand.'),
    ];
@endphp

<ul class="divide-y divide-zinc-200">
    @if ($isJustHandedOver)
        <li class="bg-lime-50 px-4 py-3 text-sm text-lime-900" role="status">{{ __('The organizer can now see this request, and each document as you upload it. You can still change what you entered.') }}</li>
    @endif

    @foreach ($sections as $section)
        @php
            $isOpen = $openSection === $section->value;
            $state = $licenceRequest->sectionState($section);
            $kind = $section->documentKind();
        @endphp
        <li wire:key="section-{{ $section->value }}">
            <button type="button" wire:click="open('{{ $isOpen ? '' : $section->value }}')" wire:loading.delay.class="opacity-60" wire:target="open('{{ $isOpen ? '' : $section->value }}')" class="flex min-h-11 w-full items-start gap-3 px-4 py-3 text-left hover:bg-zinc-50 focus:outline-none focus-visible:ring-3 focus-visible:ring-inset focus-visible:ring-orange-300" aria-expanded="{{ $isOpen ? 'true' : 'false' }}">
                <x-checklist-icon :state="$state" />
                <span class="min-w-0 flex-1">
                    <span class="flex flex-wrap items-center gap-x-2 font-medium text-zinc-900">{{ $section->label() }} <x-checklist-state :state="$state" /></span>
                    <span class="block text-sm text-zinc-600">{{ $isOpen && $canEdit ? $leads[$section->value] : $this->sectionSummary($section) }}</span>
                </span>
                @if ($isOpen)
                    <x-ri-corner-right-up-fill class="mt-0.5 size-5 shrink-0 text-zinc-400" aria-hidden="true" />
                @else
                    <x-ri-corner-right-down-fill class="mt-0.5 size-5 shrink-0 text-zinc-400" aria-hidden="true" />
                @endif
            </button>

            @foreach ($openChangeRequests->where('section', $section) as $note)
                <p wire:key="note-{{ $note->getKey() }}" class="mx-4 mb-3 rounded-md bg-red-50 p-2 text-sm text-red-800 sm:ms-13" role="note"><span class="font-semibold">{{ __('Organizer') }}:</span> {{ $note->note }}</p>
            @endforeach

            @if ($isOpen)
                <div class="space-y-4 px-4 pb-4 sm:ps-13">
                    <x-input-error for="request" />

                    @if ($kind !== null)
                        @include('livewire.licence-request-form.uploads', ['items' => $kind === \App\Enums\LicenceDocumentKind::Upload ? $documents : $forms, 'isForm' => $kind === \App\Enums\LicenceDocumentKind::SignedForm])

                        @if ($canEdit)
                            <x-secondary-button type="button" wire:click="continue('{{ $section->value }}')">{{ __('Continue') }}</x-secondary-button>
                        @endif
                    @elseif (! $canEdit)
                        <p class="text-sm text-zinc-600">{{ __('Checked by the organizer: ask them for any change.') }}</p>
                    @else
                        @if ($section === LicenceRequestSection::Licence)
                            <div>
                                <x-had-licence-question :year="$licenceRequest->validity_year" wire:model.live="hadLicence" />
                                <x-input-error for="hadLicence" class="mt-1" />
                            </div>

                            @if (count($providers) > 1)
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-700">{{ __('Provider') }}*</legend>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        @foreach ($providers as $item)
                                            <label wire:key="provider-{{ $item->value }}" class="flex items-center gap-2 rounded-md border border-zinc-200 px-3 py-2 text-sm has-checked:border-orange-400 has-checked:bg-orange-50">
                                                <input type="radio" wire:model.live="provider" value="{{ $item->value }}" class="text-orange-600">
                                                {{ $item->label() }}
                                            </label>
                                        @endforeach
                                    </div>
                                    <x-input-error for="provider" class="mt-1" />
                                </fieldset>
                            @endif

                            @if ($provider !== '')
                                <div>
                                    <x-label for="licenceType" value="{{ __('Licence type') }}*" />
                                    <select id="licenceType" wire:model.live="licenceType" class="{{ $inputClass }}">
                                        <option value="">{{ __('Choose a licence type') }}</option>
                                        @if ($suggestedLicenceTypes->isNotEmpty() && $suggestedLicenceTypes->count() < $licenceTypes->count())
                                            <optgroup label="{{ __('Suggested: national') }}">
                                                @foreach ($suggestedLicenceTypes as $item)
                                                    <option value="{{ $item->code }}">{{ $item->name }}</option>
                                                @endforeach
                                            </optgroup>
                                            <optgroup label="{{ __('Other licences') }}">
                                                @foreach ($licenceTypes->diffUsing($suggestedLicenceTypes, fn ($type, $other) => $type->code <=> $other->code) as $item)
                                                    <option value="{{ $item->code }}">{{ $item->name }}</option>
                                                @endforeach
                                            </optgroup>
                                        @else
                                            @foreach ($licenceTypes as $item)
                                                <option value="{{ $item->code }}">{{ $item->name }}</option>
                                            @endforeach
                                        @endif
                                    </select>
                                    <p class="mt-1 text-sm text-zinc-500">{{ $hadLicence === 'no' ? __('A national licence is usually the right one to start with. The organizer checks it with you.') : __('The type of licence you are renewing.') }}</p>
                                    <x-input-error for="licenceType" class="mt-1" />
                                </div>

                                @if ($selectedLicenceType?->allowsCompetitor())
                                    <label class="flex items-start gap-2 text-sm">
                                        <input type="checkbox" wire:model="driverOnly" class="mt-0.5 rounded-sm border-zinc-300 text-orange-600">
                                        <span>{{ __('The licence is for the driver only') }}<span class="block text-zinc-500">{{ __('Leave it unchecked when the licence also covers the competitor.') }}</span></span>
                                    </label>
                                @endif

                                @if ($hadLicence === 'yes')
                                <div>
                                    <x-label for="previousLicenceNumber" :value="__('Last year\'s licence number').'*'" />
                                    <x-input id="previousLicenceNumber" type="text" wire:model="previousLicenceNumber" class="mt-1 block w-full" />
                                    <p class="mt-1 text-sm text-zinc-500">{{ __('As printed on the licence you are renewing.') }}</p>
                                    <x-input-error for="previousLicenceNumber" class="mt-1" />
                                </div>
                                @endif
                            @endif

                            <x-button type="button" wire:click="saveLicence" wire:loading.attr="disabled" wire:target="saveLicence">{{ __('Save and continue') }}</x-button>
                        @elseif ($section === LicenceRequestSection::Holder)
                            @include('livewire.licence-request-form.person-fields', ['prefix' => 'holder'])

                            <div class="space-y-3">
                                <p class="max-w-prose text-sm text-zinc-700">{{ __('By saving, you declare that these details and the documents you upload are true and belong to the driver.') }}</p>
                                <x-button type="button" wire:click="saveHolder" wire:loading.attr="disabled" wire:target="saveHolder">{{ __('Save and continue') }}</x-button>
                            </div>
                        @elseif ($section === LicenceRequestSection::Parents)
                            <x-input-error for="parents" />

                            @foreach ($parents as $parentIndex => $parent)
                                <div wire:key="parent-{{ $parentIndex }}" class="space-y-3">
                                    <div class="flex items-center gap-2">
                                        <h3 class="flex-1 font-semibold text-zinc-800">
                                            {{ __('Parent or guardian :number', ['number' => $parentIndex + 1]) }}
                                            @if ($parentIndex > 0)
                                                <span class="font-normal text-zinc-500">({{ __('optional') }})</span>
                                            @endif
                                        </h3>
                                        @if ($parentIndex > 0)
                                            <button type="button" wire:click="removeParent({{ $parentIndex }})" class="text-sm text-red-600 hover:text-red-900">{{ __('Remove') }}</button>
                                        @endif
                                    </div>
                                    @include('livewire.licence-request-form.person-fields', ['prefix' => "parents.{$parentIndex}"])
                                    <div>
                                        <x-label for="parents_{{ $parentIndex }}_licence_number" value="{{ __('Licence number') }}" />
                                        <x-input id="parents_{{ $parentIndex }}_licence_number" type="text" wire:model="parents.{{ $parentIndex }}.licence_number" class="mt-1 block w-full" />
                                        <p class="mt-1 text-sm text-zinc-500">{{ __('The parent or guardian\'s own licence. Leave it empty if they have none.') }}</p>
                                        <x-input-error for="parents.{{ $parentIndex }}.licence_number" class="mt-1" />
                                    </div>
                                </div>
                            @endforeach

                            @if (count($parents) < 2)
                                <x-secondary-button type="button" wire:click="addParent">
                                    {{ count($parents) === 0 ? __('Add a parent or guardian') : __('Add a second parent or guardian') }}
                                </x-secondary-button>
                            @endif

                            <div>
                                <x-button type="button" wire:click="saveParents" wire:loading.attr="disabled" wire:target="saveParents">{{ __('Save and continue') }}</x-button>
                            </div>
                        @endif
                    @endif
                </div>
            @endif
        </li>
    @endforeach

    @if ($canEdit && $licenceRequest->payment_status === LicenceRequestPaymentStatus::AwaitingPrice)
        <li class="px-4 py-3 text-sm text-zinc-600">
            @if ($renewalPrice !== null)
                {{ __('The renewal costs :price.', ['price' => $renewalPrice]) }}
            @else
                {{ __('Contact the organizer for the price.') }}
            @endif
            {{ __('You pay the licence once the organizer has checked everything and set the amount.') }}
        </li>
    @endif
</ul>
