@props(['title', 'description' => null, 'eyebrow' => null, 'class' => ''])

<header {{ $attributes->class(['workspace-page-header', $class]) }}>
    <div class="workspace-page-heading-copy">
        @if ($eyebrow)<p class="workspace-eyebrow">{{ $eyebrow }}</p>@endif
        <h1>{{ $title }}</h1>
        @if ($description)<p class="workspace-page-description">{{ $description }}</p>@endif
    </div>
    @if (trim((string) $slot) !== '')
        <div class="workspace-page-header-actions">{{ $slot }}</div>
    @endif
</header>
