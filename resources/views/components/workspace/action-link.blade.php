@props(['href', 'title', 'description', 'icon' => '↗'])

<a class="workspace-action-link" href="{{ $href }}">
    <span class="workspace-action-icon" aria-hidden="true">{{ $icon }}</span>
    <span class="workspace-action-copy"><strong>{{ $title }}</strong><span>{{ $description }}</span></span>
    <span class="workspace-action-arrow" aria-hidden="true">→</span>
</a>
