@props(['title' => null, 'description' => null, 'id' => null, 'class' => ''])

<section {{ $attributes->class(['workspace-section', 'editor-card', $class]) }} @if ($id) aria-labelledby="{{ $id }}-heading" @endif>
    @if ($title || $description)
        <header class="workspace-section-header">
            @if ($title)<h2 @if ($id) id="{{ $id }}-heading" @endif>{{ $title }}</h2>@endif
            @if ($description)<p>{{ $description }}</p>@endif
        </header>
    @endif
    <div class="workspace-section-content">{{ $slot }}</div>
</section>
