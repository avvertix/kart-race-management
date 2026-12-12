{{-- What an Enrollment waits for, as a list of enrollments shows it: the driver's next task and how many are left. Expects $enrollment and $progress. --}}
@php
    $todoCount = $progress->todoCount();
@endphp
<span @class(['font-medium text-orange-800' => $todoCount > 0, 'text-zinc-700' => $todoCount === 0])>{{ $progress->nextStep($enrollment) }}</span>
@if ($todoCount > 1)
    <span class="text-zinc-600">&middot; {{ trans_choice('{1} 1 thing left for you|[2,*] :count things left for you', $todoCount) }}</span>
@endif
