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
        <div class="min-w-0" x-data="{ open: false }">
            <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-expanded="false" aria-controls="enrollment-steps" class="flex min-h-11 w-full items-center justify-between gap-3 rounded-md bg-white px-3 text-sm font-medium text-zinc-900 shadow-sm ring-1 ring-black/5 lg:hidden">
                {{ __('Change step') }}
                <flux:icon.chevron-down variant="micro" />
            </button>
            <div id="enrollment-steps" class="max-lg:hidden max-lg:mt-3" x-bind:class="{ 'max-lg:hidden': ! open }">
                <flux:navlist aria-label="{{ __('Enrollments') }}" class="[--color-accent-content:var(--color-orange-700)]">
                    @foreach ($list->menu() as $group => $entries)
                        <div role="group" aria-label="{{ $group }}" class="mb-4">
                            <p class="px-3 pb-1 text-sm text-zinc-600">{{ $group }}</p>
                            @foreach ($entries as $entry)
                                <flux:navlist.item :href="$list->url($entry)" :current="$entry === $list->current" :badge="(string) $list->count($entry)">{{ $entry->label() }}</flux:navlist.item>
                            @endforeach
                        </div>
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
                <div class="rounded-lg bg-white px-6 py-12 text-center text-sm shadow-sm ring-1 ring-black/5">
                    @if ($list->current instanceof \App\Enums\EnrollmentStep)
                        <p class="font-medium text-zinc-900">{{ __('This step is done') }}</p>
                        <p class="text-zinc-600">{{ __('No enrollment needs it right now.') }}</p>
                    @else
                        <p>{{ __('No enrollments.') }}</p>
                    @endif
                </div>
            @endforelse

            {{ $list->enrollments->links() }}
        </section>
    </div>
@endif
