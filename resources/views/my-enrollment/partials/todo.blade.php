{{-- What the driver still has to do for the Enrollment. The heading says where they come from, never as a success. Expects $enrollment, $progress, $subjects, $arrival. --}}
@php
    $todoCount = $progress->todoCount();
    $firstTodo = $progress->firstTodo();
    $arrivedWith = match ($arrival) {
        'enrolled' => __('Enrollment submitted, not complete yet.'),
        'request-sent' => __('Licence request sent.'),
        default => null,
    };
    $left = $todoCount === 0 ? __('Nothing left for you to do.') : trans_choice('{1} 1 thing left for you|[2,*] :count things left for you', $todoCount);
    $icons = [
        'done' => 'bg-lime-600 text-white',
        'todo' => 'border-2 border-orange-500 bg-white',
        'waiting' => 'bg-zinc-200 text-zinc-700',
    ];
    $sectionClasses = ['done' => 'bg-lime-100 text-lime-800', 'todo' => 'bg-zinc-100 text-zinc-700', 'flagged' => 'bg-red-100 text-red-800'];
    $badgeClasses = ['todo' => 'bg-zinc-100 text-zinc-700', 'viewed' => 'bg-lime-100 text-lime-800', 'comment' => 'bg-red-100 text-red-800', 'missing' => 'bg-amber-100 text-amber-800'];
    $licenceRequest = $enrollment->licenceRequest;
