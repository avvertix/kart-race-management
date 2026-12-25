{{-- Everything the Enrollment needs, in one list: payment, licence, driver, documents, forms. The heading says where the driver comes from, never as a success. Expects $enrollment, $progress, $subjects, $arrival. --}}
@use('App\Enums\ChecklistState')

@php
    $todoCount = $progress->todoCount();
    $firstTodo = $progress->firstTodo();
    $arrivedWith = match ($arrival) {
        'enrolled' => __('Enrollment submitted, not complete yet.'),
        default => null,
    };
    $firstKey = $firstTodo['key'] ?? null;
    $licenceRequest = $progress->licenceRequest;
@endphp
<section class="rounded-md border border-zinc-200 bg-white" aria-labelledby="todo-heading">
    <div class="border-b border-zinc-200 px-4 py-3">
        @include('partials.checklist-heading', ['count' => $todoCount])
        @if ($todoCount > 0 && $enrollment->status === \App\Enums\EnrollmentStatus::Submitted)
            <p class="text-sm text-zinc-600">{{ __('The organizer confirms the enrollment once these are done.') }}</p>
        @endif
    </div>
    <ul class="divide-y divide-zinc-200" x-data="{ paying: @js($firstKey === 'payment') }">
        @foreach ($progress->tasks as $task)
            @php
                $isFirst = $task['key'] === $firstKey;
                $isForDriver = $task['state']->isForDriver();
            @endphp
            @if ($task['key'] === 'request-section')
                @if ($licenceRequest && $loop->index === collect($progress->tasks)->search(fn ($item) => $item['key'] === 'request-section'))
                    <li id="licence-request" class="scroll-mt-4">
                        <livewire:licence-request-form :licence-request="$licenceRequest" :enrollment="$enrollment" :opens-first="$isFirst" />
                    </li>
                @endif
                @continue
            @endif
            <li class="px-4 py-3" id="task-{{ $task['key'] }}">
                <div class="flex flex-wrap items-start gap-3">
                    <x-checklist-icon :state="$task['state']" />
                    <div class="min-w-0 flex-1">
                        <p class="font-medium text-zinc-900">
                            {{ $task['title'] }}
                            <x-checklist-state :state="$task['state']" class="ms-1" />
                        </p>
                        @if (filled($task['detail']))
                            <p class="max-w-prose text-sm text-zinc-600">{{ $task['detail'] }}</p>
                        @endif
                    </div>

                    @switch($task['key'])
                        @case('payment')
                            @if ($isForDriver)
                                @can('pay', $enrollment)
                                    <x-dynamic-component :component="$isFirst ? 'button' : 'secondary-button'" type="button" x-on:click="paying = ! paying" x-bind:aria-expanded="paying" aria-controls="task-payment-details">
                                        <span x-show="! paying">{{ __('Pay :amount', ['amount' => $enrollment->currency->format($progress->dueNow)]) }}</span>
                                        <span x-show="paying" x-cloak>{{ __('Hide') }}</span>
                                    </x-dynamic-component>
                                @endcan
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

                @if ($task['key'] === 'payment' && $isForDriver)
                    <div id="task-payment-details" x-show="paying" x-cloak class="mt-4 border-t border-zinc-200 pt-4 sm:ms-9">
                        @include('partials.enrollment-payment', ['enrollment' => $enrollment])
                    </div>
                @endif

                @if ($task['key'] === 'licence-payment' && $isForDriver && $licenceRequest)
                    <div id="payment" class="mt-3 scroll-mt-4 sm:ms-9">
                        @include('licence-request.partials.payment', ['licenceRequest' => $licenceRequest])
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
