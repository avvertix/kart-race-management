{{--
    The Enrollments waiting for the Licence Request, and the one covering it: championship, status, payment and race
    number at a glance, with the way to their review. Expects $licenceRequest, $enrollments and $cardClass.
--}}
@use('App\Enums\BibReservationStatus')
@if ($enrollments->isNotEmpty())
    <section class="{{ $cardClass }}">
        <h3 class="font-semibold text-zinc-800">{{ $enrollments->count() === 1 ? __('Enrollment') : __('Enrollments') }}</h3>
        <ul class="divide-y divide-zinc-200">
            @foreach ($enrollments as $enrollment)
                @php
                    $reservation = $enrollment->reservations->first(fn ($reservation) => $reservation->status !== BibReservationStatus::Released);
                @endphp
                <li wire:key="enrollment-{{ $enrollment->getKey() }}" class="flex flex-wrap items-start gap-3 py-3 first:pt-0 last:pb-0">
                    <div class="min-w-0 flex-1 space-y-1 text-sm">
                        <p class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <span class="font-medium text-zinc-900">{{ $enrollment->championship->title }}</span>
                            <span class="rounded-full bg-zinc-100 px-2 text-xs font-medium text-zinc-700">{{ $enrollment->status->label() }}</span>
                            @if ($enrollment->getKey() === $licenceRequest->covering_enrollment_id)
                                <span class="rounded-full bg-sky-100 px-2 text-xs font-medium text-sky-800">{{ __('Covers this request') }}</span>
                            @endif
                        </p>
                        <p class="text-zinc-600">
                            {{ $enrollment->option?->title ?? __('Enrolled by the organizer') }}
                            &middot; <span class="tabular-nums">{{ $enrollment->amount === 0 ? __('Free') : $enrollment->currency->format($enrollment->amount) }}</span>
                            &middot; {{ $enrollment->payment_status->label() }}
                        </p>
                        @if ($reservation)
                            <p class="text-zinc-600">{{ __('Race number') }} <span class="font-semibold tabular-nums text-zinc-900">{{ $reservation->bib }}</span> &middot; {{ $reservation->status->label() }}</p>
                        @endif
                    </div>
                    @can('review', $enrollment::class)
                        <x-secondary-button-link href="{{ route('enrollments.show', $enrollment) }}">{{ __('Open the enrollment') }} &rarr;</x-secondary-button-link>
                    @endcan
                </li>
            @endforeach
        </ul>
    </section>
@endif
