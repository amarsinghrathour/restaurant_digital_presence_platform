@props(['title', 'eyebrow' => null, 'description' => null])

<header class="tableleaf-page-header">
    <div class="tableleaf-page-heading">
        @if ($eyebrow)<p class="tableleaf-eyebrow">{{ $eyebrow }}</p>@endif
        <h1>{{ $title }}</h1>
        @if ($description)<p class="tableleaf-page-description">{{ $description }}</p>@endif
    </div>
    @if (trim((string) $slot) !== '')
        <div class="tableleaf-page-actions">{{ $slot }}</div>
    @endif
</header>
