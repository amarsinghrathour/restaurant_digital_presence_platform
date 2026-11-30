<label class="target">
    <input form="bulk-price-form" type="checkbox" name="targets[]" value="{{ $targetKey }}">
    <strong>{{ $label }}</strong>
    <span>{{ App\Domain\Pricing\Price::display($target->price_minor) }}</span>
    @if ($target->discount_price_minor !== null)
        <span>Discount {{ App\Domain\Pricing\Price::display($target->discount_price_minor) }}</span>
    @endif
    <span class="sr-only">for {{ $item->name }}</span>
</label>

<details>
    <summary>Edit {{ $label }}</summary>
    <form class="editor-actions" method="post" action="{{ route('workspace.pricing.update', $restaurant->slug) }}">
        @csrf
        <input type="hidden" name="target" value="{{ $targetKey }}">
        @include('pricing.amount-fields', ['regular' => $target->price_minor, 'discount' => $target->discount_price_minor])
        <button class="landing-cta" type="submit">Save price</button>
    </form>
</details>

<details>
    <summary>Schedule a price for {{ $label }}</summary>
    <form class="editor-actions" method="post" action="{{ route('workspace.pricing.schedule', $restaurant->slug) }}">
        @csrf
        <input type="hidden" name="target" value="{{ $targetKey }}">
        @include('pricing.amount-fields', ['regular' => $target->price_minor, 'discount' => $target->discount_price_minor])
        <label>Effective date and time (UTC)
            <input type="datetime-local" name="effective_at" required>
        </label>
        <button class="landing-cta" type="submit">Schedule price</button>
    </form>
</details>
