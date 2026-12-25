<x-app-layout>
    <x-slot name="title">
        {{ __('Enrollment') }} - {{ $championship->title }}
    </x-slot>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-zinc-800 leading-tight flex flex-wrap gap-2">
            <span><a href="{{ route('public.championships.enrollment', $championship) }}">{{ $championship->title }}</a></span>
            <span>/</span>
            <span>{{ $enrollment->driverName() }}</span>
        </h2>
        <p class="text-sm text-zinc-500">{{ __('Enrollment') }} &middot; {{ $enrollment->status->label() }}</p>
    </x-slot>

    @php
        $reservation = $progress->reservation;
        $isSubmitted = $enrollment->status === \App\Enums\EnrollmentStatus::Submitted;
        $paymentTask = collect($progress->tasks)->firstWhere('key', 'payment');
        $isPaymentTodo = $paymentTask !== null && $paymentTask['state']->isForDriver();
    @endphp

    <div class="pt-3 pb-12 px-4 sm:px-6 lg:px-8">
        <div class="max-w-3xl space-y-4">
            <section class="flex items-stretch overflow-hidden rounded-md border border-zinc-200 bg-white" aria-label="{{ __('Enrollment') }}">
                @if ($reservation || $enrollment->grantsBibReservation())
                    <div class="flex w-20 shrink-0 flex-col items-center justify-center gap-0.5 bg-zinc-900 px-2 py-3 text-white sm:w-24">
                        <span class="text-3xl font-bold tabular-nums"><span class="sr-only">{{ __('Race number') }}</span> {{ $reservation?->bib ?? '?' }}</span>
                        <span class="text-center text-[11px] uppercase tracking-wide text-zinc-300">{{ $reservation?->status->label() ?? __('Not picked yet') }}</span>
                    </div>
                @endif
                <div @class(['min-w-0 flex-1 space-y-0.5 p-4', 'border-l-2 border-dashed border-zinc-200' => $reservation || $enrollment->grantsBibReservation()])>
                    <p class="text-lg font-semibold text-zinc-900" x-data="{ driver: @js($enrollment->driverName()) }" x-on:checklist-updated.window="driver = $event.detail.driver" x-text="driver">{{ $enrollment->driverName() }}</p>
                    <p class="text-sm text-zinc-600">
                        {{ $championship->title }}
                        @if ($enrollment->option)
                            &middot; {{ $enrollment->option->title }} &middot; <span class="tabular-nums">{{ $enrollment->amount === 0 ? __('Free') : $enrollment->currency->format($enrollment->amount) }}</span>
                        @endif
                    </p>
                    @can('pickRaceNumber', $enrollment)
                        @if ($reservation)
                            <a href="{{ route('my-enrollments.race-number.edit', $enrollment) }}" class="inline-flex min-h-11 items-center text-sm font-medium text-orange-700 hover:text-orange-900">{{ __('Change race number') }}</a>
                        @endif
                    @elseif ($isSubmitted && $enrollment->hasConfirmedRaceNumber())
                        <p class="text-sm text-zinc-600">{{ __('Confirmed by the organizer: ask them to change it.') }}</p>
                    @endcan
                </div>
            </section>

            @if ($enrollment->rejection_reason)
                <p class="rounded-md border border-amber-400 bg-amber-50 p-3 text-sm text-amber-900">{{ $enrollment->rejection_reason }}</p>
            @endif

            @if ($progress->tasks !== [])
                @include('my-enrollment.partials.todo')
            @endif

            @if ($isSubmitted)
                <details class="group rounded-md border border-zinc-200 bg-white">
                    <summary class="flex min-h-11 cursor-pointer items-center justify-between px-4 text-sm font-semibold text-zinc-900">
                        {{ __('What happens next') }}
                        <x-ri-corner-right-down-fill class="size-5 shrink-0 text-zinc-400 group-open:hidden" aria-hidden="true" />
                        <x-ri-corner-right-up-fill class="hidden size-5 shrink-0 text-zinc-400 group-open:block" aria-hidden="true" />
                    </summary>
                    <ol class="list-decimal space-y-1 px-4 pb-4 ps-9 text-sm text-zinc-600">
                        <li>{{ $enrollment->licence === null && $enrollment->licenceRequest !== null ? __('The organizer checks the licence request and the payment.') : __('The organizer checks the licence and the payment.') }}</li>
                        @if ($enrollment->licence === null && $enrollment->option?->covers_licence_renewal)
                            <li>{{ __('The licence is issued, paid by your option.') }}</li>
                        @endif
                        <li>{{ __('The organizer confirms the enrollment: you get an email.') }}</li>
                    </ol>
                </details>
            @endif

            @include('my-enrollment.partials.details')
        </div>
    </div>
</x-app-layout>
