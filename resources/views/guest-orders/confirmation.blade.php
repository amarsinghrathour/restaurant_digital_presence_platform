@extends('restaurant-site.layout')

@section('body-class', 'guest-order-confirmation')

@section('content')
    <main class="menu-body guest-order-confirmation-body">
        <p class="menu-table-picker-eyebrow">Order received</p>
        <h1>Your order is with the team</h1>
        <p>Order <strong>{{ $order->order_number }}</strong> · {{ $order->table_name }}</p>
        <p>Placed with {{ $order->restaurant_name }}. Show this page to restaurant staff if you need help with your order.</p>

        <section class="guest-order-confirmation-lines" aria-label="Order summary">
            <h2>Order summary</h2>
            <ul>
                @foreach ($order->lines as $line)
                    <li>
                        <span>{{ $line->quantity }} × {{ $line->item_name }}@if ($line->variant_name) · {{ $line->variant_name }}@endif</span>
                        <strong>{{ $order->currency === 'INR' ? '₹' : $order->currency.' ' }}{{ number_format($line->line_total_minor / 100, 2) }}</strong>
                    </li>
                @endforeach
            </ul>
            <p class="guest-order-confirmation-total"><span>Total</span><strong>{{ $order->currency === 'INR' ? '₹' : $order->currency.' ' }}{{ number_format($order->total_minor / 100, 2) }}</strong></p>
        </section>

        <a class="menu-table-picker-button" href="{{ $menuUrl }}">Back to menu</a>
    </main>
    <script>
        try {
            window.localStorage.removeItem(@json($orderStorageKey));
        } catch (error) {
            // Storage may be unavailable in private browsing; the order is already safely submitted.
        }
    </script>
@endsection
