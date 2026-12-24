<x-app-layout>
    <x-slot name="title">
        {{ __('Enrollments') }}
    </x-slot>

    {{-- The title of the list is the heading of the page, next to the menu. --}}
    <div class="px-4 pt-6 pb-12 sm:px-6 lg:px-8">
        @if ($list->isEmpty())
            <h2 class="mb-6 text-xl font-semibold text-zinc-800">{{ __('Enrollments') }}</h2>
        @endif

        @include('enrollment.partials.list')
    </div>
</x-app-layout>
