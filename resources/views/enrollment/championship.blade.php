<x-championship-page-layout :$championship>
    <x-slot name="title">
        {{ __('Enrollments') }} - {{ $championship->title }}
    </x-slot>
    <x-slot name="actions">
        @if (auth()->user()->can('review', \App\Models\Enrollment::class) && $championship->enrollment->enabled && ! $championship->enrollment->hasClosed())
            <x-button-link href="{{ route('championships.enrollments.create', $championship) }}">
                {{ __('Enroll a licence') }}
            </x-button-link>
        @endif
    </x-slot>

    @include('enrollment.partials.list')
</x-championship-page-layout>
