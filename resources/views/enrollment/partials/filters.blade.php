{{--
    The filters of the list: the championship on the page of all of them, the status and payment on the full list.
    $list: App\Support\EnrollmentList
    $championships: the championships to choose from, only on the page of all of them
--}}
@php
    $showsChampionships = $list->championship === null && $championships->count() > 1;
    $selectClasses = 'mt-1 h-11 max-w-full truncate rounded-lg border-zinc-300 text-base shadow-xs focus:border-orange-300 focus:ring-3 focus:ring-orange-200/50 max-sm:w-full md:h-10 md:text-sm';
@endphp
@if ($showsChampionships || $list->step === null)
    <form method="GET" action="{{ $list->championship ? route('championships.enrollments.index', $list->championship) : route('enrollments.index') }}" class="grid grid-cols-2 items-end gap-3 sm:flex sm:flex-wrap">
        @if ($showsChampionships)
            <div class="min-w-0 max-sm:col-span-2">
                <x-label for="championship" value="{{ __('Championship') }}" />
                <select id="championship" name="championship" class="{{ $selectClasses }} sm:max-w-md">
                    <option value="">{{ __('All championships') }}</option>
                    @foreach ($championships as $championship)
                        <option value="{{ $championship->uuid }}" @selected($championship->is($list->filter))>{{ $championship->title }}</option>
                    @endforeach
                </select>
            </div>
        @elseif ($list->filter)
            <input type="hidden" name="championship" value="{{ $list->filter->uuid }}">
        @endif
        @if ($list->step)
            <input type="hidden" name="step" value="{{ $list->step->value }}">
        @else
            <div class="min-w-0">
                <x-label for="status" value="{{ __('Status') }}" />
                <select id="status" name="status" class="{{ $selectClasses }}">
                    @foreach (\App\Enums\EnrollmentStatus::cases() as $status)
                        <option value="{{ $status->value }}" @selected($status === $list->status)>{{ $status === \App\Enums\EnrollmentStatus::Submitted ? __('In progress') : $status->label() }} ({{ $list->countInStatus($status) }})</option>
                    @endforeach
                    <option value="{{ $list::ANY_STATUS }}" @selected($list->status === null)>{{ __('All statuses') }} ({{ $list->countInStatus(null) }})</option>
                </select>
            </div>
            <div class="min-w-0">
                <x-label for="payment" value="{{ __('Payment') }}" />
                <select id="payment" name="payment" class="{{ $selectClasses }}">
                    <option value="">{{ __('All payments') }}</option>
                    @foreach (\App\Enums\EnrollmentPaymentFilter::cases() as $payment)
                        <option value="{{ $payment->value }}" @selected($payment === $list->payment)>{{ $payment->label() }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <x-secondary-button type="submit" class="max-md:h-11! max-sm:col-span-2">{{ __('Filter') }}</x-secondary-button>
    </form>
@endif
