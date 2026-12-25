{{--
    The race number of the reviewed Enrollment in one row, the numbers the driver used before as chips, one click to use a
    free one, and the full grid in a dialog. Expects $enrollment, $review, $previousNumbers, $availability, $canPickNumber, and
    $keepableReservation, the number reserved with the licence number given in the request, if any.
--}}
@php
    $reservation = $review->reservation;
@endphp
<div class="space-y-3">
    <div class="flex flex-wrap items-center gap-2">
        @if ($reservation)
            <span class="text-2xl font-semibold tabular-nums text-zinc-900">{{ $reservation->bib }}</span>
            <span @class([
                'rounded-full px-2 text-xs font-medium',
                'bg-lime-100 text-lime-800' => $reservation->status === \App\Enums\BibReservationStatus::Confirmed,
                'bg-zinc-100 text-zinc-700' => $reservation->status !== \App\Enums\BibReservationStatus::Confirmed,
            ])>{{ $reservation->status->label() }}</span>
            @can('confirm', $reservation)
                <form method="POST" action="{{ route('bib-reservations.confirm', $reservation) }}">
                    @csrf
                    <input type="hidden" name="return" value="enrollment">
                    <x-secondary-button type="submit">{{ __('Confirm number :bib', ['bib' => $reservation->bib]) }}</x-secondary-button>
                </form>
            @endcan
        @else
            <span class="text-sm text-zinc-600">{{ __('No number picked yet.') }}</span>
        @endif
        @if ($canPickNumber)
            <button type="button" onclick="document.getElementById('race_number_dialog').showModal()" class="min-h-11 px-1 text-sm font-medium text-orange-700 hover:text-orange-900">{{ $reservation ? __('Change…') : __('Pick a number…') }}</button>
        @endif
    </div>
    @if ($reservation && $reservation->status !== \App\Enums\BibReservationStatus::Confirmed)
        <p class="text-sm text-zinc-600">{{ __('Confirm it on its own at any time, also before the payment; confirming the enrollment confirms it too.') }}</p>
    @endif
    <x-input-error for="bib" />

    @if ($keepableReservation && $canPickNumber)
        <form method="POST" action="{{ route('enrollments.race-number.update', $enrollment) }}" class="space-y-2 rounded-md border border-amber-400 bg-amber-50 p-3">
            @csrf
            @method('PUT')
            <input type="hidden" name="bib" value="{{ $keepableReservation->bib }}">
            <p class="text-sm text-amber-900">{{ __('Number :bib is reserved for :driver, with the last year\'s licence number given in the request. If this is the same driver, let them keep it.', ['bib' => $keepableReservation->bib, 'driver' => $keepableReservation->driver]) }}</p>
            <x-secondary-button type="submit">{{ __('Use number :bib', ['bib' => $keepableReservation->bib]) }}</x-secondary-button>
        </form>
    @endif

    <div class="space-y-2">
        <p class="text-sm text-zinc-600">{{ __('Previous numbers') }}</p>
        @if ($previousNumbers === [])
            <p class="text-sm text-zinc-600">{{ __('No numbers found in past championships.') }}</p>
        @else
            <ul class="flex flex-wrap gap-2">
                @foreach ($previousNumbers as $item)
                    @php
                        $isCurrent = $reservation?->bib === $item['bib'];
                        $canUse = $canPickNumber && ! $isCurrent && $availability->isFree($item['bib']);
                        $matches = $item['driver'].' · '.collect($item['matches'])->map->label()->join(', ');
                    @endphp
                    <li>
                        @if ($canUse)
                            <form method="POST" action="{{ route('enrollments.race-number.update', $enrollment) }}">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="bib" value="{{ $item['bib'] }}">
                                <button type="submit" title="{{ $matches }}" class="min-h-11 rounded-md border border-zinc-300 bg-white px-2.5 text-left text-sm hover:border-orange-400 focus:outline-none focus-visible:ring-3 focus-visible:ring-orange-300">
                                    <span class="sr-only">{{ __('Use number :bib', ['bib' => $item['bib']]) }}:</span>
                                    <span class="font-semibold tabular-nums">{{ $item['bib'] }}</span>
                                    <span class="text-zinc-600">&middot; {{ $item['championship'] }} &middot; {{ trans_choice(':count race|:count races', $item['races'], ['count' => $item['races']]) }}</span>
                                </button>
                            </form>
                        @else
                            <span title="{{ $matches }}" class="inline-flex min-h-11 items-center gap-1 rounded-md border border-zinc-200 bg-zinc-50 px-2.5 text-sm text-zinc-600">
                                <span class="font-semibold tabular-nums">{{ $item['bib'] }}</span>
                                &middot; {{ $item['championship'] }} &middot; {{ trans_choice(':count race|:count races', $item['races'], ['count' => $item['races']]) }}
                                @if ($isCurrent)
                                    &middot; {{ __('current') }}
                                @elseif ($canPickNumber)
                                    &middot; {{ __('taken') }}
                                @endif
                            </span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    @if ($canPickNumber)
        <dialog id="race_number_dialog" aria-labelledby="race_number_dialog_title" class="m-auto max-h-[90dvh] w-[min(48rem,calc(100vw-2rem))] rounded-lg bg-white p-0 shadow-xl backdrop:bg-zinc-900/40">
            <form method="POST" action="{{ route('enrollments.race-number.update', $enrollment) }}" class="space-y-4 p-5">
                @csrf
                @method('PUT')
                <h3 id="race_number_dialog_title" class="sr-only">{{ __('Race number') }}</h3>
                <x-race-number-picker :championship="$enrollment->championship" :enrollment="$enrollment" :show-holders="true" />
                <div class="flex justify-end gap-2 border-t border-zinc-200 pt-4">
                    <x-secondary-button type="button" onclick="this.closest('dialog').close()">{{ __('Cancel') }}</x-secondary-button>
                    <x-button type="submit">{{ __('Save race number') }}</x-button>
                </div>
            </form>
        </dialog>
    @endif
</div>
