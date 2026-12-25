{{-- How many things are left for the driver, kept up to date by the sections saved in place. Expects $count, and $arrivedWith to say first what just happened. --}}
@php
    $left = \App\Support\EnrollmentProgress::leftLabel($count);
@endphp
<h3 id="todo-heading" class="font-semibold text-zinc-900" x-data="{ left: @js($left) }" x-on:checklist-updated.window="left = $event.detail.left">{{ $arrivedWith ?? '' }} <span x-text="left">{{ $left }}</span></h3>
