<x-app-layout>
    <x-slot name="title">
        {{ $race->title }} - {{ __('Payments') }} - {{ $championship->title }}
    </x-slot>
    <x-slot name="header">
        @include('race.partials.heading')
    </x-slot>

    <div class="px-4 sm:px-6 lg:px-8">

        <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-6">

            {{-- Totals box --}}
            <div class="p-4 bg-white shadow-sm rounded-sm">

                <p class="font-medium">{{ $totals['completed_participants'] }} / {{ $totals['total_participants'] }} {{ __('confirmed participants') }}</p>
                <p class="font-medium">{{ $totals['confirmed_participants'] }} {{ __('payment confirmed') }}</p>
                <div class="mt-1 space-y-0.5 text-sm">
                    <p class="text-zinc-500">{{ __('Expected') }}: <x-price class="font-medium text-zinc-700">{{ $totals['total_amount'] }}</x-price></p>
                    <p class="text-zinc-500">{{ __('Collected') }}: <x-price class="font-medium text-green-700">{{ $totals['confirmed_amount'] }}</x-price></p>
                    @if ($totals['to_collect_amount'] > 0)
                        <p class="text-zinc-500">{{ __('To collect') }}: <x-price class="font-medium text-amber-700">{{ $totals['to_collect_amount'] }}</x-price></p>
                    @endif
                    @if ($totals['to_refund_amount'] > 0)
                        <p class="text-zinc-500">{{ __('To refund') }}: <x-price class="font-medium text-amber-700">{{ $totals['to_refund_amount'] }}</x-price></p>
                    @endif
                </div>
            </div>

            {{-- Per-channel boxes --}}
            @foreach ($summary as $item)
                <div class="p-4 bg-white shadow-sm rounded-sm">
                    <p class="text-2xl font-black">
                        {{ $item['count'] }}
                    </p>
                    <p class="font-medium">{{ $item['channel']?->localizedName() ?? __('Not set') }}</p>
                    @if ($item['channel'] !== null)
                        <div class="mt-1 space-y-0.5 text-sm">
                            <p class="text-zinc-500">{{ __('Expected') }}: <x-price class="font-medium text-zinc-700">{{ $item['amount'] }}</x-price></p>
                            <p class="text-zinc-500">{{ __('Collected') }}: <x-price class="font-medium text-green-700">{{ $item['confirmed_amount'] }}</x-price></p>
                        </div>
                    @endif
                </div>
            @endforeach

        </div>

        <form method="GET" action="{{ route('races.payments', $race) }}" class="flex flex-col lg:flex-row items-stretch lg:items-center gap-3 mb-4">
            <x-search-input
                id="payment_search"
                type="text"
                placeholder="{{ __('Search participant using bib, name or last name') }}"
                name="s"
                class="w-full md:grow"
                :value="$search"
            />

            <div class="flex flex-col sm:flex-row gap-2 sm:gap-3">
                <flux:select size="sm" name="channel" class="w-full sm:w-auto">
                    <option value="">{{ __('All payment channels') }}</option>
                    @foreach(\App\Models\PaymentChannelType::cases() as $channel)
                        <option value="{{ $channel->value }}" @selected($filterChannel === (string) $channel->value)>{{ $channel->localizedName() }}</option>
                    @endforeach
                    <option value="none" @selected($filterChannel === 'none')>{{ __('Not set') }}</option>
                </flux:select>

                <flux:select size="sm" name="confirmed" class="w-full sm:w-auto">
                    <option value="">{{ __('All participants') }}</option>
                    <option value="confirmed" @selected($filterConfirmed === 'confirmed')>{{ __('Payment confirmed') }}</option>
                    <option value="unconfirmed" @selected($filterConfirmed === 'unconfirmed')>{{ __('Payment not confirmed') }}</option>
                </flux:select>

                <x-button type="submit">{{ __('Apply filter') }}</x-button>

                @if ($search || $filterChannel || $filterConfirmed)
                    <x-secondary-button-link href="{{ route('races.payments', $race) }}" variant="ghost">{{ __('Clear all filters') }}</x-secondary-button-link>
                @endif
            </div>
        </form>

        <x-table>
            <x-slot name="head">
                <th scope="col" class="w-4/12 py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-zinc-600 sm:pl-6">{{ __('Bib') }} ▼ / {{ __('Driver') }}</th>
                <th scope="col" class=" px-3 py-3.5 text-left text-sm font-semibold text-zinc-600">{{ __('Amount') }}</th>
                <th scope="col" class=" px-3 py-3.5 text-left text-sm font-semibold text-zinc-600">{{ __('Payment Channel') }}</th>
                <th scope="col" class=" px-3 py-3.5 text-left text-sm font-semibold text-zinc-600">{{ __('Bank transfer reason') }}</th>
                <th scope="col" class=" px-3 py-3.5 text-left text-sm font-semibold text-zinc-600">{{ __('Registration date') }}</th>
                <th scope="col" class=" px-3 py-3.5 text-left text-sm font-semibold text-zinc-600">{{ __('Payment proof') }}</th>
                <th scope="col" class=" px-3 py-3.5 text-left text-sm font-semibold text-zinc-600">{{ __('Confirmed') }}</th>
            </x-slot>

            @forelse ($participants as $item)
                @php $transferReason = $item->id . ' ' . $item->full_name . ' iscrizione gara' @endphp
                <tr class="relative {{ $item->payment_confirmed_at ? 'bg-green-50' : '' }}">
                    <td class="whitespace-nowrap py-4 pl-4 pr-3 text-zinc-900 sm:pl-6 font-medium">
                        <a href="{{ route('races.participants.index', ['race' => $race, 'pid' => $item->id]) }}">
                        <span class="font-mono text-lg inline-block bg-gray-100 px-2 py-1 rounded-sm mr-2">{{ $item->bib }}</span>
                        {{ $item->first_name }} {{ $item->last_name }}
                        </a>
                    </td>
                    <td class="whitespace-nowrap px-3 py-4 text-zinc-900">
                        <x-price class="font-mono">{{ $item->price()->last() }}</x-price>
                        <x-payment-difference :participant="$item" class="block" />
                    </td>
                    <td class="whitespace-nowrap px-3 py-4 text-zinc-900">
                        @if ($item->payment_channel)
                            {{ $item->payment_channel->localizedName() }}
                        @else
                            <span class="text-zinc-400">—</span>
                        @endif
                    </td>
                    <td class="px-3 py-4 text-zinc-900 text-sm font-mono">
                        {{ $transferReason }}
                    </td>
                    <td class="whitespace-nowrap px-3 py-4 text-zinc-900 text-sm">
                        <x-time :value="$item->created_at" />
                    </td>
                    <td class="px-3 py-4 text-zinc-900 text-sm">
                        @forelse ($item->payments as $payment)
                            <a class="text-orange-600 hover:text-orange-900 block" href="{{ $payment->downloadUrl }}" target="_blank">
                                <x-time :value="$payment->created_at" />
                            </a>
                        @empty
                            <span class="text-zinc-400">—</span>
                        @endforelse
                    </td>
                    <td class="whitespace-nowrap px-3 py-4 text-sm">
                        <form action="{{ route('participants.confirm-payment', $item) }}" method="POST">
                            @csrf
                            @if ($item->payment_confirmed_at)
                                <button type="submit" class="inline-flex items-center gap-1 text-green-700 hover:text-green-900">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="w-4 h-4 shrink-0">
                                        <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                                    </svg>
                                    <x-time :value="$item->payment_confirmed_at" />
                                </button>
                            @else
                                @if ($item->payment_channel)
                                    <button type="submit" class="text-orange-600 hover:text-orange-900 font-medium ">
                                        {{ __('Confirm payment') }}
                                    </button>
                                @endif
                            @endif
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="px-3 py-4 text-center text-zinc-500">
                        @if ($search || $filterChannel || $filterConfirmed)
                            {{ __('No participants match the current filters.') }}
                        @else
                            {{ __('No participants at the moment') }}
                        @endif
                    </td>
                </tr>
            @endforelse
        </x-table>

    </div>
</x-app-layout>
