{{--
    The organizer reviews an Enrollment: the facts in cards on the left, and a sticky panel on the right with the status,
    the checklist toward confirmation, the next step and the closing actions.
--}}
@use('App\Enums\EnrollmentStatus')
@php
    $championship = $enrollment->championship;
    $isSubmitted = $enrollment->status === EnrollmentStatus::Submitted;
    $next = collect($review->checklist)->firstWhere('key', $review->nextStep);
    $card = 'scroll-mt-4 space-y-3 rounded-md border border-zinc-200 bg-white p-4';
    $dotClasses = ['done' => 'bg-lime-600', 'current' => 'bg-orange-600', 'waiting' => 'bg-zinc-300'];
@endphp

<x-championship-page-layout :$championship>
    <x-slot name="title">
        {{ $enrollment->holder()?->fullName() }} - {{ __('Enrollments') }} - {{ $championship->title }}
    </x-slot>
    <x-slot name="actions">
        <x-button-link href="{{ $backUrl }}">
            {{ __('Back to the enrollments') }}
        </x-button-link>
    </x-slot>

    <x-validation-errors class="mb-4" />

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-4">
            <section class="{{ $card }}">
                <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                    <h2 class="text-2xl font-bold text-zinc-900">{{ $enrollment->holder()?->fullName() }}</h2>
                    <p class="text-sm text-zinc-600">{{ __('Submitted by') }} {{ $enrollment->user?->name ?? __('Deleted account') }} &middot; <x-time :value="$enrollment->created_at" /></p>
                </div>
            </section>

            <section id="licence" class="{{ $card }}">
                <h3 class="font-semibold text-zinc-800">{{ __('Licence') }}</h3>
                @include('enrollment.partials.review-licence')
                <div id="competitor" class="scroll-mt-4 space-y-1 border-t border-zinc-200 pt-3">
                    <h4 class="text-sm font-medium text-zinc-700">{{ __('Competitor') }}</h4>
                    @include('enrollment.partials.review-competitor')
                </div>
            </section>

            <section id="payment" class="{{ $card }}">
                <h3 class="font-semibold text-zinc-800">{{ __('Payment') }}</h3>
                @include('enrollment.partials.review-payment')
            </section>

            <section id="race-number" class="{{ $card }}">
                <h3 class="font-semibold text-zinc-800">{{ __('Race number') }}</h3>
                @include('enrollment.partials.review-race-number')
            </section>
        </div>

        <aside class="min-w-0 lg:sticky lg:top-4 lg:self-start">
            <section class="space-y-4 rounded-md border border-zinc-200 bg-white p-4" aria-label="{{ __('Next step') }}">
                <div class="space-y-1">
                    <span class="inline-block rounded-full bg-zinc-100 px-2.5 py-0.5 text-sm font-medium text-zinc-700">{{ $enrollment->status->label() }}</span>
                    @if ($enrollment->confirmed_at)
                        <p class="text-sm text-zinc-600"><x-time :value="$enrollment->confirmed_at" /></p>
                    @endif
                    @if ($enrollment->rejection_reason)
                        <p class="text-sm text-zinc-700"><span class="font-medium">{{ __('Rejection reason') }}:</span> {{ $enrollment->rejection_reason }}</p>
                    @endif
                </div>

                @if ($isSubmitted)
                    <ul class="space-y-1">
                        @foreach ($review->checklist as $item)
                            <li>
                                <a href="#{{ $item['key'] }}" class="flex min-h-11 items-start gap-2 rounded-sm px-1 py-1 hover:bg-zinc-50">
                                    <span class="mt-1.5 size-2.5 shrink-0 rounded-full {{ $dotClasses[$item['state']] }}" aria-hidden="true"></span>
                                    <span class="text-sm">
                                        <span class="block font-medium text-zinc-900">{{ $item['label'] }}</span>
                                        <span class="block text-zinc-600">{{ $item['detail'] }}</span>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>

                    <div class="space-y-2 border-t border-zinc-200 pt-4">
                        @if ($missing === [])
                            <form method="POST" action="{{ route('enrollments.confirm', $enrollment) }}">
                                @csrf
                                <x-button type="submit" class="w-full justify-center">{{ __('Confirm enrollment') }}</x-button>
                            </form>
                        @else
                            <p class="text-sm font-medium text-zinc-900">{{ __('Not ready to confirm') }}</p>
                            <ul class="list-disc space-y-0.5 pl-5 text-sm text-zinc-600">
                                @foreach ($missing as $reason)
                                    <li>{{ $reason }}</li>
                                @endforeach
                            </ul>
                            @if ($next !== null && $next['key'] === 'licence' && $review->licenceRequest !== null && $enrollment->licenceRequest->status !== \App\Enums\LicenceRequestStatus::Draft && auth()->user()->can('review', $enrollment->licenceRequest))
                                <x-button-link href="{{ route('licence-request-reviews.show', $enrollment->licenceRequest) }}" class="w-full justify-center">{{ __('Open the licence review') }} &rarr;</x-button-link>
                            @elseif ($next !== null)
                                <x-secondary-button-link href="#{{ $next['key'] }}" class="w-full justify-center">{{ __('Go to :step', ['step' => mb_strtolower($next['label'])]) }}</x-secondary-button-link>
                            @endif
                        @endif
                    </div>
                @endif

                @if ($isSubmitted || $enrollment->canBeBroughtBack() || $enrollment->canBeCredited() || $enrollment->creditPromoCode)
                    <div class="space-y-2 border-t border-zinc-200 pt-4">
                        @include('enrollment.partials.review-closing')
                    </div>
                @endif
            </section>
        </aside>
    </div>
</x-championship-page-layout>
