<div class="relative">
    <x-search-input id="participant_search" wire:model.live.debounce.750ms="search" wire:keydown.enter="$set('search', $event.target.value);" type="text" placeholder="{{ __('Search participant within championship') }}" name="participant_search" class="block w-full"  />

    @if ($this->participants)
        
        <div class="z-10 max-h-96 overflow-y-scroll absolute p-2 w-full bg-white border border-zinc-300 focus:border-orange-300 focus:ring-3 focus:ring-orange-200/50 rounded-md shadow-xs space-y-2">
            @if ($showingPreviousChampionships)
                <p class="text-sm text-zinc-600">
                    {{ __('No match in this championship. Results from previous championships:') }}
                </p>
            @endif

            @forelse ($this->participants as $item)

                <a wire:key="participant-{{ $item->uuid }}" class="-mx-2 p-2 flex items-start hover:bg-orange-300 focus:bg-orange-300 active:bg-orange-400" href="{{ route('races.participants.create', ['race' => $race->uuid, 'from' => $item->uuid]) }}">
                    <span class="font-mono text-lg block w-1/5 text-center shrink-0 bg-gray-100 group-hover:bg-orange-200 px-2 py-1 rounded-sm mr-2">{{ $item->bib }}</span>
                    <span>
                        {{ $item->first_name }} {{ $item->last_name }}
                        <span class="text-sm text-zinc-600 block">
                            {{ $item->racingCategory?->name ?? __('no category') }} / {{ $item->engine }}
                        </span>
                        @if ($showingPreviousChampionships)
                            <span class="text-sm text-zinc-600 block">{{ $item->championship->title }}</span>
                        @endif
                    </span>
                </a>

            @empty

                <p class="text-zinc-600">
                    {{ __('No participant matching your search ":terms"', ['terms' => $search]) }}
                </p>

            @endforelse
        </div>
    @endif

</div>
