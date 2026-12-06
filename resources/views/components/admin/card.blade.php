@props(['title' => null, 'description' => null, 'class' => '', 'bodyClass' => ''])

<section {{ $attributes->class(['card', 'tableleaf-card', $class]) }}>
    @if ($title || $description || isset($header))
        <header class="card-header tableleaf-card-header">
            <div>
                @if ($title)<h2 class="card-title">{{ $title }}</h2>@endif
                @if ($description)<p class="tableleaf-card-description">{{ $description }}</p>@endif
            </div>
            @isset($header)<div class="tableleaf-card-header-actions">{{ $header }}</div>@endisset
        </header>
    @endif
    <div class="card-body {{ $bodyClass }}">{{ $slot }}</div>
</section>
