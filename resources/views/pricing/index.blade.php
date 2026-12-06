<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pricing · {{ $restaurant->name }} · Tableleaf</title>
    <link rel="stylesheet" href="{{ asset('css/menu.css') }}">
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
</head>
<body class="landing workspace-page">
@include('filament.workspace-navigation')

    <main class="workspace-page-content pricing">
        @include('filament.workspace-back-link')
        <x-workspace.page-header eyebrow="Menu operations" title="Pricing" :description="$restaurant->name.' · '.$restaurant->currency" />

        <x-workspace.feedback />

        <x-workspace.section title="Bulk price change" description="Enter a positive value to increase or a negative value to reduce regular and discount prices." id="bulk">
            <form id="bulk-price-form" class="editor-actions" method="post" action="{{ route('workspace.pricing.bulk', $restaurant->slug) }}">
                @csrf
                <label>Adjustment type
                    <select name="mode">
                        <option value="fixed">Fixed amount ({{ $restaurant->currency }})</option>
                        <option value="percent">Percentage</option>
                    </select>
                </label>
                <label>Adjustment
                    <input name="adjustment" required inputmode="decimal" maxlength="11" placeholder="10.00 or -10.00">
                </label>
                <button class="landing-cta" type="submit">Apply to selected prices</button>
            </form>
        </x-workspace.section>

        <div aria-label="Dish and variant prices">
            @forelse ($items as $item)
                <x-workspace.section :title="$item->name" :id="'dish-'.$item->getKey()" class="pricing-item">
                    @include('pricing.target', ['target' => $item, 'targetKey' => (string) $item->getKey(), 'label' => 'Base price'])

                    @foreach ($item->variants as $variant)
                        @include('pricing.target', ['target' => $variant, 'targetKey' => $item->getKey().':'.$variant->getKey(), 'label' => $variant->name])
                        <form method="post" action="{{ route('workspace.pricing.variants.archive', $restaurant->slug) }}">
                            @csrf @method('DELETE')
                            <input type="hidden" name="target" value="{{ $item->getKey() }}:{{ $variant->getKey() }}">
                            <button type="submit">Archive {{ $variant->name }}</button>
                        </form>
                    @endforeach

                    <details>
                        <summary>Add a variant</summary>
                        <form class="editor-actions" method="post" action="{{ route('workspace.pricing.variants.create', $restaurant->slug) }}">
                            @csrf
                            <input type="hidden" name="item" value="{{ $item->getKey() }}">
                            <label>Variant name <input name="name" required maxlength="100"></label>
                            @include('pricing.amount-fields', ['regular' => null, 'discount' => null])
                            <button class="landing-cta" type="submit">Create variant</button>
                        </form>
                    </details>
                </x-workspace.section>
            @empty
                <p class="quiet">Add a dish in the restaurant workspace to manage its price.</p>
            @endforelse
            @include('pricing.pagination', ['records' => $items, 'paginationLabel' => 'Dish pages'])
        </div>

        <x-workspace.section title="Scheduled prices" id="scheduled">
            @if ($scheduled->isEmpty())
                <p>No pricing changes are scheduled.</p>
            @else
                <div class="table-scroll">
                    <table>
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
                                        @csrf @method('DELETE')
                                        <button type="submit">Cancel scheduled price</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @include('pricing.pagination', ['records' => $scheduled, 'paginationLabel' => 'Scheduled price pages'])
            @endif
        </x-workspace.section>

        <x-workspace.section title="Price history" id="history">
            @if ($history->isEmpty())
                <p>No price changes have been recorded.</p>
            @else
                <div class="table-scroll">
                    <table>
                        <thead><tr><th scope="col">Dish</th><th scope="col">Variant</th><th scope="col">Previous price</th><th scope="col">New price</th><th scope="col">Changed by</th><th scope="col">Time (UTC)</th></tr></thead>
                        <tbody>
                        @foreach ($history as $change)
                            <tr>
                                <td>{{ $change->dish_name }}</td><td>{{ $change->variant_name ?? 'Base' }}</td>
                                <td>
                                    {{ $change->previous_price_minor === null ? '—' : App\Domain\Pricing\Price::display($change->previous_price_minor) }}
                                    @if ($change->previous_discount_price_minor !== null)
                                        <small>Discount {{ App\Domain\Pricing\Price::display($change->previous_discount_price_minor) }}</small>
                                    @endif
                                </td>
                                <td>
                                    {{ App\Domain\Pricing\Price::display($change->price_minor) }}
                                    @if ($change->discount_price_minor !== null)
                                        <small>Discount {{ App\Domain\Pricing\Price::display($change->discount_price_minor) }}</small>
                                    @endif
                                </td>
                                <td>{{ $change->actor_name ?? 'Unavailable' }} <small>({{ $change->source }})</small></td>
                                <td>{{ Illuminate\Support\Carbon::parse($change->created_at)->utc()->format('Y-m-d H:i') }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @include('pricing.pagination', ['records' => $history, 'paginationLabel' => 'Price history pages'])
            @endif
        </x-workspace.section>
    </main>
</body>
</html>
