@if ($variants->isNotEmpty())
    @if ($theme['show_prices'])
        <dl class="dish-variants">
            @foreach ($variants as $variant)
                <div><dt>{{ $variant->name }}</dt><dd>@include('menu-price', ['currency' => $restaurant->currency, 'priceMinor' => $variant->price_minor, 'discountMinor' => $variant->discount_price_minor])</dd></div>
            @endforeach
        </dl>
    @else
        <ul class="dish-sizes">
            @foreach ($variants as $variant)<li>{{ $variant->name }}</li>@endforeach
        </ul>
    @endif
@endif
