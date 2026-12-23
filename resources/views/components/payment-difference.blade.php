@props(['participant'])

@php
    $difference = $participant->paymentDifference();
@endphp

@if ($difference !== 0)
    <span {{ $attributes->merge(['class' => 'text-sm text-amber-700']) }}>
        {{ __('Paid :amount', ['amount' => \App\Models\Currency::EUR->format($participant->paidAmount())]) }},
        {{ $difference > 0
            ? __(':amount to collect', ['amount' => \App\Models\Currency::EUR->format($difference)])
            : __(':amount to refund', ['amount' => \App\Models\Currency::EUR->format(-$difference)]) }}
    </span>
@endif
