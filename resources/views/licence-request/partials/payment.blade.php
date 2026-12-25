{{-- How the Licence Request is paid: what to pay with the proof upload, or how the payment stands. Expects $licenceRequest. --}}
@use('App\Enums\LicenceRequestPaymentStatus')
@use('App\Models\PaymentChannelType')

@switch ($licenceRequest->payment_status)
    @case (LicenceRequestPaymentStatus::AwaitingPrice)
        <p class="text-sm text-zinc-600">{{ __('The organizer sets the amount after checking your request. You can pay once it is set.') }}</p>
        @break

    @case (LicenceRequestPaymentStatus::AwaitingPayment)
        @can('pay', $licenceRequest)
            <div class="space-y-2 text-sm">
                <p>{{ __('Pay by bank transfer to:') }}</p>
                <p class="rounded-sm border border-zinc-200 bg-zinc-50 p-2">
                    {{ config('races.organizer.bank_holder') }}
                    <br>{{ config('races.organizer.bank') }}
                    <br><span class="font-mono select-all break-all">{{ config('races.organizer.bank_account') }}</span>
                </p>
                <p>{{ __('Use the following text as the bank transfer reason:') }} <span class="font-mono select-all break-all">{{ $licenceRequest->ulid }}</span></p>
                <p class="text-zinc-600">{{ __('You can also pay by cash or credit card at the organizer\'s office.') }}</p>

                @include('partials.payment-proof-upload', [
                    'action' => route('licence-requests.payment.store', $licenceRequest),
                    'replacesRejected' => $licenceRequest->latestPayment !== null,
                ])
            </div>
        @endcan
        @break

    @case (LicenceRequestPaymentStatus::PaymentSubmitted)
        <p class="text-sm text-zinc-600">
            {{ __('Payment proof uploaded. The organizer will confirm it.') }}
            @if ($licenceRequest->latestPayment)
                <span class="text-zinc-500">&middot; <x-time :value="$licenceRequest->latestPayment->created_at" /></span>
            @endif
        </p>
        @break

    @case (LicenceRequestPaymentStatus::Paid)
        <p class="text-sm text-lime-700">
            @if (in_array($licenceRequest->payment_channel, [PaymentChannelType::CASH, PaymentChannelType::CREDIT_CARD], true))
                {{ __('Paid at the organizer\'s office by :channel.', ['channel' => mb_strtolower($licenceRequest->payment_channel->localizedName())]) }}
            @else
                {{ __('Payment confirmed by the organizer.') }}
            @endif
        </p>
        @break

    @case (LicenceRequestPaymentStatus::Covered)
        @if ($licenceRequest->coveringEnrollment)
            <p class="text-sm text-zinc-600">{{ __('Covered by your enrollment in :championship.', ['championship' => $licenceRequest->coveringEnrollment->championship->title]) }} <a href="{{ route('my-enrollments.show', $licenceRequest->coveringEnrollment) }}" class="text-orange-600 hover:text-orange-900">{{ __('View the enrollment') }}</a></p>
        @endif
        @break
@endswitch
