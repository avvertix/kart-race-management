@php
    $selectClass = 'rounded-md border-zinc-300 text-sm shadow-xs focus:border-orange-300 focus:ring-3 focus:ring-orange-200/50';
@endphp

<x-app-layout>
    <x-slot name="title">
        {{ __('Licence requests') }}
    </x-slot>

    <x-slot name="header">
        <h2 class="font-semibold text-xl text-zinc-800 leading-tight">
            {{ __('Licences and requests') }}
        </h2>
        <div class="mt-3">
            @include('licence.partials.tabs')
        </div>
    </x-slot>

    <div class="pb-12">
        <div class="px-4 sm:px-6 lg:px-8 space-y-4">

            <nav class="flex flex-wrap gap-2 pt-2" aria-label="{{ __('Requests in progress') }}">
                @foreach (\App\Enums\LicenceRequestTurn::cases() as $item)
                    <a href="{{ route('licence-request-reviews.index', array_filter(['turn' => $item->value, 'first_licence' => $onlyFirstLicences ? 1 : null])) }}" @if ($turn === $item) aria-current="page" @endif @class([
                        'inline-flex min-h-11 items-center gap-2 rounded-md border px-4 text-sm font-medium',
                        'border-orange-500 bg-orange-50 text-orange-900' => $turn === $item,
                        'border-zinc-300 bg-white text-zinc-700 hover:bg-zinc-50' => $turn !== $item,
                    ])>{{ $item->label() }} <span class="tabular-nums">{{ $queue->count($item) }}</span></a>
                @endforeach
            </nav>

            <form method="GET" action="{{ route('licence-request-reviews.index') }}" class="flex flex-wrap items-end gap-3">
                @if ($turn)
                    <input type="hidden" name="turn" value="{{ $turn->value }}">
                @endif
                <div>
                    <x-label for="status" value="{{ __('Status') }}" />
                    <select id="status" name="status" class="mt-1 {{ $selectClass }}">
                        <option value="">{{ __('In progress') }}</option>
                        @foreach (\App\Enums\LicenceRequestStatus::cases() as $item)
                            <option value="{{ $item->value }}" @selected($status === $item)>{{ $item->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-label for="first_licence" value="{{ __('Request') }}" />
                    <select id="first_licence" name="first_licence" class="mt-1 {{ $selectClass }}">
                        <option value="">{{ __('All requests') }}</option>
                        <option value="1" @selected($onlyFirstLicences)>{{ __('First licences') }}</option>
                    </select>
                </div>
                <x-secondary-button type="submit">{{ __('Filter') }}</x-secondary-button>
            </form>

            <x-table>
                <x-slot name="head">
                    <th scope="col" class="py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-zinc-900 sm:pl-6">{{ __('Holder') }}</th>
                    <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Licence') }}</th>
                    <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Started') }}</th>
                    <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Documents') }}</th>
                    <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Payment') }}</th>
                    <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Status') }}</th>
                    <th scope="col" class="relative py-3.5 pl-3 pr-4 sm:pr-6">
                        <span class="sr-only">{{ __('Open') }}</span>
                    </th>
                </x-slot>

                @forelse ($licenceRequests as $item)
                    <tr>
                        <td class="py-4 pl-4 pr-3 text-sm text-zinc-900 sm:pl-6 font-medium">{{ $item->displayName() }}</td>
                        <td class="px-3 py-4 text-sm text-zinc-500">
                            <p class="text-zinc-900">{{ $item->provider?->label() }} &middot; {{ $item->licenceTypeLabel() ?? __('Licence not chosen yet') }}</p>
                            @include('partials.first-licence-badge', ['licenceRequest' => $item])
                            @if ($item->previous_licence_number)
                                <p class="font-mono">{{ $item->previous_licence_number }}</p>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-3 py-4 text-sm text-zinc-500">
                            <x-time :value="$item->submitted_at ?? $item->created_at" />
                        </td>
                        <td class="whitespace-nowrap px-3 py-4 text-sm text-zinc-500">
                            @if ($item->documents_pruned_at)
                                {{ __('Documents deleted') }}
                            @else
                                {{ __(':uploaded of :total uploaded', ['uploaded' => $item->documents->count(), 'total' => $item->allRequiredDocuments()->count()]) }}
                                @if ($item->documentsToCheck()->isNotEmpty())
                                    <span class="block font-medium text-orange-800">{{ trans_choice('{1} 1 to check|[2,*] :count to check', $item->documentsToCheck()->count()) }}</span>
                                @endif
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-3 py-4 text-sm text-zinc-500">
                            {{ $item->payment_status->label() }}
                            @if ($item->amountLabel())
                                <span class="block font-mono tabular-nums">{{ $item->amountLabel() }}</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-3 py-4 text-sm text-zinc-500">{{ $item->organizerLabel() }}</td>
                        <td class="relative whitespace-nowrap py-4 pl-3 pr-4 text-right text-sm font-medium sm:pr-6">
                            <a href="{{ route('licence-request-reviews.show', $item) }}" class="text-orange-600 hover:text-orange-900">{{ __('Open') }}<span class="sr-only">, {{ $item->holder?->fullName() }}</span></a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-3 py-4 text-center">{{ __('No licence requests.') }}</td>
                    </tr>
                @endforelse
            </x-table>

            {{ $licenceRequests->links() }}
        </div>
    </div>
</x-app-layout>
