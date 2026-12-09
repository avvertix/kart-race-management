{{--
    An enrollment in the list: the driver, payment and race number, and what is missing. It is confirmed on its own page.
    $item: the Enrollment
    $list: App\Support\EnrollmentList
--}}
@php
    $showsMissing = $item->status === \App\Enums\EnrollmentStatus::Submitted && $list->current !== \App\Enums\EnrollmentStep::Ready;
    $missing = $showsMissing ? $item->missingForConfirmation() : [];
@endphp
<li class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-6 gap-y-2 px-4 py-3 text-sm text-zinc-600 sm:px-6 xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)_minmax(0,1fr)_auto]">
    <div class="wrap-break-word max-xl:col-start-1">
        <p class="font-medium text-zinc-900">{{ $item->holder()?->fullName() ?? __('Holder not filled in yet') }}</p>
        @if ($item->licence)
            <p>{{ $item->licence->licenceTypeLabel() }} &middot; <span class="font-mono">{{ $item->licence->number }}</span></p>
            <p>{{ $item->licence->isVerifiedOrEmitted() ? $item->licence->source->label().' · '.__('Verified') : __('Not verified yet') }}</p>
        @else
            <p>{{ __('Waiting for the licence request') }}</p>
            @if ($item->licenceRequest)
                <p>{{ $item->licenceRequest->status->label() }}</p>
            @endif
        @endif
        @if ($item->competitorLicence)
            <p>{{ __('Competitor') }}: {{ $item->competitorLicence->holder->fullName() }}</p>
        @endif
    </div>
    <div class="max-xl:col-start-1">
        <p>
            {{ $item->payment_status->label() }}
            @if ($item->isOverdue())
                <span class="ml-1 rounded-sm bg-red-50 px-1.5 py-0.5 text-xs font-medium whitespace-nowrap text-red-700 ring-1 ring-red-600/20">{{ __('Overdue') }}</span>
            @endif
        </p>
        @if ($item->amount > 0 && $item->balance() > 0)
            <p class="tabular-nums">{{ __(':paid paid, :balance due', ['paid' => $item->currency->format($item->paidAmount()), 'balance' => $item->currency->format($item->balance())]) }}</p>
        @endif
        @foreach ($item->reservations->filter(fn ($reservation) => $reservation->status->holdsTheNumber()) as $reservation)
            <p>{{ __('Race number :bib', ['bib' => $reservation->bib]) }} &middot; {{ $reservation->status->label() }}</p>
        @endforeach
    </div>
    <div class="max-xl:col-start-1">
        <p class="tabular-nums">{{ __('Submitted on :date', ['date' => $item->created_at->locale(app()->currentLocale())->setTimezone(config('app.timezone'))->isoFormat('l HH:mm')]) }}</p>
        @if ($showsMissing && $missing === [])
            <p class="text-lime-700">{{ __('Ready to confirm') }}</p>
        @elseif ($missing !== [])
            <ul class="text-amber-800">
                @foreach ($missing as $reason)
                    <li>{{ $reason }}</li>
                @endforeach
            </ul>
        @endif
    </div>
    <div class="max-xl:col-start-2 max-xl:row-start-1">
        <a href="{{ route('enrollments.show', $item) }}" class="-mx-2 -my-3 inline-block px-2 py-3 font-medium text-orange-700 hover:text-orange-900">{{ __('Open') }}<span class="sr-only">, {{ $item->holder()?->fullName() }}</span></a>
    </div>
</li>
