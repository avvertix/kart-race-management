<span class="block space-y-1 text-sm">
    <span class="block font-medium text-zinc-900">{{ $option['title'] }} &middot; <span class="tabular-nums">{{ $option['amount'] }}</span></span>
    @if ($option['description'])
        <span class="block whitespace-pre-line text-zinc-600">{{ $option['description'] }}</span>
    @endif
    @if ($option['terms'] !== [])
        <span class="flex flex-wrap gap-1 pt-1">
            @foreach ($option['terms'] as $term)
                <span class="rounded bg-zinc-100 px-1.5 py-0.5 text-xs text-zinc-700">{{ $term }}</span>
            @endforeach
        </span>
    @endif
    @if ($option['raceFeeDiscountNote'])
        <span class="block text-zinc-600">{{ $option['raceFeeDiscountNote'] }}</span>
    @endif
</span>
