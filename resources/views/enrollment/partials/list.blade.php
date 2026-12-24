{{--
    The enrollments next to the menu: the full list, and what the organizer can do now, for one championship or all.
    $list: App\Support\EnrollmentList
    $championships: the championships to choose from, only on the page of all of them
--}}
@if ($list->isEmpty())
    <div class="rounded-lg bg-white px-6 py-12 text-center text-sm shadow-sm ring-1 ring-black/5">
        <p class="font-medium text-zinc-900">{{ __('No enrollments yet') }}</p>
        <p class="text-zinc-600">{{ __('Enrollments show here once drivers enroll in a championship.') }}</p>
    </div>
@else
    <div class="grid items-start gap-6 lg:grid-cols-[17rem_minmax(0,1fr)] lg:gap-8">
        <flux:navlist aria-label="{{ __('Enrollments') }}" class="min-w-0 lg:-ms-3 [--color-accent-content:var(--color-orange-700)]">
            <flux:navlist.item :href="$list->url()" :current="$list->step === null" :aria-current="$list->step === null ? 'page' : null">{{ __('All enrollments') }}</flux:navlist.item>
            @foreach (\App\Enums\EnrollmentStep::cases() as $step)
                <flux:navlist.item :href="$list->url($step)" :current="$step === $list->step" :aria-current="$step === $list->step ? 'page' : null" :badge="(string) $list->count($step)">{{ $step->label() }}</flux:navlist.item>
            @endforeach
        </flux:navlist>

        <section class="min-w-0 space-y-4" aria-labelledby="enrollment-list-title">
            <div>
                @if ($list->championship === null)
                    <h2 id="enrollment-list-title" class="flex items-center text-xl font-semibold text-balance text-zinc-800 lg:mt-px lg:min-h-8">{{ $list->title() }}</h2>
                @else
                    <h3 id="enrollment-list-title" class="flex items-center text-lg font-semibold text-balance text-zinc-900 lg:mt-px lg:min-h-8">{{ $list->title() }}</h3>
                @endif
                @if ($list->step)
                    <p class="text-sm text-zinc-600">{{ $list->step->description() }}</p>
                @endif
            </div>

            @include('enrollment.partials.filters')

            @if ($list->enrollments->isEmpty())
                <div class="rounded-lg bg-white px-6 py-8 text-center text-sm shadow-sm ring-1 ring-black/5">
                    @if ($list->step)
                        <p class="font-medium text-zinc-900">{{ __('This step is done') }}</p>
                        <p class="text-zinc-600">{{ __('No enrollment needs it right now.') }}</p>
                    @else
                        <p>{{ __('No enrollment matches the filters.') }}</p>
                    @endif
                    @if ($next = $list->nextWithWork())
                        <a href="{{ $list->url($next) }}" class="mt-3 inline-flex min-h-11 items-center gap-1 font-medium text-orange-700 hover:text-orange-900">
                            {{ __('Next: :step (:count)', ['step' => $next->label(), 'count' => $list->count($next)]) }}
                            <flux:icon.arrow-right variant="micro" />
                        </a>
                    @endif
                </div>
            @else
                <div class="@container overflow-hidden rounded-lg bg-white shadow-sm ring-1 ring-black/5">
                    <table class="w-full text-left text-sm text-zinc-600 @max-3xl:block">
                        <thead class="border-b border-zinc-200 text-xs text-zinc-600 @max-3xl:hidden">
                            <tr>
                                <th scope="col" class="w-1/4 py-3 pr-3 pl-6 font-medium">{{ __('Driver') }}</th>
                                <th scope="col" class="px-3 py-3 font-medium">{{ __('Payment') }}</th>
                                <th scope="col" class="px-3 py-3 font-medium">{{ __('Race number') }}</th>
                                <th scope="col" class="w-1/4 px-3 py-3 font-medium">{{ __('Licence') }}</th>
                                <th scope="col" class="py-3 pr-6 pl-3 font-medium">{{ $list->step ? __('Submitted on') : __('Latest activity') }}</th>
                            </tr>
                        </thead>
                        @foreach ($list->enrollments->groupBy('championship_id') as $enrollments)
                            <tbody class="divide-y divide-zinc-200 not-last:border-b not-last:border-zinc-200 @max-3xl:block">
                                @if ($list->championship === null)
                                    @php($championship = $enrollments->first()->championship)
                                    <tr class="bg-zinc-50 @max-3xl:block">
                                        <th scope="rowgroup" colspan="5" class="px-4 py-2 font-normal @max-3xl:block @3xl:px-6">
                                            <span class="flex items-baseline justify-between gap-4">
                                                <a href="{{ $list->urlIn($championship) }}" class="font-medium text-balance text-zinc-900 hover:text-orange-900">{{ $championship->title }}</a>
                                                <span class="shrink-0 tabular-nums">{{ $championship->period }}</span>
                                            </span>
                                        </th>
                                    </tr>
                                @endif
                                @foreach ($enrollments as $item)
                                    @include('enrollment.partials.row')
                                @endforeach
                            </tbody>
                        @endforeach
                    </table>
                </div>
            @endif

            {{ $list->enrollments->links() }}
        </section>
    </div>
@endif
