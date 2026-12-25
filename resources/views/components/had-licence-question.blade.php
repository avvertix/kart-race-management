{{-- Whether the driver had a licence the year before the one requested. The attributes, e.g. wire:model or x-model, go to both answers. --}}
@props(['year', 'name' => 'had_licence'])
@php
    $answer = 'flex min-h-11 cursor-pointer items-start gap-3 rounded-md border border-zinc-200 bg-white p-3 text-sm hover:border-orange-300 has-[:checked]:border-orange-400 has-[:checked]:bg-orange-50';
    $radio = 'mt-0.5 border-zinc-300 text-orange-600 focus:ring-orange-300';
@endphp
<fieldset class="space-y-2">
    <legend class="font-semibold text-zinc-900">{{ __('Did the driver have a licence in :year?', ['year' => $year - 1]) }}</legend>
    <div class="grid gap-2 sm:grid-cols-2">
        <label class="{{ $answer }}">
            <input type="radio" name="{{ $name }}" value="yes" {{ $attributes->merge(['class' => $radio]) }}>
            <span>
                <span class="block font-medium text-zinc-900">{{ __('Yes') }}</span>
                <span class="block text-zinc-600">{{ __('You need its number: the organizer uses it to check the licence and plan the procedure and costs.') }}</span>
            </span>
        </label>
        <label class="{{ $answer }}">
            <input type="radio" name="{{ $name }}" value="no" {{ $attributes->merge(['class' => $radio]) }}>
            <span>
                <span class="block font-medium text-zinc-900">{{ __('No, it is the first one') }}</span>
                <span class="block text-zinc-600">{{ __('The organizer will get in touch with you, as extra steps may be needed.') }}</span>
            </span>
        </label>
    </div>
</fieldset>
