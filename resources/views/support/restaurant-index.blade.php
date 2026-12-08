@extends('layouts.admin')

@section('page_title', 'Restaurant support')
@section('page_eyebrow', $restaurant->name)
@section('page_description', 'Ask the Tableleaf team a question and follow the conversation here.')

@section('content_body')
    <div class="row g-4">
        <div class="col-12 col-xl-5">
            <x-admin.card title="Open a support request" description="Share enough detail for our team to investigate. Do not include passwords or payment details.">
                <form method="post" action="{{ route('support.restaurant.store', $restaurant->slug) }}" class="tableleaf-form-grid">
                    @csrf
                    <div class="tableleaf-form-wide">
                        <label class="form-label" for="support-subject">Subject</label>
                        <input class="form-control" id="support-subject" name="subject" value="{{ old('subject') }}" maxlength="160" required>
                    </div>
                    <div class="tableleaf-form-wide">
                        <label class="form-label" for="support-message">What do you need help with?</label>
                        <textarea class="form-control" id="support-message" name="message" rows="7" maxlength="10000" required>{{ old('message') }}</textarea>
                        <div class="form-text">Up to 10,000 characters.</div>
                    </div>
                    <div class="tableleaf-form-wide tableleaf-form-actions">
                        <button class="btn btn-primary" type="submit"><i class="bi bi-send me-1" aria-hidden="true"></i>Send request</button>
                    </div>
                </form>
            </x-admin.card>
        </div>
        <div class="col-12 col-xl-7">
            <x-admin.card title="Your requests" description="Replies from you and the Tableleaf team stay together in each ticket.">
                @if ($tickets->isEmpty())
                    <div class="tableleaf-empty-state"><p class="mb-0">No support requests yet. Use the form to get in touch.</p></div>
                @else
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead><tr><th scope="col">Request</th><th scope="col">Status</th><th scope="col">Updated</th><th><span class="visually-hidden">Open</span></th></tr></thead>
                            <tbody>
                                @foreach ($tickets as $ticket)
                                    <tr>
                                        <td>
                                            <a class="fw-semibold" href="{{ route('support.restaurant.show', [$restaurant->slug, $ticket->id]) }}">{{ $ticket->subject }}</a>
                                            <div class="small text-body-secondary">{{ $ticket->messages_count }} {{ \Illuminate\Support\Str::plural('message', $ticket->messages_count) }}</div>
                                        </td>
                                        <td><span class="badge {{ $ticket->status === 'resolved' ? 'text-bg-success' : ($ticket->status === 'in_progress' ? 'text-bg-primary' : 'text-bg-warning') }}">{{ str_replace('_', ' ', ucfirst($ticket->status)) }}</span></td>
                                        <td class="text-body-secondary">{{ $ticket->updated_at->format('M j, Y g:i a') }}</td>
                                        <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="{{ route('support.restaurant.show', [$restaurant->slug, $ticket->id]) }}">View</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-3">{{ $tickets->links() }}</div>
                @endif
            </x-admin.card>
        </div>
    </div>
@stop
