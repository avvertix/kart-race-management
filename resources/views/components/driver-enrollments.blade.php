<div {{ $attributes->merge(['class' => 'grid gap-8 md:grid-cols-2']) }}>
    @if ($openChampionships->isNotEmpty())
        <section class="space-y-3">
            <p data-section="true" class="font-mono text-xs/6 font-medium tracking-widest text-gray-600 uppercase">{{ __('Open for enrollment') }}</p>

            <div class="-mx-2 sm:mx-0 space-y-3">
                @foreach ($openChampionships as $championship)
                    @php
                        $isEnrolled = in_array($championship->getKey(), $enrolledChampionships, true);
                    @endphp
                    <article class="p-2 md:p-4 bg-white rounded-sm flex flex-wrap items-center justify-between gap-3">
                        <div class="space-y-1">
                            <h2 class="font-bold">{{ $championship->title }}</h2>
                            <p class="text-sm text-zinc-700">{{ __('Enrollment open until :date', ['date' => $championship->enrollment->closes_at->setTimezone($timezone)->isoFormat('D MMMM YYYY')]) }}</p>
                            <p class="text-sm text-zinc-600">{{ __('Needs the driver\'s :year licence: you can renew or request it while enrolling.', ['year' => $championship->start_at->year]) }}</p>
                        </div>
                        @if ($isEnrolled)
                            <a href="{{ route('public.championships.enrollment', $championship) }}"
                                class="inline-flex min-h-11 items-center font-medium px-3 py-2 rounded-sm ring-0 hover:ring-2 focus-visible:ring-2 ring-orange-500 bg-zinc-100 hover:bg-orange-100">
                                {{ __('Enroll another driver') }}
                            </a>
                        @else
                            <x-button-link href="{{ route('public.championships.enrollment', $championship) }}" class="min-h-11">
                                {{ __('Enroll') }}
                            </x-button-link>
                        @endif
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    @if ($enrollments->isNotEmpty())
        <section class="space-y-3">
            <p data-section="true" class="font-mono text-xs/6 font-medium tracking-widest text-gray-600 uppercase">{{ __('Your enrollments') }}</p>

            @if ($activeEnrollments->isNotEmpty())
                <ul class="-mx-2 sm:mx-0 space-y-3">
                    @foreach ($activeEnrollments as $enrollment)
                        <li class="p-2 md:p-4 bg-white rounded-sm group relative ring-0 hover:ring-2 focus-within:ring-2 ring-orange-500 space-y-1">
                            <a href="{{ route('my-enrollments.show', $enrollment) }}" class="font-bold group-hover:text-orange-900 focus:outline-hidden">
                                <span class="z-10 absolute inset-0"></span>{{ $enrollment->driverName() }}
                            </a>
                            <p class="text-sm text-zinc-600">{{ $enrollment->championship->title }}</p>
                            <p class="text-sm">@include('partials.enrollment-next-step', ['progress' => $progress[$enrollment->getKey()]])</p>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($closedEnrollments->isNotEmpty())
                <details class="-mx-2 sm:mx-0 rounded-sm bg-white">
                    <summary class="flex min-h-11 cursor-pointer items-center px-2 text-sm font-medium text-zinc-700 md:px-4">{{ __('Withdrawn and rejected (:count)', ['count' => $closedEnrollments->count()]) }}</summary>
                    <ul class="divide-y divide-zinc-100 border-t border-zinc-100">
                        @foreach ($closedEnrollments as $enrollment)
                            <li class="relative px-2 py-2 hover:bg-orange-50 md:px-4">
                                <a href="{{ route('my-enrollments.show', $enrollment) }}" class="text-sm font-medium text-zinc-900">
                                    <span class="absolute inset-0"></span>{{ $enrollment->driverName() }}
                                </a>
                                <p class="text-sm text-zinc-600">{{ $enrollment->championship->title }} &middot; {{ $enrollment->status->label() }}</p>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </section>
    @endif
</div>
