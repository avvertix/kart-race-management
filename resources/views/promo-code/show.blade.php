<x-championship-page-layout :$championship>
    <x-slot name="title">
        {{ __('Promo code') }} {{ $promoCode->code }} - {{ $championship->title }}
    </x-slot>
    <x-slot name="actions">
        <x-button-link href="{{ route('championships.promo-codes.index', $championship) }}">
            {{ __('All promo codes') }}
        </x-button-link>
        @can('update', $promoCode)
            <x-button-link href="{{ route('championships.promo-codes.edit', [$championship, $promoCode]) }}">
                {{ __('Edit notes') }}
            </x-button-link>
        @endcan
    </x-slot>

    <div class="grid gap-6 md:grid-cols-3">
        <div class="md:col-span-2 space-y-6">
            <div class="rounded-md border border-zinc-200 bg-white p-6 space-y-4">
                <div class="flex items-center justify-between gap-4">
                    <p class="font-mono text-2xl font-bold tracking-widest text-zinc-900">{{ $promoCode->code }}</p>
                    <div class="flex gap-4">
                        @include('promo-code.partials.status-actions')
                    </div>
                </div>

                <dl class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <dt class="text-sm text-zinc-500">{{ __('Gives') }}</dt>
                        <dd class="text-zinc-900">{{ $promoCode->benefit() }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm text-zinc-500">{{ __('Status') }}</dt>
                        <dd class="text-zinc-900">
                            {{ $promoCode->status->label() }}
                            @if ($promoCode->claimed_at)
                                &middot; <x-time :value="$promoCode->claimed_at" />
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm text-zinc-500">{{ __('Issued by') }}</dt>
                        <dd class="text-zinc-900">{{ $promoCode->createdBy?->name }} &middot; <x-time :value="$promoCode->created_at" /></dd>
                    </div>
                    @if ($promoCode->award)
                        <div>
                            <dt class="text-sm text-zinc-500">{{ __('Prize of the award') }}</dt>
                            <dd class="text-zinc-900">
                                <a href="{{ route('awards.prize-codes.create', $promoCode->award) }}" class="text-orange-600 hover:text-orange-900">{{ $promoCode->award->name }}</a>
                                &middot; {{ $promoCode->award->championship->title }} &middot; {{ __('position :position', ['position' => $promoCode->award_position]) }}
                            </dd>
                        </div>
                    @endif
                    @if ($promoCode->creditedEnrollment)
                        <div>
                            <dt class="text-sm text-zinc-500">{{ __('Credit of the enrollment') }}</dt>
                            <dd class="text-zinc-900">
                                <a href="{{ route('enrollments.show', $promoCode->creditedEnrollment) }}" class="text-orange-600 hover:text-orange-900">{{ $promoCode->creditedEnrollment->paymentCode() }}</a>
                            </dd>
                        </div>
                    @endif
                    <div class="sm:col-span-2">
                        <dt class="text-sm text-zinc-500">{{ __('Notes') }}</dt>
                        <dd class="text-zinc-900 whitespace-pre-line">{{ $promoCode->notes ?? '—' }}</dd>
                    </div>
                </dl>
            </div>

            @if ($promoCode->status === \App\Enums\PromoCodeStatus::Claimed)
                <div class="rounded-md border border-zinc-200 bg-white p-6 space-y-4">
                    <h3 class="font-semibold text-zinc-900">{{ __('Claimed for') }}</h3>

                    <dl class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-sm text-zinc-500">{{ __('Licence') }}</dt>
                            <dd class="text-zinc-900">
                                @if ($promoCode->licence)
                                    @can('view', $promoCode->licence)
                                        <a href="{{ route('licences.show', $promoCode->licence) }}" class="text-orange-600 hover:text-orange-900">{{ $promoCode->licence->holder->fullName() }} &middot; {{ $promoCode->licence->number }}</a>
                                    @else
                                        {{ $promoCode->licence->holder->fullName() }} &middot; {{ $promoCode->licence->number }}
                                    @endcan
                                @else
                                    {{ __('A licence number typed in a race registration') }}
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-sm text-zinc-500">{{ __('Claimed by') }}</dt>
                            <dd class="text-zinc-900">{{ $promoCode->claimedBy ? $promoCode->claimedBy->name.' ('.$promoCode->claimedBy->email.')' : __('Without an account') }}</dd>
                        </div>
                        @if ($promoCode->entitlement)
                            <div>
                                <dt class="text-sm text-zinc-500">{{ __('Used') }}</dt>
                                <dd class="text-zinc-900">{{ $promoCode->entitlement->mode->describe($promoCode->entitlement->used()) }}</dd>
                            </div>
                            <div>
                                <dt class="text-sm text-zinc-500">{{ __('Remaining') }}</dt>
                                <dd class="text-zinc-900">{{ $promoCode->entitlement->mode->describe($promoCode->entitlement->remaining) }}</dd>
                            </div>
                        @endif
                    </dl>
                </div>

                @if ($promoCode->entitlement)
                    <x-table>
                        <x-slot name="head">
                            <th scope="col" class="py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-zinc-900 sm:pl-6">{{ __('Race') }}</th>
                            <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Participant') }}</th>
                            <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-zinc-900">{{ __('Discount') }}</th>
                        </x-slot>

                        @forelse ($promoCode->entitlement->participants as $participant)
                            <tr>
                                <td class="whitespace-nowrap py-4 pl-4 pr-3 text-sm text-zinc-900 sm:pl-6">
                                    <a href="{{ route('races.participants.index', $participant->race) }}" class="hover:text-orange-900">{{ $participant->race->title }}</a>
                                    <span class="block text-zinc-500">{{ $participant->race->period }}</span>
                                </td>
                                <td class="whitespace-nowrap px-3 py-4 text-sm text-zinc-500">{{ $participant->bib }} &middot; {{ $participant->full_name }}</td>
                                <td class="whitespace-nowrap px-3 py-4 text-sm text-zinc-500">{{ \App\Models\Currency::EUR->format($participant->pivot->amount) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-3 py-4 text-center text-sm text-zinc-500">{{ __('Not used in any race registration yet.') }}</td>
                            </tr>
                        @endforelse
                    </x-table>
                @endif
            @endif
        </div>

        <div class="rounded-md border border-zinc-200 bg-white p-6 space-y-4 self-start">
            <h3 class="font-semibold text-zinc-900">{{ __('Public page') }}</h3>
            <p class="text-sm text-zinc-600">{{ __('Send this link, or the QR code, to the winner or customer. It shows no personal data.') }}</p>

            <flux:input :label="__('Code')" :value="$promoCode->code" readonly copyable class:input="font-mono" />

            <flux:input :label="__('Link')" :value="route('public.promo-codes.show', $promoCode)" readonly copyable />

            <div class="space-y-2">
                <div class="w-40" aria-hidden="true">{!! $promoCode->qrCodeSvg() !!}</div>
                <div class="flex flex-wrap gap-2">
                    <flux:button size="sm" icon="arrow-down-tray" :href="route('championships.promo-codes.qr-code', [$championship, $promoCode, 'png'])">{{ __('QR code PNG') }}</flux:button>
                    <flux:button size="sm" icon="arrow-down-tray" :href="route('championships.promo-codes.qr-code', [$championship, $promoCode, 'svg'])">{{ __('QR code SVG') }}</flux:button>
                    <flux:button size="sm" icon="printer" target="_blank" :href="route('championships.promo-codes.print', ['championship' => $championship, 'codes' => [$promoCode->ulid]])">{{ __('Print') }}</flux:button>
                </div>
            </div>

            <a href="{{ route('public.promo-codes.show', $promoCode) }}" target="_blank" class="inline-block text-sm text-orange-600 hover:text-orange-900">{{ __('Open the public page') }}</a>
        </div>
    </div>
</x-championship-page-layout>
