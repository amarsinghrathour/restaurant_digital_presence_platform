@extends('restaurant-site.layout')

@section('body-class', 'public-menu')

@section('content')
<main class="menu-body dish-detail">
    <a href="{{ $menuUrl }}">Back to menu</a>
    <h1>{{ $dish->name }}</h1>
    @if ($dishImages->isNotEmpty())
        <div class="dish-detail-gallery">
            @foreach ($dishImages as $image)
                <img class="dish-detail-image" src="{{ $image->publicUrl($restaurant) }}" alt="{{ $image->alt ?: $dish->name }}"
                    width="{{ $image->width }}" height="{{ $image->height }}" @unless ($loop->first) loading="lazy" @endunless>
            @endforeach
        </div>
    @elseif ($dish->image)
        <img class="dish-detail-image" src="{{ route('menu.media', [$restaurant->slug, basename($dish->image)]) }}" alt="{{ $dish->name }}" width="640" height="400">
    @endif
    <div class="dish-price">@include('menu-price', ['currency' => $restaurant->currency, 'priceMinor' => $dish->price_minor, 'discountMinor' => $dish->discount_price_minor])</div>
    @if ($dish->description)<p>{{ $dish->description }}</p>@endif
    <ul class="dish-labels">
        @if ($dish->food_type)<li>{{ $foodTypes[$dish->food_type] ?? $dish->food_type }}</li>@endif
        @if ($dish->bestseller)<li>Bestseller</li>@endif
        @foreach ($dish->dietary_labels ?? [] as $label)<li>{{ $label }}</li>@endforeach
    </ul>
    @unless ($dish->available)<p class="availability">Currently unavailable</p>@endunless
    @if ($dish->variants->isNotEmpty())
        <h2>Serving sizes</h2>
        <dl class="dish-variants">
            @foreach ($dish->variants as $variant)
                <div><dt>{{ $variant->name }}</dt><dd>@include('menu-price', ['currency' => $restaurant->currency, 'priceMinor' => $variant->price_minor, 'discountMinor' => $variant->discount_price_minor])</dd></div>
            @endforeach
        </dl>
    @endif
    @if ($dish->allergens)<p><strong>Allergens</strong> {{ implode(', ', $dish->allergens) }}</p>@endif
    @if ($dish->preparation_minutes)<p>{{ $dish->preparation_minutes }} min preparation</p>@endif
</main>
@endsection
