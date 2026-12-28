@use('App\Enums\LicenceRequestPaymentStatus')
@use('App\Enums\LicenceRequestStatus')

@php
    $status = $licenceRequest->status;
    $isClosed = $status->isClosed();
    $isPaymentSettled = $licenceRequest->isPaymentSettled();
    $isAwaitingPayment = $licenceRequest->payment_status === LicenceRequestPaymentStatus::AwaitingPayment && ! $isClosed;
    $providerLabel = $licenceRequest->provider?->label();
    $parents = $licenceRequest->parentHolders();

    $panel = match ($status) {
        LicenceRequestStatus::Draft, LicenceRequestStatus::Submitted => null,
        LicenceRequestStatus::Verified => [__('Your request is verified'), $isPaymentSettled
            ? __('The organizer is requesting your licence from :provider.', ['provider' => $providerLabel])
            : __('The organizer checked your request. Once the payment is confirmed, your licence is requested from :provider.', ['provider' => $providerLabel])],
        LicenceRequestStatus::Forwarded => [__('Sent to :provider', ['provider' => $providerLabel]), __('The provider emits the licence. It will appear in My licences, with the temporary licence to download.')],
        LicenceRequestStatus::Emitted => [__('Your licence is ready'), __('Download the temporary licence from the licence page.')],
        LicenceRequestStatus::Rejected => [__('Request rejected'), __('Write to the organizer for any question, including refunds.')],
    };
@endphp

