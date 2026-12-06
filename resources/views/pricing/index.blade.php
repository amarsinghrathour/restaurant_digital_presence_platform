@extends('layouts.admin')

@section('page_title', 'Pricing')
@section('page_eyebrow', 'Menu operations')
@section('page_description', $restaurant->name.' · '.$restaurant->currency)

@section('content_body')
    <x-admin.card title="Bulk price change" description="Enter a positive value to increase or a negative value to reduce regular and discount prices.">
        <form id="bulk-price-form" method="post" action="{{ route('workspace.pricing.bulk', $restaurant->slug) }}">
            @csrf
            <div class="row g-3 align-items-end">
                <div class="col-12 col-md-5 col-xl-3">
                    <label class="form-label" for="adjustment-mode">Adjustment type</label>
                    <select class="form-select" id="adjustment-mode" name="mode">
                        <option value="fixed">Fixed amount ({{ $restaurant->currency }})</option>
                        <option value="percent">Percentage</option>
                    </select>
                </div>
                <div class="col-12 col-md-5 col-xl-3">
                    <label class="form-label" for="price-adjustment">Adjustment</label>
                    <input class="form-control" id="price-adjustment" name="adjustment" required inputmode="decimal" maxlength="11" placeholder="10.00 or -10.00">
                </div>
                <div class="col-12 col-md-auto">
                    <button class="btn btn-primary" type="submit">Apply to selected prices</button>
                </div>
            </div>
            <p class="form-text mb-0 mt-3">Choose the prices to change using the checkboxes in each dish card below.</p>
        </form>
    </x-admin.card>

    <div aria-label="Dish and variant prices">
        @forelse ($items as $item)
            <x-admin.card :title="$item->name" :id="'dish-'.$item->getKey()">
                <div class="d-grid gap-3">
                    @include('pricing.target', ['target' => $item, 'targetKey' => (string) $item->getKey(), 'label' => 'Base price'])

                    @foreach ($item->variants as $variant)
                        <div class="border-top pt-3">
                            @include('pricing.target', ['target' => $variant, 'targetKey' => $item->getKey().':'.$variant->getKey(), 'label' => $variant->name])
                            <form method="post" action="{{ route('workspace.pricing.variants.archive', $restaurant->slug) }}" class="mt-2">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="target" value="{{ $item->getKey() }}:{{ $variant->getKey() }}">
                                <button class="btn btn-outline-danger btn-sm" type="submit">Archive {{ $variant->name }}</button>
                            </form>
                        </div>
                    @endforeach

                    <details class="border-top pt-3">
                        <summary class="fw-semibold">Add a variant</summary>
                        <form method="post" action="{{ route('workspace.pricing.variants.create', $restaurant->slug) }}" class="mt-3">
                            @csrf
                            <input type="hidden" name="item" value="{{ $item->getKey() }}">
                            <div class="row g-3 align-items-end">
                                <div class="col-12 col-md-4">
                                    <label class="form-label" for="variant-name-{{ $item->getKey() }}">Variant name</label>
                                    <input class="form-control" id="variant-name-{{ $item->getKey() }}" name="name" required maxlength="100">
                                </div>
                                @include('pricing.amount-fields', ['regular' => null, 'discount' => null, 'fieldPrefix' => 'variant-'.$item->getKey()])
                                <div class="col-12 col-md-auto">
                                    <button class="btn btn-primary" type="submit">Create variant</button>
                                </div>
                            </div>
                        </form>
                    </details>
                </div>
            </x-admin.card>
        @empty
            <x-admin.card>
                <div class="tableleaf-empty-state"><p>Add a dish in the restaurant workspace to manage its price.</p></div>
            </x-admin.card>
        @endforelse
        @include('pricing.pagination', ['records' => $items, 'paginationLabel' => 'Dish pages'])
    </div>

    <x-admin.card title="Scheduled prices">
        @if ($scheduled->isEmpty())
            <div class="tableleaf-empty-state"><p>No pricing changes are scheduled.</p></div>
        @else
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead><tr><th scope="col">Dish</th><th scope="col">Variant</th><th scope="col">Price</th><th scope="col">Discount</th><th scope="col">Effective time (UTC)</th><th scope="col">Actions</th></tr></thead>
                    <tbody>
                    @foreach ($scheduled as $change)
                        <tr>
                            <td>{{ $change->dish_name }}</td><td>{{ $change->variant_name ?? 'Base' }}</td>
                            <td>{{ App\Domain\Pricing\Price::display($change->price_minor) }}</td>
                            <td>{{ $change->discount_price_minor === null ? '—' : App\Domain\Pricing\Price::display($change->discount_price_minor) }}</td>
                            <td>{{ Illuminate\Support\Carbon::parse($change->effective_at)->utc()->format('Y-m-d H:i') }}</td>
                            <td>
                                <form method="post" action="{{ route('workspace.pricing.schedule.cancel', [$restaurant->slug, $change->id]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-outline-danger btn-sm" type="submit">Cancel scheduled price</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @include('pricing.pagination', ['records' => $scheduled, 'paginationLabel' => 'Scheduled price pages'])
        @endif
    </x-admin.card>

    <x-admin.card title="Price history">
        @if ($history->isEmpty())
            <div class="tableleaf-empty-state"><p>No price changes have been recorded.</p></div>
        @else
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead><tr><th scope="col">Dish</th><th scope="col">Variant</th><th scope="col">Previous price</th><th scope="col">New price</th><th scope="col">Changed by</th><th scope="col">Time (UTC)</th></tr></thead>
                    <tbody>
                    @foreach ($history as $change)
                        <tr>
                            <td>{{ $change->dish_name }}</td><td>{{ $change->variant_name ?? 'Base' }}</td>
                            <td>
                                {{ $change->previous_price_minor === null ? '—' : App\Domain\Pricing\Price::display($change->previous_price_minor) }}
                                @if ($change->previous_discount_price_minor !== null)
                                    <small class="d-block text-body-secondary">Discount {{ App\Domain\Pricing\Price::display($change->previous_discount_price_minor) }}</small>
                                @endif
                            </td>
                            <td>
                                {{ App\Domain\Pricing\Price::display($change->price_minor) }}
                                @if ($change->discount_price_minor !== null)
                                    <small class="d-block text-body-secondary">Discount {{ App\Domain\Pricing\Price::display($change->discount_price_minor) }}</small>
                                @endif
                            </td>
                            <td>{{ $change->actor_name ?? 'Unavailable' }} <small class="d-block text-body-secondary">({{ $change->source }})</small></td>
                            <td>{{ Illuminate\Support\Carbon::parse($change->created_at)->utc()->format('Y-m-d H:i') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @include('pricing.pagination', ['records' => $history, 'paginationLabel' => 'Price history pages'])
        @endif
    </x-admin.card>
@endsection
