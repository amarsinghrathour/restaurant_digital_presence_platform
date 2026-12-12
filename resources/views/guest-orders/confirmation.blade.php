@extends('restaurant-site.layout')

@section('body-class', 'guest-order-confirmation')

@section('content')
    <main class="menu-body guest-order-confirmation-body">
        @if ($order->payment_status === 'paid')
            <p class="menu-table-picker-eyebrow">Payment confirmed</p>
            <h1>Thank you. Payment is complete.</h1>
        @elseif ($billRequested)
            <p class="menu-table-picker-eyebrow">Bill requested</p>
            <h1>Your bill is ready</h1>
        @else
            <p class="menu-table-picker-eyebrow">Order sent to kitchen</p>
            <h1>Enjoy your meal</h1>
        @endif
        <p>Order <strong>{{ $order->display_number ?: $order->order_number }}</strong> · {{ $order->table_name }}</p>
        <p>Your order is in the kitchen queue. Restaurant staff will update each item as it is prepared and served.</p>

        @if ($canAppendItems)
            <a class="menu-table-picker-button guest-order-add-more" href="{{ $addMoreItemsUrl }}">Add more items</a>
        @endif
        @if (! $billRequested)
            <section class="guest-upi-payment" aria-labelledby="guest-bill-request-title">
                <p class="menu-table-picker-eyebrow">Pay when you're ready</p>
                <h2 id="guest-bill-request-title">Request your bill after dining</h2>
                @if ($order->status === 'served')
                    <p>All items are marked served. Request the bill to pay online or ask the waiter at your table.</p>
                    <form method="post" action="{{ $requestBillUrl }}">
                        @csrf
                        <button class="menu-table-picker-button" type="submit">Request bill</button>
                    </form>
                @else
                    <p>Your items are still being prepared or served. You can request the bill after all items are marked served.</p>
                @endif
            </section>
        @elseif ($order->payment_status === 'paid')
            <section class="guest-upi-payment" aria-labelledby="guest-upi-payment-title">
                <p class="menu-table-picker-eyebrow">Paid to {{ $order->restaurant_name }}</p>
                <h2 id="guest-upi-payment-title">Payment received</h2>
                <p>Your restaurant confirmed this payment{{ $order->payment_confirmed_at ? ' at '.$order->payment_confirmed_at->timezone($restaurant->timezone ?? config('app.timezone'))->format('g:i A') : '' }}.</p>
                @if ($order->payment_reference)<p>Payment reference: <strong>{{ $order->payment_reference }}</strong></p>@endif
            </section>
        @elseif ($order->payment_status === 'not_required')
            <section class="guest-upi-payment" aria-labelledby="guest-upi-payment-title">
                <p class="menu-table-picker-eyebrow">Order total</p>
                <h2 id="guest-upi-payment-title">{{ $order->currency === 'INR' ? '₹' : $order->currency.' ' }}{{ number_format(($order->grand_total_minor ?? $order->total_minor) / 100, 2) }}</h2>
                <p>No payment is due for this order.</p>
            </section>
        @else
            <section class="guest-upi-payment" aria-labelledby="guest-upi-payment-title">
                <p class="menu-table-picker-eyebrow">Bill for order {{ $order->display_number ?: $order->order_number }}</p>
                <h2 id="guest-upi-payment-title">Total {{ $order->currency === 'INR' ? '₹' : $order->currency.' ' }}{{ number_format(($order->grand_total_minor ?? $order->total_minor) / 100, 2) }}</h2>
                <p>Choose online UPI payment or pay the waiter directly. The restaurant confirms payment after checking it.</p>

                @if ($order->payment_method === 'upi' && $paymentWindowOpen)
                    <img class="guest-upi-payment-qr" src="{{ $upiPaymentQrUrl }}" alt="UPI payment QR for order {{ $order->display_number ?: $order->order_number }}" width="280" height="280">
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
                    @if ($order->payment_evidence_path)
                        <p class="guest-upi-payment-note" role="status">Screenshot submitted {{ $order->payment_evidence_uploaded_at?->timezone($restaurant->timezone ?? config('app.timezone'))->format('g:i A') }}. Waiting for restaurant verification.</p>
                    @else
                        <form class="guest-payment-evidence-form" method="post" action="{{ $paymentEvidenceUrl }}" enctype="multipart/form-data">
                            @csrf
                            <label for="payment-evidence">Upload payment screenshot (optional)</label>
                            <input id="payment-evidence" class="form-control" type="file" name="payment_evidence" accept="image/jpeg,image/png,image/webp" required>
                            <img class="guest-payment-evidence-preview" data-payment-evidence-preview alt="Selected payment screenshot preview" hidden>
                            <button class="guest-order-receipt-action" type="submit">Send screenshot to restaurant</button>
                            <p class="guest-upi-payment-note">A screenshot is only evidence. It does not mark the order paid; restaurant staff will verify the payment.</p>
                        </form>
                    @endif
                    <p class="guest-upi-payment-note">QR expires {{ $order->payment_due_at->timezone($restaurant->timezone ?? config('app.timezone'))->format('g:i A') }}. A saved copy may still scan later; ask staff before paying after expiry.</p>
                @elseif ($paymentWindowExpired || ($order->payment_method === 'upi' && $order->payment_status === 'failed'))
                    <p class="guest-upi-payment-note">The UPI payment window ended or the payment needs checking. You can ask the waiter or request a fresh QR.</p>
                @else
                    <p class="guest-upi-payment-note">Pay the waiter at your table, or choose online UPI below.</p>
                @endif

                @if (($order->upi_vpa_snapshot && $order->payment_method !== 'upi') || $paymentWindowExpired || ($order->payment_status === 'failed' && $order->payment_method === 'upi'))
                    <form method="post" action="{{ $paymentMethodUrl }}" class="mt-3">
                        @csrf
                        <input type="hidden" name="payment_method" value="upi">
                        <button class="guest-order-receipt-action" type="submit">{{ $order->payment_method === 'upi' ? 'Create a fresh UPI QR' : 'Pay online with UPI' }}</button>
                    </form>
                @endif
                @if ($order->payment_method === 'upi' && $order->payment_status !== 'paid')
                    <form method="post" action="{{ $paymentMethodUrl }}" class="mt-2">
                        @csrf
                        <input type="hidden" name="payment_method" value="at_restaurant">
                        <button class="guest-order-receipt-action" type="submit">Pay the waiter instead</button>
                    </form>
                @endif
                @if ($order->payment_method === 'upi' && ! $paymentWindowOpen && ! $order->payment_evidence_path && in_array($order->payment_status, ['pending', 'failed'], true))
                    <form class="guest-payment-evidence-form" method="post" action="{{ $paymentEvidenceUrl }}" enctype="multipart/form-data">
                        @csrf
                        <label for="payment-evidence">Upload payment screenshot (optional)</label>
                        <input id="payment-evidence" class="form-control" type="file" name="payment_evidence" accept="image/jpeg,image/png,image/webp" required>
                        <img class="guest-payment-evidence-preview" data-payment-evidence-preview alt="Selected payment screenshot preview" hidden>
                        <button class="guest-order-receipt-action" type="submit">Send screenshot to restaurant</button>
                        <p class="guest-upi-payment-note">A screenshot is evidence only. Staff must check your UPI activity before confirming payment.</p>
                    </form>
                @endif
            </section>
        @endif

        @if ($receiptsEnabled && $receiptUrl)
            <div class="guest-order-receipt-actions" data-receipt-action>
                <a class="guest-order-receipt-action" href="{{ $receiptUrl }}" aria-label="Download PDF receipt for order {{ $order->display_number ?: $order->order_number }}">
                    <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i><span>PDF</span>
                </a>
                <a class="guest-order-receipt-action" href="{{ $receiptFormatUrls['png'] }}" aria-label="Download PNG receipt for order {{ $order->display_number ?: $order->order_number }}">
                    <i class="bi bi-file-earmark-image" aria-hidden="true"></i><span>PNG image</span>
                </a>
                <a class="guest-order-receipt-action" href="{{ $receiptFormatUrls['svg'] }}" aria-label="Download SVG receipt for order {{ $order->display_number ?: $order->order_number }}">
                    <i class="bi bi-file-earmark-image" aria-hidden="true"></i><span>SVG image</span>
                </a>
            </div>
        @endif

        @if ($customerTrackingEnabled)
            <section class="guest-order-tracking" data-guest-order-tracking data-status-url="{{ $statusUrl }}" data-payment-status="{{ $order->payment_status }}" data-payment-method="{{ $order->payment_method }}" data-bill-requested="{{ $billRequested ? '1' : '0' }}" aria-labelledby="guest-order-tracking-title">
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
                        @php
                            $lineCounts = [
                                'submitted' => $line->submitted_quantity ?? ($line->status === 'submitted' ? $line->quantity : 0),
                                'preparing' => $line->preparing_quantity ?? ($line->status === 'preparing' ? $line->quantity : 0),
                                'ready' => $line->ready_quantity ?? ($line->status === 'ready' ? $line->quantity : 0),
                                'served' => $line->served_quantity ?? ($line->status === 'served' ? $line->quantity : 0),
                            ];
                        @endphp
                        <li class="guest-order-tracking-line" data-tracked-line data-line-id="{{ $line->id }}">
                            <div class="guest-order-tracking-copy">
                                <strong data-line-name="{{ $line->item_name }}" data-line-variant="{{ $line->variant_name }}">{{ $line->quantity }} × {{ $line->item_name }}@if ($line->variant_name) · {{ $line->variant_name }}@endif</strong>
                                <span class="guest-order-line-status" data-line-status data-status="{{ $line->status }}">{{ str($line->status)->replace('_', ' ')->title() }}</span>
                                <span data-line-readiness>{{ $lineCounts['served'] === $line->quantity ? 'All '.$line->quantity.' served' : $lineCounts['ready'].'/'.$line->quantity.' ready · '.$lineCounts['served'].' served' }}</span>
                            </div>
                            <ol class="guest-order-status-steps" aria-label="Preparation progress">
                                @foreach (['submitted' => 'Received', 'preparing' => 'Preparing', 'ready' => 'Ready', 'served' => 'Served'] as $step => $label)
                                    <li data-status-step="{{ $step }}" @if ($step === $line->status) aria-current="step" @endif>{{ $label }} <span data-stage-count="{{ $step }}">{{ $lineCounts[$step] }}</span></li>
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
    <script>
        document.querySelector('#payment-evidence')?.addEventListener('change', (event) => {
            const preview = document.querySelector('[data-payment-evidence-preview]');
            const file = event.target.files?.[0];
            if (!preview || !file) return;
            preview.src = URL.createObjectURL(file);
            preview.hidden = false;
        });
    </script>
@endsection
