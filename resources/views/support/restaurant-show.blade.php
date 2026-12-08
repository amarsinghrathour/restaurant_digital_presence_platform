@extends('layouts.admin')

@section('page_title', $ticket->subject)
@section('page_eyebrow', $restaurant->name.' · Support request #'.$ticket->id)
@section('page_description', 'Follow replies from your team and the Tableleaf support team.')

@section('content_body')
    <x-admin.card title="Conversation" :description="'Opened by '.($ticket->creator?->name ?? 'Restaurant team').' on '.$ticket->created_at->format('M j, Y g:i a')">
        <x-slot:header>
            <span class="badge {{ $ticket->status === 'resolved' ? 'text-bg-success' : ($ticket->status === 'in_progress' ? 'text-bg-primary' : 'text-bg-warning') }}">{{ str_replace('_', ' ', ucfirst($ticket->status)) }}</span>
        </x-slot:header>
        <x-admin.support-thread :messages="$ticket->messages" />
        <form method="post" action="{{ route('support.restaurant.reply', [$restaurant->slug, $ticket->id]) }}" class="mt-4">
            @csrf
            <label class="form-label" for="support-reply">Add a reply</label>
            <textarea class="form-control" id="support-reply" name="message" rows="5" maxlength="10000" required>{{ old('message') }}</textarea>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                <span class="small text-body-secondary">Replying to this resolved request will reopen it.</span>
                <button class="btn btn-primary" type="submit"><i class="bi bi-reply me-1" aria-hidden="true"></i>Send reply</button>
            </div>
        </form>
    </x-admin.card>
@stop

