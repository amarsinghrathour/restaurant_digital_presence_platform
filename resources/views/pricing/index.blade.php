<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pricing · {{ $restaurant->name }} · Tableleaf</title>
    <link rel="stylesheet" href="{{ asset('css/menu.css') }}">
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
    <style>
        .pricing { width: min(calc(100% - 2rem), 76rem); margin: 0 auto 4rem; }
        .pricing h1 { margin-bottom: .5rem; }
        .pricing section, .pricing article { background: white; border-radius: .75rem; padding: clamp(1rem, 3vw, 1.6rem); margin: 1rem 0; }
        .pricing h2 { margin-bottom: .8rem; }
        .pricing form { margin: .7rem 0; }
        .pricing .landing-cta { margin-top: 0; padding: .55rem .8rem; border: 0; cursor: pointer; font: inherit; font-weight: 650; }
        .pricing summary { cursor: pointer; font-weight: 650; }
        .pricing details, .pricing article header { margin: .75rem 0; }
        .pricing .target { display: flex; align-items: baseline; gap: .5rem; padding-top: .7rem; }
        .pricing .target input { flex: none; }
        .pricing .sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
        .pricing .table-scroll { overflow-x: auto; }
        .pricing table { width: 100%; min-width: 33rem; text-align: start; border-collapse: collapse; }
        .pricing th, .pricing td { text-align: start; padding: .55rem; border-bottom: 1px solid #dce1d9; vertical-align: top; }
        .pricing .quiet { margin: .6rem 0; }
        .pricing .pagination { display: flex; flex-wrap: wrap; gap: 1rem; margin-top: 1rem; }
    </style>
</head>
<body class="landing">
    <header class="landing-nav">
        <a class="wordmark" href="{{ route('home') }}">Tableleaf</a>
        <a href="{{ route('filament.restaurant.pages.workspace', ['restaurant' => $restaurant->slug]) }}">Back to restaurant workspace</a>
    </header>

    <main class="pricing">
        <h1>Pricing</h1>
        <p>{{ $restaurant->name }} · {{ $restaurant->currency }}</p>

        @if (session('status'))
            <p role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <ul role="alert">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        <section aria-labelledby="bulk-heading">
            <h2 id="bulk-heading">Bulk price change</h2>
            <p>Select prices on this page. Enter a positive value to increase or a negative value to reduce both regular and discount prices.</p>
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
        </section>

        <div aria-label="Dish and variant prices">
            @forelse ($items as $item)
                <article>
                    <h2>{{ $item->name }}</h2>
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
                </article>
            @empty
                <p class="quiet">Add a dish in the restaurant workspace to manage its price.</p>
            @endforelse
            @include('pricing.pagination', ['records' => $items, 'paginationLabel' => 'Dish pages'])
        </div>

        <section aria-labelledby="scheduled-heading">
            <h2 id="scheduled-heading">Scheduled prices</h2>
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
        </section>

        <section aria-labelledby="history-heading">
            <h2 id="history-heading">Price history</h2>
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
        </section>
    </main>
</body>
</html>
