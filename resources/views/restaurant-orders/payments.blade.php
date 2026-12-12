@extends('layouts.admin')

@section('page_title', 'Bills and payments')
@section('page_eyebrow', 'Guest ordering')
@section('page_description', $restaurant->name.' · Review requested bills, payment evidence, and waiter-collected payments.')

@section('content_body')
    <x-admin.card title="Payment review" :description="$pendingCount.' bill requests awaiting payment · Review any submitted screenshot and verify the payment before marking it paid.'">
        @if ($orders->isEmpty())
            <div class="text-center py-4">
                <h2 class="h5">No UPI orders yet</h2>
                <p class="text-muted mb-0">Customer bill requests appear here after all items are marked served.</p>
            </div>
        @else
            <div class="d-grid gap-3">
                @foreach ($orders as $order)
                    @php
                        $paymentWindowExpired = $order->payment_status === 'pending'
                            && $order->payment_due_at !== null
                            && ! $order->payment_due_at->isFuture();
                    @endphp
                    <article class="border rounded-3 p-3 p-lg-4" data-upi-payment-order data-order-id="{{ $order->id }}">
                        <header class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
                            <div>
                                <p class="small text-muted mb-1">{{ $order->table_name }} · {{ $order->placed_at->timezone($restaurant->timezone ?? config('app.timezone'))->format('d M, g:i A') }}</p>
                                <h2 class="h5 mb-0">Order #{{ \Illuminate\Support\Str::substr($order->order_number, 0, 8) }}</h2>
                            </div>
                            <span class="badge {{ $order->payment_status === 'paid' ? 'text-bg-success' : ($order->payment_status === 'failed' ? 'text-bg-danger' : 'text-bg-warning') }}">
                                {{ $paymentWindowExpired ? 'Payment window ended' : str($order->payment_status)->replace('_', ' ')->title() }}
                            </span>
                        </header>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-6">
                                <p class="mb-1"><strong>Total:</strong> {{ \App\Domain\Orders\RenderRestaurantOrderReceipt::formatAmount((int) ($order->grand_total_minor ?? $order->total_minor), $order->currency) }}</p>
                                <p class="mb-1"><strong>Payment option:</strong> {{ $order->payment_method === 'at_restaurant' ? 'Pay waiter' : str($order->payment_method)->headline() }}</p>
                                @if ($order->upi_vpa_snapshot)
                                    <p class="mb-1"><strong>Restaurant UPI ID:</strong> {{ $order->upi_vpa_snapshot }}</p>
                                @endif
                                @if ($order->payment_due_at)
                                    <p class="small text-muted mb-0">QR payment window ends {{ $order->payment_due_at->timezone($restaurant->timezone ?? config('app.timezone'))->format('d M, g:i A') }}</p>
                                @endif
                            </div>
                            <div class="col-12 col-md-6">
                                <ul class="list-unstyled small mb-0">
                                    @foreach ($order->lines as $line)
                                        <li>{{ $line->quantity }} × {{ $line->item_name }}@if ($line->variant_name) · {{ $line->variant_name }}@endif</li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>

                        @if ($order->payment_evidence_path)
                            <p class="mb-3"><a class="btn btn-sm btn-outline-primary" href="{{ route('restaurant-orders.payments.evidence', [$restaurant->slug, $order->id]) }}"><i class="bi bi-image" aria-hidden="true"></i> Review customer screenshot</a> <span class="small text-muted">Uploaded {{ $order->payment_evidence_uploaded_at?->timezone($restaurant->timezone ?? config('app.timezone'))->format('d M, g:i A') }} · not automatically verified</span></p>
                        @endif

                        @if ($order->payment_status === 'paid')
                            <p class="small text-success mb-0">Confirmed {{ $order->payment_confirmed_at?->timezone($restaurant->timezone ?? config('app.timezone'))->format('d M, g:i A') }} by {{ $order->paymentConfirmedBy?->name ?? 'restaurant staff' }}@if ($order->payment_reference) · UPI reference {{ $order->payment_reference }}@endif</p>
                        @else
                            <div class="d-flex flex-wrap align-items-end gap-2">
                                <form method="post" action="{{ route('restaurant-orders.payments.update', [$restaurant->slug, $order->id]) }}" class="d-flex flex-wrap align-items-end gap-2">
                                    @csrf
                                    <input type="hidden" name="payment_status" value="paid">
                                    <div>
                                        <label class="form-label small mb-1" for="upi-reference-{{ $order->id }}">UPI transaction reference (optional)</label>
                                        <input class="form-control form-control-sm" id="upi-reference-{{ $order->id }}" name="payment_reference" maxlength="100" autocomplete="off">
                                    </div>
                                    <div>
                                        <label class="form-label small mb-1" for="payment-method-{{ $order->id }}">Payment received by</label>
                                        <select class="form-select form-select-sm" id="payment-method-{{ $order->id }}" name="payment_method" required>
                                            @foreach (['upi' => 'UPI', 'cash' => 'Cash', 'card' => 'Card', 'other' => 'Other'] as $method => $label)
                                                <option value="{{ $method }}" @selected(($order->payment_method === 'at_restaurant' ? 'cash' : $order->payment_method) === $method)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <button class="btn btn-success" type="submit">Confirm payment received</button>
                                </form>
                                <form method="post" action="{{ route('restaurant-orders.payments.update', [$restaurant->slug, $order->id]) }}">
                                    @csrf
                                    <input type="hidden" name="payment_status" value="failed">
                                    <button class="btn btn-outline-secondary" type="submit">Payment not received</button>
                                </form>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>
        @endif
        <div class="mt-3">{{ $orders->links() }}</div>
    </x-admin.card>
@endsection
