{{--
    The enrollments of a step or status next to the menu of all of them, for one championship or all.
    $list: App\Support\EnrollmentList
--}}
@if ($list->isEmpty())
    <div class="rounded-lg bg-white px-6 py-12 text-center text-sm shadow-sm ring-1 ring-black/5">
        <p class="font-medium text-zinc-900">{{ __('No enrollments yet') }}</p>
        <p class="text-zinc-600">{{ __('Enrollments show here once drivers enroll in a championship.') }}</p>
    </div>
@else
    <div class="grid items-start gap-6 lg:grid-cols-[16rem_minmax(0,1fr)] lg:gap-8">
        <div class="min-w-0">
            <div class="lg:hidden">
                <x-label for="enrollment-list" value="{{ __('Show') }}" />
                <select id="enrollment-list" x-data x-on:change="window.location = $event.target.value" class="mt-1 block min-h-11 w-full rounded-md border-zinc-300 text-base shadow-xs focus:border-orange-300 focus:ring-3 focus:ring-orange-200/50">
                    @foreach ($list->menu() as $group => $entries)
                        <optgroup label="{{ $group }}">
                            @foreach ($entries as $entry)
                                <option value="{{ $list->url($entry) }}" @selected($entry === $list->current)>{{ $entry->label() }} ({{ $list->count($entry) }})</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <div class="max-lg:hidden">
                <flux:navlist aria-label="{{ __('Enrollments') }}" class="lg:-ms-3 [--color-accent-content:var(--color-orange-700)]">
                    @foreach ($list->menu() as $group => $entries)
                        <flux:navlist.group :heading="$group" role="group" :aria-label="$group" class="not-last:mb-4">
                            @foreach ($entries as $entry)
                                <flux:navlist.item :href="$list->url($entry)" :current="$entry === $list->current" :badge="(string) $list->count($entry)">{{ $entry->label() }}</flux:navlist.item>
                            @endforeach
                        </flux:navlist.group>
                    @endforeach
                </flux:navlist>
            </div>
        </div>

        <section class="min-w-0 space-y-6" aria-labelledby="enrollment-step-title">
            <div>
                <h3 id="enrollment-step-title" class="text-lg font-semibold text-zinc-900">{{ $list->current->label() }}</h3>
                @if ($list->current instanceof \App\Enums\EnrollmentStep)
                    <p class="text-sm text-zinc-600">{{ $list->current->description() }}</p>
                @endif
            </div>

            @forelse ($list->enrollments->groupBy('championship_id') as $enrollments)
                <div>
                    @if ($list->championship === null)
                        @php($championship = $enrollments->first()->championship)
                        <h4 class="flex items-baseline justify-between gap-4 pb-2 text-sm">
                            <a href="{{ route('championships.enrollments.index', [$championship, ...$list::parameters($list->current)]) }}" class="font-medium text-balance text-zinc-900 hover:text-orange-900">{{ $championship->title }}</a>
                            <span class="shrink-0 text-zinc-600">{{ $championship->period }}</span>
                        </h4>
                    @endif
                    <ul class="divide-y divide-zinc-200 rounded-lg bg-white shadow-sm ring-1 ring-black/5">
                        @foreach ($enrollments as $item)
                            @include('enrollment.partials.row')
                        @endforeach
                    </ul>
                </div>
            @empty
                <div class="rounded-lg bg-white px-6 py-8 text-center text-sm shadow-sm ring-1 ring-black/5">
                    @if ($list->current instanceof \App\Enums\EnrollmentStep)
                        <p class="font-medium text-zinc-900">{{ __('This step is done') }}</p>
                        <p class="text-zinc-600">{{ __('No enrollment needs it right now.') }}</p>
                    @else
                        <p>{{ __('No enrollments.') }}</p>
                    @endif
                    @if ($next = $list->nextWithWork())
                        <a href="{{ $list->url($next) }}" class="mt-3 inline-flex min-h-11 items-center gap-1 font-medium text-orange-700 hover:text-orange-900">
                            {{ __('Next: :step (:count)', ['step' => $next->label(), 'count' => $list->count($next)]) }}
                            <flux:icon.arrow-right variant="micro" />
                        </a>
                    @endif
                </div>
            @endforelse

            {{ $list->enrollments->links() }}
        </section>
    </div>
@endif
