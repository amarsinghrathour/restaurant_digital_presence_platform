<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $label }} · {{ $restaurant->name }}</title>
    <link rel="stylesheet" href="{{ asset('css/qr-print.css') }}">
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
    <script src="{{ asset('js/qr-print.js') }}" defer></script>
</head>
<body class="workspace-page">
@include('filament.workspace-navigation')
<div class="qr-print-controls">
    <x-workspace.page-header eyebrow="Guests and QR" title="Printable QR card" :description="$restaurant->name">
        @include('filament.workspace-back-link')
        <button type="button" data-print-card hidden>Print card</button>
        <nav aria-label="QR code downloads">
            <a href="{{ route('workspace.qr-prints.download', [$restaurant->slug, $key, 'svg']) }}">Download SVG</a>
            <a href="{{ route('workspace.qr-prints.download', [$restaurant->slug, $key, 'png']) }}">Download PNG</a>
            <a href="{{ route('workspace.qr-prints.download', [$restaurant->slug, $key, 'pdf']) }}">Download PDF</a>
        </nav>
    </x-workspace.page-header>
</div>
<main class="qr-print-card">
    <h1>{{ $restaurant->name }}</h1>
    <p class="qr-print-label">{{ $label }}</p>
    <img src="{{ $image }}" alt="QR code for the restaurant menu" width="{{ $imageSize }}" height="{{ $imageSize }}">
    <p class="qr-print-instruction">Scan for menu</p>
    <a class="qr-print-destination" href="{{ $destination }}">{{ $destination }}</a>
</main>
</body>
</html>
