<x-app-layout>
    <x-slot name="title">
        {{ __('My licences') }}
    </x-slot>

    <x-slot name="header">
        <div class="flex flex-wrap justify-between items-center gap-2">
            <h2 class="font-semibold text-xl text-zinc-800 leading-tight">
                {{ __('My licences') }}
            </h2>
            <div class="flex flex-wrap gap-2">
                @can('create', \App\Models\LicenceRequest::class)
                    <form method="POST" action="{{ route('licence-requests.store') }}">
                        @csrf
                        @if ($renewingChampionships->isEmpty())
                            <x-button>{{ __('Renew licence') }}</x-button>
                        @else
                            <x-secondary-button type="submit">{{ __('Renew licence for :year', ['year' => $renewalYear]) }}</x-secondary-button>
                        @endif
                    </form>
                @endcan
                @can('create', \App\Models\Licence::class)
                    <x-secondary-button-link href="{{ route('my-licences.create') }}">
                        {{ __('Add a licence I already have') }}
                    </x-secondary-button-link>
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="pb-12">
        <div class="px-4 sm:px-6 lg:px-8 space-y-4">

            @foreach ($renewingChampionships as $championship)
                <section class="flex flex-wrap items-center justify-between gap-3 rounded-md border border-orange-300 bg-orange-50 p-4">
                    <div class="max-w-prose space-y-1">
                        <p class="font-medium text-zinc-900">{{ __('Racing :championship? Renew while enrolling', ['championship' => $championship->title]) }}</p>
                        <p class="text-sm text-zinc-700">{{ __('Its enrollment can include the :year licence renewal: enroll the driver and the renewal starts with the enrollment.', ['year' => $championship->start_at->year]) }}</p>
                    </div>
                    <x-button-link href="{{ route('public.championships.enrollment', $championship) }}">{{ __('Enroll') }}</x-button-link>
                </section>
            @endforeach

            <p class="text-sm text-zinc-600 max-w-prose">{{ __('The licences of the people you act for: yourself, your children or the drivers of your team. Each licence holds its holder\'s details.') }}</p>

            <p class="text-sm text-zinc-600 max-w-prose">
                {{ __('Licence renewals are requested here. For a first licence, write to the organizer:') }}
                <a href="mailto:{{ config('races.organizer.email') }}" class="text-orange-600 hover:text-orange-900">{{ config('races.organizer.email') }}</a>
            </p>

            @if ($licenceRequests->isNotEmpty())
                <section class="space-y-2">
                    <h3 class="font-semibold text-zinc-800">{{ __('Open requests') }}</h3>
                    <ul class="divide-y divide-zinc-200 rounded-md border border-zinc-200 bg-white">
                        @foreach ($licenceRequests as $licenceRequest)
                            <li class="flex flex-wrap items-center gap-2 p-3">
                                <div class="flex-1 min-w-48">
                                    <p class="font-medium text-zinc-900">{{ $licenceRequest->holder?->fullName() ?? __('Holder not filled in yet') }}</p>
                                    <p class="text-sm text-zinc-500">{{ $licenceRequest->licenceTypeLabel() ?? __('Licence not chosen yet') }} &middot; {{ __('For :year', ['year' => $licenceRequest->validity_year]) }} &middot; {{ $licenceRequest->status->requesterLabel() }}</p>
                                </div>
                                <a href="{{ route('licence-requests.show', $licenceRequest) }}" class="text-sm font-medium text-orange-600 hover:text-orange-900">{{ __('Open') }}</a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($participations->isNotEmpty())
                <section class="space-y-2">
                    <h3 class="font-semibold text-zinc-800">{{ __('From your races') }}</h3>
                    <p class="text-sm text-zinc-600 max-w-prose">{{ __('Licences used in races the organizer confirmed. Add them to renew them or enroll with them.') }}</p>
                    <ul class="divide-y divide-zinc-200 rounded-md border border-zinc-200 bg-white">
                        @foreach ($participations as $participation)
                            <li class="flex flex-wrap items-center gap-2 p-3">
                                <div class="flex-1 min-w-48">
                                    <p class="font-medium text-zinc-900">{{ $participation->first_name }} {{ $participation->last_name }}</p>
                                    <p class="text-sm text-zinc-500">{{ $participation->championship->title }} &middot; {{ __('For :year', ['year' => \App\Actions\TransferParticipationLicence::validityYear($participation)]) }}</p>
                                </div>
                                <form method="POST" action="{{ route('my-licences.transfers.store', $participation) }}">
                                    @csrf
                                    <button type="submit" class="text-sm font-medium text-orange-600 hover:text-orange-900">{{ __('Add to my licences') }}</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <x-table>
                <x-slot name="head">
                    <th scope="col" class="py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-zinc-900 sm:pl-6">{{ __('Holder') }}</th>
                    <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Licence') }}</th>
                    <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Year') }}</th>
                    <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Status') }}</th>
                    <th scope="col" class="relative py-3.5 pl-3 pr-4 sm:pr-6">
                        <span class="sr-only">{{ __('Open') }}</span>
                    </th>
                </x-slot>

                @forelse ($licences as $item)
                    <tr>
                        <td class="py-4 pl-4 pr-3 text-sm text-zinc-900 sm:pl-6 font-medium">{{ $item->holder->fullName() }}</td>
                        <td class="px-3 py-4 text-sm text-zinc-500">
                            <p class="text-zinc-900 font-mono">{{ $item->number }}</p>
                            <p>{{ $item->provider->label() }} &middot; {{ $item->licenceTypeLabel() }}</p>
                        </td>
                        <td class="whitespace-nowrap px-3 py-4 text-sm text-zinc-500">{{ $item->validity_year }}</td>
                        <td class="whitespace-nowrap px-3 py-4 text-sm text-zinc-500">@include('my-licence.partials.status', ['licence' => $item])</td>
                        <td class="relative whitespace-nowrap py-4 pl-3 pr-4 text-right text-sm font-medium sm:pr-6">
                            <div class="flex justify-end items-center gap-3">
                                @if (in_array($item->getKey(), $renewableLicenceIds, true))
                                    <form method="POST" action="{{ route('licence-requests.store') }}">
                                        @csrf
                                        <input type="hidden" name="licence" value="{{ $item->ulid }}">
                                        <button type="submit" class="text-orange-600 hover:text-orange-900">{{ __('Renew for :year', ['year' => $renewalYear]) }}<span class="sr-only">, {{ $item->number }}</span></button>
                                    </form>
                                @endif
                                <a href="{{ route('my-licences.show', $item) }}" class="text-orange-600 hover:text-orange-900">{{ __('Open') }}<span class="sr-only">, {{ $item->number }}</span></a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-3 py-4 space-y-2 text-center">
                            <p>{{ __('No licences yet. Renew one, or add a licence you already have.') }}</p>
                        </td>
                    </tr>
                @endforelse
            </x-table>

        </div>
    </div>
</x-app-layout>
