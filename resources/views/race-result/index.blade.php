<x-app-layout>
    <x-slot name="title">
        {{ __('Results') }} - {{ $race->title }}
    </x-slot>
    <x-slot name="header">
        @include('race.partials.heading')
    </x-slot>

    <div class="pt-3 pb-6 px-4 sm:px-6 lg:px-8">

        <div class="flex justify-between mb-4 items-center">
        
            <div class="flex items-center gap-3">
                @can('create', \App\Models\RunResult::class)
                    <x-button-link href="{{ route('races.results.create', $race) }}">
                        {{ __('Upload results') }}
                    </x-button-link>
                    @if ($runResults->isNotEmpty())
                        <x-button-link href="{{ route('races.heat-grids.index', $race) }}">
                            {{ __('Heats and grids') }}
                        </x-button-link>
                        <form action="{{ route('races.results.link-participants', $race) }}" method="post">
                            @csrf
                            <x-secondary-button type="submit" class="">
                                {{ __('Link all participants') }}
                            </x-secondary-button>
                        </form>
                        @livewire('assign-points-button', ['race' => $race], key('assign-all'))
                        <form action="{{ route('races.results.publish-all', $race) }}" method="post">
                            @csrf
                            <x-secondary-button type="submit">
                                {{ __('Publish all') }}
                            </x-secondary-button>
                        </form>
                    @endif
                @endcan
            </div>

            <div class="flex items-center gap-4">
                 @if ($race->point_multiplier)
                    <p class="flex items-center gap-2">
                        <x-ri-trophy-line class="size-4 text-zinc-500 shrink-0" />
                        {{ __('Coefficient') }} &times;{{ $race->point_multiplier }}
                    </p>
                @endif

                @if ($race->rain)
                    <p class="flex items-center gap-2">
                        <x-ri-heavy-showers-line class="size-4 text-zinc-500 shrink-0" />
                        {{ __('Wet race') }}
                    </p>
                @endif

                <p class="space-x-4">
                    <a class="inline-flex items-center gap-2" target="_blank" href="{{ route('championships.awards.index', $race->championship) }}">
                        <x-ri-external-link-line class="size-4 text-zinc-500 shrink-0" />
                        {{ __('Championship awards') }}
                    </a>
                    <a class="inline-flex items-center gap-2" target="_blank" href="{{ route('public.races.results.index', $race) }}">
                        <x-ri-external-link-line class="size-4 text-zinc-500 shrink-0" />
                        {{ __('Public results') }}
                    </a>
                </p>
            </div>
        </div>


        @error('promote')
            <p class="text-sm text-red-700 mt-4">{{ $message }}</p>
        @enderror

        @forelse ($runResults as $runType => $group)
            <h4 class="font-semibold text-lg text-zinc-700 mt-6 mb-2 flex items-center gap-2">
                {{ $group->first()->run_type->localizedName() }}
                <span class="inline-flex items-center rounded-full bg-white px-2 py-0.5 text-xs font-medium text-zinc-600">{{ $group->count() }}</span>
            </h4>

            <x-table>
                <x-slot name="head">
                    <th scope="col" class="w-2/5 py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-zinc-900 sm:pl-6">{{ __('Title') }}</th>
                    <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Participants') }}</th>
                    <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Published') }}</th>
                    <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Upload date') }}</th>
                    <th scope="col" class="relative py-3.5 pl-3 pr-4 sm:pr-6">
                        <span class="sr-only">{{ __('Actions') }}</span>
                    </th>
                </x-slot>

                @foreach ($group as $runResult)
                    <tr>
                        <td class="whitespace-nowrap py-4 pl-4 pr-3 text-sm font-medium text-zinc-900 sm:pl-6">
                            <a href="{{ route('results.show', $runResult) }}" class="text-orange-600 hover:text-orange-900">{{ $runResult->title }}</a>
                            @if ($runResult->is_generated)
                                <span class="ml-2 inline-flex items-center rounded-full bg-zinc-100 px-2 py-0.5 text-xs font-medium text-zinc-600">{{ __('Calculated') }}</span>
                            @endif
                            @if ($runResult->isPromoted())
                                <span class="ml-2 inline-flex items-center rounded-full bg-orange-100 px-2 py-0.5 text-xs font-medium text-orange-800">{{ __('Scored as :run', ['run' => $runResult->promoted_to->localizedName()]) }}</span>
                            @endif
                            @if ($runResult->red_flag)
                                <span class="ml-2 inline-flex items-center gap-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800"><x-ri-flag-2-fill class="size-3 shrink-0" />{{ __('Red flag') }}</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-3 py-4 text-sm text-zinc-500">
                            {{ $runResult->participant_results_count }}
                            @if ($runResult->unlinked_participants_count > 0)
                                <span class="text-xs">({{ $runResult->unlinked_participants_count }} {{ __('unlinked') }})</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-3 py-4 text-sm">
                            @if ($runResult->isPublished())
                                <span class="text-green-600">{{ __('Published') }}</span>
                            @elseif (! $runResult->canBePublished())
                                <span class="text-zinc-400">{{ __('Not published') }}</span>
                            @else
                                <span class="text-zinc-400">{{ __('Draft') }}</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-3 py-4 text-sm text-zinc-500">
                            <x-time :value="$runResult->created_at" />
                        </td>
                        <td class="relative whitespace-nowrap py-4 pl-3 pr-4 text-right text-sm font-medium sm:pr-6 space-x-4">
                            @can('update', $runResult)
                                <a href="{{ route('results.edit', $runResult) }}" class="text-orange-600 hover:text-orange-900">{{ __('Edit') }}</a>

                                <form class="inline" action="{{ route('results.link-participants', $runResult) }}" method="post">
                                    @csrf
                                    <button type="submit" class="text-orange-600 hover:text-orange-900 cursor-pointer">{{ __('Link') }}</button>
                                </form>
                                @if ($runResult->isPromoted())
                                    <form class="inline" action="{{ route('results.promotion.destroy', $runResult) }}" method="post">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-orange-600 hover:text-orange-900 cursor-pointer">{{ __('Remove promotion') }}</button>
                                    </form>
                                @elseif ($runResult->run_type->isHeat())
                                    <form class="inline-flex items-center gap-1" action="{{ route('results.promotion.store', $runResult) }}" method="post">
                                        @csrf
                                        <select name="run_type" aria-label="{{ __('Promote as') }}" class="rounded-md border-zinc-300 py-0.5 text-sm">
                                            @foreach ([\App\Models\RunType::RACE_1, \App\Models\RunType::RACE_2] as $type)
                                                <option value="{{ $type->value }}">{{ $type->localizedName() }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="text-orange-600 hover:text-orange-900 cursor-pointer">{{ __('Promote') }}</button>
                                    </form>
                                @endif
                                @if ($runResult->canBePublished())
                                    <form class="inline" action="{{ route('results.toggle-publish', $runResult) }}" method="post">
                                        @csrf
                                        <button type="submit" class="text-orange-600 hover:text-orange-900 cursor-pointer">
                                            {{ $runResult->isPublished() ? __('Unpublish') : __('Publish') }}
                                        </button>
                                    </form>
                                @endif
                                <form class="inline" action="{{ route('results.destroy', $runResult) }}" method="post">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-orange-600 hover:text-orange-900 cursor-pointer">{{ __('Delete') }}</button>
                                </form>
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </x-table>
        @empty
            <p class="text-zinc-600 p-4">{{ __('No results uploaded.') }}</p>
        @endforelse

        <div class="flex justify-between items-center mt-10 mb-2">
            <h4 class="font-semibold text-lg text-zinc-700">{{ __('Day awards') }}</h4>
            @can('create', \App\Models\ChampionshipAward::class)
                <a href="{{ route('championships.awards.create', ['championship' => $race->championship, 'type' => 'day', 'race' => $race]) }}" class="text-sm text-orange-600 hover:text-orange-900">{{ __('Add day award') }}</a>
            @endcan
        </div>

        @forelse ($dayAwards as $dayAward)
            <div class="mb-6">
                <p class="flex items-center gap-2 mb-2">
                    <a href="{{ route('awards.show', $dayAward['award']) }}" class="font-semibold text-orange-600 hover:text-orange-900">{{ $dayAward['award']->name }}</a>
                    <span class="text-sm text-zinc-500">{{ $dayAward['award']->categories->pluck('name')->join(', ') }}</span>
                </p>

                <x-table>
                    <x-slot name="head">
                        <th scope="col" class="py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-zinc-900 sm:pl-6">#</th>
                        <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Name') }}</th>
                        <th scope="col" class="px-3 py-3.5 text-right text-sm font-semibold text-zinc-900">{{ __('Points') }}</th>
                        <th scope="col" class="px-3 py-3.5 text-right text-sm font-semibold text-zinc-900">{{ __('Session bonus') }}</th>
                        <th scope="col" class="px-3 py-3.5 text-right text-sm font-semibold text-zinc-900">{{ __('Total') }}</th>
                        <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Tie-break') }}</th>
                    </x-slot>

                    @forelse ($dayAward['ranking'] as $index => $entry)
                        <tr>
                            <td class="whitespace-nowrap py-4 pl-4 pr-3 text-sm text-zinc-500 sm:pl-6">{{ $index + 1 }}</td>
                            <td class="whitespace-nowrap px-3 py-4 text-sm font-medium text-zinc-900">
                                <a href="{{ route('awards.participants.breakdown', ['award' => $dayAward['award'], 'participant' => $entry['uuid']]) }}" class="text-orange-600 hover:text-orange-900">
                                    <span class="inline-block font-mono font-normal mr-2 w-7 text-zinc-900">{{ $entry['bib'] }}</span>{{ $entry['first_name'] }} {{ $entry['last_name'] }}
                                </a>
                            </td>
                            <td class="whitespace-nowrap px-3 py-4 text-sm text-zinc-500 text-right">{{ $entry['points_per_race'][$race->getKey()] ?? 0 }}</td>
                            <td class="whitespace-nowrap px-3 py-4 text-sm text-zinc-500 text-right">{{ $entry['session_bonus'] }}</td>
                            <td class="whitespace-nowrap px-3 py-4 text-sm text-zinc-900 text-right font-semibold">{{ $entry['total_points'] }}</td>
                            <td class="whitespace-nowrap px-3 py-4 text-sm">
                                @include('award.partials.tie-breaks', ['tieBreaks' => $entry['tie_breaks']])
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-3 py-4 text-center text-sm text-zinc-500">{{ __('No participants found') }}</td>
                        </tr>
                    @endforelse
                </x-table>
            </div>
        @empty
            <p class="text-zinc-600 p-4">{{ __('No day awards configured for this race.') }}</p>
        @endforelse
    </div>
</x-app-layout>
