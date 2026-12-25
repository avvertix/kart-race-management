{{-- The Enrollments waiting for a Licence Request, with the payment they still need, linked to their page. Expects $licenceRequest. --}}
@php
    $waitingEnrollments = $licenceRequest->enrollments()->active()->with(['championship', 'option.championship', 'licenceRequest', 'payments'])->get();
@endphp
@if ($waitingEnrollments->isNotEmpty())
    <div class="rounded-md border border-sky-200 bg-sky-50 p-3 text-sm text-sky-900 space-y-1">
        @foreach ($waitingEnrollments as $waitingEnrollment)
            <p>
                @if (! $waitingEnrollment->isPaymentSettled() && ! $waitingEnrollment->hasPaymentUnderReview() && ! $waitingEnrollment->isDepositPaid() && ! $waitingEnrollment->waitsForPaymentGoAhead())
                    {{ __('The enrollment in :championship waits for this request, and for its payment.', ['championship' => $waitingEnrollment->championship->title]) }}
                    <a href="{{ route('my-enrollments.show', $waitingEnrollment) }}" class="font-medium underline">{{ __('Pay the enrollment') }}</a>
                @else
                    {{ __('The enrollment in :championship waits for this request.', ['championship' => $waitingEnrollment->championship->title]) }}
                    <a href="{{ route('my-enrollments.show', $waitingEnrollment) }}" class="font-medium underline">{{ __('View the enrollment') }}</a>
                @endif
            </p>
        @endforeach
    </div>
@endif
