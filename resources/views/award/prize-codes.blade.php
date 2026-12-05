<x-championship-page-layout :$championship>
    <x-slot name="title">
        {{ __('Prize codes') }} - {{ $award->name }} - {{ $championship->title }}
    </x-slot>
    <x-slot name="actions">
        <x-button-link href="{{ route('awards.show', $award) }}">
            {{ __('Back to award') }}
        </x-button-link>
    </x-slot>

    <div class="space-y-6">
        <div>
            <h3 class="text-lg font-semibold text-zinc-900">{{ __('Prize codes for :award', ['award' => $award->name]) }}</h3>
            <p class="text-sm text-zinc-600">{{ __('Reward the top positions with promo codes for race fees. Each position gets its own prize, and its own code to send to the driver: codes are not claimed for anyone.') }}</p>
        </div>

        @if ($hasUnpublishedResults)
            <flux:callout variant="warning" icon="exclamation-triangle" :text="__('Some results are not published yet and change this ranking. Check them before issuing the prizes.')" />
        @endif

        <x-validation-errors />

        @if ($winners->isEmpty())
            <p class="text-sm text-zinc-600">{{ __('Nobody is ranked in this award yet.') }}</p>
        @else
            @if ($award->requiresMinimumRaces())
                <p class="text-sm text-zinc-600">{{ __('Drivers who raced fewer than :count races are proposed too, when their points would put them among the rewarded positions. They are labelled: give them a prize only if you decide to.', ['count' => $award->best_n]) }}</p>
            @endif

            <form method="GET" action="{{ route('awards.prize-codes.create', $award) }}" class="flex items-end gap-2">
                <div>
                    <x-label for="positions" value="{{ __('Positions to reward') }}" />
                    <x-input id="positions" type="number" min="1" max="30" name="positions" class="mt-1 block w-24" :value="$positions" />
                </div>
                <x-secondary-button type="submit">{{ __('Update') }}</x-secondary-button>
            </form>

            @if ($championships->isEmpty())
                <flux:callout variant="secondary" icon="information-circle" :text="__('No championship from this one onwards uses promo codes. Turn them on in the settings of the championship the prizes are for.')" />
            @else
                <form method="POST" action="{{ route('awards.prize-codes.store', $award) }}" class="space-y-6">
                    @csrf

                    @if ($championships->count() === 1)
                        <input type="hidden" name="championship" value="{{ $championships->first()->uuid }}">
                        <p class="text-sm text-zinc-900">{{ __('The codes can be used in :championship.', ['championship' => $championships->first()->title]) }}</p>
                    @else
                        <fieldset class="space-y-2">
                            <legend class="text-sm font-medium text-zinc-900">{{ __('Which championship are the prizes for?') }}</legend>
                            @foreach ($championships as $item)
                                <label class="flex items-start gap-3">
                                    <input type="radio" name="championship" value="{{ $item->uuid }}" @checked(old('championship') === $item->uuid) required class="mt-0.5 border-zinc-300 text-orange-600 focus:ring-orange-300">
                                    <span class="text-sm text-zinc-900">{{ $item->title }} <span class="text-zinc-500">&middot; {{ $item->period }}</span></span>
                                </label>
                            @endforeach
                            <x-input-error for="championship" class="mt-2" />
                        </fieldset>
                    @endif

                    <fieldset class="space-y-2">
                        <legend class="text-sm font-medium text-zinc-900">{{ __('What the prizes give') }}</legend>
                        @foreach (\App\Enums\EntitlementMode::cases() as $mode)
                            <label class="flex items-start gap-3">
                                <input type="radio" name="mode" value="{{ $mode->value }}" @checked(old('mode', \App\Enums\EntitlementMode::Balance->value) === $mode->value) class="mt-0.5 border-zinc-300 text-orange-600 focus:ring-orange-300">
                                <span class="text-sm text-zinc-900">{{ $mode->label() }}</span>
                            </label>
                        @endforeach
                        <p class="text-sm text-zinc-600">{{ __('The same for every position: each one gets its own amount, the number of race fees or the balance in euros, e.g. 50.00. Leave the amount empty for no prize.') }}</p>
                        <x-input-error for="mode" class="mt-2" />
                    </fieldset>

                    <x-table>
                        <x-slot name="head">
                            <th scope="col" class="py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-zinc-900 sm:pl-6">{{ __('Position') }}</th>
                            <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Driver') }}</th>
                            <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Points') }}</th>
                            <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Prize') }}</th>
                        </x-slot>

                        @foreach ($winners as $position => $winner)
                            @php
                                $code = $issued->get($position);
                            @endphp
                            <tr>
                                <td class="whitespace-nowrap py-4 pl-4 pr-3 text-sm text-zinc-900 sm:pl-6">{{ $position }}</td>
                                <td class="whitespace-nowrap px-3 py-4 text-sm text-zinc-900">
                                    {{ $winner['first_name'] }} {{ $winner['last_name'] }} <span class="text-zinc-500">&middot; {{ $winner['bib'] }}</span>
                                    @unless ($winner['qualified'] ?? true)
                                        <flux:badge size="sm" color="amber" class="ms-2">{{ __('Not qualified: :count of :required races', ['count' => $winner['races_counted'], 'required' => $award->best_n]) }}</flux:badge>
                                    @endunless
                                </td>
                                <td class="whitespace-nowrap px-3 py-4 text-sm text-zinc-500">{{ $winner['total_points'] }}</td>
                                <td class="px-3 py-4 text-sm text-zinc-500">
                                    @if ($code)
                                        <a href="{{ route('championships.promo-codes.show', [$code->championship, $code]) }}" class="font-mono text-orange-600 hover:text-orange-900">{{ $code->code }}</a>
                                        &middot; {{ $code->benefit() }} &middot; {{ $code->status->label() }}
                                        <span class="block">{{ $code->championship->title }}</span>
                                    @else
                                        <input type="hidden" name="prizes[{{ $position }}][racer_hash]" value="{{ $winner['racer_hash'] }}">
                                        <label class="sr-only" for="prize-amount-{{ $position }}">{{ __('Amount for position :position', ['position' => $position]) }}</label>
                                        <x-input id="prize-amount-{{ $position }}" type="text" inputmode="decimal" name="prizes[{{ $position }}][amount]" class="block w-28" :value="old('prizes.'.$position.'.amount')" />
                                        <x-input-error for="prizes.{{ $position }}.amount" class="mt-1" />
                                        <x-input-error for="prizes.{{ $position }}" class="mt-1" />
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </x-table>

                    @if ($winners->keys()->diff($issued->keys())->isNotEmpty())
                        <x-button type="submit">{{ __('Issue prize codes') }}</x-button>
                    @endif
                </form>
            @endif
        @endif
    </div>
</x-championship-page-layout>
