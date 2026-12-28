{{-- The circle in front of an item of the driver's checklist. Next to its label or an x-checklist-state, which say the same in words. --}}
@props(['state'])
@use('App\Enums\ChecklistState')

<span {{ $attributes->class([
    'mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold',
    'bg-lime-600 text-white' => $state === ChecklistState::Done,
    'border-2 border-orange-500 bg-white' => $state === ChecklistState::ToDo,
    'bg-red-600 text-white' => $state === ChecklistState::ToFix,
    'bg-zinc-200 text-zinc-700' => $state === ChecklistState::BeingChecked,
]) }} aria-hidden="true">{{ match ($state) { ChecklistState::Done => '✓', ChecklistState::BeingChecked => '…', ChecklistState::ToFix => '!', ChecklistState::ToDo => '' } }}</span>
