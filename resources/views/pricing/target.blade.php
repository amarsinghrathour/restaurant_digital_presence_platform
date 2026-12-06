<div class="d-flex flex-wrap align-items-center gap-3">
    <label class="form-check d-inline-flex align-items-center gap-2 mb-0">
        <input class="form-check-input mt-0" form="bulk-price-form" type="checkbox" name="targets[]" value="{{ $targetKey }}">
        <span class="form-check-label fw-semibold">{{ $label }}</span>
        <span class="visually-hidden">for {{ $item->name }}</span>
    </label>
    <span class="fw-semibold">{{ App\Domain\Pricing\Price::display($target->price_minor) }}</span>
    @if ($target->discount_price_minor !== null)
        <span class="text-body-secondary">Discount {{ App\Domain\Pricing\Price::display($target->discount_price_minor) }}</span>
    @endif
</div>

<details>
    <summary>Edit {{ $label }}</summary>
    <form class="mt-3" method="post" action="{{ route('workspace.pricing.update', $restaurant->slug) }}">
        @csrf
        <input type="hidden" name="target" value="{{ $targetKey }}">
        <div class="row g-3 align-items-end">
            @include('pricing.amount-fields', ['regular' => $target->price_minor, 'discount' => $target->discount_price_minor, 'fieldPrefix' => str_replace(':', '-', $targetKey).'-edit'])
            <div class="col-12 col-md-auto"><button class="btn btn-primary" type="submit">Save price</button></div>
        </div>
    </form>
</details>

<details>
    <summary>Schedule a price for {{ $label }}</summary>
    <form class="mt-3" method="post" action="{{ route('workspace.pricing.schedule', $restaurant->slug) }}">
        @csrf
        <input type="hidden" name="target" value="{{ $targetKey }}">
        <div class="row g-3 align-items-end">
            @include('pricing.amount-fields', ['regular' => $target->price_minor, 'discount' => $target->discount_price_minor, 'fieldPrefix' => str_replace(':', '-', $targetKey).'-schedule'])
            <div class="col-12 col-md-4">
                <label class="form-label" for="effective-at-{{ str_replace(':', '-', $targetKey) }}">Effective date and time (UTC)</label>
                <input class="form-control" id="effective-at-{{ str_replace(':', '-', $targetKey) }}" type="datetime-local" name="effective_at" required>
            </div>
            <div class="col-12 col-md-auto"><button class="btn btn-primary" type="submit">Schedule price</button></div>
        </div>
    </form>
</details>
