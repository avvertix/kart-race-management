<x-app-layout>
    <x-slot name="title">
        {{ $runResult->title }} - {{ $race->title }}
    </x-slot>
    <x-slot name="header">
        @include('race.partials.heading')
    </x-slot>

    <div class="pt-3 pb-6 px-4 sm:px-6 lg:px-8">

        <div class="mb-4 flex items-start justify-between">
            <div>
                <div class="flex items-center gap-3">
                    <h3 class="text-lg font-bold">{{ $runResult->title }}</h3>
                    @if ($runResult->isPublished())
                        <span class="inline-flex items-center rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-medium text-green-800">{{ __('Published') }}</span>
                    @else
                        <span class="inline-flex items-center rounded-full bg-zinc-100 px-2.5 py-0.5 text-xs font-medium text-zinc-800">{{ __('Draft') }}</span>
                    @endif
                </div>
                <p class="text-sm text-zinc-500">
                    {{ $runResult->run_type->localizedName() }}
                    @if ($runResult->red_flag)
                        &middot; {{ __('Red flag') }}
                    @endif
                </p>

                @can('update', $race)
                    <div class="flex items-center gap-4 mt-2">
                        <x-secondary-button-link href="{{ route('results.edit', $runResult) }}">{{ __('Edit result') }}</x-secondary-button-link>
                        @livewire('assign-points-button', ['race' => $race, 'runResult' => $runResult])
                        <form action="{{ route('results.toggle-publish', $runResult) }}" method="post">
                            @csrf
                            <x-secondary-button type="submit" >
                                {{ $runResult->isPublished() ? __('Unpublish') : __('Publish') }}
                            </x-secondary-button>
                        </form>
                        <form action="{{ route('results.link-participants', $runResult) }}" method="post">
                            @csrf
                            <x-secondary-button type="submit" >{{ __('Link participants') }}</x-secondary-button>
                        </form>
                    </div>
                @endcan
            </div>

            <a
                href="{{ route('results.show', ['result' => $runResult, 'format' => 'pdf']) }}"
                class="inline-flex items-center gap-2 px-4 py-2 bg-orange-600 text-white text-sm font-semibold rounded-md hover:bg-orange-700 focus:outline-hidden focus:ring-2 focus:ring-orange-500 focus:ring-offset-2 transition-colors"
            >
                <x-ri-printer-line class="size-4 shrink-0" />
                {{ __('Print PDF') }}
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr>
                        <td class="px-2 text-xs">{{ __('Pos.') }}</td>
                        <td class="px-2 text-xs">{{ __('Bib') }}</td>
                        <td class="px-2 text-xs">{{ __('Name') }}</td>
                        <td class="px-2 text-xs">{{ __('Category') }}</td>
                        <td class="px-2 text-xs">{{ __('Category Pos.') }}</td>
                        <td class="px-2 text-xs">{{ __('Points') }}</td>
                        @if ($runResult->run_type->isRace())
                            <td class="px-2 text-xs">{{ __('Total time') }}</td>
                            <td class="px-2 text-xs">{{ __('Laps') }}</td>
                            <td class="px-2 text-xs hidden lg:table-cell">{{ __('Gap') }}</td>
                            <td class="px-2 text-xs hidden lg:table-cell">{{ __('Interval') }}</td>
                            <td class="px-2 text-xs hidden lg:table-cell">{{ __('Best lap') }}</td>
                        @endif
                        @if ($runResult->run_type->isQualify())
                            <td class="px-2 text-xs">{{ __('Best lap') }}</td>
                            <td class="px-2 text-xs hidden lg:table-cell">{{ __('Gap') }}</td>
                            <td class="px-2 text-xs hidden lg:table-cell">{{ __('Interval') }}</td>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($participantResults as $participantResult)
                        <tr>
                            <td class="px-2 py-2 border-b">
                                @if ($participantResult->is_dnf || $participantResult->is_dns || $participantResult->is_dq)
                                    {{ $participantResult->status->localizedName() }}
                                @else
                                    {{ $participantResult->position }}
                                @endif
                            </td>
                            <td class="px-2 py-2 border-b font-bold">{{ $participantResult->bib }}</td>
                            <td class="px-2 py-2 border-b">
                                {{ $participantResult->name }}
                                @if ($participantResult->participant?->wildcard)
                                    <span class="inline-flex items-center rounded-md bg-pink-50 px-2 py-1 text-xs font-medium text-pink-700 ring-1 ring-inset ring-pink-700/10">{{ __('wildcard') }}</span>
                                @endif
                                @if (!$participantResult->participant_id)
                                    <span class="inline-flex items-center rounded-full bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-800">{{ __('Unlinked') }}</span>
                                @endif
                            </td>
                            <td class="px-2 py-2 border-b">{{ $participantResult->category }}</td>
                            <td class="px-2 py-2 border-b">{{ $participantResult->position_in_category }}</td>
                            <td class="px-2 py-2 border-b">{{ $participantResult->points }}</td>
                            @if ($runResult->run_type->isRace())
                                <td class="px-2 py-2 border-b">{{ $participantResult->total_race_time }}</td>
                                <td class="px-2 py-2 border-b">{{ $participantResult->laps }}</td>
                                <td class="px-2 py-2 border-b hidden lg:table-cell">{{ $participantResult->gap_from_leader }}</td>
                                <td class="px-2 py-2 border-b hidden lg:table-cell">{{ $participantResult->gap_from_previous }}</td>
                                <td class="px-2 py-2 border-b hidden lg:table-cell">{{ $participantResult->best_lap_time }}</td>
                            @endif
                            @if ($runResult->run_type->isQualify())
                                <td class="px-2 py-2 border-b">{{ $participantResult->best_lap_time }}</td>
                                <td class="px-2 py-2 border-b hidden lg:table-cell">{{ $participantResult->gap_from_leader }}</td>
                                <td class="px-2 py-2 border-b hidden lg:table-cell">{{ $participantResult->gap_from_previous }}</td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            @if ($runResult->run_type->isRace())
                                <td colspan="10">
                            @elseif ($runResult->run_type->isQualify())
                                <td colspan="7">
                            @else
                                <td colspan="4">
                            @endif
                                <p class="text-zinc-600 p-4">{{ __('No participant results.') }}</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
