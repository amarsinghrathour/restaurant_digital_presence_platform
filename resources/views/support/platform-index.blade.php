@extends('layouts.admin')

@section('page_title', 'Support tickets')
@section('page_eyebrow', 'Platform administration')
@section('page_description', 'Review restaurant questions, reply with guidance, and track resolution status.')

@section('content_body')
    <x-admin.card title="Support inbox" description="All restaurant support conversations, newest activity first.">
        <form method="get" action="{{ route('support.platform.index') }}" class="d-flex flex-wrap align-items-end gap-3 mb-4">
            <div class="flex-grow-1" style="max-width: 30rem">
                <label class="form-label" for="support-search">Search tickets</label>
                <input class="form-control" id="support-search" name="search" value="{{ $search }}" maxlength="160" placeholder="Subject, restaurant name or slug">
            </div>
            <div>
                <label class="form-label" for="support-status">Status</label>
                <select class="form-select" id="support-status" name="status">
                    <option value="">All statuses</option>
                    @foreach (\App\Models\SupportTicket::STATUSES as $ticketStatus)
                        <option value="{{ $ticketStatus }}" @selected($status === $ticketStatus)>{{ str_replace('_', ' ', ucfirst($ticketStatus)) }}</option>
                    @endforeach
                </select>
            </div>
            <button class="btn btn-outline-primary" type="submit">Filter</button>
        </form>

        @if ($tickets->isEmpty())
            <div class="tableleaf-empty-state"><p class="mb-0">No support tickets match these filters.</p></div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th scope="col">Subject</th><th scope="col">Restaurant</th><th scope="col">Status</th><th scope="col">Activity</th><th><span class="visually-hidden">Open</span></th></tr></thead>
                    <tbody>
                        @foreach ($tickets as $ticket)
                            <tr>
                                <td><a class="fw-semibold" href="{{ route('support.platform.show', $ticket->id) }}">{{ $ticket->subject }}</a><div class="small text-body-secondary">#{{ $ticket->id }} · {{ $ticket->messages_count }} messages</div></td>
                                <td>{{ $ticket->restaurant->name }}<div class="small text-body-secondary">{{ $ticket->restaurant->slug }}</div></td>
                                <td><span class="badge {{ $ticket->status === 'resolved' ? 'text-bg-success' : ($ticket->status === 'in_progress' ? 'text-bg-primary' : 'text-bg-warning') }}">{{ str_replace('_', ' ', ucfirst($ticket->status)) }}</span></td>
                                <td class="text-body-secondary">{{ $ticket->updated_at->format('M j, Y g:i a') }}</td>
                                <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="{{ route('support.platform.show', $ticket->id) }}">Review</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-3">{{ $tickets->links() }}</div>
        @endif
    </x-admin.card>
@stop
