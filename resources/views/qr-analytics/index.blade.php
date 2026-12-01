<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>QR analytics · {{ $restaurant->name }}</title>
    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}">
    <link rel="stylesheet" href="{{ asset('css/qr-analytics.css') }}">
</head>
<body class="standalone-editor">
<main class="editor-container qr-analytics">
    <nav class="editor-actions" aria-label="Restaurant settings">
        <a href="{{ route('filament.restaurant.pages.workspace', ['restaurant' => $restaurant->slug]) }}">Restaurant workspace</a>
        @if (Route::has('workspace.qr-codes.index'))
            <a href="{{ route('workspace.qr-codes.index', $restaurant->slug) }}">Manage QR codes</a>
        @endif
    </nav>
    <h1>QR analytics</h1>
    <p>{{ $restaurant->name }}</p>

    <section class="editor-card" aria-labelledby="analytics-filters">
        <h2 id="analytics-filters">Report filters</h2>
        @if ($errors->any())
            <div role="alert">
                @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif
        <form class="editor-grid" method="get" action="{{ route('qr-analytics.index', $restaurant->slug) }}">
            <label>Time range
                <select name="days">
                    @foreach ([7, 30, 90] as $option)
                        <option value="{{ $option }}" @selected($days === $option)>Last {{ $option }} days</option>
                    @endforeach
                </select>
            </label>
            <label>Group by
                <select name="grouping">
                    <option value="day" @selected($grouping === 'day')>Day</option>
                    <option value="month" @selected($grouping === 'month')>Month</option>
                </select>
            </label>
            <label>QR code
                <select name="code">
                    <option value="">All codes</option>
                    <option value="legacy" @selected($code === 'legacy')>Original menu QR</option>
                    @foreach ($codes as $option)
                        <option value="{{ $option->id }}" @selected($code === (string) $option->id)>{{ $option->name }}{{ $option->table_label ? ' · '.$option->table_label : '' }}</option>
                    @endforeach
                </select>
            </label>
            <label>Destination
                <select name="destination">
                    <option value="">All destinations</option>
                    @foreach ($destinationOptions as $option)
                        <option value="{{ $option->value }}" @selected($destination === $option->value)>{{ $option->label() }}</option>
                    @endforeach
                </select>
            </label>
            <div class="editor-actions editor-wide">
                <button type="submit">Apply filters</button>
                <a href="{{ route('qr-analytics.index', $restaurant->slug) }}">Clear filters</a>
            </div>
        </form>
    </section>

    <section class="editor-card" aria-labelledby="analytics-trend">
        <h2 id="analytics-trend">Scan activity</h2>
        <p>{{ $start }} to {{ $end }} in the restaurant’s time zone.</p>
        @if ($periods->isEmpty())
            <p>No successful QR redirects match these filters.</p>
        @else
            <dl class="analytics-totals">
                <div><dt>Successful redirects</dt><dd>{{ number_format($periods->sum('total_scans')) }}</dd></div>
                <div><dt>Daily unique visits, summed</dt><dd>{{ number_format($periods->sum('daily_visitors')) }}</dd></div>
            </dl>
            <div class="analytics-table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">{{ $grouping === 'month' ? 'Month' : 'Date' }}</th>
                            <th scope="col">Successful redirects</th>
                            <th scope="col">{{ $grouping === 'month' ? 'Daily unique visits, summed' : 'Estimated unique visits' }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($periods as $period)
                            <tr>
                                <th scope="row">{{ $period->period }}</th>
                                <td>{{ number_format((int) $period->total_scans) }}</td>
                                <td>{{ number_format((int) $period->daily_visitors) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <p class="analytics-note">Unique visits are estimated per browser session and day. Monthly totals add those daily estimates. The same browser can count on more than one day.</p>
    </section>

    <div class="analytics-breakdown">
        <section class="editor-card" aria-labelledby="analytics-destinations">
            <h2 id="analytics-destinations">Destinations</h2>
            <dl>
                @forelse ($destinations as $row)
                    <div>
                        <dt>{{ \App\Domain\Restaurants\RestaurantQrDestination::tryFrom($row->destination ?? '')?->label() ?? 'Original menu QR' }}</dt>
                        <dd>{{ number_format((int) $row->total_scans) }}</dd>
                    </div>
                @empty
                    <div><dt>No destinations recorded.</dt></div>
                @endforelse
            </dl>
        </section>
        <section class="editor-card" aria-labelledby="analytics-devices">
            <h2 id="analytics-devices">Devices</h2>
            <dl>
                @forelse ($devices as $row)
                    <div><dt>{{ ucfirst($row->device) }}</dt><dd>{{ number_format((int) $row->total_scans) }}</dd></div>
                @empty
                    <div><dt>No devices recorded.</dt></div>
                @endforelse
            </dl>
        </section>
        <section class="editor-card" aria-labelledby="analytics-referrers">
            <h2 id="analytics-referrers">Top referrer domains</h2>
            <dl>
                @forelse ($referrers as $row)
                    <div><dt>{{ $row->referrer_host }}</dt><dd>{{ number_format((int) $row->total_scans) }}</dd></div>
                @empty
                    <div><dt>No referrer domains recorded.</dt></div>
                @endforelse
            </dl>
        </section>
    </div>
    <p class="analytics-note">Scan records are retained for {{ $retentionDays }} days. Referrer reporting retains the hostname only.</p>
</main>
</body>
</html>
