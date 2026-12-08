@extends('layouts.admin')

@section('page_title', 'Plan requests')
@section('page_eyebrow', 'Platform administration')
@section('page_description', 'Review restaurant upgrade requests and schedule approved downgrades at term expiry. Payments stay outside Tableleaf.')

@section('content_body')
    <x-admin.card title="Plan change inbox" description="Approve an upgrade to apply it now. Approve a downgrade to freeze its plan snapshot and activate it at the current term expiry.">
        <form method="get" action="{{ route('platform.admin.plan-changes.index') }}" class="d-flex flex-wrap align-items-end gap-3 mb-4">
            <div>
                <label class="form-label" for="plan-request-status">Status</label>
                <select class="form-select" id="plan-request-status" name="status">
                    <option value="">All requests</option>
                    @foreach (['pending', 'scheduled', 'approved', 'rejected', 'applied', 'cancelled'] as $status)
                        <option value="{{ $status }}" @selected($validStatus === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
            <button class="btn btn-outline-primary" type="submit">Filter</button>
        </form>

        @if ($changes->isEmpty())
            <div class="tableleaf-empty-state"><p class="mb-0">No plan requests match this filter.</p></div>
        @else
            <div class="d-grid gap-3">
                @foreach ($changes as $change)
                    <article class="platform-plan-card">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                            <div>
                                <h2>{{ $change->restaurant->name }} <span class="text-body-secondary fw-normal">· {{ ucfirst($change->change_type) }}</span></h2>
                                <p class="mb-1">{{ $change->restaurant->planSnapshot()['name'] }} → <strong>{{ $change->targetPlan?->name ?? 'Plan unavailable' }}</strong></p>
                                <p class="small text-body-secondary mb-0">Requested by {{ $change->requestedBy?->name ?? 'Restaurant team' }} · {{ $change->requested_at?->format('M j, Y g:i a') }}</p>
                                @if ($change->effective_at)<p class="small text-body-secondary mb-0">Effective {{ $change->effective_at->format('M j, Y g:i a') }}</p>@endif
                                @if ($change->rejection_reason)<p class="small text-danger mt-2 mb-0">{{ $change->rejection_reason }}</p>@endif
                            </div>
                            <span class="badge {{ $change->status === 'pending' ? 'text-bg-warning' : ($change->status === 'scheduled' ? 'text-bg-primary' : ($change->status === 'approved' || $change->status === 'applied' ? 'text-bg-success' : 'text-bg-secondary')) }}">{{ ucfirst($change->status) }}</span>
                        </div>

                        @if ($change->status === 'pending')
                            <div class="row g-3 mt-2">
                                <div class="col-12 col-lg-4">
                                    <form method="post" action="{{ route('platform.admin.plan-changes.approve', $change->id) }}">
                                        @csrf
                                        <button class="btn btn-primary" type="submit">{{ $change->change_type === 'downgrade' ? 'Approve and schedule' : 'Approve upgrade' }}</button>
                                    </form>
                                </div>
                                <div class="col-12 col-lg-8">
                                    <form method="post" action="{{ route('platform.admin.plan-changes.reject', $change->id) }}" class="d-flex flex-wrap gap-2">
                                        @csrf
                                        <label class="visually-hidden" for="rejection-{{ $change->id }}">Reason for rejection</label>
                                        <input class="form-control flex-grow-1" id="rejection-{{ $change->id }}" name="reason" maxlength="2000" required placeholder="Reason to share with the restaurant">
                                        <button class="btn btn-outline-danger" type="submit">Reject</button>
                                    </form>
                                </div>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>
            <div class="mt-3">{{ $changes->links() }}</div>
        @endif
    </x-admin.card>
@stop