@endphp
<section class="rounded-md border border-zinc-200 bg-white" aria-labelledby="todo-heading">
    <div class="border-b border-zinc-200 px-4 py-3">
        <h3 id="todo-heading" class="font-semibold text-zinc-900">{{ $arrivedWith }} {{ $left }}</h3>
        @if ($todoCount > 0 && $enrollment->status === \App\Enums\EnrollmentStatus::Submitted)
            <p class="text-sm text-zinc-600">{{ __('The organizer confirms the enrollment once these are done.') }}</p>
        @endif
    </div>
    <ul class="divide-y divide-zinc-200" x-data="{ paying: @js($firstTodo === 'payment') }">
        @foreach ($progress->tasks as $task)
            @php
                $isFirst = $task['key'] === $firstTodo;
            @endphp
            <li class="px-4 py-3" id="task-{{ $task['key'] }}">
                <div class="flex flex-wrap items-start gap-3">
                    <span class="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold {{ $icons[$task['state']] }}" aria-hidden="true">{{ match ($task['state']) { 'done' => '✓', 'waiting' => '…', default => '' } }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="font-medium text-zinc-900">
                            {{ $task['title'] }}
                            @if ($task['state'] === 'waiting')
                                <span class="ms-1 whitespace-nowrap rounded-full bg-zinc-100 px-2 text-xs font-medium text-zinc-600">{{ __('With the organizer') }}</span>
                            @endif
                        </p>
                        @if (filled($task['detail']))
                            <p class="max-w-prose text-sm text-zinc-600">{{ $task['detail'] }}</p>
                        @endif
                    </div>

                    @switch($task['key'])
                        @case('payment')
                            @if ($task['state'] === 'todo')
                                @can('pay', $enrollment)
                                    <x-dynamic-component :component="$isFirst ? 'button' : 'secondary-button'" type="button" x-on:click="paying = ! paying" x-bind:aria-expanded="paying" aria-controls="task-payment-details">
                                        <span x-show="! paying">{{ __('Pay :amount', ['amount' => $enrollment->currency->format($progress->dueNow)]) }}</span>
                                        <span x-show="paying" x-cloak>{{ __('Hide') }}</span>
                                    </x-dynamic-component>
                                @endcan
                            @endif
                            @break
                        @case('licence')
                            @if ($licenceRequest && $progress->licenceRequest && $progress->licenceRequest['isDriversTurn'])
                                <x-dynamic-component :component="$isFirst ? 'button-link' : 'secondary-button-link'" href="{{ route('licence-requests.edit', $licenceRequest) }}">
                                    {{ $licenceRequest->status === \App\Enums\LicenceRequestStatus::Draft ? __('Complete the licence request') : __('Fix the licence request') }}
                                </x-dynamic-component>
                            @elseif ($licenceRequest && $task['state'] === 'waiting')
                                <a href="{{ route('licence-requests.show', $licenceRequest) }}" class="inline-flex min-h-11 items-center text-sm font-medium text-orange-700 hover:text-orange-900">{{ __('View the request') }}</a>
                            @endif
                            @break
                        @case('race-number')
                            <x-dynamic-component :component="$isFirst ? 'button-link' : 'secondary-button-link'" href="{{ route('my-enrollments.race-number.edit', $enrollment) }}">{{ __('Pick a race number') }}</x-dynamic-component>
                            @break
                        @case('competitor')
                            <a href="#competitor" class="inline-flex min-h-11 items-center text-sm font-medium text-orange-700 hover:text-orange-900">{{ __('Name the competitor') }}</a>
                            @break
                    @endswitch
                </div>

                @if ($task['key'] === 'payment' && $task['state'] === 'todo')
                    <div id="task-payment-details" x-show="paying" x-cloak class="mt-4 border-t border-zinc-200 pt-4 sm:ms-9">
                        @include('partials.enrollment-payment', ['enrollment' => $enrollment])
                    </div>
                @endif

                @if ($task['key'] === 'licence' && $licenceRequest && $progress->licenceRequest && $progress->licenceRequest['isDriversTurn'])
                    @php
                        $summary = $progress->licenceRequest;
                    @endphp
                    <div class="mt-3 space-y-3 sm:ms-9">
                        <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-zinc-600">
                            <span class="rounded-full bg-zinc-100 px-2 text-xs font-medium text-zinc-700">{{ $licenceRequest->status->label() }}</span>
                            <span>{{ collect([$licenceRequest->provider?->label(), $licenceRequest->licenceTypeLabel()])->filter()->join(' · ') ?: __('Licence not chosen yet') }} &middot; {{ __('For :year', ['year' => $licenceRequest->validity_year]) }}</span>
                            @include('partials.first-licence-badge')
                            @if ($licenceRequest->previous_licence_number)
                                <span>&middot; {{ __('Last year\'s licence number') }} <span class="font-mono text-zinc-900">{{ $licenceRequest->previous_licence_number }}</span></span>
                            @endif
                        </p>
                        <ul class="flex flex-wrap gap-1.5 text-xs" aria-label="{{ __('Sections of the request') }}">
                            @foreach ($summary['sections'] as $section)
                                <li class="rounded-full px-2 py-0.5 font-medium {{ $sectionClasses[$section['state']] }}">
                                    @if ($section['state'] === 'done')<span aria-hidden="true">✓ </span>@endif{{ $section['label'] }}
                                    <span class="sr-only">&middot; {{ match ($section['state']) { 'done' => __('Complete'), 'flagged' => __('Needs changes'), default => __('To fill in') } }}</span>
                                </li>
                            @endforeach
                        </ul>
                        @if ($summary['documents'] !== [])
                            <ul class="divide-y divide-zinc-200 rounded-md border border-zinc-200 text-sm">
                                @foreach ($summary['documents'] as $document)
                                    <li class="flex items-center justify-between gap-2 px-3 py-1.5">
                                        <span>{{ $document['label'] }}</span>
                                        <span class="shrink-0 rounded-full px-2 text-xs font-medium {{ $badgeClasses[$document['tone']] }}">{{ $document['state'] }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endif

                @if ($task['key'] === 'licence')
                    @can('changeLicence', $enrollment)
                        <form method="POST" action="{{ route('my-enrollments.licence.update', $enrollment) }}" class="mt-3 space-y-3 sm:ms-9"
                            x-data="{ subject: @js(old('subject', '')), hadLicence: @js(old('had_licence', '')), asking: @js($subjects->where('asksFirstLicence', true)->pluck('value')->values()) }">
                            @csrf
                            @method('PUT')
                            <x-validation-errors />
                            <fieldset class="space-y-2">
                                <legend class="sr-only">{{ __('Licence') }}</legend>
                                @foreach ($subjects as $item)
                                    <label class="flex min-h-11 items-start gap-3">
                                        <input type="radio" name="subject" value="{{ $item['value'] }}" x-model="subject" @checked(old('subject') === $item['value']) class="mt-0.5 border-zinc-300 text-orange-600 focus:ring-orange-300">
                                        <span class="text-sm text-zinc-900">{{ $item['label'] }}</span>
                                    </label>
                                @endforeach
                            </fieldset>
                            <div x-show="asking.includes(subject)" x-cloak>
                                <x-had-licence-question :year="$enrollment->championship->start_at->year" x-model="hadLicence" x-bind:disabled="! asking.includes(subject)" />
                            </div>
                            <x-button type="submit">{{ __('Use this licence') }}</x-button>
                        </form>
                    @endcan
                @endif
            </li>
        @endforeach
    </ul>
</section>
