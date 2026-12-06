@extends('layouts.admin')

@section('page_title', 'Printable QR card')
@section('page_eyebrow', 'Guests and QR')
@section('page_description', $restaurant->name)

@section('page_actions')
    <div class="qr-print-controls">
        <button class="btn btn-primary" type="button" data-print-card hidden><i class="bi bi-printer" aria-hidden="true"></i> Print card</button>
        <nav class="tableleaf-actions" aria-label="QR code downloads">
            <a class="btn btn-outline-secondary" href="{{ route('workspace.qr-prints.download', [$restaurant->slug, $key, 'svg']) }}">Download SVG</a>
            <a class="btn btn-outline-secondary" href="{{ route('workspace.qr-prints.download', [$restaurant->slug, $key, 'png']) }}">Download PNG</a>
            <a class="btn btn-outline-secondary" href="{{ route('workspace.qr-prints.download', [$restaurant->slug, $key, 'pdf']) }}">Download PDF</a>
        </nav>
    </div>
@endsection

@section('content_body')
    <main class="qr-print-card">
        <h1>{{ $restaurant->name }}</h1>
        <p class="qr-print-label">{{ $label }}</p>
        <img src="{{ $image }}" alt="QR code for the restaurant menu" width="{{ $imageSize }}" height="{{ $imageSize }}">
        <p class="qr-print-instruction">Scan for menu</p>
        <a class="qr-print-destination" href="{{ $destination }}">{{ $destination }}</a>
    </main>
@endsection

@push('admin_css')
    <link rel="stylesheet" href="{{ asset('css/qr-print.css') }}">
    <style>
        .tableleaf-admin-body { margin: 0; padding: 0; background: var(--bs-tertiary-bg); }
        .qr-print-card { color: #18251e; }
        @media print {
            html, body, .app-wrapper, .app-main, .app-content-wrapper, .app-content { margin: 0 !important; padding: 0 !important; min-height: 0 !important; background: #fff !important; }
            .app-sidebar, .app-header, .app-content-header, .tableleaf-back-link, .tableleaf-feedback, .qr-print-controls { display: none !important; }
            .qr-print-card { max-width: 105mm !important; margin: 0 auto !important; color: #18251e !important; }
        }
    </style>
@endpush

@push('admin_js')
    <script src="{{ asset('js/qr-print.js') }}" defer></script>
@endpush
