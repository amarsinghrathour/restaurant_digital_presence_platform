<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>QR codes · {{ $restaurant->name }}</title>
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
</head>
<body class="standalone-editor workspace-page">
@include('filament.workspace-navigation')
<main class="workspace-page-content editor-container">
    @include('filament.workspace-back-link')
    <x-workspace.page-header eyebrow="Guests and QR" title="QR codes" :description="$restaurant->name">
        <a class="workspace-button workspace-button-primary" href="{{ route('workspace.qr-codes.create', $restaurant->slug) }}">Create QR code</a>
    </x-workspace.page-header>
    <x-workspace.feedback />
    @if (! $restaurant->published_at)
        <p>Publish the restaurant website to activate public QR destinations.</p>
    @endif

    <x-workspace.section title="Original menu code" description="This code always opens the default menu when the restaurant is published.">
        <div class="editor-actions">
            @if ($restaurant->published_at)
                <a href="{{ route('menu.qr', $restaurant->qr_key) }}">Open menu link</a>
            @endif
            <a href="{{ route('workspace.qr-prints.show', [$restaurant->slug, $restaurant->qr_key]) }}">Print or download</a>
        </div>
    </x-workspace.section>

    <x-workspace.section title="Managed QR codes">
        @forelse ($codes as $code)
            <article class="workspace-record">
                <h3>{{ $code->name }}</h3>
                <p>
                    {{ $code->destination->label() }}
                    @if ($code->table_label) · {{ $code->table_label }} @endif
                    @if ($code->menu) · {{ $code->menu->name }} @endif
                    @if ($code->category) · {{ $code->category->name }} @endif
                    · {{ $code->active ? 'Active' : 'Inactive' }}
                </p>
                <div class="editor-actions">
                    <a href="{{ route('workspace.qr-codes.edit', [$restaurant->slug, $code->id]) }}">Edit {{ $code->name }}</a>
                    @if ($code->active)
                        <a href="{{ route('workspace.qr-prints.show', [$restaurant->slug, $code->key]) }}">Print or download</a>
                    @endif
                    <form method="post" action="{{ route('workspace.qr-codes.active', [$restaurant->slug, $code->id]) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="active" value="{{ $code->active ? '0' : '1' }}">
                        <button type="submit">{{ $code->active ? 'Deactivate' : 'Restore' }}</button>
                    </form>
                    <form method="post" action="{{ route('workspace.qr-codes.regenerate', [$restaurant->slug, $code->id]) }}">
                        @csrf
                        <button type="submit">Replace printed QR link</button>
                    </form>
                </div>
            </article>
        @empty
            <p class="workspace-empty-state">Your custom QR codes will appear here.</p>
        @endforelse
    </x-workspace.section>

    @if ($codes->hasPages())
        <nav class="editor-actions" aria-label="QR code pages">
            @if ($codes->previousPageUrl()) <a href="{{ $codes->previousPageUrl() }}">Previous page</a> @endif
            <span>Page {{ $codes->currentPage() }} of {{ $codes->lastPage() }}</span>
            @if ($codes->nextPageUrl()) <a href="{{ $codes->nextPageUrl() }}">Next page</a> @endif
        </nav>
    @endif
</main>
</body>
</html>
