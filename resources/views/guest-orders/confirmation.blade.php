@extends('restaurant-site.layout')

@section('body-class', 'guest-order-confirmation')

@section('content')
    <main class="menu-body guest-order-confirmation-body">
        @if ($order->payment_method === 'upi' && $order->payment_status === 'pending')
            <p class="menu-table-picker-eyebrow">Payment required</p>
            <h1>Complete your UPI payment</h1>
        @elseif ($order->payment_method === 'upi' && $order->payment_status === 'paid')
            <p class="menu-table-picker-eyebrow">Payment confirmed</p>
            <h1>Your order is with the team</h1>
        @elseif ($order->payment_method === 'upi' && $order->payment_status === 'failed')
            <p class="menu-table-picker-eyebrow">Payment needs attention</p>
            <h1>Ask the restaurant to check your payment</h1>
        @else
            <p class="menu-table-picker-eyebrow">Order received</p>
            <h1>Your order is with the team</h1>
        @endif
        <p>Order <strong>{{ $order->order_number }}</strong> · {{ $order->table_name }}</p>
        <p>@if ($order->payment_method === 'upi' && $order->payment_status === 'pending')Your order will be sent to the kitchen after restaurant staff confirm your payment. Refresh this page to check for updates.@else Placed with {{ $order->restaurant_name }}. Show this page to restaurant staff if you need help with your order.@endif</p>

        @if ($order->payment_method === 'upi')
            <section class="guest-upi-payment" aria-labelledby="guest-upi-payment-title">
                @if ($order->payment_status === 'paid')
                    <p class="menu-table-picker-eyebrow">Paid to {{ $order->restaurant_name }}</p>
                    <h2 id="guest-upi-payment-title">Payment received</h2>
                    <p>Your restaurant confirmed this UPI payment{{ $order->payment_confirmed_at ? ' at '.$order->payment_confirmed_at->timezone($restaurant->timezone ?? config('app.timezone'))->format('g:i A') : '' }}.</p>
                    @if ($order->payment_reference)
                        <p>UPI reference: <strong>{{ $order->payment_reference }}</strong></p>
                    @endif
                @elseif ($order->payment_status === 'failed')
                    <p class="menu-table-picker-eyebrow">Order {{ $order->order_number }}</p>
                    <h2 id="guest-upi-payment-title">Payment not confirmed</h2>
                    <p>Please show your UPI app transaction to restaurant staff so they can check it.</p>
                @elseif ($paymentWindowExpired)
                    <p class="menu-table-picker-eyebrow">Order {{ $order->order_number }}</p>
                    <h2 id="guest-upi-payment-title">Payment window ended</h2>
                    <p>This order's QR is no longer available. If you already paid, show your UPI app transaction to restaurant staff for manual verification.</p>
                @elseif ($paymentWindowOpen)
                    <p class="menu-table-picker-eyebrow">Order {{ $order->order_number }} · Awaiting payment</p>
                    <h2 id="guest-upi-payment-title">Scan to pay {{ $order->currency === 'INR' ? '₹' : $order->currency.' ' }}{{ number_format(($order->grand_total_minor ?? $order->total_minor) / 100, 2) }}</h2>
                    <p>Scan with any compatible UPI app. The restaurant will confirm the payment before sending your order to the kitchen.</p>
                    <img class="guest-upi-payment-qr" src="{{ $upiPaymentQrUrl }}" alt="UPI payment QR for order {{ $order->order_number }}" width="280" height="280">
                    <dl class="guest-upi-payment-details">
                        <div><dt>Restaurant</dt><dd>{{ $order->upi_payee_name_snapshot }}</dd></div>
                        <div><dt>UPI ID</dt><dd>{{ $order->upi_vpa_snapshot }}</dd></div>
                        <div><dt>Amount</dt><dd>{{ $order->currency === 'INR' ? '₹' : $order->currency.' ' }}{{ number_format(($order->grand_total_minor ?? $order->total_minor) / 100, 2) }}</dd></div>
                        <div><dt>Pay by</dt><dd><time datetime="{{ $order->payment_due_at->toIso8601String() }}">{{ $order->payment_due_at->timezone($restaurant->timezone ?? config('app.timezone'))->format('g:i A') }}</time></dd></div>
                    </dl>
                    <div class="guest-upi-payment-actions">
                        <a class="menu-table-picker-button" href="{{ $upiPaymentUri }}">Open in a UPI app</a>
                        <a class="guest-order-receipt-action" href="{{ $upiPaymentQrUrl }}?download=1">Download payment QR (SVG)</a>
                    </div>
                    <p class="guest-upi-payment-note">Payment is confirmed manually by the restaurant. A QR saved before the payment window ends may still be scannable afterward; check with staff before paying late.</p>
                @endif
            </section>
        @endif

        @if ($receiptsEnabled && $receiptUrl)
            <div class="guest-order-receipt-actions" data-receipt-action>
                <a class="guest-order-receipt-action" href="{{ $receiptUrl }}" aria-label="Download PDF receipt for order {{ $order->order_number }}">
                    <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i><span>PDF</span>
                </a>
                <a class="guest-order-receipt-action" href="{{ $receiptFormatUrls['png'] }}" aria-label="Download PNG receipt for order {{ $order->order_number }}">
                    <i class="bi bi-file-earmark-image" aria-hidden="true"></i><span>PNG image</span>
                </a>
                <a class="guest-order-receipt-action" href="{{ $receiptFormatUrls['svg'] }}" aria-label="Download SVG receipt for order {{ $order->order_number }}">
                    <i class="bi bi-file-earmark-image" aria-hidden="true"></i><span>SVG image</span>
                </a>
            </div>
        @endif

        @if ($customerTrackingEnabled)
            <section class="guest-order-tracking" data-guest-order-tracking data-status-url="{{ $statusUrl }}" aria-labelledby="guest-order-tracking-title">
                <div class="guest-order-tracking-heading">
                    <div>
                        <p class="menu-table-picker-eyebrow">Live kitchen updates</p>
                        <h2 id="guest-order-tracking-title">Follow your order</h2>
                    </div>
                    <span class="guest-order-status" data-guest-order-status data-status="{{ $order->status }}">{{ str($order->status)->replace('_', ' ')->title() }}</span>
                </div>
                <p class="guest-order-tracking-note" data-guest-order-live role="status" aria-live="polite">Item statuses refresh automatically every 5 seconds.</p>
                <ol class="guest-order-tracking-lines" aria-label="Live status by item">
                    @foreach ($order->lines as $line)
                        <li class="guest-order-tracking-line" data-tracked-line data-line-id="{{ $line->id }}">
                            <div class="guest-order-tracking-copy">
                                <strong>{{ $line->quantity }} × {{ $line->item_name }}@if ($line->variant_name) · {{ $line->variant_name }}@endif</strong>
                                <span class="guest-order-line-status" data-line-status data-status="{{ $line->status }}">{{ str($line->status)->replace('_', ' ')->title() }}</span>
                            </div>
                            <ol class="guest-order-status-steps" aria-label="Preparation progress">
                                @foreach (['submitted' => 'Received', 'preparing' => 'Preparing', 'ready' => 'Ready', 'served' => 'Served'] as $step => $label)
                                    <li data-status-step="{{ $step }}" @if ($step === $line->status) aria-current="step" @endif>{{ $label }}</li>
                                @endforeach
                            </ol>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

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
            <p class="guest-order-confirmation-total"><span>Subtotal</span><strong>{{ $order->currency === 'INR' ? '₹' : $order->currency.' ' }}{{ number_format($order->subtotal_minor / 100, 2) }}</strong></p>
            @foreach ($order->taxes as $tax)
                <p class="guest-order-confirmation-tax"><span>{{ $tax->label }} ({{ number_format($tax->rate_basis_points / 100, 2) }}%)</span><strong>{{ $order->currency === 'INR' ? '₹' : $order->currency.' ' }}{{ number_format($tax->amount_minor / 100, 2) }}</strong></p>
            @endforeach
            <p class="guest-order-confirmation-total"><span>Total due</span><strong>{{ $order->currency === 'INR' ? '₹' : $order->currency.' ' }}{{ number_format(($order->grand_total_minor ?? $order->total_minor) / 100, 2) }}</strong></p>
        </section>

        <a class="menu-table-picker-button" href="{{ $menuUrl }}">Back to menu</a>
    </main>
    @if ($customerTrackingEnabled)
        <script src="{{ asset('js/restaurant-order-status.js') }}" defer></script>
    @endif
    <script>
        try {
            window.localStorage.removeItem(@json($orderStorageKey));
        } catch (error) {
            // Storage may be unavailable in private browsing; the order is already safely submitted.
        }
    </script>
@endsection
