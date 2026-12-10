<x-app-layout>

    <x-slot name="title">
        {{ $title }}
    </x-slot>
    
    <x-slot name="header">
        <div class="relative border-b-2 border-zinc-200">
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
                @php($settingsIndex = collect($tabs)->search(fn (array $tab) => $tab['settings']))
                <flux:navbar
                    x-data="championshipTabs({ onSettings: {{ $onSettings ? 'true' : 'false' }} })"
                    x-bind:class="ready && 'overflow-hidden!'"
                    aria-label="{{ __('Championship') }}"
                    class="-mb-0.5 overflow-x-auto overflow-y-hidden [--color-accent-content:var(--color-orange-600)]"
                >
                    @foreach ($tabs as $index => $tab)
                        <x-tab-link :href="$tab['url']" :active="$tab['current']" :badge="$tab['badge']" data-tab="{{ $index }}" x-show="! hidden.includes({{ $index }})" class="shrink-0">{{ $tab['label'] }}@if ($tab['section'])<span class="lg:hidden"> · {{ $tab['section'] }}</span>@endif</x-tab-link>
                    @endforeach

                    <div x-ref="more" x-show="showsMore" style="display: none" class="shrink-0">
                        <flux:dropdown position="bottom" align="end">
                            <flux:navbar.item icon:trailing="chevron-down">{{ __('More') }}</flux:navbar.item>

                            <flux:menu>
                                @foreach ($tabs as $index => $tab)
                                    @continue($tab['settings'])
                                    <flux:menu.item :href="$tab['url']" x-show="hidden.includes({{ $index }})">
                                        {{ $tab['label'] }}
                                        @if ($tab['badge'])
                                            <span class="ms-auto ps-3 text-xs tabular-nums text-zinc-500">{{ $tab['badge'] }}</span>
                                        @endif
                                    </flux:menu.item>
                                @endforeach

                                @if ($settingsIndex !== false)
                                    <flux:menu.group
                                        :heading="__('Settings')"
                                        x-show="hidden.includes({{ $settingsIndex }}) || (onSettings && ! wide)"
                                        x-bind:class="hidden.some(index => index !== {{ $settingsIndex }}) ? '' : '[&>[data-flux-menu-separator-top]]:hidden'"
                                    >
                                        @foreach ($settings as $item)
                                            <flux:menu.item :href="$item['url']" :aria-current="$item['current'] ? 'page' : null" :class="$item['current'] ? 'text-orange-700!' : ''">{{ $item['label'] }}</flux:menu.item>
                                        @endforeach
                                    </flux:menu.group>
                                @endif
                            </flux:menu>
                        </flux:dropdown>
                    </div>
                </flux:navbar>
            </div>

            @once
                <script>
                    document.addEventListener('alpine:init', () => {
                        /**
                         * Priority+ tabs: the tabs that fit stay in the row, in order, and the others move to the More
                         * menu. The current tab always stays in the row. On small screens the menu also lists the
                         * settings sections, which wide screens show on the side, and the Settings tab names the section.
                         */
                        Alpine.data('championshipTabs', ({ onSettings }) => ({
                            onSettings,
                            hidden: [],
                            wide: true,
                            ready: false,
                            widths: [],
                            current: -1,
                            moreWidth: 0,

                            init() {
                                const tabs = [...this.$el.querySelectorAll('[data-tab]')];
                                this.widths = tabs.map((tab) => tab.getBoundingClientRect().width);
                                this.current = tabs.findIndex((tab) => tab.hasAttribute('data-current'));

                                const more = this.$refs.more;
                                more.style.display = '';
                                this.moreWidth = more.getBoundingClientRect().width;
                                more.style.display = 'none';

                                const media = window.matchMedia('(min-width: 1024px)');
                                this.wide = media.matches;
                                media.addEventListener('change', (event) => {
                                    this.wide = event.matches;
                                    if (this.current >= 0) {
                                        this.widths[this.current] = this.$el.querySelector('[data-current]').getBoundingClientRect().width;
                                    }
                                    this.fit();
                                });

                                new ResizeObserver(() => this.fit()).observe(this.$el);
                                this.fit();
                                this.ready = true;
                            },

                            get showsMore() {
                                return this.hidden.length > 0 || (this.onSettings && ! this.wide);
                            },

                            fit() {
                                const style = window.getComputedStyle(this.$el);
                                const gap = parseFloat(style.columnGap) || 0;
                                const space = this.$el.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
                                const width = (indexes) => indexes.reduce((sum, index) => sum + this.widths[index], 0) + gap * Math.max(indexes.length - 1, 0);
                                const all = this.widths.map((_, index) => index);
                                const withMore = space - this.moreWidth - gap;

                                if (width(all) <= (this.onSettings && ! this.wide ? withMore : space)) {
                                    this.hidden = [];

                                    return;
                                }

                                const visible = this.current >= 0 ? [this.current] : [];

                                for (const index of all) {
                                    if (index === this.current) {
                                        continue;
                                    }

                                    if (width([...visible, index]) > withMore) {
                                        break;
                                    }

                                    visible.push(index);
                                }

                                this.hidden = all.filter((index) => ! visible.includes(index));
                            },
                        }));
                    });
                </script>
            @endonce
        </div>

    </x-slot>


    <div class="pt-3 pb-6 px-4 sm:px-6 lg:px-8">

        {{ $slot }}
        
    </div>
</x-app-layout>
