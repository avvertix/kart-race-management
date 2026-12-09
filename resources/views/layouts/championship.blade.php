<x-app-layout>

    <x-slot name="title">
        {{ $title }}
    </x-slot>
    
    <x-slot name="header">
        <div class="relative border-b-2 border-zinc-200 pb-5 sm:pb-0">
            <div class="md:flex md:items-center md:justify-between">
                <h2 class="font-semibold text-xl text-zinc-800 leading-tight">
                    {{ $championship->title }}
                </h2>

                @if (isset($actions))
                    <div {{ $actions->attributes->class(['mt-3','flex','md:absolute','md:top-3','md:right-0','md:mt-0','gap-2']) }}>
                        {{ $actions }}
                    </div>
                @endif

            </div>
            <div class="mt-2 flex items-center text-sm text-zinc-500">
                <div>
                    <svg class="mr-1.5 h-5 w-5 shrink-0 text-zinc-400" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M5.75 2a.75.75 0 01.75.75V4h7V2.75a.75.75 0 011.5 0V4h.25A2.75 2.75 0 0118 6.75v8.5A2.75 2.75 0 0115.25 18H4.75A2.75 2.75 0 012 15.25v-8.5A2.75 2.75 0 014.75 4H5V2.75A.75.75 0 015.75 2zm-1 5.5c-.69 0-1.25.56-1.25 1.25v6.5c0 .69.56 1.25 1.25 1.25h10.5c.69 0 1.25-.56 1.25-1.25v-6.5c0-.69-.56-1.25-1.25-1.25H4.75z" clip-rule="evenodd" />
                    </svg>
                </div>
                {{ __('Period') }} {{ $championship->period }}
            </div>
            <div class="mt-3">

                <flux:navbar scrollable class="-mb-0.5 [--color-accent-content:var(--color-orange-600)]">
                    
                    <x-tab-link href="{{ route('championships.show', $championship) }}" :active="request()->routeIs('championships.show', $championship)">{{ __('Races') }}</x-tab-link>
                    
                    <x-tab-link href="{{ route('championships.participants.index', $championship) }}" :active="request()->routeIs('championships.participants.index', $championship)">{{ __('Participants') }}</x-tab-link>

                    @feature(\App\Features\LicencesAndEnrollments::class)
                        @if (auth()->user()?->can('viewAny', \App\Models\Enrollment::class) && $championship->listsEnrollments())
                            <x-tab-link href="{{ route('championships.enrollments.index', $championship) }}" :active="request()->routeIs('championships.enrollments.*', 'enrollments.*')">{{ __('Enrollments') }}</x-tab-link>
                        @endif
                    @endfeature
                    
                    <x-tab-link href="{{ route('championships.bib-reservations.index', $championship) }}" :active="request()->routeIs('championships.bib-reservations.index', $championship) || request()->routeIs('bib-reservations.*')">{{ __('Race Number Reservations') }}</x-tab-link>
                    
                    @if ($championship->entitlements_enabled && \Laravel\Pennant\Feature::active(\App\Features\LicencesAndEnrollments::class))
                        @can('viewAny', \App\Models\PromoCode::class)
                            <x-tab-link href="{{ route('championships.promo-codes.index', $championship) }}" :active="request()->routeIs('championships.promo-codes.*')">{{ __('Promo codes') }}</x-tab-link>
                        @endcan
                    @else
                        <x-tab-link href="{{ route('championships.bonuses.index', $championship) }}" :active="request()->routeIs('championships.bonuses.*', $championship) || request()->routeIs('bonuses.*') || request()->routeIs('championships.bonus-settings.*')">{{ __('Bonus') }}</x-tab-link>
                    @endif

                    <x-tab-link href="{{ route('championships.categories.index', $championship) }}" :active="request()->routeIs('championships.categories.index', $championship) || request()->routeIs('categories.*')">{{ __('Categories') }}</x-tab-link>
                    
                    <x-tab-link href="{{ route('championships.tire-options.index', $championship) }}" :active="request()->routeIs('championships.tire-options.*') || request()->routeIs('tire-options.*')">{{ __('Tires') }}</x-tab-link>

                    <x-tab-link href="{{ route('championships.point-schemes.index', $championship) }}" :active="request()->routeIs('championships.point-schemes.*') || request()->routeIs('point-schemes.*')">{{ __('Point Schemes') }}</x-tab-link>

                    <x-tab-link href="{{ route('championships.awards.index', $championship) }}" :active="request()->routeIs('championships.awards.*') || request()->routeIs('awards.*')">{{ __('Awards') }}</x-tab-link>

                    @can('merge', \App\Models\Participant::class)
                        <x-tab-link href="{{ route('championships.duplicate-drivers.index', $championship) }}" :active="request()->routeIs('championships.duplicate-drivers.*')">{{ __('Duplicate drivers') }}</x-tab-link>
                    @endcan

                    @can('viewAny', \App\Models\ChampionshipPenalty::class)
                        <x-tab-link href="{{ route('championships.penalties.index', $championship) }}" :active="request()->routeIs('championships.penalties.*') || request()->routeIs('penalties.*')">{{ __('Saved Penalties') }}</x-tab-link>
                    @endcan

                </flux:navbar>
            </div>       
        </div>

    </x-slot>


    <div class="pt-3 pb-6 px-4 sm:px-6 lg:px-8">

        {{ $slot }}
        
    </div>
</x-app-layout>
