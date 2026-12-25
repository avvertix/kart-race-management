{{-- The driver's Licence, or the Licence Request the Enrollment waits for summarised as its review shows it. Expects $enrollment and $review. --}}
@php
    $licence = $enrollment->licence;
    $licenceRequest = $enrollment->licenceRequest;
    $summary = $review->licenceRequest;
    $badgeClasses = ['todo' => 'bg-zinc-100 text-zinc-700', 'viewed' => 'bg-lime-100 text-lime-800', 'comment' => 'bg-red-100 text-red-800', 'missing' => 'bg-zinc-100 text-zinc-500'];
@endphp
@if ($licence)
    <p class="text-sm">
        {{ $licence->provider->label() }} &middot; {{ $licence->licenceTypeLabel() }} &middot; <span class="font-mono">{{ $licence->number }}</span> &middot; {{ $licence->validity_year }}
        <span class="block text-zinc-600">{{ $licence->source->label() }}{{ $licence->isVerifiedOrEmitted() ? ' · '.__('Verified') : '' }}</span>
    </p>
    @if ($enrollment->status === \App\Enums\EnrollmentStatus::Submitted && ! $licence->isVerifiedOrEmitted())
        @can('verify', $licence)
            <form method="POST" action="{{ route('enrollments.verify-licence', $enrollment) }}">
                @csrf
                <x-secondary-button type="submit">{{ __('Mark licence as verified') }}</x-secondary-button>
            </form>
        @endcan
    @endif
@elseif ($licenceRequest && $summary)
    @php
        $isDraft = $licenceRequest->status === \App\Enums\LicenceRequestStatus::Draft;
    @endphp
    <div class="space-y-3">
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
            <span class="font-medium text-zinc-900">{{ __('Waiting for the licence request') }}</span>
            <span class="rounded-full bg-zinc-100 px-2 text-xs font-medium text-zinc-700">{{ $licenceRequest->status->label() }}</span>
            @include('partials.first-licence-badge')
            <span class="text-zinc-600">
                {{ collect([$licenceRequest->provider?->label(), $licenceRequest->licenceTypeLabel()])->filter()->join(' · ') ?: __('Licence not chosen yet') }}
                &middot; {{ __('For :year', ['year' => $licenceRequest->validity_year]) }}
            </span>
            @if ($licenceRequest->previous_licence_number)
                <span class="text-zinc-600">&middot; {{ __('Last year\'s licence number') }} <span class="font-mono text-zinc-900">{{ $licenceRequest->previous_licence_number }}</span></span>
            @endif
        </div>

        @if ($isDraft)
            <p class="text-sm text-zinc-600">{{ __('The driver is still filling it in.') }}</p>
        @else
            <ol class="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                @foreach ($summary['steps'] as $index => [$label, $isDone, $isCurrent])
                    <li class="flex items-center gap-1.5" @if ($isCurrent) aria-current="step" @endif>
                        <span @class([
                            'flex size-5 items-center justify-center rounded-full text-xs font-semibold',
                            'bg-lime-600 text-white' => $isDone,
                            'bg-orange-600 text-white' => $isCurrent && ! $isDone,
                            'bg-zinc-100 text-zinc-500' => ! $isDone && ! $isCurrent,
                        ])>{{ $isDone ? '✓' : $index + 1 }}</span>
                        <span @class(['font-medium text-zinc-900' => $isCurrent, 'text-zinc-600' => ! $isCurrent])>{{ $label }}</span>
                    </li>
                @endforeach
            </ol>
        @endif

        @if ($summary['total'] > 0)
            <ul class="divide-y divide-zinc-200 rounded-md border border-zinc-200 text-sm">
                @foreach ($summary['documents'] as $document)
                    <li class="flex items-center justify-between gap-2 px-3 py-1.5">
                        <span>{{ $document['label'] }}</span>
                        <span class="rounded-full px-2 text-xs font-medium {{ $badgeClasses[$document['tone']] }}">{{ $document['state'] }}</span>
                    </li>
                @endforeach
            </ul>
        @endif

        @unless ($isDraft)
            <div class="flex flex-wrap items-center gap-3 text-sm">
                <span class="tabular-nums text-zinc-600">{{ __(':viewed of :total documents viewed', ['viewed' => $summary['viewed'], 'total' => $summary['total']]) }} &middot; {{ trans_choice(':count comment|:count comments', $summary['comments']) }}</span>
                @can('review', $licenceRequest)
                    <x-secondary-button-link href="{{ route('licence-request-reviews.show', $licenceRequest) }}" class="ms-auto">{{ __('Open the licence review') }} &rarr;</x-secondary-button-link>
                @endcan
            </div>
        @endunless
    </div>
@else
    <p class="text-sm text-zinc-600">{{ __('No licence') }}</p>
@endif

@if ($licenceRequestCandidates->isNotEmpty())
    @php
        $championshipYear = $enrollment->championship->start_at->year;
    @endphp
    <details @if ($errors->has('licence_request')) open @endif>
        <summary class="inline-flex min-h-11 cursor-pointer items-center text-sm font-medium text-orange-700 hover:text-orange-900">{{ __('Change licence request') }}&hellip;</summary>
        <form method="POST" action="{{ route('enrollments.licence-request.update', $enrollment) }}" class="mt-2 space-y-2">
            @csrf
            @method('PUT')
            <p class="max-w-prose text-sm text-zinc-600">{{ __('The driver filled in more than one licence request: move the enrollment to the right one. A request for another year moves to :year, and the licence covered by the option moves with the enrollment.', ['year' => $championshipYear]) }}</p>
            <div class="flex flex-wrap items-center gap-2">
                <select name="licence_request" aria-label="{{ __('Licence request') }}" class="rounded-md border-zinc-300 shadow-xs focus:border-orange-300 focus:ring-3 focus:ring-orange-200/50">
                    @foreach ($licenceRequestCandidates as $candidate)
                        <option value="{{ $candidate->ulid }}">
                            {{ $candidate->holder?->fullName() ?? __('Holder not filled in yet') }}
                            &middot; {{ $candidate->status->label() }}
                            &middot; {{ collect([$candidate->provider?->label(), $candidate->licenceTypeLabel()])->filter()->join(' · ') ?: __('Licence not chosen yet') }}
                            &middot; {{ __('For :year', ['year' => $candidate->validity_year]) }}{{ $candidate->validity_year !== $championshipYear ? ' → '.$championshipYear : '' }}
                            &middot; {{ $candidate->created_at->setTimezone(config('races.timezone'))->isoFormat('L') }}
                        </option>
                    @endforeach
                </select>
                <x-secondary-button type="submit">{{ __('Move the enrollment') }}</x-secondary-button>
            </div>
            <x-input-error for="licence_request" />
        </form>
    </details>
@endif
