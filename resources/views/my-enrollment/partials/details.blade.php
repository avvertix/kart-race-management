{{-- The facts of the Enrollment and what the driver can change: competitor, option, payments, withdrawal. Expects $enrollment, $progress, $unfinishedLicenceRequest, $options, $competitorLicences, $isPaymentTodo. --}}
<section class="space-y-4 rounded-md border border-zinc-200 bg-white p-4">
    <h3 class="font-semibold text-zinc-900">{{ __('Enrollment details') }}</h3>

    <dl class="grid gap-x-4 gap-y-3 text-sm sm:grid-cols-3">
        <dt class="text-zinc-500">{{ __('Driver') }}</dt>
        <dd class="sm:col-span-2 text-zinc-900">{{ $enrollment->driverName() }}</dd>

        <dt class="text-zinc-500">{{ __('Licence') }}</dt>
        <dd class="sm:col-span-2 text-zinc-900">
            @if ($enrollment->licence)
                {{ $enrollment->licence->licenceTypeLabel() }} &middot; <span class="font-mono">{{ $enrollment->licence->number }}</span>
            @elseif ($enrollment->licenceRequest && ! $enrollment->needsLicence())
                {{ collect([$enrollment->licenceRequest->licenceTypeLabel(), __('For :year', ['year' => $enrollment->licenceRequest->validity_year])])->filter()->join(' · ') }}
                @include('partials.first-licence-badge', ['licenceRequest' => $enrollment->licenceRequest])
                @if ($enrollment->licenceRequest->previous_licence_number)
                    <span class="block text-zinc-600">{{ __('Last year\'s licence number') }} <span class="font-mono text-zinc-900">{{ $enrollment->licenceRequest->previous_licence_number }}</span></span>
                @endif
            @else
                {{ __('Waiting for the licence request') }}
            @endif
        </dd>

        @if ($enrollment->competitorLicence || $enrollment->requiresCompetitor() || $competitorLicences->isNotEmpty())
            @php
                $competitorParent = $enrollment->competitorParent();
            @endphp
            <dt class="text-zinc-500" id="competitor">{{ __('Competitor') }}</dt>
            <dd class="sm:col-span-2 space-y-2 text-zinc-900">
                @if ($enrollment->competitorLicence)
                    <p>{{ $enrollment->competitorLicence->holder->fullName() }} &middot; <span class="font-mono">{{ $enrollment->competitorLicence->number }}</span></p>
                @elseif ($competitorParent && $enrollment->requiresCompetitor())
                    <p>
                        {{ $competitorParent->fullName() }}
                        @if ($competitorParent->licence_number)
                            &middot; <span class="font-mono">{{ $competitorParent->licence_number }}</span>
                        @endif
                        &middot; <span class="text-zinc-600">{{ __('parent or guardian, from the licence request') }}</span>
                    </p>
                @elseif ($enrollment->requiresCompetitor() && $enrollment->licence === null)
                    <p class="text-zinc-600">{{ __('The driver is underage: the parent or guardian you enter in the licence request acts as competitor.') }}</p>
                @elseif ($enrollment->requiresCompetitor())
                    <p class="text-amber-800">{{ __('The driver is underage: name the competitor before the organizer confirms.') }}</p>
                @endif
                @can('changeCompetitor', $enrollment)
                    @if ($competitorLicences->isNotEmpty())
                        <form method="POST" action="{{ route('my-enrollments.competitor.update', $enrollment) }}" class="flex flex-wrap items-end gap-2">
                            @csrf
                            @method('PUT')
                            <select name="competitor_licence" aria-label="{{ __('Competitor') }}" class="min-h-11 rounded-md border-zinc-300 text-base shadow-xs focus:border-orange-300 focus:ring-3 focus:ring-orange-200/50 sm:text-sm">
                                <option value="">{{ __('No competitor') }}</option>
                                @foreach ($competitorLicences as $competitor)
                                    <option value="{{ $competitor->ulid }}" @selected($enrollment->competitor_licence_id === $competitor->getKey())>{{ $competitor->holder->fullName() }} &middot; {{ $competitor->number }}</option>
                                @endforeach
                            </select>
                            <x-secondary-button type="submit">{{ __('Save competitor') }}</x-secondary-button>
                        </form>
                        <x-input-error for="competitor_licence" />
                    @elseif ($enrollment->isMissingCompetitor() && $enrollment->licence !== null)
                        <p class="text-zinc-600">{{ __('Add the competitor\'s licence to your account first.') }} <a href="{{ route('my-licences.index') }}" class="text-orange-700 hover:text-orange-900">{{ __('My licences') }}</a></p>
                    @endif
                @endcan
            </dd>
        @endif

        @if ($enrollment->option)
            <dt class="text-zinc-500">{{ __('Option') }}</dt>
            <dd class="sm:col-span-2 text-zinc-900">
                {{ $enrollment->option->title }} &middot; <span class="tabular-nums">{{ $enrollment->amount === 0 ? __('Free') : $enrollment->currency->format($enrollment->amount) }}</span>
                @if ($terms = $enrollment->paymentTermsLabel())
                    <span class="block text-zinc-600">{{ $terms }}</span>
                @endif
                @if ($enrollment->waitsForRaceFeeDiscount())
                    <span class="block text-zinc-600">{{ $enrollment->option->raceFeeDiscountNote() }}</span>
                @endif
            </dd>

            <dt class="text-zinc-500">{{ __('Payment') }}</dt>
            <dd class="sm:col-span-2 space-y-3 text-zinc-900">
                <span @class([
                    'inline-block rounded-full px-2 py-0.5 text-xs font-medium',
                    'bg-lime-100 text-lime-800' => $enrollment->payment_status->isSettled(),
                    'bg-amber-100 text-amber-800' => ! $enrollment->payment_status->isSettled(),
                ])>{{ $enrollment->status->isActive() && $enrollment->waitsForPaymentGoAhead() ? __('Payment not open yet') : $enrollment->payment_status->label() }}</span>
                @include('partials.enrollment-payment-records', ['enrollment' => $enrollment])
                @if ($enrollment->status->isActive())
                    @if (! $isPaymentTodo)
                        @can('pay', $enrollment)
                            @include('partials.enrollment-payment', ['enrollment' => $enrollment])
                        @endcan
                    @endif
                @elseif ($enrollment->payment_status === \App\Enums\EnrollmentPaymentStatus::PaymentSubmitted || $enrollment->paidAmount() > 0)
                    <p class="text-zinc-700">{{ __('For a refund, email the organizer.') }}</p>
                @endif
            </dd>
        @endif
    </dl>

    @if ($options->count() > 1)
        <div class="space-y-1 border-t border-zinc-200 pt-4">
            <form method="POST" action="{{ route('my-enrollments.option.update', $enrollment) }}" class="flex flex-wrap items-end gap-2">
                @csrf
                @method('PUT')
                <div>
                    <x-label for="option" value="{{ __('Switch to') }}" />
                    <select id="option" name="option" class="mt-1 min-h-11 rounded-md border-zinc-300 text-base shadow-xs focus:border-orange-300 focus:ring-3 focus:ring-orange-200/50 sm:text-sm">
                        @foreach ($options as $item)
                            <option value="{{ $item->ulid }}" @selected(old('option', $enrollment->option->ulid) === $item->ulid)>{{ $item->title }} &middot; {{ $item->amountLabel() }}</option>
                        @endforeach
                    </select>
                </div>
                <x-secondary-button type="submit">{{ __('Change option') }}</x-secondary-button>
            </form>
            <x-input-error for="option" />
            <p class="max-w-prose text-sm text-zinc-600">{{ __('You can change option until the enrollment is paid in full and enrollment closes: what you already paid counts towards the new one.') }}</p>
        </div>
    @endif

    @if ($enrollment->status === \App\Enums\EnrollmentStatus::Submitted && $enrollment->hasPaymentUnderReview())
        <p class="border-t border-zinc-200 pt-4 text-sm text-zinc-600">{{ __('You can withdraw once the organizer reviews your payment proof.') }}</p>
    @endif

    @can('withdraw', $enrollment)
        <div class="border-t border-zinc-200 pt-3" x-data="{ confirming: @js($errors->has('licence_request')) }">
            <button type="button" x-show="!confirming" @click="confirming = true; $nextTick(() => $refs.cancel.focus())" class="min-h-11 rounded-md text-sm font-medium text-red-700 hover:text-red-900 focus:outline-none focus-visible:ring-3 focus-visible:ring-red-200">
                {{ __('Withdraw the enrollment…') }}
            </button>
            <form method="POST" action="{{ route('my-enrollments.withdraw', $enrollment) }}" x-show="confirming" x-cloak class="max-w-prose space-y-3 rounded-md border border-red-200 bg-red-50 p-4" @keydown.escape="confirming = false">
                @csrf
                <p class="text-sm text-red-900">{{ __('Withdraw the enrollment? Until the first race only the organizer can bring it back, or turn what you paid into a promo code.') }}</p>
                @if ($unfinishedLicenceRequest)
                    <fieldset class="space-y-1 text-sm text-red-900">
                        <legend class="font-medium">{{ __('The licence request is not finished. What should happen to it?') }}</legend>
                        <label class="flex min-h-11 items-center gap-2">
                            <input type="radio" name="licence_request" value="keep" required @checked(old('licence_request') === 'keep') class="border-red-300 text-red-700 focus:ring-red-300">
                            {{ __('Keep it: I still need the licence') }}
                        </label>
                        <label class="flex min-h-11 items-center gap-2">
                            <input type="radio" name="licence_request" value="delete" required @checked(old('licence_request') === 'delete') class="border-red-300 text-red-700 focus:ring-red-300">
                            {{ __('Delete it, with the documents uploaded') }}
                        </label>
                        <x-input-error for="licence_request" />
                    </fieldset>
                @endif
                <div class="flex flex-wrap gap-2">
                    <x-danger-button type="submit">{{ __('Withdraw') }}</x-danger-button>
                    <x-secondary-button x-ref="cancel" @click="confirming = false">{{ __('Cancel') }}</x-secondary-button>
                </div>
            </form>
        </div>
    @endcan
</section>
