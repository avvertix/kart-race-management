<x-championship-page-layout :$championship>
    <x-slot name="title">
        {{ __('Promo codes') }} - {{ $championship->title }}
    </x-slot>
    <x-slot name="actions">
        @can('create', \App\Models\PromoCode::class)
            <x-button-link href="{{ route('championships.promo-codes.create', $championship) }}">
                {{ __('Issue a promo code') }}
            </x-button-link>
        @endcan
    </x-slot>

    <div class="space-y-4" x-data="{ selected: 0, count() { this.selected = $root.querySelectorAll('[data-print-selection]:checked').length } }">
        <form method="GET" action="{{ route('championships.promo-codes.index', $championship) }}" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
            <x-search-input
                id="promo_code_search"
                type="text"
                placeholder="{{ __('Search by code or notes') }}"
                name="s"
                class="w-full md:grow"
                :value="$search"
            />

            @if ($direction === 'asc')
                <input type="hidden" name="direction" value="asc">
            @endif

            <div class="flex gap-2 sm:gap-3">
                <x-button type="submit">{{ __('Search') }}</x-button>

                @if ($search)
                    <x-secondary-button-link href="{{ route('championships.promo-codes.index', ['championship' => $championship, 'direction' => $direction === 'asc' ? 'asc' : null]) }}" variant="ghost">{{ __('Clear search') }}</x-secondary-button-link>
                @endif
            </div>
        </form>

        @if ($promoCodes->isNotEmpty())
            <form id="print-promo-codes" method="GET" action="{{ route('championships.promo-codes.print', $championship) }}" target="_blank" class="flex flex-wrap items-center gap-2">
                @if ($direction === 'asc')
                    <input type="hidden" name="direction" value="asc">
                @endif
                <flux:button type="submit" size="sm" icon="printer" :loading="false" x-bind:disabled="selected === 0">
                    {{ __('Print selected') }} <span x-show="selected > 0" x-text="'(' + selected + ')'"></span>
                </flux:button>
                <flux:button size="sm" icon="printer" target="_blank" :href="route('championships.promo-codes.print', ['championship' => $championship, 's' => $search, 'direction' => $direction === 'asc' ? 'asc' : null])">
                    {{ $search ? __('Print all matching') : __('Print all') }}
                </flux:button>
            </form>
        @endif

        <x-table>
            <x-slot name="head">
                <th scope="col" class="py-3.5 pl-4 sm:pl-6 w-8">
                    <x-checkbox aria-label="{{ __('Select all codes on this page') }}" x-on:change="$root.querySelectorAll('[data-print-selection]').forEach(checkbox => checkbox.checked = $event.target.checked); count()" />
                </th>
                <th scope="col" class="py-3.5 pl-3 pr-3 text-left text-sm font-semibold text-zinc-900">{{ __('Code') }}</th>
                <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900" aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}">
                    <a href="{{ route('championships.promo-codes.index', ['championship' => $championship, 'direction' => $direction === 'asc' ? 'desc' : 'asc', 's' => $search]) }}" class="hover:text-orange-700">
                        {{ __('Created') }} {{ $direction === 'asc' ? '▲' : '▼' }}
                        <span class="sr-only">{{ $direction === 'asc' ? __('Show newest first') : __('Show oldest first') }}</span>
                    </a>
                </th>
                <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Gives') }}</th>
                <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Status') }}</th>
                <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Notes') }}</th>
                <th scope="col" class="relative py-3.5 pl-3 pr-4 sm:pr-6">
                    <span class="sr-only">{{ __('Actions') }}</span>
                </th>
            </x-slot>

            @forelse ($promoCodes as $item)
                <tr>
                    <td class="py-4 pl-4 sm:pl-6">
                        <x-checkbox name="codes[]" value="{{ $item->ulid }}" form="print-promo-codes" data-print-selection aria-label="{{ __('Select :code', ['code' => $item->code]) }}" x-on:change="count()" />
                    </td>
                    <td class="whitespace-nowrap py-4 pl-3 pr-3 text-sm font-medium">
                        @can('view', $item)
                            <a href="{{ route('championships.promo-codes.show', [$championship, $item]) }}" class="font-mono text-zinc-900 hover:text-orange-700">{{ $item->code }}</a>
                        @else
                            <a href="{{ route('public.promo-codes.show', $item) }}" class="font-mono text-zinc-900 hover:text-orange-700">{{ $item->code }}</a>
                        @endcan
                    </td>
                    <td class="whitespace-nowrap px-3 py-4 text-sm text-zinc-500"><x-time :value="$item->created_at" /></td>
                    <td class="whitespace-nowrap px-3 py-4 text-sm text-zinc-500">{{ $item->benefit() }}</td>
                    <td class="whitespace-nowrap px-3 py-4 text-sm text-zinc-500">
                        {{ $item->status->label() }}
                        @if ($item->claimed_at)
                            &middot; <x-time :value="$item->claimed_at" />
                        @endif
                    </td>
                    <td class="px-3 py-4 text-sm text-zinc-500 whitespace-pre-line">{{ $item->notes }}</td>
                    <td class="relative whitespace-nowrap py-4 pl-3 pr-4 text-right text-sm font-medium sm:pr-6">
                        <div class="flex justify-end gap-4">
                            @can('view', $item)
                                <a href="{{ route('championships.promo-codes.show', [$championship, $item]) }}" class="text-orange-600 hover:text-orange-900">{{ __('Details') }}<span class="sr-only">, {{ $item->code }}</span></a>
                            @endcan
                            @include('promo-code.partials.status-actions', ['promoCode' => $item])
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="px-3 py-4 text-center">
                        @if ($search)
                            {{ __('No promo codes match the search.') }}
                        @else
                            {{ __('No promo codes issued yet.') }}
                        @endif
                    </td>
                </tr>
            @endforelse
        </x-table>

        {{ $promoCodes->links() }}
    </div>
</x-championship-page-layout>
