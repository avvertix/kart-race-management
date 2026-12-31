{{-- The Competitor of the reviewed Enrollment, and the select to change it while submitted. Expects $enrollment and $competitorLicences. --}}
<div class="space-y-2 text-sm">
    <p>
        @if ($enrollment->competitorLicence)
            {{ $enrollment->competitorLicence->holder->fullName() }} &middot; <span class="font-mono">{{ $enrollment->competitorLicence->number }}</span>
        @elseif ($enrollment->requiresCompetitor() && $enrollment->competitorParent())
            {{ $enrollment->competitorParent()->fullName() }}
            @if ($enrollment->competitorParent()->licence_number)
                &middot; <span class="font-mono">{{ $enrollment->competitorParent()->licence_number }}</span>
            @endif
            <span class="text-zinc-600">&middot; {{ __('parent or guardian, from the licence request') }}</span>
        @else
            {{ __('No competitor') }}
        @endif
        @if ($enrollment->isDriverUnderage())
            <span class="block text-zinc-600">{{ __('The driver is underage.') }}</span>
        @endif
    </p>
    @can('changeCompetitor', $enrollment)
        @if ($competitorLicences->isNotEmpty())
            <form method="POST" action="{{ route('enrollments.competitor.update', $enrollment) }}" class="flex flex-wrap items-center gap-2">
                @csrf
                @method('PUT')
                <select name="competitor_licence" aria-label="{{ __('Competitor') }}" class="rounded-md border-zinc-300 shadow-xs focus:border-orange-300 focus:ring-3 focus:ring-orange-200/50">
                    <option value="">{{ __('No competitor') }}</option>
                    @foreach ($competitorLicences as $competitor)
                        <option value="{{ $competitor->ulid }}" @selected($enrollment->competitor_licence_id === $competitor->getKey())>{{ $competitor->holder->fullName() }} &middot; {{ $competitor->number }}</option>
                    @endforeach
                </select>
                <x-secondary-button type="submit">{{ __('Save competitor') }}</x-secondary-button>
            </form>
            <x-input-error for="competitor_licence" />
        @endif
    @endcan
</div>
