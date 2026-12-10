{{--
    The actions that close or settle the reviewed Enrollment: withdraw and reject behind a confirming dialog while
    submitted, bring back and the promo code once closed. Expects $enrollment.
--}}
@use('App\Enums\EnrollmentStatus')
@if ($enrollment->status === EnrollmentStatus::Submitted)
    @if ($enrollment->hasPaymentUnderReview())
        <p class="text-sm text-zinc-600">{{ __('A payment proof waits for review: confirm or reject it before rejecting or withdrawing the enrollment.') }}</p>
    @else
        <div class="flex flex-wrap gap-x-4">
            <button type="button" onclick="document.getElementById('withdraw_dialog').showModal()" class="min-h-11 text-sm font-medium text-red-700 hover:text-red-900">{{ __('Withdraw enrollment') }}&hellip;</button>
            <button type="button" onclick="document.getElementById('reject_dialog').showModal()" class="min-h-11 text-sm font-medium text-red-700 hover:text-red-900">{{ __('Reject enrollment') }}&hellip;</button>
        </div>

        <dialog id="withdraw_dialog" aria-labelledby="withdraw_dialog_title" class="m-auto w-[min(32rem,calc(100vw-2rem))] rounded-lg bg-white p-0 shadow-xl backdrop:bg-zinc-900/40">
            <form method="POST" action="{{ route('enrollments.withdraw', $enrollment) }}" class="space-y-4 p-5">
                @csrf
                <h3 id="withdraw_dialog_title" class="text-lg font-semibold text-zinc-900">{{ __('Withdraw the enrollment of :driver?', ['driver' => $enrollment->holder()?->fullName()]) }}</h3>
                <p class="text-sm text-zinc-600">{{ __('Withdrawing releases the race number and returns a covered licence request to its own payment. Until the first race you can bring it back, or turn what was paid into a promo code. Refunds are settled with the driver.') }}</p>
                <div class="flex justify-end gap-2">
                    <x-secondary-button type="button" onclick="this.closest('dialog').close()">{{ __('Cancel') }}</x-secondary-button>
                    <x-danger-button type="submit">{{ __('Withdraw enrollment') }}</x-danger-button>
                </div>
            </form>
        </dialog>

        <dialog id="reject_dialog" aria-labelledby="reject_dialog_title" class="m-auto w-[min(32rem,calc(100vw-2rem))] rounded-lg bg-white p-0 shadow-xl backdrop:bg-zinc-900/40" @if ($errors->has('reason')) data-open-on-load @endif>
            <form method="POST" action="{{ route('enrollments.reject', $enrollment) }}" class="space-y-4 p-5">
                @csrf
                <h3 id="reject_dialog_title" class="text-lg font-semibold text-zinc-900">{{ __('Reject the enrollment of :driver?', ['driver' => $enrollment->holder()?->fullName()]) }}</h3>
                <div>
                    <x-label for="reason" value="{{ __('Rejection reason') }}" />
                    <x-textarea id="reason" name="reason" rows="3" class="mt-1 block w-full" required>{{ old('reason') }}</x-textarea>
                    <x-input-error for="reason" class="mt-2" />
                </div>
                <div class="flex justify-end gap-2">
                    <x-secondary-button type="button" onclick="this.closest('dialog').close()">{{ __('Cancel') }}</x-secondary-button>
                    <x-danger-button type="submit">{{ __('Reject enrollment') }}</x-danger-button>
                </div>
            </form>
        </dialog>
        <script>document.querySelector('dialog[data-open-on-load]')?.showModal();</script>
    @endif
@elseif ($enrollment->canBeBroughtBack())
    <form method="POST" action="{{ route('enrollments.bring-back', $enrollment) }}" class="space-y-2">
        @csrf
        <p class="text-sm text-zinc-600">{{ __('Until the first race starts you can bring the withdrawn enrollment back, with what it paid. Recording a payment brings it back too.') }}</p>
        <x-button type="submit" class="w-full justify-center">{{ __('Bring back') }}</x-button>
    </form>
@endif

@if ($enrollment->canBeCredited() && $enrollment->championship->entitlements_enabled)
    @php($coveredRenewal = $enrollment->coveredEmittedRenewal())
    <details @if ($errors->hasAny(['renewal_deduction', 'credit'])) open @endif>
        <summary class="inline-flex min-h-11 cursor-pointer items-center text-sm font-medium text-orange-700 hover:text-orange-900">{{ __('Turn into a promo code') }}&hellip;</summary>
        <form method="POST" action="{{ route('enrollments.credit', $enrollment) }}" class="mt-2 space-y-2">
            @csrf
            <p class="text-sm text-zinc-600">{{ __('Turn the :amount paid into a race fee promo code to hand to the driver. Race fee discounts of the option are cancelled where unused, and those already used are taken off. The enrollment can\'t come back afterwards.', ['amount' => $enrollment->currency->format($enrollment->paidAmount())]) }}</p>
            @if ($coveredRenewal !== null)
                @php($renewalPrice = \App\Support\LicenceCatalogue::lowestRenewalPrice())
                <div>
                    <x-label for="renewal_deduction" :value="__('Licence renewal to take off (€)')" />
                    <x-input id="renewal_deduction" name="renewal_deduction" type="text" inputmode="decimal" class="mt-1 block w-32" :value="old('renewal_deduction', $renewalPrice === null ? '' : number_format($renewalPrice / 100, 2, '.', ''))" required />
                    <p class="mt-1 text-sm text-zinc-600">{{ __('The enrollment paid the licence renewal, which was emitted.') }}</p>
                    <x-input-error for="renewal_deduction" class="mt-1" />
                </div>
            @endif
            <x-secondary-button type="submit">{{ __('Turn into a promo code') }}</x-secondary-button>
        </form>
        <x-input-error for="credit" class="mt-1" />
    </details>
@endif
@if ($enrollment->creditPromoCode)
    <p class="text-sm text-zinc-700">{{ __('Promo code :code for :amount, to hand to the driver.', ['code' => $enrollment->creditPromoCode->code, 'amount' => $enrollment->creditPromoCode->mode->describe($enrollment->creditPromoCode->amount)]) }}</p>
@endif
