@props(['label', 'value', 'detail' => null, 'tone' => 'default'])

<article {{ $attributes->class(['workspace-stat', 'workspace-stat-'.$tone]) }}>
    <p class="workspace-stat-label">{{ $label }}</p>
    <p class="workspace-stat-value">{{ $value }}</p>
    @if ($detail)<p class="workspace-stat-detail">{{ $detail }}</p>@endif
</article>
