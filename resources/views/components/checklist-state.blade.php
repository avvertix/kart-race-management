{{-- How an item of the driver's checklist stands, in words: to do, being checked, to fix or done. --}}
@props(['state'])
@use('App\Enums\ChecklistState')

<span {{ $attributes->class([
    'inline-block shrink-0 whitespace-nowrap rounded-full px-2 text-xs font-medium',
    'bg-lime-100 text-lime-800' => $state === ChecklistState::Done,
    'bg-orange-100 text-orange-800' => $state === ChecklistState::ToDo,
    'bg-red-100 text-red-800' => $state === ChecklistState::ToFix,
    'bg-zinc-100 text-zinc-600' => $state === ChecklistState::BeingChecked,
]) }}>{{ $state->label() }}</span>
