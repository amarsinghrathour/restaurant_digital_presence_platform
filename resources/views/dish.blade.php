@extends('restaurant-site.layout')

@section('body-class', 'public-menu')

@section('content')
<main class="menu-body dish-detail">
    @unless ($isPreview ?? false)<a href="{{ $menuUrl }}">Back to menu</a>@endunless
    <h1>{{ $dish->name }}</h1>
    @if ($theme['show_images'])
        @if ($dishImages->isNotEmpty())
            <div class="dish-detail-gallery">
                @foreach ($dishImages as $image)
                    @include('restaurant-site.image', ['photo' => $image, 'photoAlt' => $image->alt ?: $dish->name, 'photoClass' => 'dish-detail-image', 'lazy' => ! $loop->first])
                @endforeach
            </div>
        @elseif ($dish->image)
            @include('restaurant-site.image', ['photo' => null, 'legacyPath' => $dish->image, 'photoAlt' => $dish->name, 'photoClass' => 'dish-detail-image', 'lazy' => false])
        @endif
    @endif
    @if ($theme['show_prices'])
        <div class="dish-price">@include('menu-price', ['currency' => $restaurant->currency, 'priceMinor' => $dish->price_minor, 'discountMinor' => $dish->discount_price_minor])</div>
    @endif
    @if ($theme['show_descriptions'] && $dish->description)<p>{{ $dish->description }}</p>@endif
    @if ($theme['show_labels'] && ($dish->food_type || $dish->bestseller || $dish->dietary_labels))
        <ul class="dish-labels">
            @if ($dish->food_type)<li>{{ $foodTypes[$dish->food_type] ?? $dish->food_type }}</li>@endif
            @if ($dish->bestseller)<li>Bestseller</li>@endif
            @foreach ($dish->dietary_labels ?? [] as $label)<li>{{ $label }}</li>@endforeach
        </ul>
    @endif
    @unless ($dish->available)<p class="availability">Currently unavailable</p>@endunless
    @if ($dish->variants->isNotEmpty())
        <h2>Serving sizes</h2>
        @include('restaurant-site.serving-sizes', ['variants' => $dish->variants])
    @endif
    @if ($dish->allergens)<p><strong>Allergens</strong> {{ implode(', ', $dish->allergens) }}</p>@endif
    @if ($dish->preparation_minutes)<p>{{ $dish->preparation_minutes }} min preparation</p>@endif
</main>
@endsection
