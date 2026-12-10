<x-app-layout>
    <x-slot name="title">
        {{ __('Enrollments') }}
    </x-slot>

    <x-slot name="header">
        <h2 class="font-semibold text-xl text-zinc-800 leading-tight">
            {{ __('Enrollments') }}
        </h2>
    </x-slot>

    <div class="space-y-6 px-4 pb-12 sm:px-6 lg:px-8">
        @if ($championships->count() > 1)
            <form method="GET" action="{{ route('enrollments.index') }}" class="flex flex-wrap items-end gap-3">
                @foreach ($list::parameters($list->current) as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <div class="min-w-0">
                    <x-label for="championship" value="{{ __('Championship') }}" />
                    <select id="championship" name="championship" class="mt-1 max-w-full truncate rounded-md border-zinc-300 text-base shadow-xs focus:border-orange-300 focus:ring-3 focus:ring-orange-200/50 sm:max-w-md md:text-sm">
                        <option value="">{{ __('All championships') }}</option>
                        @foreach ($championships as $championship)
                            <option value="{{ $championship->uuid }}" @selected($championship->is($list->filter))>{{ $championship->title }}</option>
                        @endforeach
                    </select>
                </div>
                <x-secondary-button type="submit">{{ __('Filter') }}</x-secondary-button>
            </form>
        @endif

        @include('enrollment.partials.list')
    </div>
</x-app-layout>
