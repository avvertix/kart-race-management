<x-app-layout>
    @php
        $timezone = config('races.timezone');
        $isOpen = $settings->isOpen();
        $formatDate = fn (\Carbon\CarbonInterface $value) => $value->setTimezone($timezone)->isoFormat('D MMMM YYYY, HH:mm');
        $closesSoon = $isOpen && $settings->closes_at !== null && now()->addDays(7)->greaterThan($settings->closes_at);
        $year = $championship->start_at->year;
        $showsForm = (auth()->user()?->hasVerifiedEmail() ?? false) && $isOpen;
        $pageUrl = route('public.championships.enrollment', $championship);
    @endphp

    <x-slot name="title">
        {{ __('Enroll in :championship', ['championship' => $championship->title]) }}
    </x-slot>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-zinc-800 leading-tight">{{ __(':championship enrollment', ['championship' => $championship->title]) }}</h2>
        @if ($isOpen && ! $closesSoon)
            <p class="text-sm text-zinc-600">{{ __('Open until :date', ['date' => $formatDate($settings->closes_at)]) }}</p>
        @endif
    </x-slot>

    <div class="pt-3 pb-12 px-4 sm:px-6 lg:px-8">
        <div class="grid gap-8 lg:grid-cols-3">
            <div class="lg:col-span-2 space-y-6">
                @include('partials.signed-in-with-code')

                @if ($championship->description)
                    <p class="max-w-prose text-zinc-700 whitespace-pre-line">{{ $championship->description }}</p>
                @endif

                @if ($closesSoon)
                    <p class="rounded-md border border-amber-300 bg-amber-50 px-4 py-3 font-medium text-amber-900" role="status">{{ __('Enrollment closes on :date', ['date' => $formatDate($settings->closes_at)]) }}</p>
                @elseif ($settings->opensLater())
                    <section class="rounded-md border border-zinc-200 bg-white p-4 space-y-1" role="status">
                        <p class="font-semibold text-zinc-900">{{ __('Enrollment opens on :date', ['date' => $formatDate($settings->opens_at)]) }}</p>
                        @if ($settings->closes_at)
                            <p class="text-sm text-zinc-600">{{ __('Until :date.', ['date' => $formatDate($settings->closes_at)]) }}</p>
                        @endif
                    </section>
                @elseif (! $isOpen)
                    <p class="rounded-md border border-zinc-200 bg-white px-4 py-3 font-semibold text-zinc-900" role="status">{{ __('Enrollment is closed') }}</p>
                @endif

                @auth
                    @if ($activeEnrollments->isNotEmpty() || $closedEnrollments->isNotEmpty())
                        <section class="space-y-2">
                            <h3 class="font-semibold text-zinc-900">{{ __('Your enrollments') }}</h3>
                            @if ($activeEnrollments->isNotEmpty())
                                <ul class="divide-y divide-zinc-200 rounded-md border border-zinc-200 bg-white">
                                    @foreach ($activeEnrollments as $item)
                                        @php
                                            $heldBib = $item->reservations->first(fn ($reservation) => $reservation->status->holdsTheNumber())?->bib;
                                        @endphp
                                        <li class="relative flex flex-wrap items-center justify-between gap-3 p-4 hover:bg-orange-50">
                                            <div class="min-w-0">
                                                <a href="{{ route('my-enrollments.show', $item) }}" class="font-medium text-zinc-900">
                                                    <span class="absolute inset-0"></span>{{ $item->driverName() }}
                                                </a>
                                                <p class="text-sm">@include('partials.enrollment-next-step', ['enrollment' => $item, 'progress' => $progress[$item->getKey()]])</p>
                                            </div>
                                            @if ($heldBib !== null)
                                                <span class="rounded-md bg-zinc-900 px-2 py-1 text-sm font-bold tabular-nums text-white"><span class="sr-only">{{ __('Race number') }}</span> {{ $heldBib }}</span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                            @if ($closedEnrollments->isNotEmpty())
                                <details class="rounded-md border border-zinc-200 bg-white">
                                    <summary class="flex min-h-11 cursor-pointer items-center px-4 text-sm font-medium text-zinc-700">{{ __('Withdrawn and rejected (:count)', ['count' => $closedEnrollments->count()]) }}</summary>
                                    <ul class="divide-y divide-zinc-200 border-t border-zinc-200">
                                        @foreach ($closedEnrollments as $item)
                                            <li class="relative flex flex-wrap items-center justify-between gap-3 px-4 py-2 hover:bg-orange-50">
                                                <a href="{{ route('my-enrollments.show', $item) }}" class="text-sm font-medium text-zinc-900">
                                                    <span class="absolute inset-0"></span>{{ $item->driverName() }}
                                                </a>
                                                <span class="text-sm text-zinc-600">{{ $item->status->label() }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </section>
                    @endif

                    @if ($showsForm)
                        @php
                            $collapsesForm = $activeEnrollments->isNotEmpty() && ! $errors->any() && old('subject') === null;
                        @endphp
                        <details @if (! $collapsesForm) open @endif @class(['group rounded-md border border-zinc-200 bg-white', '[&:not([open])]:border-dashed' => $activeEnrollments->isNotEmpty()])>
                        <summary @class(['flex min-h-11 cursor-pointer items-center px-4 font-medium text-orange-700 hover:text-orange-900', 'hidden' => $activeEnrollments->isEmpty()])>{{ __('Enroll another driver') }}</summary>
                        <form method="POST" action="{{ route('public.championships.enrollment.store', $championship) }}" class="space-y-6 p-4"
                            x-data="{
                                subjects: {{ Js::from($subjects) }},
                                paymentOptions: {{ Js::from($paymentOptions) }},
                                unavailableCategories: {{ Js::from($unavailableCategories) }},
                                subject: {{ Js::from(old('subject', '')) }},
                                hadLicence: {{ Js::from(old('had_licence', '')) }},
                                option: {{ Js::from(old('option', $paymentOptions->count() === 1 ? $paymentOptions->first()['value'] : '')) }},
                                get chosen() { return this.subjects.find((item) => item.value === this.subject) ?? null },
                                get isAnswered() { return this.chosen !== null && (! this.chosen.asksFirstLicence || this.hadLicence !== '') },
                                get isFirstLicence() { return this.chosen !== null && (this.chosen.asksFirstLicence ? this.hadLicence === 'no' : this.chosen.isFirstLicence) },
                                offered(item) { return item.categories.length === 0 || this.chosen?.category == null || item.categories.includes(this.chosen.category) },
                                get offeredOptions() { return this.paymentOptions.filter((item) => this.offered(item)) },
                                get hasNoOption() { return this.chosen !== null && this.offeredOptions.length === 0 },
                                get unavailable() { return this.unavailableCategories[this.chosen?.category] ?? null },
                                get payment() { return this.paymentOptions.find((item) => item.value === this.option && this.offered(item)) ?? (this.offeredOptions.length === 1 ? this.offeredOptions[0] : null) },
                                get needsCompetitor() { return this.chosen !== null && this.chosen.underage },
                                get showsNumber() { return this.chosen !== null && this.payment !== null && this.payment.grantsNumber },
                            }">
                            @csrf
                            @php
                                $card = 'flex min-h-11 cursor-pointer items-start gap-3 rounded-md border border-zinc-200 bg-white p-3 hover:border-orange-300 has-[:checked]:border-orange-400 has-[:checked]:bg-orange-50';
                                $radio = 'mt-0.5 border-zinc-300 text-orange-600 focus:ring-orange-300';
                                $groups = [
                                    'ready' => __('Ready to enroll'),
                                    'waiting' => __('Waiting for the licence'),
                                    'renewal' => __('Renew and enroll'),
                                    'other' => null,
                                ];
                                $showsGroups = $subjects->where('group', '!=', 'other')->pluck('group')->unique()->count() > 1;
                                $sections = $showsGroups
                                    ? collect($groups)->map(fn (?string $title, string $group) => ['title' => $title, 'items' => $subjects->where('group', $group)])->filter(fn (array $section) => $section['items']->isNotEmpty())
                                    : collect([['title' => null, 'items' => $subjects]]);
                            @endphp

                            <x-validation-errors />

                            <fieldset class="space-y-3">
                                <legend class="font-semibold text-zinc-900">{{ __('Driver') }}</legend>
                                <p class="max-w-prose text-sm text-zinc-600">{{ __('Enrolling needs the driver\'s :year licence. If they don\'t have it yet, you request or renew it with the enrollment, and the organizer confirms it once the licence is issued.', ['year' => $year]) }}</p>

                                @foreach ($sections as $section)
                                    <div class="space-y-2">
                                        @if ($section['title'])
                                            <p class="text-sm font-medium text-zinc-800">{{ $section['title'] }}</p>
                                        @endif
                                        <div class="grid gap-2 sm:grid-cols-2">
                                            @foreach ($section['items'] as $item)
                                                <label class="{{ $card }}">
                                                    <input type="radio" name="subject" value="{{ $item['value'] }}" x-model="subject" @checked(old('subject') === $item['value']) class="{{ $radio }}">
                                                    <span class="text-sm">
                                                        <span class="block font-medium text-zinc-900">{{ $item['name'] }}</span>
                                                        <span class="block text-zinc-600">{{ $item['detail'] }}</span>
                                                    </span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach

                                @if ($hasLicencesFromRaces)
                                    <p class="max-w-prose text-sm text-zinc-600">
                                        {{ __('Raced here before with a licence that is not listed? Add it to your account from your races, then renew it here.') }}
                                        <a href="{{ route('my-licences.index') }}" class="text-orange-600 hover:text-orange-900">{{ __('My licences') }}</a>
                                    </p>
                                @endif
                            </fieldset>

                            <div x-show="chosen?.asksFirstLicence" x-cloak>
                                <x-had-licence-question :year="$year" x-model="hadLicence" x-bind:disabled="! chosen?.asksFirstLicence" />
                            </div>

                            @if ($competitorLicences->isNotEmpty())
                                <div>
                                    <x-label for="competitor_licence" value="{{ __('Competitor') }}" />
                                    <select id="competitor_licence" name="competitor_licence" class="mt-1 rounded-md border-zinc-300 text-sm shadow-xs focus:border-orange-300 focus:ring-3 focus:ring-orange-200/50">
                                        <option value="">{{ __('No competitor') }}</option>
                                        @foreach ($competitorLicences as $competitor)
                                            <option value="{{ $competitor->ulid }}" @selected(old('competitor_licence') === $competitor->ulid) x-bind:hidden="subject === {{ Js::from('licence:'.$competitor->ulid) }}">{{ $competitor->holder->fullName() }} &middot; {{ $competitor->number }}</option>
                                        @endforeach
                                    </select>
                                    <p class="mt-1 text-sm text-zinc-600" x-show="needsCompetitor && !chosen.parentCompetitor" x-cloak>{{ __('Required for underage drivers.') }}</p>
                                    <p class="mt-1 max-w-prose text-sm text-zinc-600" x-show="needsCompetitor && chosen.parentCompetitor" x-cloak>{{ __('Optional: the parent or guardian entered in the licence request acts as competitor.') }}</p>
                                </div>
                            @elseif ($subjects->contains('underage', true))
                                <p class="text-sm text-zinc-600" x-show="needsCompetitor && !chosen.parentCompetitor" x-cloak>{{ __('The driver is underage: add the competitor\'s licence to your account first.') }} <a href="{{ route('my-licences.index') }}" class="text-orange-600 hover:text-orange-900">{{ __('My licences') }}</a></p>
                                <p class="max-w-prose text-sm text-zinc-600" x-show="needsCompetitor && chosen.parentCompetitor" x-cloak>{{ __('The driver is underage: the parent or guardian you enter in the licence request acts as competitor.') }}</p>
                            @endif

                            @if ($paymentOptions->isEmpty())
                                <p class="text-zinc-700">{{ __('Not available at the moment') }}</p>
                            @else
                            <fieldset class="space-y-3">
                                <legend class="font-semibold text-zinc-900">{{ __('What you are buying') }}</legend>
                                <div role="status">
                                    <p class="max-w-prose rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" x-show="unavailable" x-cloak>
                                        <span x-text="unavailable?.message"></span>
                                        @if (config('races.organizer.email'))
                                            <a class="font-medium underline hover:no-underline" x-bind:href="unavailable?.contactUrl">{{ __('Contact the organizer') }}</a>
                                        @else
                                            {{ __('Contact the organizer') }}.
                                        @endif
                                    </p>
                                </div>
                                <div class="grid gap-2 sm:grid-cols-2">
                                    @foreach ($paymentOptions as $option)
                                        @if ($paymentOptions->count() > 1)
                                            <label class="{{ $card }}" x-show="offered({{ Js::from($option) }})">
                                                <input type="radio" name="option" value="{{ $option['value'] }}" x-model="option" x-bind:disabled="!offered({{ Js::from($option) }})" @checked(old('option', '') === $option['value']) class="{{ $radio }}">
                                                @include('public-championship.partials.option', ['option' => $option])
                                            </label>
                                        @else
                                            <div class="rounded-md border border-zinc-200 p-3" x-bind:class="hasNoOption && 'opacity-60'">
                                                @include('public-championship.partials.option', ['option' => $option])
                                            </div>
                                        @endif
                                    @endforeach
                                </div>
                            </fieldset>
                            @endif

                            <p class="max-w-prose text-sm text-zinc-700" x-show="chosen?.kind === 'renewal' && payment !== null" x-cloak
                                x-text="payment?.coversRenewal ? {{ Js::from(__('The licence is included in the option: nothing more to pay for it.')) }} : {{ Js::from($renewalPrice ? __('The licence is not included: it is paid separately, :price.', ['price' => $renewalPrice]) : __('The licence is not included: it is paid separately.').' '.__('Contact the organizer for the price.')) }}"></p>

                            <p class="max-w-prose text-sm text-zinc-700" x-show="isFirstLicence && payment?.firstLicenceWaits" x-cloak>{{ __('You don\'t pay now: for a first licence the organizer gets in touch with you first, then opens the payment.') }}</p>

                            @if ($paymentOptions->contains('grantsNumber', true))
                                <div x-show="showsNumber" x-cloak class="space-y-2">
                                    <template x-if="chosen && chosen.heldBib">
                                        <p class="rounded-md border border-lime-300 bg-lime-50 p-2 text-sm text-lime-900" x-text="{{ Js::from(__('This licence already holds race number :bib. No need to pick another one.')) }}.replace(':bib', chosen.heldBib)"></p>
                                    </template>
                                    <div x-show="!chosen?.heldBib">
                                        <x-race-number-picker :championship="$championship" :show-held="false" />
                                    </div>
                                </div>
                            @endif

                            <div class="space-y-2 border-t border-zinc-200 pt-4" x-show="chosen" x-cloak aria-live="polite">
                                <p class="text-sm font-medium text-zinc-900">{{ __('Review') }}</p>
                                <p class="text-sm text-zinc-700" x-text="chosen ? chosen.label : ''"></p>
                                <p class="text-sm text-zinc-700" x-text="payment ? payment.label : ''"></p>
                            </div>

                            <div class="flex flex-wrap items-center gap-3">
                                <p class="order-last text-sm text-zinc-600" x-show="!isAnswered || payment === null" x-text="!chosen ? {{ Js::from(__('Choose the driver to enroll.')) }} : hasNoOption ? {{ Js::from(__('No enrollment option is available for this licence.')) }} : !isAnswered ? {{ Js::from(__('Say whether the driver had a licence last year.')) }} : {{ Js::from(__('Choose what you are buying.')) }}">{{ __('Choose the driver to enroll.') }}</p>

                                <input type="hidden" name="option" x-bind:value="payment ? payment.value : ''" x-bind:disabled="{{ $paymentOptions->count() > 1 ? 'true' : 'false' }}">

                                {{-- Disabled until complete: without loading="false", Flux shows its spinner on a disabled submit button. --}}
                                <x-button type="submit" :loading="false" x-bind:disabled="!isAnswered || payment === null">
                                    {{ __('Enroll') }}
                                </x-button>
                            </div>
                        </form>
                        </details>
                    @elseif ($isOpen)
                        <section class="max-w-md rounded-md border border-zinc-200 bg-white p-4">
                            <livewire:account-step :return-to="$pageUrl" />
                        </section>
                    @endif
                @else
                    @if ($isOpen)
                        <section class="space-y-3">
                            <p class="max-w-prose text-zinc-700">{{ __('You need the driver\'s :year licence, or you request it while enrolling: have their :previous licence number ready, if they had one.', ['year' => $year, 'previous' => $year - 1]) }}</p>
                            <div class="max-w-md rounded-md border border-zinc-200 bg-white p-4">
                                <livewire:account-step :return-to="$pageUrl" />
                            </div>
                        </section>
                    @endif
                @endauth
            </div>

            @unless ($showsForm)
                <aside>
                    <div class="rounded-md border border-zinc-200 bg-white p-4 space-y-3">
                        <h3 class="font-semibold text-zinc-900">{{ __('Enrollment options') }}</h3>
                        @forelse ($paymentOptions as $option)
                            <div class="border-t border-zinc-100 pt-3 first-of-type:border-t-0 first-of-type:pt-0">
                                @include('public-championship.partials.option', ['option' => $option])
                            </div>
                        @empty
                            <p class="text-zinc-700">{{ __('Not available at the moment') }}</p>
                        @endforelse
                    </div>
                </aside>
            @endunless
        </div>
    </div>
</x-app-layout>
