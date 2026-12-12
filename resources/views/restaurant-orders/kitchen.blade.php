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
                            <h2>Order <span>{{ $order->display_number ?: $order->order_number }}</span></h2>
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
                                $lineCounts = [
                                    'submitted' => $line->submitted_quantity ?? ($line->status === 'submitted' ? $line->quantity : 0),
                                    'preparing' => $line->preparing_quantity ?? ($line->status === 'preparing' ? $line->quantity : 0),
                                    'ready' => $line->ready_quantity ?? ($line->status === 'ready' ? $line->quantity : 0),
                                    'served' => $line->served_quantity ?? ($line->status === 'served' ? $line->quantity : 0),
                                ];
                                $transitions = [
                                    'submitted' => ['target' => 'preparing', 'label' => 'Preparing'],
                                    'preparing' => ['target' => 'ready', 'label' => 'Ready'],
                                    'ready' => ['target' => 'served', 'label' => 'Served'],
                                ];
                            @endphp
                            <li class="kitchen-order-line" data-kitchen-line data-line-id="{{ $line->id }}">
                                <div class="kitchen-line-details">
                                    <p class="kitchen-line-name"><span class="kitchen-line-quantity" data-line-quantity>{{ $line->quantity }}×</span> {{ $line->item_name }}</p>
                                    @if ($line->variant_name)<p class="kitchen-line-variant">{{ $line->variant_name }}</p>@endif
                                    <span class="kitchen-status-badge kitchen-line-status" data-line-status data-status="{{ $line->status }}">{{ str($line->status)->replace('_', ' ')->title() }}</span>
                                    <p class="kitchen-line-progress" data-line-progress>
                                        @foreach ($lineCounts as $stage => $count)
                                            <span><span data-stage-label="{{ $stage }}">{{ str($stage)->title() }}</span>: <strong data-stage-count="{{ $stage }}">{{ $count }}</strong></span>@if (! $loop->last)<span aria-hidden="true"> · </span>@endif
                                        @endforeach
                                    </p>
                                </div>
                                <div class="kitchen-line-actions" data-line-actions>
                                    @foreach ($transitions as $source => $transition)
                                        @if ($transition['target'] !== 'served' || $canServeOrderItems)
                                            <form method="post" action="{{ route('restaurant-orders.lines.status', [$restaurant->slug, $order->id, $line->id]) }}" class="kitchen-line-action" data-stage-action="{{ $source }}" @if ($lineCounts[$source] < 1) hidden @endif>
                                                @csrf
                                                <input type="hidden" name="status" value="{{ $transition['target'] }}" data-next-status>
                                                <label class="visually-hidden" for="move-{{ $line->id }}-{{ $source }}">Quantity to move to {{ strtolower($transition['label']) }}</label>
                                                <input class="form-control form-control-sm" id="move-{{ $line->id }}-{{ $source }}" type="number" name="quantity" value="1" min="1" max="{{ max(1, $lineCounts[$source]) }}" data-stage-quantity>
                                                <button type="submit" class="btn btn-sm btn-primary" data-next-status-button>Move 1 to {{ $transition['label'] }}</button>
                                            </form>
                                        @endif
                                    @endforeach
                                    <span class="kitchen-line-complete" data-waiting-for-waiter @if ($lineCounts['ready'] === 0 || $canServeOrderItems) hidden @endif>Waiting for waiter</span>
                                    <span class="kitchen-line-complete" data-line-complete @if ($lineCounts['served'] !== $line->quantity || array_sum($lineCounts) !== $line->quantity) hidden @endif>Complete</span>
                                </div>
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
