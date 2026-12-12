@extends('layouts.admin')

@section('page_title', 'Kitchen orders')
@section('page_eyebrow', 'Table service')
@section('page_description', $restaurant->name.' · Orders appear here as guests send them.')

@section('content_body')
    <section class="kitchen-workspace" data-kitchen-workspace data-poll-url="{{ $pollUrl }}" data-can-serve="{{ $canServeOrderItems ? '1' : '0' }}" aria-label="Kitchen order queue">
        <div class="kitchen-workspace-toolbar">
            <p class="kitchen-live-state" data-kitchen-live role="status" aria-live="polite">
                <span class="kitchen-live-dot" aria-hidden="true"></span>
                <span data-kitchen-live-message>Live queue · checking every 5 seconds</span>
            </p>
            <p class="kitchen-updated">Last checked <time data-kitchen-updated>{{ now()->format('H:i:s') }}</time></p>
        </div>

        <div class="kitchen-order-grid" data-kitchen-queue>
            @forelse ($orders as $order)
                <article class="kitchen-order-card" data-kitchen-order data-order-id="{{ $order->id }}">
                    <header class="kitchen-order-heading">
                        <div>
                            <p class="kitchen-order-eyebrow">{{ $order->table_name }}</p>
                            <h2>Order <span>#{{ \Illuminate\Support\Str::substr($order->order_number, 0, 8) }}</span></h2>
                        </div>
                        <span class="kitchen-status-badge" data-order-status data-status="{{ $order->status }}">{{ str($order->status)->replace('_', ' ')->title() }}</span>
                    </header>
                    <p class="kitchen-order-time">Placed <time datetime="{{ $order->placed_at->toIso8601String() }}">{{ $order->placed_at->timezone($restaurant->timezone ?? config('app.timezone'))->format('g:i A') }}</time></p>
                    @if ($order->bill_requested_at && $order->payment_status !== 'paid')
                        <p class="small text-warning-emphasis"><i class="bi bi-receipt" aria-hidden="true"></i> Bill requested · payment pending</p>
                    @elseif ($order->payment_status === 'paid')
                        <p class="small text-success"><i class="bi bi-check-circle" aria-hidden="true"></i> Payment confirmed</p>
                    @endif

                    @if ($receiptsEnabled)
                        <div class="kitchen-order-receipt-actions" data-receipt-action aria-label="Download order receipt">
                            <a class="kitchen-order-receipt-action" href="{{ route('restaurant-orders.receipt', [$restaurant->slug, $order->id]) }}"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i><span>PDF</span></a>
                            <a class="kitchen-order-receipt-action" href="{{ route('restaurant-orders.receipt-format', [$restaurant->slug, $order->id, 'png']) }}"><i class="bi bi-file-earmark-image" aria-hidden="true"></i><span>PNG</span></a>
                            <a class="kitchen-order-receipt-action" href="{{ route('restaurant-orders.receipt-format', [$restaurant->slug, $order->id, 'svg']) }}"><i class="bi bi-file-earmark-image" aria-hidden="true"></i><span>SVG</span></a>
                        </div>
                    @endif

                    <ul class="kitchen-order-lines" aria-label="Items in order">
                        @foreach ($order->lines as $line)
                            @php
                                $nextStatus = match ($line->status) {
                                    'submitted' => 'preparing',
                                    'preparing' => 'ready',
                                    'ready' => 'served',
                                    default => null,
                                };
                                $nextLabel = match ($nextStatus) {
                                    'preparing' => 'Start preparing',
                                    'ready' => 'Mark ready',
                                    'served' => 'Mark served',
                                    default => null,
                                };
                            @endphp
                            <li class="kitchen-order-line" data-kitchen-line data-line-id="{{ $line->id }}">
                                <div class="kitchen-line-details">
                                    <p class="kitchen-line-name"><span class="kitchen-line-quantity">{{ $line->quantity }}×</span> {{ $line->item_name }}</p>
                                    @if ($line->variant_name)<p class="kitchen-line-variant">{{ $line->variant_name }}</p>@endif
                                    <span class="kitchen-status-badge kitchen-line-status" data-line-status data-status="{{ $line->status }}">{{ str($line->status)->replace('_', ' ')->title() }}</span>
                                </div>
                                @if ($nextStatus && ($nextStatus !== 'served' || $canServeOrderItems))
                                    <form method="post" action="{{ route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]) }}" class="kitchen-line-action">
                                        @csrf
                                        <input type="hidden" name="status" value="{{ $nextStatus }}" data-next-status>
                                        <button type="submit" class="btn btn-sm btn-primary" data-next-status-button>{{ $nextLabel }}</button>
                                    </form>
                                @elseif ($nextStatus === 'served')
                                    <span class="kitchen-line-complete">Waiting for waiter</span>
                                @else
                                    <span class="kitchen-line-complete">Complete</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </article>
            @empty
                <div class="kitchen-empty-state" data-kitchen-empty>
                    <span class="kitchen-empty-icon" aria-hidden="true"><i class="bi bi-cup-hot"></i></span>
                    <h2>Ready for the next order</h2>
                    <p>New guest orders will appear here automatically.</p>
                </div>
            @endforelse
        </div>
    </section>

    @push('admin_js')
        <script src="{{ asset('js/restaurant-order-status.js') }}" defer></script>
    @endpush
@endsection
