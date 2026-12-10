<x-championship-page-layout :$championship>
    <x-slot name="title">
        {{ $title }}
    </x-slot>

    @isset($actions)
        <x-slot name="actions">
            {{ $actions }}
        </x-slot>
    @endisset

    <div class="flex items-start gap-10 max-lg:flex-col max-lg:gap-6">
        <div class="w-full lg:w-56 lg:shrink-0">
            <flux:navlist aria-label="{{ __('Settings') }}" class="lg:-ms-3">
                @foreach ($items as $item)
                    <flux:navlist.item :href="$item['url']" :current="$item['current']">{{ $item['label'] }}</flux:navlist.item>
                @endforeach
            </flux:navlist>
        </div>

        <flux:separator class="lg:hidden" />

        <div class="min-w-0 flex-1 self-stretch">
            {{ $slot }}
        </div>
    </div>
</x-championship-page-layout>
