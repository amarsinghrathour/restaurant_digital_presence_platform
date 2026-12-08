@extends('layouts.admin')

@section('page_title', 'Support request #'.$ticket->id)
@section('page_eyebrow', $ticket->restaurant->name.' · '.$ticket->restaurant->slug)
@section('page_description', $ticket->subject)

@section('content_body')
    <div class="row g-4">
        <div class="col-12 col-xl-8">
            <x-admin.card title="Conversation" :description="'Opened by '.($ticket->creator?->name ?? 'Restaurant team').' on '.$ticket->created_at->format('M j, Y g:i a')">
                <x-admin.support-thread :messages="$ticket->messages" />
            </x-admin.card>
            <x-admin.card title="Send a response" description="Your response will appear in the restaurant's support conversation.">
                <form method="post" action="{{ route('support.platform.reply', $ticket->id) }}">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label" for="support-reply">Resolution or reply</label>
                        <textarea class="form-control" id="support-reply" name="message" rows="6" maxlength="10000" required>{{ old('message') }}</textarea>
                    </div>
                    <div class="row align-items-end g-3">
                        <div class="col-12 col-md-5">
                            <label class="form-label" for="reply-status">Set status</label>
                            <select class="form-select" id="reply-status" name="status" required>
                                @foreach (\App\Models\SupportTicket::STATUSES as $ticketStatus)
                                    <option value="{{ $ticketStatus }}" @selected(old('status', $ticket->status) === $ticketStatus)>{{ str_replace('_', ' ', ucfirst($ticketStatus)) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-md-auto"><button class="btn btn-primary" type="submit"><i class="bi bi-send me-1" aria-hidden="true"></i>Send response</button></div>
                    </div>
                </form>
            </x-admin.card>
        </div>
        <div class="col-12 col-xl-4">
            <x-admin.card title="Ticket details">
                <dl class="mb-0">
                    <dt>Restaurant</dt><dd><a href="{{ route('platform.admin.plans', ['restaurant_id' => $ticket->restaurant->id]) }}">{{ $ticket->restaurant->name }}</a></dd>
                    <dt>Opened by</dt><dd>{{ $ticket->creator?->name ?? 'Restaurant team' }}</dd>
                    <dt>Current status</dt><dd><span class="badge {{ $ticket->status === 'resolved' ? 'text-bg-success' : ($ticket->status === 'in_progress' ? 'text-bg-primary' : 'text-bg-warning') }}">{{ str_replace('_', ' ', ucfirst($ticket->status)) }}</span></dd>
                    <dt>Last activity</dt><dd>{{ $ticket->updated_at->format('M j, Y g:i a') }}</dd>
                </dl>
                <hr>
                <form method="post" action="{{ route('support.platform.status', $ticket->id) }}">
                    @csrf
                    @method('PATCH')
                    <label class="form-label" for="ticket-status">Change status without replying</label>
                    <select class="form-select mb-3" id="ticket-status" name="status" required>
                        @foreach (\App\Models\SupportTicket::STATUSES as $ticketStatus)
                            <option value="{{ $ticketStatus }}" @selected($ticket->status === $ticketStatus)>{{ str_replace('_', ' ', ucfirst($ticketStatus)) }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-outline-primary" type="submit">Update status</button>
                </form>
            </x-admin.card>
        </div>
    </div>
@stop

