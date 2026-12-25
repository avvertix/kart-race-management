{{--
    An enrollment in the list: the driver, then where the payment, race number and licence stand, each in its column. What
    the organizer can act on stands out, what is done is only a check. On a narrow list the columns stack with their names.
    $item: the Enrollment
    $list: App\Support\EnrollmentList
--}}
@php
    $isSubmitted = $item->status === \App\Enums\EnrollmentStatus::Submitted;
    $licence = $item->licence;
    $licenceProblems = $isSubmitted && $licence ? array_filter([
        $licence->role !== \App\Enums\LicenceRole::Driver ? __('Not a driver licence') : null,
        $licence->validity_year !== $item->championship->start_at->year ? __('Not valid in the championship year') : null,
        $item->isMissingCompetitor() ? __('Competitor missing') : null,
    ]) : [];
    $reservations = $item->reservations->filter(fn ($reservation) => $reservation->status->holdsTheNumber());
    $activity = $list->step ? null : \App\Support\EnrollmentActivity::latestOf($item);
    $date = ($activity->at ?? $item->created_at)->locale(app()->currentLocale())->setTimezone(config('app.timezone'));

    $cell = 'align-top @max-3xl:flex @max-3xl:gap-3 @max-3xl:py-1 @3xl:px-3 @3xl:py-3';
    $name = 'w-28 shrink-0 text-zinc-500 @3xl:hidden';
    $toDo = 'font-medium text-amber-800';
    $done = 'inline size-4 align-text-bottom text-lime-700';
@endphp
<tr class="@max-3xl:block @max-3xl:px-4 @max-3xl:py-3">
    <th scope="row" class="align-top font-medium wrap-anywhere @max-3xl:block @3xl:py-3 @3xl:pr-3 @3xl:pl-6">
        <a href="{{ route('enrollments.show', $item) }}" class="-my-3 inline-block py-3 text-zinc-900 underline decoration-zinc-300 underline-offset-4 hover:text-orange-900 hover:decoration-orange-700">{{ $item->holder()?->fullName() ?? __('Holder not filled in yet') }}</a>
        @if ($item->status !== $list->status && ! $isSubmitted)
            <span class="ml-1 rounded-sm bg-zinc-100 px-1.5 py-0.5 text-xs whitespace-nowrap text-zinc-700">{{ $item->status->label() }}</span>
        @endif
    </th>
    <td class="{{ $cell }}">
        <span class="{{ $name }}">{{ __('Payment') }}</span>
        <div>
            @if ($item->status->isActive() && ! $item->isPaymentSettled())
                @php
                    $paid = $item->paidAmount();
                    $paidOfTotal = __(':paid of :total paid', ['paid' => $item->currency->format($paid), 'total' => $item->currency->format($item->amount)]);
                @endphp
                <p class="tabular-nums">
                    {{ __(':amount to pay', ['amount' => $item->currency->format($item->balance())]) }}
                    @if ($item->isOverdue())
                        <span class="ml-1 rounded-sm bg-red-50 px-1.5 py-0.5 text-xs font-medium whitespace-nowrap text-red-700 ring-1 ring-red-600/20">{{ __('Overdue') }}</span>
                    @endif
                </p>
                <div role="meter" aria-label="{{ __('Payment') }}" aria-valuemin="0" aria-valuemax="{{ $item->amount }}" aria-valuenow="{{ min($paid, $item->amount) }}" aria-valuetext="{{ $paidOfTotal }}" title="{{ $paidOfTotal }}" class="my-1.5 h-1.5 w-28 overflow-hidden rounded-full bg-zinc-200">
                    <div class="h-full rounded-full bg-lime-700" style="width: {{ $item->amount > 0 ? min(100, round($paid / $item->amount * 100)) : 0 }}%"></div>
                </div>
                @if ($item->hasPaymentUnderReview())
                    <p class="{{ $toDo }}">{{ __('Proof to verify') }}</p>
                @elseif ($isSubmitted && $item->waitsForPaymentGoAhead())
                    <p class="{{ $toDo }}">{{ __('Waiting for your go-ahead') }}</p>
                @endif
            @elseif ($item->payment_status === \App\Enums\EnrollmentPaymentStatus::Paid)
                <p class="tabular-nums">{{ $item->currency->format($item->paidAmount()) }} <x-ri-check-double-line class="{{ $done }}" aria-hidden="true" /><span class="sr-only">{{ __('Paid') }}</span></p>
            @elseif ($item->paidAmount() > 0)
                <p class="tabular-nums">{{ __(':amount paid', ['amount' => $item->currency->format($item->paidAmount())]) }}</p>
            @else
                <span aria-hidden="true">&mdash;</span>
                @if ($item->status->isActive())
                    <span class="sr-only">{{ $item->payment_status->label() }}</span>
                @endif
            @endif
        </div>
    </td>
    <td class="{{ $cell }}">
        <span class="{{ $name }}">{{ __('Race number') }}</span>
        <div>
            @forelse ($reservations as $reservation)
                <p>
                    <span class="font-semibold tabular-nums text-zinc-900">{{ $reservation->bib }}</span>
                    @if ($reservation->status === \App\Enums\BibReservationStatus::Confirmed)
                        <x-ri-check-double-line class="{{ $done }}" aria-hidden="true" />
                    @endif
                    <span class="sr-only">{{ $reservation->status->label() }}</span>
                </p>
            @empty
                &mdash;
            @endforelse
        </div>
    </td>
    <td class="{{ $cell }}">
        <span class="{{ $name }}">{{ __('Licence') }}</span>
        <div class="min-w-0 wrap-break-word">
            @if ($licence)
                @unless ($licence->isVerifiedOrEmitted())
                    <p @class([$toDo => $isSubmitted])>{{ __('To verify') }}</p>
                @endunless
                <p>
                    {{ $licence->licenceTypeLabel() }} &middot; <span class="font-mono">{{ $licence->number }}</span>
                    @if ($licence->isVerifiedOrEmitted())
                        <x-ri-check-double-line class="{{ $done }}" aria-hidden="true" /><span class="sr-only">{{ __('Verified') }}</span>
                    @endif
                </p>
            @elseif ($item->licenceRequest)
                <p @class([
                    $toDo => $isSubmitted && $item->isLicenceAwaitingOrganizer(),
                    'font-medium text-red-700' => $isSubmitted && $item->needsLicence(),
                ])>{{ $item->licenceRequest->status->shortLabel() }}</p>
                @include('partials.first-licence-badge', ['licenceRequest' => $item->licenceRequest])
            @else
                <p>{{ __('No licence') }}</p>
            @endif
            @foreach ($licenceProblems as $problem)
                <p class="font-medium text-red-700">{{ $problem }}</p>
            @endforeach
        </div>
    </td>
    <td class="{{ $cell }} @3xl:pr-6">
        <span class="{{ $name }}">{{ $activity ? __('Latest activity') : __('Submitted on') }}</span>
        <div>
            @if ($activity)
                <p>{{ $activity->label }}</p>
            @endif
            <time datetime="{{ $date->toIso8601String() }}" title="{{ $date->isoFormat('l HH:mm') }}" class="tabular-nums">{{ $activity ? $date->diffForHumans() : $date->isoFormat('l HH:mm') }}</time>
        </div>
    </td>
</tr>
