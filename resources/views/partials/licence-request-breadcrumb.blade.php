{{-- Where a Licence Request sits: under the Enrollment waiting for it, otherwise under My licences. Expects $licenceRequest, and $linksRequest to link the request itself. --}}
@php
    $parentEnrollment = $licenceRequest->enrollments()->active()->with('championship')->oldest()->first();
    $requestLabel = $licenceRequest->holder ? __('Licence request for :holder', ['holder' => $licenceRequest->holder->fullName()]) : __('Licence request');
@endphp
<h2 class="font-semibold text-xl text-zinc-800 leading-tight flex flex-wrap gap-2">
    @if ($parentEnrollment)
        <span><a href="{{ route('my-enrollments.show', $parentEnrollment) }}">{{ __(':championship enrollment', ['championship' => $parentEnrollment->championship->title]) }}</a></span>
    @else
        <span><a href="{{ route('my-licences.index') }}">{{ __('My licences') }}</a></span>
    @endif
    <span>/</span>
    @if ($linksRequest ?? false)
        <span><a href="{{ route('licence-requests.show', $licenceRequest) }}">{{ $requestLabel }}</a></span>
    @else
        <span>{{ $requestLabel }}</span>
    @endif
</h2>
