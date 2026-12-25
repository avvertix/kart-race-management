{{-- Marks a request for a first licence to the organizer. Expects $licenceRequest, null when there is none. --}}
@if ($licenceRequest?->isFirstLicence())
    <span class="inline-block rounded-full bg-sky-100 px-2 text-xs font-medium whitespace-nowrap text-sky-800">{{ __('First licence') }}</span>
@endif
