@extends('layouts.admin')

@section('page_title', 'QR codes')
@section('page_eyebrow', 'Guests and QR')
@section('page_description', $restaurant->name)

@section('page_actions')
    <a class="btn btn-primary" href="{{ route('workspace.qr-codes.create', $restaurant->slug) }}"><i class="bi bi-plus-lg" aria-hidden="true"></i> Create QR code</a>
@endsection

@push('admin_css')
    <style>
        .qr-code-record { padding: 1.1rem 0; border-bottom: 1px solid var(--bs-border-color); }
        .qr-code-record:first-child { padding-top: 0; }
        .qr-code-record:last-child { padding-bottom: 0; border-bottom: 0; }
        .qr-code-record-heading { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; }
        .qr-code-record h3 { margin: 0 0 .35rem; font-size: 1rem; font-weight: 650; overflow-wrap: anywhere; }
        .qr-code-record form { margin: 0; }
        @media (max-width: 575.98px) { .qr-code-record-heading { flex-direction: column; } }
    </style>
@endpush

@section('content_body')
    @if (! $restaurant->published_at)
        <div class="alert alert-info" role="status">Publish the restaurant website to activate public QR destinations.</div>
    @endif

    <x-admin.card title="Original menu code" description="This code always opens the default menu when the restaurant is published.">
        <div class="tableleaf-actions">
            @if ($restaurant->published_at)
                <a class="btn btn-outline-primary" href="{{ route('menu.qr', $restaurant->qr_key) }}" target="_blank" rel="noopener">Open menu link</a>
            @endif
            <a class="btn btn-outline-secondary" href="{{ route('workspace.qr-prints.show', [$restaurant->slug, $restaurant->qr_key]) }}">Print or download</a>
        </div>
    </x-admin.card>

    <x-admin.card title="Managed QR codes" description="Create distinct destinations for tables, menus, or categories.">
        @forelse ($codes as $code)
            <article class="qr-code-record">
                <div class="qr-code-record-heading">
                    <div>
                        <h3>{{ $code->name }}</h3>
                        <p class="text-body-secondary mb-0">
                            {{ $code->destination->label() }}
                            @if ($code->table) · {{ $code->table->name }} @elseif ($code->table_label) · {{ $code->table_label }} @endif
                            @if ($code->menu) · {{ $code->menu->name }} @endif
                            @if ($code->category) · {{ $code->category->name }} @endif
                        </p>
                    </div>
                    <span class="badge rounded-pill {{ $code->active ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $code->active ? 'Active' : 'Inactive' }}</span>
                </div>
                <div class="tableleaf-actions mt-3">
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('workspace.qr-codes.edit', [$restaurant->slug, $code->id]) }}">Edit</a>
                    @if ($code->active)
                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('workspace.qr-prints.show', [$restaurant->slug, $code->key]) }}">Print or download</a>
                    @endif
                    <form method="post" action="{{ route('workspace.qr-codes.active', [$restaurant->slug, $code->id]) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="active" value="{{ $code->active ? '0' : '1' }}">
                        <button class="btn btn-sm btn-outline-secondary" type="submit">{{ $code->active ? 'Deactivate' : 'Restore' }}</button>
                    </form>
                    <form method="post" action="{{ route('workspace.qr-codes.regenerate', [$restaurant->slug, $code->id]) }}">
                        @csrf
                        <button class="btn btn-sm btn-outline-danger" type="submit">Replace printed QR link</button>
                    </form>
                </div>
            </article>
        @empty
            <div class="tableleaf-empty-state"><p>Your custom QR codes will appear here.</p></div>
        @endforelse
    </x-admin.card>

    @if ($codes->hasPages())
        <nav class="d-flex align-items-center justify-content-between gap-3 flex-wrap" aria-label="QR code pages">
            @if ($codes->previousPageUrl())
                <a class="btn btn-outline-secondary" href="{{ $codes->previousPageUrl() }}">Previous page</a>
            @else
                <span></span>
            @endif
            <span class="text-body-secondary">Page {{ $codes->currentPage() }} of {{ $codes->lastPage() }}</span>
            @if ($codes->nextPageUrl())
                <a class="btn btn-outline-secondary" href="{{ $codes->nextPageUrl() }}">Next page</a>
            @endif
        </nav>
    @endif
@endsection