<x-app-layout>
    <x-slot name="title">
        {{ __('Licence request') }}
    </x-slot>
    <x-slot name="header">
        @include('partials.licence-request-breadcrumb', ['licenceRequest' => $licenceRequest])
        <p class="text-sm text-zinc-500">{{ $licenceRequest->licenceTypeLabel() ?? __('Licence not chosen yet') }} &middot; {{ __('For :year', ['year' => $licenceRequest->validity_year]) }} &middot; {{ $licenceRequest->requesterLabel() }}</p>
    </x-slot>

    <div class="pt-3 pb-12 px-4 sm:px-6 lg:px-8 max-w-3xl space-y-4">

        <x-validation-errors />

        @include('partials.waiting-enrollments', ['licenceRequest' => $licenceRequest])

        @if ($panel !== null)
            <section role="status" @class([
                'rounded-md border p-4 space-y-3',
                'border-red-300 bg-red-50 text-red-900' => $status === LicenceRequestStatus::Rejected,
                'border-lime-300 bg-lime-50 text-lime-900' => $status === LicenceRequestStatus::Emitted,
                'border-zinc-200 bg-white text-zinc-900' => ! $isClosed,
            ])>
                <div>
                    <h3 class="font-semibold">{{ $panel[0] }}</h3>
                    <p class="text-sm">{{ $panel[1] }}</p>
                </div>

                @if ($status === LicenceRequestStatus::Rejected && $licenceRequest->rejection_reason)
                    <p class="text-sm"><span class="font-semibold">{{ __('Reason') }}:</span> {{ $licenceRequest->rejection_reason }}</p>
                @endif

                @if ($isAwaitingPayment)
                    <p class="text-sm font-medium">
                        {{ __('Pay :amount so the organizer can request your licence.', ['amount' => $licenceRequest->amountLabel()]) }}
                        <a href="#payment" class="text-orange-700 underline hover:text-orange-900">{{ __('How to pay') }}</a>
                    </p>
                @endif

                @if ($licenceRequest->licence)
                    <x-button-link href="{{ route('my-licences.show', $licenceRequest->licence) }}">{{ __('Open the licence') }}</x-button-link>
                @endif
            </section>
        @endif

        @unless ($isClosed)
            <section class="rounded-md border border-zinc-200 bg-white" aria-labelledby="todo-heading">
                <div class="border-b border-zinc-200 px-4 py-3">
                    @include('partials.checklist-heading', ['count' => $licenceRequest->sectionsForDriver() + ($isAwaitingPayment ? 1 : 0)])
                </div>
                <livewire:licence-request-form :licence-request="$licenceRequest" />
            </section>
        @endunless

        @if ($isClosed || $licenceRequest->payment_status !== LicenceRequestPaymentStatus::AwaitingPrice)
            <section id="payment" class="rounded-md border border-zinc-200 bg-white p-4 space-y-2 scroll-mt-4">
                <h3 class="font-semibold text-zinc-800">{{ __('Payment') }}</h3>
                <p class="text-sm">
                    @if ($licenceRequest->amountLabel())
                        <span class="font-mono tabular-nums">{{ $licenceRequest->amountLabel() }}</span> &middot;
                    @endif
                    {{ $licenceRequest->payment_status->label() }}
                </p>
                @include('licence-request.partials.payment')
            </section>
        @endif

        @if ($isClosed)
            <section class="rounded-md border border-zinc-200 bg-white p-4 space-y-3">
                <h3 class="font-semibold text-zinc-800">{{ __('Your request') }}</h3>
                <dl class="grid grid-cols-3 gap-x-4 gap-y-1 text-sm">
                    <dt class="text-zinc-500">{{ __('Licence') }}</dt>
                    <dd class="col-span-2">{{ collect([$providerLabel, $licenceRequest->licenceTypeLabel()])->filter()->join(' · ') ?: '—' }}</dd>
                    <dt class="text-zinc-500">{{ __('Last year\'s licence number') }}</dt>
                    <dd class="col-span-2 font-mono break-all">{{ $licenceRequest->isFirstLicence() ? __('None, first licence') : $licenceRequest->previous_licence_number ?? '—' }}</dd>
                    <dt class="text-zinc-500">{{ __('Holder') }}</dt>
                    <dd class="col-span-2">{{ $licenceRequest->holder?->fullName() ?? '—' }}</dd>
                    @if ($parents !== [])
                        <dt class="text-zinc-500">{{ __('Parents or guardians') }}</dt>
                        <dd class="col-span-2">{{ collect($parents)->map->fullName()->join(', ') }}</dd>
                    @endif
                </dl>

                @if ($licenceRequest->documents_pruned_at)
                    <p class="border-t border-zinc-200 pt-2 text-sm text-zinc-600">{{ __('Documents deleted on :date after the retention period.', ['date' => $licenceRequest->documents_pruned_at->setTimezone(config('races.timezone'))->isoFormat('D MMMM YYYY')]) }}</p>
                @else
                    <ul class="divide-y divide-zinc-200 border-t border-zinc-200 text-sm">
                        @foreach ($licenceRequest->allRequiredDocuments() as $required)
                            <li class="flex flex-wrap justify-between gap-2 py-2">
                                <span>
                                    {{ $required->document->label() }}
                                    @if ($required->parentIndex !== null)
                                        <span class="text-zinc-500">&middot; {{ ($parents[$required->parentIndex] ?? null)?->fullName() }}</span>
                                    @endif
                                </span>
                                <span class="text-zinc-600">{{ $licenceRequest->uploadFor($required) ? __('Uploaded') : __('Not uploaded yet') }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        @can('delete', $licenceRequest)
            <section class="rounded-md border border-zinc-200 bg-white p-4 space-y-2">
                <h3 class="font-semibold text-zinc-800">{{ __('Delete the request') }}</h3>
                <p class="text-sm text-zinc-600">{{ __('You can delete it while something is still missing. What you entered and uploaded is deleted too.') }}</p>

                <flux:modal.trigger name="confirm-request-deletion">
                    <x-danger-button>{{ __('Delete the request') }}</x-danger-button>
                </flux:modal.trigger>

                <flux:modal name="confirm-request-deletion" class="max-w-lg">
                    <form method="POST" action="{{ route('licence-requests.destroy', $licenceRequest) }}" class="space-y-6">
                        @method('DELETE')
                        @csrf

                        <div>
                            <flux:heading size="lg">{{ __('Delete this licence request?') }}</flux:heading>
                            <flux:subheading>{{ __('What you entered and the files you uploaded are deleted and cannot be restored.') }}</flux:subheading>
                        </div>

                        <div class="flex justify-end gap-2">
                            <flux:modal.close>
                                <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                            </flux:modal.close>

                            <flux:button variant="danger" type="submit">{{ __('Delete the request') }}</flux:button>
                        </div>
                    </form>
                </flux:modal>
            </section>
        @endcan
    </div>
</x-app-layout>
