<x-championship-page-layout :$championship>
    <x-slot name="title">
        {{ $award->name }} - {{ $championship->title }}
    </x-slot>
    <x-slot name="actions">
        @if($award->isPublished())
            <a class="inline-flex items-center gap-2" target="_blank" href="{{ route('public.awards.show', $award) }}">
                <x-ri-external-link-line class="size-4 text-zinc-500 shrink-0" />
                {{ __('Public page') }}
            </a>
        @endif
        @php
            $markdownResults = collect(["## {$award->name} - {$championship->title}", ''])
                ->merge(
                    $ranking
                        ->filter(fn ($entry) => $entry['qualified'] ?? true)
                        ->take($award->isCategoryAward() ? 3 : 6)
                        ->values()
                        ->map(fn ($entry, $index) => ($index + 1).". **{$entry['first_name']} {$entry['last_name']}** ({$entry['bib']}) - ".trans_choice(':value point|:value points', $entry['total_points'], ['value' => $entry['total_points']]))
                )
                ->join("\n");
        @endphp
        @if($ranking->isNotEmpty())
            <button type="button"
                class="inline-flex items-center gap-2"
                x-data="{ copied: false, markdown: @js($markdownResults) }"
                x-on:click="navigator.clipboard?.writeText(markdown).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                <x-ri-markdown-line class="size-4 text-zinc-500 shrink-0" />
                <span x-show="!copied">{{ __('Copy as Markdown') }}</span>
                <span x-show="copied" x-cloak role="status">{{ __('Copied') }}</span>
            </button>
        @endif
        <a class="inline-flex items-center gap-2" target="_blank" href="{{ route('awards.show', ['award' => $award, 'format' => 'pdf']) }}">
            <x-ri-printer-line class="size-4 text-zinc-500 shrink-0" />
            {{ __('Print PDF') }}
        </a>
        @feature(\App\Features\LicencesAndEnrollments::class)
            @can('create', \App\Models\PromoCode::class)
                @if ($ranking->isNotEmpty())
                    <x-secondary-button-link href="{{ route('awards.prize-codes.create', $award) }}">
                        {{ __('Prize codes') }}
                    </x-secondary-button-link>
                @endif
            @endcan
        @endfeature
        @can('update', $award)
            <form action="{{ route('awards.toggle-publish', $award) }}" method="post">
                @csrf
                <x-secondary-button type="submit">
                    {{ $award->isPublished() ? __('Unpublish') : __('Publish') }}
                </x-secondary-button>
            </form>
            <x-button-link href="{{ route('awards.edit', $award) }}">
                {{ __('Edit') }}
            </x-button-link>
        @endcan
        @can('delete', $award)
            <form action="{{ route('awards.destroy', $award) }}" method="post">
                @csrf
                @method('DELETE')
                <button type="submit" class="inline-flex items-center px-4 py-2 bg-red-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-red-500 active:bg-red-700 focus:outline-hidden focus:border-red-700 focus:ring-3 focus:ring-red-200 transition">
                    {{ __('Delete') }}
                </button>
            </form>
        @endcan
    </x-slot>

    <div class="mb-6">
        <dl class="grid grid-cols-2 gap-x-4 gap-y-4 sm:grid-cols-4">
            <div>
                <dt class="text-sm font-medium text-zinc-500">{{ __('Type') }}</dt>
                <dd class="mt-1 text-sm text-zinc-900">{{ $award->type->localizedName() }}</dd>
            </div>

            <div>
                <dt class="text-sm font-medium text-zinc-500">{{ __('Visibility') }}</dt>
                <dd class="mt-1 text-sm">
                    @if($award->isPublished())
                        <span class="inline-flex items-center rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-medium text-green-800">{{ __('Public') }}</span>
                    @else
                        <span class="inline-flex items-center rounded-full bg-zinc-100 px-2.5 py-0.5 text-xs font-medium text-zinc-800">{{ __('Private') }}</span>
                    @endif
                </dd>
            </div>

            @if($award->isCategoryAward())
                <div>
                    <dt class="text-sm font-medium text-zinc-500">{{ __('Category') }}</dt>
                    <dd class="mt-1 text-sm text-zinc-900">{{ $award->category?->name }}</dd>
                </div>
            @else
                <div>
                    <dt class="text-sm font-medium text-zinc-500">{{ __('Categories') }}</dt>
                    <dd class="mt-1 text-sm text-zinc-900">{{ $award->categories->pluck('name')->join(', ') }}</dd>
                </div>
            @endif

            <div>
                <dt class="text-sm font-medium text-zinc-500">{{ __('Ranking mode') }}</dt>
                <dd class="mt-1 text-sm text-zinc-900">
                    {{ $award->ranking_mode->localizedName() }}
                    @if($award->ranking_mode === \App\Models\AwardRankingMode::BestN)
                        ({{ $award->best_n }}@if($award->requiresMinimumRaces()), {{ __('minimum to qualify') }}@endif)
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-sm font-medium text-zinc-500">{{ __('Wildcard filter') }}</dt>
                <dd class="mt-1 text-sm text-zinc-900">{{ $award->wildcard_filter->localizedName() }}</dd>
            </div>

            @if($award->ranking_mode === \App\Models\AwardRankingMode::SpecificRaces)
                <div>
                    <dt class="text-sm font-medium text-zinc-500">{{ __('Races') }}</dt>
                    <dd class="mt-1 text-sm text-zinc-900">{{ $award->races->pluck('title')->join(', ') }}</dd>
                </div>
            @endif
        </dl>
    </div>

    <div class="">
        <x-table>
            <x-slot name="head" class="">
                <th scope="col" class="py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-zinc-900 sm:pl-6">#</th>
                <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Name') }}</th>
                <th scope="col" class="px-3 py-3.5 text-right text-sm font-semibold text-zinc-900">{{ __('Points') }}</th>
                @if($award->isDayAward())
                    <th scope="col" class="px-3 py-3.5 text-center text-sm font-semibold text-zinc-900">{{ __('Session bonus') }}</th>
                    <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Tie-break') }}</th>
                @endif
                @foreach($races as $race)
                    <th scope="col" class="px-3 py-3.5 text-center text-sm font-semibold text-zinc-900 max-w-12 odd:bg-zinc-100"><a href="{{ route('races.results.index', $race) }}" class="block w-full truncate hover:underline">{{ $race->title }}</a></th>
                @endforeach
            </x-slot>

            @forelse ($ranking as $index => $entry)
                @if(! ($entry['qualified'] ?? true) && ($ranking->get($index - 1)['qualified'] ?? true))
                    <tr>
                        <th scope="colgroup" colspan="{{ 3 + $races->count() }}" class="bg-zinc-50 py-2 pl-4 pr-3 text-left text-sm font-semibold text-zinc-900 sm:pl-6">{{ trans_choice('Less than :count race|Less than :count races', $award->best_n, ['count' => $award->best_n]) }}</th>
                    </tr>
                @endif
                <tr @class(['opacity-75' => ! ($entry['qualified'] ?? true)])>
                    <td class="whitespace-nowrap py-4 pl-4 pr-3 text-sm text-zinc-500 sm:pl-6">{{ $index + 1 }}</td>
                    <td class="whitespace-nowrap px-3 py-4 text-sm font-medium text-zinc-900">
                        <a href="{{ route('awards.participants.breakdown', ['award' => $award, 'participant' => $entry['uuid']]) }}" class="text-orange-600 hover:text-orange-900">
                            <span class="inline-block font-mono font-normal mr-2 w-7 text-zinc-900">{{ $entry['bib'] }}</span>{{ $entry['first_name'] }} {{ $entry['last_name'] }}
                        </a>
                    </td>
                    <td class="whitespace-nowrap px-3 py-4 text-sm text-zinc-900 text-right font-semibold">
                        {{ $entry['total_points'] }}
                        @if($award->ranking_mode === \App\Models\AwardRankingMode::BestN)
                            <span class="block text-xs font-normal text-zinc-400">{{ trans_choice(':value race|:value races', count($entry['points_per_race']), ['value' => count($entry['points_per_race'])]) }}</span>
                        @endif
                    </td>
                    @if($award->isDayAward())
                        <td class="whitespace-nowrap px-3 py-4 text-sm text-center text-zinc-900">{{ $entry['session_bonus'] }}</td>
                        <td class="whitespace-nowrap px-3 py-4 text-sm">
                            @include('award.partials.tie-breaks', ['tieBreaks' => $entry['tie_breaks']])
                        </td>
                    @endif
                    @foreach($races as $race)
                        @php
                            $racePoints = $entry['points_per_race'][$race->getKey()] ?? null;
                            $isCounted = !isset($entry['counted_race_ids']) || in_array($race->getKey(), $entry['counted_race_ids']);
                        @endphp
                        <td class="whitespace-nowrap px-3 py-4 text-sm text-center odd:bg-zinc-100 {{ $racePoints !== null && !$isCounted ? ' line-through' : 'text-zinc-900' }}">
                            {{ $racePoints !== null ? $racePoints : '-' }}
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ 3 + $races->count() + ($award->isDayAward() ? 2 : 0) }}" class="px-3 py-4 text-center text-sm text-zinc-500">
                        {{ __('No participants found') }}
                    </td>
                </tr>
            @endforelse
        </x-table>
    </div>

</x-championship-page-layout>
