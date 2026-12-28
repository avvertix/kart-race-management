{{-- Marks a section the driver changed since the organizer viewed it. Expects $section and $changedSections. --}}
@if (in_array($section->value, $changedSections, true))
    <span class="inline-block rounded-full bg-sky-100 px-2 text-xs font-medium text-sky-800">{{ __('Changed') }}</span>
@endif
