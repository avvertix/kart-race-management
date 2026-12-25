@php
    $championships = $statistics->races->pluck('championship')->unique('id')->sortBy('title')->values();
    $perChampionship = $statistics->perChampionship();
    $average = fn (float $value): string => number_format($value, 1, ',', '.');
    $counts = $statistics->races->mapWithKeys(fn ($race): array => [(string) $race->uuid => (int) $race->participations]);
@endphp
<x-app-layout>
    <x-slot name="title">
        {{ __('Statistics') }}
    </x-slot>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-zinc-800 leading-tight">
            {{ __('Statistics') }}
        </h2>
    </x-slot>

    <div
        class="pt-3 pb-6 px-4 sm:px-6 lg:px-8 space-y-6"
        x-data="{
            counts: @js($counts),
            selected: @js($selected),
            format: new Intl.NumberFormat('it-IT', { minimumFractionDigits: 1, maximumFractionDigits: 1 }),
            get participations() { return this.selected.reduce((sum, uuid) => sum + (this.counts[uuid] ?? 0), 0) },
            get average() { return this.format.format(this.selected.length ? this.participations / this.selected.length : 0) },
            allSelected(uuids) { return uuids.every((uuid) => this.selected.includes(uuid)) },
            someSelected(uuids) { return uuids.some((uuid) => this.selected.includes(uuid)) },
            toggleDay(uuids) {
                this.selected = this.allSelected(uuids)
                    ? this.selected.filter((uuid) => ! uuids.includes(uuid))
                    : [...new Set([...this.selected, ...uuids])]
            },
            syncUrl() {
                const url = new URL(window.location.href)
                url.searchParams.delete('races[]')
                this.selected.forEach((uuid) => url.searchParams.append('races[]', uuid))
                window.history.replaceState(null, '', url)
            },
        }"
        x-init="$watch('selected', () => syncUrl())"
    >

        <form method="GET" action="{{ route('statistics.index') }}" class="flex items-end gap-2">
            <div>
                <label for="year" class="block text-sm font-medium text-zinc-700">{{ __('Year') }}</label>
                <select id="year" name="year" class="mt-1 rounded-sm border-zinc-300 text-base tabular-nums" onchange="this.form.submit()">
                    @foreach ($years as $item)
                        <option value="{{ $item }}" @selected($item === $year)>{{ $item }}</option>
                    @endforeach
                </select>
            </div>
            <noscript><x-button>{{ __('Show') }}</x-button></noscript>
        </form>

        <p class="text-sm text-zinc-600">{{ __('Participations count the confirmed participants, wildcards included, of races already held and not cancelled. A driver racing in two races counts twice.') }}</p>

        <div class="grid sm:grid-cols-3 gap-4 lg:gap-6">
            <div class="text-lg p-4 bg-white shadow-sm rounded-sm">
                <p>{{ __('Participations') }}</p>
                <p class="text-xl md:text-3xl font-black tabular-nums">{{ $statistics->participations() }}</p>
                <p class="tabular-nums">{{ trans_choice(':count race|:count races', $statistics->racesCount()) }}</p>
            </div>
            <div class="text-lg p-4 bg-white shadow-sm rounded-sm">
                <p>{{ __('Average per race day') }}</p>
                <p class="text-xl md:text-3xl font-black tabular-nums">{{ $average($statistics->averagePerRaceDay()) }}</p>
                <p class="tabular-nums">{{ trans_choice(':count race day|:count race days', $statistics->raceDays()->count()) }}</p>
            </div>
            <div class="text-lg p-4 bg-white shadow-sm rounded-sm">
                <p>{{ __('Average per race') }}</p>
                <table class="mt-1 w-full text-base">
                    @foreach ($championships as $championship)
                        <tr>
                            <td>{{ $championship->title }}</td>
                            <td class="text-right font-bold tabular-nums">{{ $average($perChampionship->get($championship->getKey())->averagePerRace()) }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
        </div>

        <div class="space-y-2">
            @if ($statistics->races->isNotEmpty())
                <div
                    class="sticky top-0 z-10 flex min-h-14 flex-wrap items-center gap-x-6 gap-y-2 rounded-sm border px-4 py-2 text-base shadow-sm transition-colors duration-150 motion-reduce:transition-none"
                    x-bind:class="selected.length > 0 ? 'border-orange-200 bg-orange-50' : 'border-zinc-200 bg-white'"
                    role="status"
                    aria-live="polite"
                    data-selection
                >
                    <p x-show="selected.length === 0" x-cloak class="text-zinc-600">{{ __('Tick races in the table to add them up, or tick a date to select all races of that day.') }}</p>
                    <template x-if="selected.length > 0">
                        <div class="contents">
                            <p><span class="font-bold">{{ __('Selected races') }}</span> <span class="font-black tabular-nums" x-text="selected.length"></span></p>
                            <p>{{ __('Participations') }} <span class="font-black tabular-nums" x-text="participations"></span></p>
                            <p>{{ __('Average per race') }} <span class="font-black tabular-nums" x-text="average"></span></p>
                            <flux:button size="sm" variant="ghost" class="ml-auto" x-on:click="selected = []">{{ __('Clear selection') }}</flux:button>
                        </div>
                    </template>
                </div>
            @endif

            <x-table>
                <x-slot name="head">
                    <th scope="col" class="py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-zinc-900 sm:pl-6">{{ __('Date') }}</th>
                    <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Track') }}</th>
                    @foreach ($championships as $championship)
                        <th scope="col" class="px-3 py-3.5 text-right text-sm font-semibold text-zinc-900">{{ $championship->title }}</th>
                    @endforeach
                    <th scope="col" class="py-3.5 pl-3 pr-4 text-right text-sm font-semibold text-zinc-900 sm:pr-6">{{ __('Total') }}</th>
                </x-slot>

                @forelse ($statistics->raceDays() as $raceDay)
                    @php
                        $dayUuids = $raceDay->races->map(fn ($race): string => (string) $race->uuid)->values();
                        $dayLabel = $raceDay->date->isoFormat('D MMM YYYY');
                    @endphp
                    <tr>
                        <td class="whitespace-nowrap p-0 text-sm text-zinc-900">
                            <label class="flex min-h-11 cursor-pointer items-center gap-3 py-3 pl-4 pr-3 sm:pl-6">
                                <input
                                    type="checkbox"
                                    class="rounded-sm border-zinc-300"
                                    aria-label="{{ __('Select all races of :date at :track', ['date' => $dayLabel, 'track' => $raceDay->track]) }}"
                                    x-bind:checked="allSelected(@js($dayUuids))"
                                    x-effect="$el.indeterminate = someSelected(@js($dayUuids)) && ! allSelected(@js($dayUuids))"
                                    x-on:change="toggleDay(@js($dayUuids))"
                                >
                                <span class="tabular-nums">{{ $dayLabel }}</span>
                            </label>
                        </td>
                        <td class="whitespace-nowrap px-3 py-3 text-sm text-zinc-500">{{ $raceDay->track }}</td>
                        @foreach ($championships as $championship)
                            <td class="whitespace-nowrap p-0 text-sm">
                                @foreach ($raceDay->races->where('championship_id', $championship->getKey()) as $race)
                                    <label
                                        class="flex min-h-11 cursor-pointer items-center justify-end gap-3 px-3 py-3"
                                        x-bind:class="selected.includes(@js((string) $race->uuid)) && 'bg-orange-50 text-orange-900'"
                                    >
                                        <span class="tabular-nums">{{ $race->participations }}</span>
                                        <input
                                            type="checkbox"
                                            value="{{ $race->uuid }}"
                                            class="rounded-sm border-zinc-300"
                                            aria-label="{{ $race->title }} · {{ $championship->title }} · {{ $dayLabel }}: {{ trans_choice(':count participation|:count participations', $race->participations) }}"
                                            x-model="selected"
                                            @checked(in_array((string) $race->uuid, $selected, true))
                                        >
                                    </label>
                                @endforeach
                            </td>
                        @endforeach
                        <td class="whitespace-nowrap py-3 pl-3 pr-4 text-sm text-right font-bold tabular-nums sm:pr-6">{{ $raceDay->participations() }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $championships->count() + 3 }}" class="px-3 py-4 text-center">{{ __('No races held in :year', ['year' => $year]) }}</td>
                    </tr>
                @endforelse
            </x-table>
        </div>
    </div>
</x-app-layout>
