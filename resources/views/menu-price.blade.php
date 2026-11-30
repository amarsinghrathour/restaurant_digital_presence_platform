@php($prefix = $currency === 'INR' ? '₹' : $currency.' ')
@if ($discountMinor !== null)
    <del>{{ $prefix }}{{ number_format($priceMinor / 100, 2) }}</del>
    <span>{{ $prefix }}{{ number_format($discountMinor / 100, 2) }}</span>
@else
    <span>{{ $prefix }}{{ number_format($priceMinor / 100, 2) }}</span>
@endif
