{{-- The payment of the reviewed Enrollment: terms, records with the proof shown on demand, and what the organizer can do. Expects $enrollment and $options. --}}
@use('App\Enums\EnrollmentPaymentStatus')
@use('App\Enums\EnrollmentStatus')
@use('App\Enums\PaymentStatus')
@php
    $records = $enrollment->payments->sortBy('id');
    $proof = $enrollment->payments->firstWhere('status', PaymentStatus::Submitted);
    $balance = number_format($enrollment->balance() / 100, 2, '.', '');
@endphp
<div class="space-y-3">
    <p class="text-sm text-zinc-600">
        <span class="text-zinc-900">{{ $enrollment->option?->title ?? __('Enrolled by the organizer') }}</span>
        &middot; <span class="tabular-nums text-zinc-900">{{ $enrollment->amount === 0 ? __('Free') : $enrollment->currency->format($enrollment->amount) }}</span>
        &middot; {{ $enrollment->payment_status->label() }}
        @if (($paymentTerms = $enrollment->paymentTermsLabel()) !== null)
            <span class="block">{{ $paymentTerms }}</span>
        @endif
        @if ($enrollment->amount > 0)
            <span class="block">{{ __('Bank transfer reason') }}: <span class="font-mono select-all text-zinc-900">{{ $enrollment->bankTransferReason() }}</span></span>
        @endif
    </p>

    @if ($records->isNotEmpty())
        <p class="text-sm text-zinc-700">
            {{ __('Paid :paid of :amount', ['paid' => $enrollment->currency->format($enrollment->paidAmount()), 'amount' => $enrollment->currency->format($enrollment->amount)]) }}
            @if ($enrollment->overpaidAmount() > 0)
                &middot; <span class="font-medium text-amber-700">{{ __(':amount to refund', ['amount' => $enrollment->currency->format($enrollment->overpaidAmount())]) }}</span>
            @endif
            @if ($enrollment->credited_at !== null)
                &middot; {{ __('Turned into a promo code') }}
            @endif
        </p>
        <ul class="divide-y divide-zinc-200 rounded-md border border-zinc-200 text-sm">
            @foreach ($records as $record)
                <li x-data="{ open: false }">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 px-3 py-1">
                        <x-time :value="$record->created_at" />
                        <span class="text-zinc-600">&middot; {{ $record->channel?->localizedName() }}</span>
                        @if ($record->amount !== null)
                            <span class="tabular-nums">&middot; {{ $enrollment->currency->format($record->amount) }}</span>
                        @endif
                        <span @class([
                            'rounded-full px-2 text-xs font-medium',
                            'bg-amber-100 text-amber-900' => $record->status === PaymentStatus::Submitted,
                            'bg-zinc-100 text-zinc-700' => $record->status !== PaymentStatus::Submitted,
                        ])>{{ $record->status?->label() }}</span>
                        @if ($record->hasProof())
                            <span class="ms-auto flex items-center gap-3">
                                <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" class="min-h-11 font-medium text-orange-700 hover:text-orange-900">
                                    <span x-text="open ? @js(__('Hide the proof')) : @js(__('Show the proof'))">{{ __('Show the proof') }}</span>
                                </button>
                                <a href="{{ $record->downloadUrl }}" target="_blank" class="inline-flex min-h-11 items-center text-zinc-600 hover:text-zinc-900">{{ __('Open in a new tab') }}</a>
                            </span>
                        @endif
                    </div>
                    @if ($record->hasProof())
                        <template x-if="open">
                            <iframe src="{{ $record->downloadUrl }}" class="block h-[60vh] w-full border-t border-zinc-200" title="{{ __('Payment proof') }}"></iframe>
                        </template>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($enrollment->status === EnrollmentStatus::Submitted && $enrollment->waitsForPaymentGoAhead())
        <div class="space-y-2 rounded-md border border-sky-200 bg-sky-50 p-3">
            <p class="max-w-prose text-sm text-sky-900">{{ __('It is a first licence: the driver can\'t pay until you give the go-ahead. Get in touch with them and check which steps they need first.') }}</p>
            <form method="POST" action="{{ route('enrollments.payment.allow', $enrollment) }}">
                @csrf
                <x-button type="submit">{{ __('Go ahead with the payment') }}</x-button>
            </form>
        </div>
    @endif

    @if ($proof !== null && $enrollment->status->isActive())
        <form method="POST" action="{{ route('enrollments.payment.confirm', $enrollment) }}" class="flex flex-wrap items-end gap-2">
            @csrf
            <div>
                <x-label for="confirm_amount" :value="__('Amount received (€)')" />
                <x-input id="confirm_amount" name="amount" type="text" inputmode="decimal" class="mt-1 block w-32 tabular-nums" :value="old('amount', $balance)" required />
            </div>
            <x-button type="submit">{{ __('Confirm payment') }}</x-button>
            <x-secondary-button type="submit" form="reject_payment">{{ __('Reject payment') }}</x-secondary-button>
        </form>
        <form id="reject_payment" method="POST" action="{{ route('enrollments.payment.reject', $enrollment) }}">@csrf</form>
        <p class="text-sm text-zinc-600">{{ __('Type the amount you see on the bank statement.') }}</p>
    @elseif (in_array($enrollment->payment_status, [EnrollmentPaymentStatus::AwaitingPayment, EnrollmentPaymentStatus::DepositPaid], true) && ($enrollment->status->isActive() || $enrollment->canBeBroughtBack()))
        <details @if ($errors->hasAny(['amount', 'channel'])) open @endif>
            <summary class="inline-flex min-h-11 cursor-pointer items-center text-sm font-medium text-orange-700 hover:text-orange-900">{{ __('Record payment') }}&hellip;</summary>
            <form method="POST" action="{{ route('enrollments.payment.record', $enrollment) }}" class="mt-2 flex flex-wrap items-end gap-2">
                @csrf
                <div>
                    <x-label for="record_channel" :value="__('Received by')" />
                    <select id="record_channel" name="channel" class="mt-1 rounded-md border-zinc-300 shadow-xs focus:border-orange-300 focus:ring-3 focus:ring-orange-200/50">
                        @foreach (\App\Models\PaymentChannelType::cases() as $channel)
                            <option value="{{ $channel->value }}" @selected((int) old('channel') === $channel->value)>{{ $channel->localizedName() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-label for="record_amount" :value="__('Amount received (€)')" />
                    <x-input id="record_amount" name="amount" type="text" inputmode="decimal" class="mt-1 block w-32 tabular-nums" :value="old('amount', $balance)" required />
                </div>
                <x-secondary-button type="submit">{{ __('Record payment') }}</x-secondary-button>
            </form>
        </details>
    @endif
    <x-input-error for="amount" />
    <x-input-error for="channel" />
    <x-input-error for="payment" />

    @if ($enrollment->status === EnrollmentStatus::Submitted && ! in_array($enrollment->payment_status, [EnrollmentPaymentStatus::Paid, EnrollmentPaymentStatus::PaymentSubmitted], true) && $options->count() > 1)
        <details @if ($errors->has('option')) open @endif>
            <summary class="inline-flex min-h-11 cursor-pointer items-center text-sm font-medium text-orange-700 hover:text-orange-900">{{ __('Change option') }}&hellip;</summary>
            <form method="POST" action="{{ route('enrollments.option.update', $enrollment) }}" class="mt-2 flex flex-wrap items-center gap-2">
                @csrf
                @method('PUT')
                <select name="option" aria-label="{{ __('Enrollment option') }}" class="rounded-md border-zinc-300 shadow-xs focus:border-orange-300 focus:ring-3 focus:ring-orange-200/50">
                    @foreach ($options as $item)
                        <option value="{{ $item->ulid }}" @selected($enrollment->enrollment_option_id === $item->getKey())>{{ $item->title }} &middot; {{ $item->amountLabel() }}</option>
                    @endforeach
                </select>
                <x-secondary-button type="submit">{{ __('Change option') }}</x-secondary-button>
            </form>
            <x-input-error for="option" class="mt-1" />
        </details>
    @endif
</div>
