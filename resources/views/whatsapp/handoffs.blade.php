@extends('layouts.admin')

@section('page_title', 'Waiter requests')
@section('page_eyebrow', 'WhatsApp automation')
@section('page_description', $restaurant->name)

@section('content_body')
    <x-admin.back-link :href="route('whatsapp.settings.index', $restaurant->slug)" label="Back to WhatsApp settings" />

    @if (session('status'))
        <x-admin.feedback type="success">{{ session('status') }}</x-admin.feedback>
    @endif

    <x-admin.card title="Guest waiter requests" description="Requests from guests are listed newest first. Mark a request handled after staff has responded.">
        @if ($handoffs->isEmpty())
            <div class="tableleaf-empty-state">
                <h2 class="h5">No waiter requests yet</h2>
                <p class="text-muted mb-0">Requests sent to the restaurant’s WhatsApp number will appear here.</p>
            </div>
        @else
            <div class="d-grid gap-3">
                @foreach ($handoffs as $handoff)
                    <article class="border rounded-3 p-3 p-lg-4">
                        <header class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
                            <div>
                                <p class="small text-muted mb-1">{{ $handoff->requested_at->timezone($restaurant->timezone ?? config('app.timezone'))->format('d M, g:i A') }}</p>
                                <h2 class="h6 mb-0">{{ $handoff->phone_number }}</h2>
                            </div>
                            <span class="badge {{ $handoff->status === 'open' ? 'text-bg-warning' : 'text-bg-success' }}">
                                {{ $handoff->status === 'open' ? 'Needs attention' : 'Handled' }}
                            </span>
                        </header>
                        @if ($handoff->order)
                            <p class="small text-muted">Order {{ $handoff->order->display_number ?: $handoff->order->order_number }} · {{ $handoff->order->table_name }}</p>
                        @endif
                        <p class="mb-3">{{ $handoff->message }}</p>
                        @if ($handoff->status === 'open')
                            <form method="post" action="{{ route('whatsapp.handoffs.resolve', [$restaurant->slug, $handoff->id]) }}">
                                @csrf
                                @method('PATCH')
                                <button class="btn btn-sm btn-success" type="submit">Mark handled</button>
                            </form>
                        @elseif ($handoff->resolved_at)
                            <p class="small text-success mb-0">Handled {{ $handoff->resolved_at->timezone($restaurant->timezone ?? config('app.timezone'))->format('d M, g:i A') }}</p>
                        @endif
                    </article>
                @endforeach
            </div>
            <div class="mt-3">{{ $handoffs->links() }}</div>
        @endif
    </x-admin.card>
@endsection
